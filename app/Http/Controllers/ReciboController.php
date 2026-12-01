<?php

namespace App\Http\Controllers;

use App\Enums\EstadoCuota;
use App\Enums\TipoRecibo;
use App\Models\Banco;
use App\Models\LineaPrestamo;
use App\Models\Prestamo;
use App\Models\Recibo;
use App\Models\TipoPago;
use App\Services\Lending\LoanScheduleService;
use App\Services\Lending\ReceiptRegistrar;
use App\Services\Lending\ScheduleRow;
use App\Support\DateFormat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReciboController extends Controller
{
    public function __construct(protected ReceiptRegistrar $registrar, protected LoanScheduleService $schedules) {}

    /**
     * Todos los recibos de cada sub préstamo, con búsqueda y filtros.
     */
    public function index(Request $request): View
    {
        $term = trim((string) $request->query('q', ''));
        $type = TipoRecibo::tryFrom((string) $request->query('tipo', ''));
        $status = (string) $request->query('estado', Recibo::STATUS_ACTIVE);
        $status = in_array($status, [Recibo::STATUS_ACTIVE, Recibo::STATUS_VOIDED, 'TODOS'], true) ? $status : Recibo::STATUS_ACTIVE;
        $from = $this->isoDate($request->query('desde'));
        $to = $this->isoDate($request->query('hasta'));

        $query = Recibo::query()
            ->when($term !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($term): void {
                $query->where('usuario', 'like', "%{$term}%")
                    ->orWhere('observaciones', 'like', "%{$term}%")
                    ->orWhereHas('prestamo', fn (Builder $loan) => $loan->where('numero_prestamo', 'like', "%{$term}%")
                        ->orWhereHas('linea', fn (Builder $line) => $line->where('nombre', 'like', "%{$term}%")
                            ->orWhereHas('banco', fn (Builder $bank) => $bank->where('nombre_banco', 'like', "%{$term}%"))));
            }))
            ->when($type, fn (Builder $query) => $query->where('tipo', $type->value))
            ->when($status !== 'TODOS', fn (Builder $query) => $query->where('estado', $status))
            ->when($from, fn (Builder $query) => $query->whereDate('fecha_pago', '>=', $from))
            ->when($to, fn (Builder $query) => $query->whereDate('fecha_pago', '<=', $to));

        $totals = (clone $query)->toBase()->where('estado', Recibo::STATUS_ACTIVE)
            ->selectRaw('COUNT(*) as receipts, COALESCE(SUM(monto_principal), 0) as principal, COALESCE(SUM(monto_interes), 0) as interest, COALESCE(SUM(monto_otros), 0) as other')
            ->first();

        return view('recibos.index', [
            'receipts' => $query->with('prestamo.linea.banco', 'banco')->orderByDesc('fecha_pago')->orderByDesc('id')->paginate(15)->withQueryString(),
            'totals' => $totals,
            'term' => $term,
            'type' => $type?->value,
            'status' => $status,
            'from' => $from,
            'to' => $to,
            'types' => TipoRecibo::cases(),
        ]);
    }

    /**
     * Pantalla de pagos de recibos: línea de crédito, sub préstamo y cuota pendiente del plan de pagos.
     */
    public function payments(): View
    {
        $lines = LineaPrestamo::active()->with('banco')->orderBy('nombre')->get()->keyBy('id');

        $loansByLine = $this->schedules->activeSchedules()
            ->groupBy(fn (array $item): int => $item['loan']->id_lineas_prestamos);

        $catalog = $lines
            ->filter(fn (LineaPrestamo $line): bool => $loansByLine->has($line->id))
            ->map(fn (LineaPrestamo $line): array => [
                'id' => $line->id,
                'name' => $line->nombre,
                'bankId' => $line->banco_id,
                'loans' => $loansByLine[$line->id]->map(fn (array $item): array => [
                    'id' => $item['loan']->id,
                    'number' => $item['loan']->numero_prestamo,
                    'balance' => $item['schedule']->outstandingPrincipal(),
                    'installments' => $item['schedule']->openInstallments()->values()->map(fn (ScheduleRow $row, int $index): array => [
                        'number' => $row->number,
                        'date' => DateFormat::format($row->date),
                        'principal' => $row->principal,
                        'interest' => $row->interest,
                        'overdue' => $row->status === EstadoCuota::Vencida,
                        'payable' => $index === 0,
                    ])->all(),
                ])->values()->all(),
            ])
            ->values()
            ->all();

        return view('recibos.pagos', [
            'catalog' => $catalog,
            'types' => TipoRecibo::cases(),
            'banks' => Banco::orderBy('nombre_banco')->get(),
            'otherTypes' => TipoPago::where('sistema', false)->orWhere('codigo', TipoPago::OTHER)->orderBy('codigo')->get(),
        ]);
    }

    /**
     * Registra el pago desde la pantalla de pagos de recibos; el sub préstamo viene en el formulario.
     */
    public function storePayment(Request $request): RedirectResponse
    {
        $data = $request->validate($this->receiptRules(paymentDetailsRequired: true) + [
            'prestamo_id' => ['required', Rule::exists('prestamos', 'id')],
        ]);

        return $this->register(Prestamo::findOrFail($data['prestamo_id']), $data, $request);
    }

    public function store(Request $request, Prestamo $prestamo): RedirectResponse
    {
        $data = $request->validate($this->receiptRules(paymentDetailsRequired: false));

        return $this->register($prestamo, $data, $request);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function register(Prestamo $prestamo, array $data, Request $request): RedirectResponse
    {
        $receipt = $this->registrar->register($prestamo, $data, $request->user()->email);

        return redirect()
            ->route('prestamos.show', $prestamo)
            ->with('status', 'Recibo registrado: '.$receipt->tipo->label().'.');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function receiptRules(bool $paymentDetailsRequired): array
    {
        return [
            'tipo' => ['required', Rule::enum(TipoRecibo::class)],
            'fecha_pago' => ['required', 'date'],
            'numero_cuota' => ['nullable', 'integer', 'min:1'],
            'monto_principal' => ['nullable', 'numeric', 'min:0'],
            'monto_interes' => ['nullable', 'numeric', 'min:0'],
            'monto_otros' => ['nullable', 'numeric', 'min:0'],
            'tipo_pago_otros_id' => ['nullable', 'exists:tipos_pago,id'],
            'descripcion_otros' => ['nullable', 'string', 'max:255'],
            'observaciones' => ['nullable', 'string', 'max:255'],
            'banco_id' => [$paymentDetailsRequired ? 'required' : 'nullable', 'exists:lineas_bancos,id'],
            'numero_documento' => [$paymentDetailsRequired ? 'required' : 'nullable', 'string', 'max:50'],
        ];
    }

    public function void(Request $request, Recibo $recibo): RedirectResponse
    {
        $data = $request->validate(['motivo' => ['required', 'string', 'max:255']]);

        $this->registrar->void($recibo, $data['motivo'], $request->user()->email);

        return $this->backTo($request, $recibo->prestamo_id)->with('status', 'Recibo anulado. Se restauró el saldo del sub préstamo, su cuota y el disponible de la línea.');
    }

    /**
     * Regresa a la pantalla de anulaciones si la solicitud vino de ella; de lo contrario, al préstamo.
     */
    protected function backTo(Request $request, int $loanId): RedirectResponse
    {
        return $request->input('volver') === 'anulaciones'
            ? redirect()->route('anulaciones.index')
            : redirect()->route('prestamos.show', $loanId);
    }

    /**
     * Una fecha yyyy-mm-dd de la cadena de consulta, o null cuando está vacía o no es una fecha real.
     */
    protected function isoDate(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }
}
