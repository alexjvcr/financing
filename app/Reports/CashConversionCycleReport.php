<?php

namespace App\Reports;

use App\Models\LineaPrestamo;
use App\Services\Lending\LoanScheduleService;
use App\Support\DateFormat;
use App\Support\XlsxWriter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Ciclo de conversión de efectivo (CCE = DIO + DSO − DPO) y el capital de trabajo que exige.
 *
 * Las ventas y los días del ciclo son supuestos que se indican en pantalla (no se guardan); el cruce con la
 * deuda sale de los planes de pago: se compara el capital de trabajo requerido con el cupo, el saldo y el
 * disponible de las líneas REVOLVENTE y SOBREGIRO de una moneda, que son las que financian el ciclo.
 */
final class CashConversionCycleReport extends Report
{
    /** Tipos de línea que financian el capital de trabajo. */
    public const FINANCING_TYPES = ['REVOLVENTE', 'SOBREGIRO'];

    /** Variaciones (días de cobro) de la tabla de sensibilidad. */
    private const SENSITIVITY_DAYS = [-15, -10, -5, 0, 5, 10, 15];

    private const UTILIZATION_WARNING = 80.0;

    public function __construct(private readonly LoanScheduleService $schedules) {}

    public function slug(): string
    {
        return 'ciclo-conversion-efectivo';
    }

    public function title(): string
    {
        return 'Ciclo de conversión de efectivo';
    }

    public function description(): string
    {
        return 'Días de inventario, cobro y pago, capital de trabajo requerido y qué parte financian las líneas revolventes y de sobregiro.';
    }

    public function icon(): string
    {
        return 'clock';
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
        $amount = fn (string $key): float => isset($query[$key]) && is_numeric($query[$key]) ? max(round((float) $query[$key], 2), 0.0) : 0.0;

        return [
            'currency' => in_array($currency, $currencies, true) ? $currency : ($currencies[0] ?? null),
            'daily_sales' => $amount('ventas_diarias'),
            'daily_cost' => $amount('costo_diario'),
            'dio' => $amount('dio'),
            'dso' => $amount('dso'),
            'dpo' => $amount('dpo'),
        ];
    }

    public function build(array $filters, ?Carbon $today = null): array
    {
        $today = ($today ?? today())->copy()->startOfDay();
        $currency = $filters['currency'] ?? null;
        $sales = (float) ($filters['daily_sales'] ?? 0);
        $cost = (float) ($filters['daily_cost'] ?? 0);
        $dio = (float) ($filters['dio'] ?? 0);
        $dso = (float) ($filters['dso'] ?? 0);
        $dpo = (float) ($filters['dpo'] ?? 0);

        $inventory = round($dio * $cost, 2);
        $receivables = round($dso * $sales, 2);
        $payables = round($dpo * $cost, 2);
        $required = round($inventory + $receivables - $payables, 2);
        $cycle = round($dio + $dso - $dpo, 2);

        $plans = $this->schedules->activeSchedules($today)
            ->filter(fn (array $plan): bool => $currency !== null && $plan['loan']->linea->moneda === $currency);

        $lines = LineaPrestamo::query()
            ->active()
            ->with('banco')
            ->where('moneda', $currency)
            ->whereIn('tipo_linea', self::FINANCING_TYPES)
            ->orderBy('nombre')
            ->get();

        $lineRows = $lines->map(function (LineaPrestamo $line) use ($plans): array {
            $linePlans = $plans->filter(fn (array $plan): bool => $plan['loan']->id_lineas_prestamos === $line->id);
            $balance = round((float) $linePlans->sum(fn (array $plan): float => $plan['schedule']->outstandingPrincipal()), 2);
            $weighted = (float) $linePlans->sum(fn (array $plan): float => $plan['schedule']->outstandingPrincipal() * $plan['schedule']->currentAnnualRate);
            $limit = (float) $line->monto_maximo;

            return [
                'bank' => $line->banco?->nombre_banco ?? $line->nombre,
                'line' => $line->nombre,
                'type' => $line->tipo_linea,
                'limit' => $limit,
                'working_capital' => (float) ($line->capital_trabajo ?? 0),
                'balance' => $balance,
                'available' => round($limit - $balance, 2),
                'utilization' => $limit > 0 ? round($balance / $limit * 100, 2) : 0.0,
                'rate' => $balance > 0 ? round($weighted / $balance, 4) : round((float) $line->tasa_interes + (float) $line->tasa_spread, 4),
                'weighted' => $weighted,
            ];
        });

        $limit = round((float) $lineRows->sum('limit'), 2);
        $balance = round((float) $lineRows->sum('balance'), 2);
        $rate = $balance > 0 ? round((float) $lineRows->sum('weighted') / $balance, 4) : (float) ($lineRows->avg('rate') ?? 0);

        $financing = [
            'limit' => $limit,
            'working_capital' => round((float) $lineRows->sum('working_capital'), 2),
            'balance' => $balance,
            'available' => round($limit - $balance, 2),
            'utilization' => $limit > 0 ? round($balance / $limit * 100, 2) : 0.0,
            'rate' => $rate,
            'lines_count' => $lineRows->count(),
        ];

        $coverage = [
            'financed_share' => $required > 0 ? round(min($balance / $required, 1) * 100, 2) : null,
            'own_funds' => round(max($required - $balance, 0), 2),
            'headroom' => round($limit - $required, 2),
            'covered' => $limit >= $required,
            'annual_cost' => round(max($required, 0) * $rate / 100, 2),
            'monthly_cost' => round(max($required, 0) * $rate / 100 / 12, 2),
            'daily_cost' => round(max($required, 0) * $rate / 100 / 365, 2),
            'saving_per_dso_day' => round($sales * $rate / 100, 2),
            'saving_per_dio_day' => round($cost * $rate / 100, 2),
        ];

        $sensitivity = collect(self::SENSITIVITY_DAYS)->map(function (int $delta) use ($cycle, $required, $sales, $limit, $rate): array {
            $newRequired = round($required + $delta * $sales, 2);

            return [
                'delta' => $delta,
                'cycle' => round($cycle + $delta, 2),
                'required' => $newRequired,
                'annual_cost' => round(max($newRequired, 0) * $rate / 100, 2),
                'headroom' => round($limit - $newRequired, 2),
                'covered' => $limit >= $newRequired,
            ];
        });

        return [
            'as_of' => $today,
            'filters' => $filters,
            'currencies' => $this->currencies(),
            'cycle' => ['days' => $cycle, 'dio' => $dio, 'dso' => $dso, 'dpo' => $dpo],
            'working_capital' => ['inventory' => $inventory, 'receivables' => $receivables, 'payables' => $payables, 'required' => $required],
            'financing' => $financing,
            'coverage' => $coverage,
            'lines' => $lineRows->values(),
            'sensitivity' => $sensitivity,
            'alerts' => $this->alerts($currency, $cycle, $required, $financing, $coverage, $lineRows),
            'has_inputs' => $sales > 0 || $cost > 0,
        ];
    }

