<?php

namespace App\Reports;

use App\Enums\EstadoCuota;
use App\Models\LineaPrestamo;
use App\Services\Lending\LoanScheduleService;
use App\Support\DateFormat;
use App\Support\XlsxWriter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Alertas de vencimiento: cuotas vencidas, cuotas por vencer, líneas de crédito que vencen y
 * sub préstamos que llegan a su vencimiento final dentro del horizonte elegido.
 *
 * Todo proviene de los planes de pago reconstruidos. Los montos de monedas distintas nunca se suman.
 */
final class MaturityAlertsReport extends Report
{
    /** Horizontes (días) que ofrece el filtro. */
    private const HORIZONS = [15, 30, 60, 90, 180, 365];

    private const DEFAULT_HORIZON = 30;

    /** Días hacia adelante en los que una cuota se considera inminente. */
    private const IMMINENT_DAYS = 7;

    public function __construct(private readonly LoanScheduleService $schedules) {}

    public function slug(): string
    {
        return 'alertas-vencimiento';
    }

    public function title(): string
    {
        return 'Alertas de vencimiento';
    }

    public function description(): string
    {
        return 'Cuotas vencidas y por vencer, líneas de crédito que vencen y sub préstamos que llegan a su vencimiento final.';
    }

    public function icon(): string
    {
        return 'alert';
    }

    /**
     * @return array<int, string>
     */
    public function currencies(): array
    {
        return $this->lineCurrencies();
    }

    public function filters(array $query): array
    {
        $days = (int) ($query['dias'] ?? self::DEFAULT_HORIZON);
        $currency = strtoupper(trim((string) ($query['moneda'] ?? '')));

        return [
            'days' => in_array($days, self::HORIZONS, true) ? $days : self::DEFAULT_HORIZON,
            'currency' => in_array($currency, $this->currencies(), true) ? $currency : null,
        ];
    }

    public function build(array $filters, ?Carbon $today = null): array
    {
        $today = ($today ?? today())->copy()->startOfDay();
        $days = $filters['days'] ?? self::DEFAULT_HORIZON;
        $currency = $filters['currency'] ?? null;
        $horizon = $today->copy()->addDays($days);

        $plans = $this->schedules->activeSchedules($today)
            ->filter(fn (array $plan): bool => $currency === null || $plan['loan']->linea->moneda === $currency);

        $overdue = collect();
        $upcoming = collect();
        $maturing = collect();

        foreach ($plans as $plan) {
            $loan = $plan['loan'];
            $schedule = $plan['schedule'];
            $line = $loan->linea;
            $base = [
                'bank' => $line->banco?->nombre_banco ?? $line->nombre,
                'line' => $line->nombre,
                'currency' => $line->moneda,
                'loan_id' => $loan->id,
                'number' => $loan->numero_prestamo,
            ];

            foreach ($schedule->openInstallments() as $row) {
                $daysToDue = (int) $today->diffInDays($row->date, false);
                $installment = $base + [
                    'installment' => $row->number,
                    'due' => $row->date,
                    'days' => $daysToDue,
                    'principal' => $row->principal,
                    'interest' => $row->interest,
                    'total' => $row->total(),
                ];

                if ($row->status === EstadoCuota::Vencida) {
                    $overdue->push($installment + ['days_overdue' => abs($daysToDue)]);
                } elseif ($row->date->lte($horizon)) {
                    $upcoming->push($installment + ['imminent' => $daysToDue <= self::IMMINENT_DAYS]);
                }
            }

            $maturity = $schedule->maturityDate();
            $balance = $schedule->outstandingPrincipal();
            if ($balance > 0 && $maturity !== null && $maturity->gte($today) && $maturity->lte($horizon)) {
                $maturing->push($base + ['maturity' => $maturity, 'days' => (int) $today->diffInDays($maturity, false), 'balance' => $balance]);
            }
        }

        $balanceByLine = $plans
            ->groupBy(fn (array $plan): int => $plan['loan']->id_lineas_prestamos)
            ->map(fn (Collection $group): float => round((float) $group->sum(fn (array $plan): float => $plan['schedule']->outstandingPrincipal()), 2));

        $lines = LineaPrestamo::query()
            ->active()
            ->with('banco')
            ->whereNotNull('fecha_vencmiento')
            ->whereDate('fecha_vencmiento', '<=', $horizon->toDateString())
            ->when($currency, fn ($query) => $query->where('moneda', $currency))
            ->orderBy('fecha_vencmiento')
            ->get()
            ->map(function (LineaPrestamo $line) use ($today, $balanceByLine): array {
                $balance = (float) ($balanceByLine[$line->id] ?? 0);

                return [
                    'bank' => $line->banco?->nombre_banco ?? $line->nombre,
                    'line' => $line->nombre,
                    'currency' => $line->moneda,
                    'expires' => $line->fecha_vencmiento,
                    'days' => (int) $today->diffInDays($line->fecha_vencmiento, false),
                    'limit' => (float) $line->monto_maximo,
                    'balance' => $balance,
                    'available' => round((float) $line->monto_maximo - $balance, 2),
                ];
            });

        $overdue = $overdue->sortBy([['days_overdue', 'desc'], ['number', 'asc']])->values();
        $upcoming = $upcoming->sortBy([['due', 'asc'], ['number', 'asc']])->values();

        $totals = $overdue->pluck('currency')->merge($upcoming->pluck('currency'))->merge($lines->pluck('currency'))->merge($maturing->pluck('currency'))
            ->unique()->sort()->mapWithKeys(fn (string $code): array => [$code => [
                'currency' => $code,
                'overdue_count' => $overdue->where('currency', $code)->count(),
                'overdue_amount' => round((float) $overdue->where('currency', $code)->sum('total'), 2),
                'upcoming_count' => $upcoming->where('currency', $code)->count(),
                'upcoming_amount' => round((float) $upcoming->where('currency', $code)->sum('total'), 2),
                'imminent_count' => $upcoming->where('currency', $code)->where('imminent', true)->count(),
                'lines_count' => $lines->where('currency', $code)->count(),
                'maturing_count' => $maturing->where('currency', $code)->count(),
                'maturing_balance' => round((float) $maturing->where('currency', $code)->sum('balance'), 2),
            ]]);

        return [
            'as_of' => $today,
            'horizon' => $horizon,
            'filters' => ['days' => $days, 'currency' => $currency],
            'horizons' => self::HORIZONS,
            'currencies' => $this->currencies(),
            'overdue' => $overdue,
            'upcoming' => $upcoming,
            'lines' => $lines->values(),
            'maturing' => $maturing->sortBy('maturity')->values(),
            'totals' => $totals->values(),
            'alerts' => $overdue->count() + $upcoming->count() + $lines->count() + $maturing->count(),
        ];
    }

