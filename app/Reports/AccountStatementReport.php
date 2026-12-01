<?php

namespace App\Reports;

use App\Models\Prestamo;
use App\Models\Recibo;
use App\Services\Lending\LoanScheduleService;
use App\Services\Lending\ScheduleRow;
use App\Support\DateFormat;
use App\Support\XlsxWriter;
use Illuminate\Support\Carbon;

/**
 * Estado de cuenta de un sub préstamo: condiciones, saldo, plan de pagos y movimientos (recibos).
 */
final class AccountStatementReport extends Report
{
    public function __construct(private readonly LoanScheduleService $schedules) {}

    public function slug(): string
    {
        return 'estado-cuenta';
    }

    public function title(): string
    {
        return 'Estado de cuenta';
    }

    public function description(): string
    {
        return 'Movimientos, saldo y plan de pagos de un sub préstamo.';
    }

    public function icon(): string
    {
        return 'file-text';
    }

    public function filters(array $query): array
    {
        $id = (int) ($query['prestamo'] ?? 0);

        return ['loan_id' => $id > 0 && Prestamo::whereKey($id)->exists() ? $id : null];
    }

    public function build(array $filters, ?Carbon $today = null): array
    {
        $today = ($today ?? today())->copy()->startOfDay();

        $data = [
            'as_of' => $today,
            'filters' => $filters,
            'loans' => Prestamo::query()->with('linea.banco')->orderBy('numero_prestamo')->get()
                ->map(fn (Prestamo $loan): array => [
                    'id' => $loan->id,
                    'label' => $loan->numero_prestamo.' · '.($loan->linea->banco?->nombre_banco ?? $loan->linea->nombre).' · '.$loan->linea->nombre.($loan->isActive() ? '' : ' (liquidado)'),
                ]),
            'loan' => null,
        ];

        $loan = isset($filters['loan_id']) ? Prestamo::with('linea.banco', 'linea.empresa')->find($filters['loan_id']) : null;
        if ($loan === null) {
            return $data;
        }

        $schedule = $this->schedules->scheduleFor($loan, $today);
        $receipts = $loan->recibos()->with('banco')->get();
        $active = $receipts->filter(fn (Recibo $receipt): bool => $receipt->isActive());
        $next = $schedule->nextOpenInstallment();
        $overdue = $schedule->overdueInstallments();
        $line = $loan->linea;

        $principalPaid = 0.0;
        $movements = $receipts->map(function (Recibo $receipt) use (&$principalPaid, $loan): array {
            $balanceAfter = null;
            if ($receipt->isActive()) {
                $principalPaid += $receipt->monto_principal;
                $balanceAfter = round((float) $loan->monto_prestamo - $principalPaid, 2);
            }

            return [
                'id' => $receipt->id,
                'date' => $receipt->fecha_pago,
                'type' => $receipt->tipo->code().'. '.$receipt->tipo->label(),
                'installment' => $receipt->numero_cuota,
                'bank' => $receipt->banco?->nombre_banco,
                'document' => $receipt->numero_documento,
                'principal' => $receipt->monto_principal,
                'interest' => $receipt->monto_interes,
                'other' => $receipt->monto_otros,
                'total' => $receipt->totalAmount(),
                'balance_after' => $balanceAfter,
                'user' => $receipt->usuario,
                'active' => $receipt->isActive(),
                'status' => $receipt->isActive() ? 'Activo' : 'Anulado',
            ];
        });

        $data['loan'] = [
            'id' => $loan->id,
            'number' => $loan->numero_prestamo,
            'bank' => $line->banco?->nombre_banco ?? $line->nombre,
            'line' => $line->nombre,
            'company' => $line->empresa?->nombre_empresa,
            'currency' => $line->moneda,
            'status' => $schedule->isSettled() ? 'Liquidado' : 'Activo',
            'original' => (float) $loan->monto_prestamo,
            'formalization' => $loan->formalizacion,
            'term' => $loan->plazo_meses,
            'rate' => $schedule->currentAnnualRate,
            'balance' => $schedule->outstandingPrincipal(),
            'paid_principal' => $schedule->paidPrincipal(),
            'paid_interest' => $schedule->paidInterest(),
            'paid_other' => round((float) $active->sum('monto_otros'), 2),
            'next_due' => $next?->date,
            'next_amount' => $next?->total(),
            'overdue_count' => $overdue->count(),
            'overdue_amount' => round($overdue->sum(fn (ScheduleRow $row): float => $row->total()), 2),
            'maturity' => $schedule->maturityDate(),
            'conditions' => $schedule->conditions?->describe(),
            'observation' => $loan->observacion,
        ];

        $data['plan'] = $schedule->rows->map(fn (ScheduleRow $row): array => [
            'number' => $row->number,
            'date' => $row->date,
            'movement' => match ($row->kind) {
                ScheduleRow::KIND_INSTALLMENT => 'Cuota',
                ScheduleRow::KIND_PREPAYMENT => 'Abono a principal',
                default => 'Cancelación',
            },
            'rate' => $row->annualRate,
            'principal' => $row->principal,
            'interest' => $row->interest,
            'total' => $row->total(),
            'balance' => $row->balance,
            'status' => $row->status->label(),
            'badge' => $row->status->badgeClass(),
            'overdue' => $row->status->value === 'VENCIDA',
        ])->values();
        $data['movements'] = $movements->values();

        return $data;
    }

