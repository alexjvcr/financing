<?php

namespace App\Reports;

use App\Models\LineaPrestamo;
use App\Services\Lending\LoanScheduleService;
use App\Support\DateFormat;
use App\Support\XlsxWriter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Flujo de efectivo proyectado a 13 semanas.
 *
 * El servicio de la deuda (principal e interés de las cuotas abiertas) sale automáticamente de los
 * planes de pago. El resto es una proyección manual que se indica en los filtros: caja inicial,
 * flujo operativo neto semanal y caja mínima. Las cuotas vencidas se cargan a la primera semana.
 * Se trabaja en una sola moneda a la vez; los montos de monedas distintas nunca se suman.
 */
final class CashFlowReport extends Report
{
    public const WEEKS = 13;

    public function __construct(private readonly LoanScheduleService $schedules) {}

    public function slug(): string
    {
        return 'flujo-efectivo';
    }

    public function title(): string
    {
        return 'Flujo de efectivo proyectado (13 semanas)';
    }

    public function description(): string
    {
        return 'Servicio de la deuda semana a semana, disponible de las líneas y necesidad de liquidez.';
    }

    public function icon(): string
    {
        return 'trending-up';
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
        $currencies = $this->currencies();
        $currency = strtoupper(trim((string) ($query['moneda'] ?? '')));
        $amount = fn (string $key): float => isset($query[$key]) && is_numeric($query[$key]) ? round((float) $query[$key], 2) : 0.0;

        return [
            'currency' => in_array($currency, $currencies, true) ? $currency : ($currencies[0] ?? null),
            'opening_cash' => $amount('caja_inicial'),
            'weekly_operating' => $amount('flujo_semanal'),
            'minimum_cash' => max($amount('caja_minima'), 0.0),
        ];
    }

    public function build(array $filters, ?Carbon $today = null): array
    {
        $today = ($today ?? today())->copy()->startOfDay();
        $currency = $filters['currency'] ?? null;
        $opening = (float) ($filters['opening_cash'] ?? 0);
        $operating = (float) ($filters['weekly_operating'] ?? 0);
        $minimum = (float) ($filters['minimum_cash'] ?? 0);

        $plans = $this->schedules->activeSchedules($today)
            ->filter(fn (array $plan): bool => $currency !== null && $plan['loan']->linea->moneda === $currency);

        $weeks = collect(range(0, self::WEEKS - 1))->map(fn (int $index): array => [
            'week' => $index + 1,
            'start' => $today->copy()->addDays($index * 7),
            'end' => $today->copy()->addDays($index * 7 + 6),
            'principal' => 0.0,
            'interest' => 0.0,
            'installments' => 0,
        ])->all();

        $details = [];
        foreach ($plans as $plan) {
            $loan = $plan['loan'];
            $line = $loan->linea;

            foreach ($plan['schedule']->openInstallments() as $row) {
                $index = max(0, intdiv((int) $today->diffInDays($row->date, false), 7));
                if ($index >= self::WEEKS) {
                    continue;
                }

                $weeks[$index]['principal'] += $row->principal;
                $weeks[$index]['interest'] += $row->interest;
                $weeks[$index]['installments']++;

                $details[] = [
                    'week' => $index + 1,
                    'due' => $row->date,
                    'bank' => $line->banco?->nombre_banco ?? $line->nombre,
                    'line' => $line->nombre,
                    'number' => $loan->numero_prestamo,
                    'installment' => $row->number,
                    'principal' => $row->principal,
                    'interest' => $row->interest,
                    'total' => $row->total(),
                    'overdue' => $row->date->lt($today),
                ];
            }
        }

        $cash = $opening;
        $rows = collect($weeks)->map(function (array $week) use (&$cash, $operating, $minimum): array {
            $service = round($week['principal'] + $week['interest'], 2);
            $openingCash = $cash;
            $cash = round($openingCash + $operating - $service, 2);

            return $week + [
                'principal' => round($week['principal'], 2),
                'interest' => round($week['interest'], 2),
                'service' => $service,
                'opening' => round($openingCash, 2),
                'operating' => $operating,
                'closing' => $cash,
                'shortfall' => round(max($minimum - $cash, 0), 2),
            ];
        });

        $availableCredit = $this->availableCredit($plans, $currency);
        $peakShortfall = (float) $rows->max('shortfall');

        return [
            'as_of' => $today,
            'horizon' => $today->copy()->addDays(self::WEEKS * 7 - 1),
            'filters' => $filters,
            'currencies' => $this->currencies(),
            'weeks' => $rows,
            'details' => collect($details)->sortBy([['week', 'asc'], ['due', 'asc'], ['number', 'asc']])->values(),
            'summary' => [
                'service' => round((float) $rows->sum('service'), 2),
                'principal' => round((float) $rows->sum('principal'), 2),
                'interest' => round((float) $rows->sum('interest'), 2),
                'closing' => $cash,
                'lowest_cash' => (float) ($rows->min('closing') ?? $opening),
                'peak_shortfall' => $peakShortfall,
                'weeks_short' => $rows->where('shortfall', '>', 0)->count(),
                'first_short_week' => $rows->firstWhere('shortfall', '>', 0)['week'] ?? null,
                'available_credit' => $availableCredit,
                'covered' => $availableCredit >= $peakShortfall,
            ],
        ];
    }