    public function workbook(array $data): XlsxWriter
    {
        $text = fn (string $key, string $label, int $width = 24): array => ['key' => $key, 'label' => $label, 'type' => 'text', 'width' => $width];
        $money = fn (string $key, string $label, int $width = 18): array => ['key' => $key, 'label' => $label, 'type' => 'money', 'width' => $width];
        $integer = fn (string $key, string $label, int $width = 12): array => ['key' => $key, 'label' => $label, 'type' => 'integer', 'width' => $width];
        $date = fn (string $key, string $label, int $width = 14): array => ['key' => $key, 'label' => $label, 'type' => 'date', 'width' => $width];

        $titles = [
            $this->title(),
            'Fecha de corte: '.DateFormat::format($data['as_of']).' · Horizonte: '.$data['filters']['days'].' días (hasta '.DateFormat::format($data['horizon']).')',
            'Moneda: '.($data['filters']['currency'] ?? 'Todas').' · Los montos de monedas distintas no se suman',
        ];

        $installmentColumns = [
            $text('bank', 'Banco', 26), $text('line', 'Línea', 26), $text('number', 'Sub préstamo', 14), $text('currency', 'Moneda', 11),
            $integer('installment', 'Cuota', 8), $date('due', 'Vencimiento'),
        ];

        return (new XlsxWriter)
            ->addSheet('Cuotas vencidas', array_merge($installmentColumns, [
                $integer('days_overdue', 'Días de atraso'), $money('principal', 'Principal'), $money('interest', 'Interés'), $money('total', 'Total'),
            ]), $data['overdue']->all(), $titles, ['Cuotas abiertas con fecha anterior al corte, de la más atrasada a la más reciente.'])
            ->addSheet('Próximas cuotas', array_merge($installmentColumns, [
                $integer('days', 'Días para vencer'), $money('principal', 'Principal'), $money('interest', 'Interés'), $money('total', 'Total'),
            ]), $data['upcoming']->all(), $titles, ['Cuotas que vencen dentro del horizonte. Inminente = vence en '.self::IMMINENT_DAYS.' días o menos.'])
            ->addSheet('Líneas por vencer', [
                $text('bank', 'Banco', 26), $text('line', 'Línea', 26), $text('currency', 'Moneda', 11), $date('expires', 'Vence la línea'), $integer('days', 'Días (negativo = vencida)', 16),
                $money('limit', 'Límite aprobado'), $money('balance', 'Saldo'), $money('available', 'Disponible'),
            ], $data['lines']->all(), $titles, ['Líneas activas que vencen dentro del horizonte o que ya vencieron.'])
            ->addSheet('Sub préstamos por vencer', [
                $text('bank', 'Banco', 26), $text('line', 'Línea', 26), $text('number', 'Sub préstamo', 14), $text('currency', 'Moneda', 11),
                $date('maturity', 'Vencimiento final'), $integer('days', 'Días para vencer'), $money('balance', 'Saldo'),
            ], $data['maturing']->all(), $titles, ['Sub préstamos con saldo cuya última cuota cae dentro del horizonte: prevea su refinanciamiento.']);
    }

    public function fileName(array $data): string
    {
        $currency = $data['filters']['currency'] ?? null;

        return 'alertas-vencimiento-'.$data['filters']['days'].'d-'.($currency ? strtolower($currency).'-' : '').$data['as_of']->format('Ymd').'.xlsx';
    }
}