    public function workbook(array $data): XlsxWriter
    {
        $text = fn (string $key, string $label, int $width = 26): array => ['key' => $key, 'label' => $label, 'type' => 'text', 'width' => $width];
        $money = fn (string $key, string $label, int $width = 18): array => ['key' => $key, 'label' => $label, 'type' => 'money', 'width' => $width];
        $percent = fn (string $key, string $label, int $width = 12): array => ['key' => $key, 'label' => $label, 'type' => 'percent', 'width' => $width];
        $decimal = fn (string $key, string $label, int $width = 12): array => ['key' => $key, 'label' => $label, 'type' => 'decimal', 'width' => $width];

        $filters = $data['filters'];
        $titles = [
            $this->title(),
            'Fecha de corte: '.DateFormat::format($data['as_of']).' · Moneda: '.($filters['currency'] ?? '—'),
            'Ventas diarias '.number_format($filters['daily_sales'], 2).' · Costo de ventas diario '.number_format($filters['daily_cost'], 2).' · DIO '.$filters['dio'].' · DSO '.$filters['dso'].' · DPO '.$filters['dpo'],
        ];

        $fmt = fn (float $value): string => number_format($value, 2);
        $summary = [
            ['concept' => 'Ciclo de conversión (días) = DIO + DSO − DPO', 'value' => $fmt($data['cycle']['days'])],
            ['concept' => 'Inventario (DIO × costo diario)', 'value' => $fmt($data['working_capital']['inventory'])],
            ['concept' => 'Cuentas por cobrar (DSO × ventas diarias)', 'value' => $fmt($data['working_capital']['receivables'])],
            ['concept' => 'Cuentas por pagar (DPO × costo diario)', 'value' => $fmt($data['working_capital']['payables'])],
            ['concept' => 'Capital de trabajo requerido', 'value' => $fmt($data['working_capital']['required'])],
            ['concept' => 'Cupo de líneas revolventes y sobregiro', 'value' => $fmt($data['financing']['limit'])],
            ['concept' => 'Saldo en esas líneas', 'value' => $fmt($data['financing']['balance'])],
            ['concept' => 'Disponible en esas líneas', 'value' => $fmt($data['financing']['available'])],
            ['concept' => 'Tasa ponderada', 'value' => $fmt($data['financing']['rate']).' %'],
            ['concept' => 'Parte del capital de trabajo financiada con esas líneas', 'value' => $data['coverage']['financed_share'] === null ? '—' : $fmt($data['coverage']['financed_share']).' %'],
            ['concept' => 'Capital de trabajo con fondos propios', 'value' => $fmt($data['coverage']['own_funds'])],
            ['concept' => 'Holgura del cupo (cupo − requerido)', 'value' => $fmt($data['coverage']['headroom'])],
            ['concept' => 'Costo financiero anual / mensual / diario', 'value' => $fmt($data['coverage']['annual_cost']).' / '.$fmt($data['coverage']['monthly_cost']).' / '.$fmt($data['coverage']['daily_cost'])],
            ['concept' => 'Ahorro anual por día menos de cobro / de inventario', 'value' => $fmt($data['coverage']['saving_per_dso_day']).' / '.$fmt($data['coverage']['saving_per_dio_day'])],
        ];

        $alerts = $data['alerts']->map(fn (array $alert): array => ['level' => $alert['label'], 'text' => $alert['text']])->all();

        return (new XlsxWriter)
            ->addSheet('Resumen', [$text('concept', 'Concepto', 62), $text('value', 'Valor', 36)], $summary, $titles, [
                'Los días y las ventas son supuestos que usted indica. El capital de trabajo requerido = inventario + cuentas por cobrar − cuentas por pagar.',
                'Las líneas que financian el ciclo son las de tipo '.implode(' y ', self::FINANCING_TYPES).' de la moneda elegida.',
            ])
            ->addSheet('Líneas', [
                $text('bank', 'Banco'), $text('line', 'Línea'), $text('type', 'Tipo', 14), $money('limit', 'Límite aprobado'), $money('working_capital', 'Capital de trabajo (línea)'),
                $money('balance', 'Saldo'), $money('available', 'Disponible'), $percent('utilization', '% utilización'), $percent('rate', 'Tasa ponderada'),
            ], $data['lines']->all(), $titles)
            ->addSheet('Sensibilidad', [
                $decimal('delta', 'Cambio en días de cobro'), $decimal('cycle', 'Ciclo (días)'), $money('required', 'Capital de trabajo requerido'),
                $money('annual_cost', 'Costo financiero anual'), $money('headroom', 'Holgura del cupo'), $text('covered_text', 'Cubierto por el cupo', 20),
            ], $data['sensitivity']->map(fn (array $row): array => $row + ['covered_text' => $row['covered'] ? 'Sí' : 'No'])->all(), $titles, ['Cada día de cobro adicional inmoviliza un día de ventas.'])
            ->addSheet('Alertas', [$text('level', 'Nivel', 16), $text('text', 'Alerta', 110)], $alerts, $titles);
    }