    public function workbook(array $data): XlsxWriter
    {
        $text = fn (string $key, string $label, int $width = 22): array => ['key' => $key, 'label' => $label, 'type' => 'text', 'width' => $width];
        $money = fn (string $key, string $label, int $width = 16): array => ['key' => $key, 'label' => $label, 'type' => 'money', 'width' => $width];
        $integer = fn (string $key, string $label, int $width = 10): array => ['key' => $key, 'label' => $label, 'type' => 'integer', 'width' => $width];
        $date = fn (string $key, string $label, int $width = 14): array => ['key' => $key, 'label' => $label, 'type' => 'date', 'width' => $width];

        $filters = $data['filters'];
        $titles = [
            $this->title(),
            'Fecha de corte: '.DateFormat::format($data['as_of']).' · Moneda: '.($filters['currency'] ?? '—'),
            'Caja inicial '.number_format($filters['opening_cash'], 2).' · Flujo operativo semanal '.number_format($filters['weekly_operating'], 2).' · Caja mínima '.number_format($filters['minimum_cash'], 2),
        ];

        $weekRows = $data['weeks']->all();
        $weekRows[] = ['week' => null, 'start' => null, 'end' => null, '_total' => true,
            'principal' => $data['summary']['principal'], 'interest' => $data['summary']['interest'], 'service' => $data['summary']['service'],
            'installments' => $data['weeks']->sum('installments'), 'operating' => $data['weeks']->sum('operating'), 'closing' => $data['summary']['closing']];

        return (new XlsxWriter)
            ->addSheet('Flujo 13 semanas', [
                $integer('week', 'Semana', 9), $date('start', 'Desde'), $date('end', 'Hasta'), $money('opening', 'Caja inicial'), $money('operating', 'Flujo operativo'),
                $money('principal', 'Principal'), $money('interest', 'Interés'), $money('service', 'Servicio de la deuda'), $integer('installments', 'Cuotas'), $money('closing', 'Caja final'), $money('shortfall', 'Faltante vs. caja mínima'),
            ], $weekRows, $titles, [
                'Caja final = caja inicial + flujo operativo − servicio de la deuda. El flujo operativo y la caja mínima son supuestos que usted indica.',
                'Las cuotas vencidas se cargan a la semana 1. Disponible en líneas de crédito: '.number_format($data['summary']['available_credit'], 2).'.',
            ])
            ->addSheet('Servicio de la deuda', [
                $integer('week', 'Semana', 9), $date('due', 'Vencimiento'), $text('bank', 'Banco', 26), $text('line', 'Línea', 26), $text('number', 'Sub préstamo', 14), $integer('installment', 'Cuota', 8),
                $money('principal', 'Principal'), $money('interest', 'Interés'), $money('total', 'Total'),
            ], $data['details']->all(), $titles, ['Cuotas abiertas del plan de pagos, por semana de vencimiento.']);
    }

    public function fileName(array $data): string
    {
        $currency = $data['filters']['currency'] ?? null;

        return 'flujo-efectivo-'.($currency ? strtolower($currency).'-' : '').$data['as_of']->format('Ymd').'.xlsx';
    }

    /**
     * Cupo sin usar de las líneas activas de la moneda: límite menos el saldo de sus sub préstamos.
     *
     * @param  Collection<int, array<string, mixed>>  $plans
     */
    private function availableCredit(Collection $plans, ?string $currency): float
    {
        if ($currency === null) {
            return 0.0;
        }

        $limit = (float) LineaPrestamo::query()->active()->where('moneda', $currency)->sum('monto_maximo');
        $balance = (float) $plans
            ->filter(fn (array $plan): bool => $plan['loan']->linea->estado === LineaPrestamo::STATUS_ACTIVE)
            ->sum(fn (array $plan): float => $plan['schedule']->outstandingPrincipal());

        return round(max($limit - $balance, 0), 2);
    }
}