    public function workbook(array $data): XlsxWriter
    {
        $text = fn (string $key, string $label, int $width = 22): array => ['key' => $key, 'label' => $label, 'type' => 'text', 'width' => $width];
        $money = fn (string $key, string $label, int $width = 16): array => ['key' => $key, 'label' => $label, 'type' => 'money', 'width' => $width];
        $percent = fn (string $key, string $label, int $width = 10): array => ['key' => $key, 'label' => $label, 'type' => 'percent', 'width' => $width];
        $integer = fn (string $key, string $label, int $width = 10): array => ['key' => $key, 'label' => $label, 'type' => 'integer', 'width' => $width];
        $date = fn (string $key, string $label, int $width = 14): array => ['key' => $key, 'label' => $label, 'type' => 'date', 'width' => $width];

        $loan = $data['loan'];
        $titles = [$this->title(), $loan ? 'Sub préstamo '.$loan['number'].' · '.$loan['bank'].' · '.$loan['line'].' · '.$loan['currency'] : 'Seleccione un sub préstamo', 'Fecha de corte: '.DateFormat::format($data['as_of'])];

        $summary = $loan === null ? [] : collect([
            'Sub préstamo' => $loan['number'],
            'Banco' => $loan['bank'],
            'Línea de crédito' => $loan['line'],
            'Empresa' => $loan['company'] ?? '—',
            'Moneda' => $loan['currency'],
            'Estado' => $loan['status'],
            'Monto original' => number_format($loan['original'], 2),
            'Formalización' => DateFormat::format($loan['formalization']),
            'Plazo (meses)' => (string) $loan['term'],
            'Tasa anual vigente' => number_format($loan['rate'], 2).' %',
            'Saldo de principal' => number_format($loan['balance'], 2),
            'Principal pagado' => number_format($loan['paid_principal'], 2),
            'Interés pagado' => number_format($loan['paid_interest'], 2),
            'Otros rubros pagados' => number_format($loan['paid_other'], 2),
            'Próxima cuota' => $loan['next_due'] ? DateFormat::format($loan['next_due']).' · '.number_format($loan['next_amount'], 2) : '—',
            'Cuotas vencidas' => $loan['overdue_count'].' · '.number_format($loan['overdue_amount'], 2),
            'Vencimiento final' => $loan['maturity'] ? DateFormat::format($loan['maturity']) : '—',
            'Condiciones de cálculo' => $loan['conditions'] ?? '—',
        ])->map(fn (string $value, string $concept): array => ['concept' => $concept, 'value' => $value])->values()->all();

        return (new XlsxWriter)
            ->addSheet('Resumen', [$text('concept', 'Concepto', 28), $text('value', 'Valor', 70)], $summary, $titles)
            ->addSheet('Plan de pagos', [
                $integer('number', '#', 6), $date('date', 'Fecha'), $text('movement', 'Movimiento', 20), $percent('rate', 'Tasa'), $money('principal', 'Principal'), $money('interest', 'Interés'),
                $money('total', 'Total'), $money('balance', 'Saldo'), $text('status', 'Estado', 18),
            ], ($data['plan'] ?? collect())->all(), $titles, ['Plan reconstruido con los recibos, abonos y revisiones de tasa.'])
            ->addSheet('Movimientos', [
                $integer('id', 'Recibo'), $date('date', 'Fecha de pago'), $text('type', 'Tipo', 28), $integer('installment', 'Cuota', 8), $text('bank', 'Banco del pago', 22), $text('document', 'Documento', 18),
                $money('principal', 'Principal'), $money('interest', 'Interés'), $money('other', 'Otros'), $money('total', 'Total'), $money('balance_after', 'Saldo de principal'), $text('user', 'Usuario', 28), $text('status', 'Estado', 12),
            ], ($data['movements'] ?? collect())->all(), $titles, ['Los recibos anulados se muestran sin saldo y no afectan el saldo de principal.']);
    }

    public function fileName(array $data): string
    {
        $number = $data['loan']['number'] ?? null;

        return 'estado-cuenta-'.($number ? preg_replace('/[^A-Za-z0-9_-]+/', '', (string) $number).'-' : '').$data['as_of']->format('Ymd').'.xlsx';
    }
}