    public function fileName(array $data): string
    {
        $currency = $data['filters']['currency'] ?? null;

        return 'ciclo-conversion-efectivo-'.($currency ? strtolower($currency).'-' : '').$data['as_of']->format('Ymd').'.xlsx';
    }

    /**
     * @param  array<string, float|int>  $financing
     * @param  array<string, mixed>  $coverage
     * @param  Collection<int, array<string, mixed>>  $lines
     * @return Collection<int, array{severity: string, label: string, text: string}>
     */
    private function alerts(?string $currency, float $cycle, float $required, array $financing, array $coverage, Collection $lines): Collection
    {
        $alerts = collect();
        $money = fn (float $value): string => number_format($value, 2).' '.$currency;
        $add = fn (string $severity, string $text) => $alerts->push(['severity' => $severity, 'label' => ['danger' => 'Urgente', 'warning' => 'Importante', 'info' => 'Informativo'][$severity], 'text' => $text]);

        if ($lines->isEmpty()) {
            $add('info', 'No hay líneas '.implode(' ni ', self::FINANCING_TYPES).' activas en '.$currency.': el capital de trabajo no se está financiando con líneas de ese tipo.');
        }

        if ($required > 0 && $lines->isNotEmpty() && ! $coverage['covered']) {
            $add('danger', 'El capital de trabajo requerido ('.$money($required).') supera el cupo de las líneas ('.$money($financing['limit']).'): faltan '.$money(-$coverage['headroom']).'.');
        }

        if ($cycle > 0 && $financing['utilization'] >= self::UTILIZATION_WARNING) {
            $add('warning', 'Las líneas que financian el ciclo están usadas al '.number_format($financing['utilization'], 1).' %: queda poco cupo ('.$money($financing['available']).') y el ciclo es de '.number_format($cycle, 1).' días.');
        }

        foreach ($lines as $line) {
            if ($line['utilization'] >= self::UTILIZATION_WARNING) {
                $add('warning', "La línea {$line['line']} ({$line['bank']}) tiene una utilización de ".number_format($line['utilization'], 1).' %.');
            }
        }

        if ($required > 0 && $coverage['own_funds'] > 0 && $lines->isNotEmpty()) {
            $add('info', 'Unos '.$money($coverage['own_funds']).' del capital de trabajo se cubren con fondos propios, no con estas líneas.');
        }

        if ($cycle < 0) {
            $add('info', 'El ciclo es negativo ('.number_format($cycle, 1).' días): los proveedores financian más de lo que se inmoviliza en inventario y cobros.');
        }

        return $alerts->sortBy(fn (array $alert): int => ['danger' => 0, 'warning' => 1, 'info' => 2][$alert['severity']])->values();
    }
}
