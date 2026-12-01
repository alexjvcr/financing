<?php

namespace Tests\Feature;

use App\Models\Banco;
use App\Models\LineaPrestamo;
use App\Models\Prestamo;
use App\Models\Recibo;
use App\Models\User;
use App\Reports\AccountStatementReport;
use App\Reports\CashConversionCycleReport;
use App\Reports\CashFlowReport;
use App\Reports\MaturityAlertsReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ManagementReportsTest extends TestCase
{
    use RefreshDatabase;

    protected LineaPrestamo $bctLine;

    protected LineaPrestamo $bacLine;

    protected Prestamo $bctLoan;

    protected Prestamo $bacLoan;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-18');
        $this->actingAs(User::factory()->create());

        $this->bctLine = LineaPrestamo::factory()->create([
            'nombre' => 'BCT DOLARES', 'banco_id' => Banco::factory()->create(['nombre_banco' => 'BCT'])->id, 'monto_maximo' => 65000000,
            'moneda' => 'DOLARES', 'fecha_vencmiento' => '2027-03-01',
        ]);
        $this->bacLine = LineaPrestamo::factory()->create([
            'nombre' => 'BAC COLONES', 'banco_id' => Banco::factory()->create(['nombre_banco' => 'BAC'])->id, 'monto_maximo' => 10000000,
            'moneda' => 'COLONES', 'fecha_vencmiento' => '2030-01-01',
        ]);

        $this->bctLoan = Prestamo::factory()->create(['id_lineas_prestamos' => $this->bctLine->id, 'numero_prestamo' => '9090']);
        $this->bacLoan = Prestamo::factory()->create([
            'id_lineas_prestamos' => $this->bacLine->id, 'numero_prestamo' => 'C-1', 'monto_prestamo' => 9000000, 'plazo_meses' => 24, 'cuota_calculada' => 0,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function revolvingLine(array $attributes = []): LineaPrestamo
    {
        return LineaPrestamo::factory()->create($attributes + ['tipo_linea' => 'REVOLVENTE', 'moneda' => 'DOLARES', 'nombre' => 'REVOLVENTE']);
    }

    public function test_every_report_page_and_excel_is_available_to_signed_in_users(): void
    {
        foreach (['flujo-efectivo', 'estado-cuenta', 'alertas-vencimiento', 'ciclo-conversion-efectivo'] as $slug) {
            $this->get(route('reportes.show', $slug))->assertOk();
            $this->get(route('reportes.excel', $slug))->assertOk()->assertDownload();
        }

        auth()->logout();
        $this->get(route('reportes.show', 'flujo-efectivo'))->assertRedirect(route('login'));
    }

    public function test_alerts_list_overdue_installments_with_days_of_delay(): void
    {
        $data = app(MaturityAlertsReport::class)->build(['days' => 30, 'currency' => 'DOLARES']);

        $overdue = $data['overdue']->where('number', '9090');
        $this->assertCount(8, $overdue);
        $this->assertSame(1, $overdue->first()['installment']);
        $this->assertSame(231, $overdue->first()['days_overdue']);
        $this->assertCount(0, $data['overdue']->where('number', 'C-1'));
    }

    public function test_alerts_only_show_upcoming_installments_inside_the_horizon(): void
    {
        $report = app(MaturityAlertsReport::class);

        $in30 = $report->build(['days' => 30, 'currency' => 'DOLARES'])['upcoming']->where('number', '9090');
        $this->assertSame([9], $in30->pluck('installment')->all());
        $this->assertFalse($in30->first()['imminent']);

        $in60 = $report->build(['days' => 60, 'currency' => 'DOLARES'])['upcoming']->where('number', '9090');
        $this->assertSame([9, 10], $in60->pluck('installment')->all());
    }

    public function test_alerts_include_lines_expiring_within_the_horizon(): void
    {
        $report = app(MaturityAlertsReport::class);

        $this->assertCount(0, $report->build(['days' => 90, 'currency' => null])['lines']);

        $lines = $report->build(['days' => 180, 'currency' => null])['lines'];
        $this->assertSame(['BCT DOLARES'], $lines->pluck('line')->all());
        $this->assertSame(103, $lines->first()['days']);
    }

    public function test_alert_filters_fall_back_to_safe_values(): void
    {
        $filters = app(MaturityAlertsReport::class)->filters(['dias' => '7', 'moneda' => 'xyz']);

        $this->assertSame(['days' => 30, 'currency' => null], $filters);
    }

    public function test_alert_totals_never_add_currencies_together(): void
    {
        $totals = app(MaturityAlertsReport::class)->build(['days' => 30, 'currency' => null])['totals']->keyBy('currency');

        $this->assertSame(['COLONES', 'DOLARES'], $totals->keys()->all());
        $this->assertSame(8, $totals['DOLARES']['overdue_count']);
    }

    public function test_cash_flow_projects_thirteen_weeks_and_loads_overdue_installments_on_week_one(): void
    {
        $data = app(CashFlowReport::class)->build(['currency' => 'DOLARES', 'opening_cash' => 0, 'weekly_operating' => 0, 'minimum_cash' => 0]);

        $this->assertCount(13, $data['weeks']);
        $weekOne = $data['weeks'][0];
        $this->assertGreaterThan($data['weeks'][1]['service'], $weekOne['service']);
        $this->assertEqualsWithDelta((float) $data['details']->where('week', 1)->sum('total'), $weekOne['service'], 0.01);
        $this->assertTrue($data['details']->where('week', 1)->contains('overdue', true));
        $this->assertEqualsWithDelta((float) $data['details']->sum('total'), $data['summary']['service'], 0.01);
    }

    public function test_cash_flow_rolls_the_cash_forward_and_flags_shortfalls_against_the_minimum(): void
    {
        $data = app(CashFlowReport::class)->build(['currency' => 'DOLARES', 'opening_cash' => 1000000, 'weekly_operating' => 50000, 'minimum_cash' => 900000]);

        $weeks = $data['weeks'];
        $this->assertSame(1000000.0, $weeks[0]['opening']);
        $this->assertEqualsWithDelta(1000000 + 50000 - $weeks[0]['service'], $weeks[0]['closing'], 0.01);
        $this->assertSame($weeks[0]['closing'], $weeks[1]['opening']);
        $this->assertGreaterThan(0, $weeks[0]['shortfall']);
        $this->assertSame(1, $data['summary']['first_short_week']);
        $this->assertEqualsWithDelta(900000 - $weeks[0]['closing'], $weeks[0]['shortfall'], 0.01);
    }

    public function test_cash_flow_credit_available_is_the_unused_limit_of_the_currency(): void
    {
        $data = app(CashFlowReport::class)->build(['currency' => 'DOLARES', 'opening_cash' => 0, 'weekly_operating' => 0, 'minimum_cash' => 0]);

        $this->assertSame(59000000.0, $data['summary']['available_credit']);
        $this->assertTrue($data['summary']['covered']);
    }

    public function test_cash_flow_works_in_one_currency_at_a_time(): void
    {
        $report = app(CashFlowReport::class);

        $this->assertSame('COLONES', $report->filters([])['currency']);
        $this->assertSame('DOLARES', $report->filters(['moneda' => 'dolares'])['currency']);

        $colones = $report->build($report->filters(['moneda' => 'COLONES']));
        $this->assertSame(['C-1'], $colones['details']->pluck('number')->unique()->values()->all());
    }

    public function test_cycle_computes_days_working_capital_and_cost_from_the_assumptions(): void
    {
        $this->revolvingLine(['monto_maximo' => 1000000, 'tasa_interes' => 4, 'tasa_spread' => 2]);

        $data = app(CashConversionCycleReport::class)->build([
            'currency' => 'DOLARES', 'daily_sales' => 10000, 'daily_cost' => 7000, 'dio' => 45, 'dso' => 30, 'dpo' => 20,
        ]);

        $this->assertSame(55.0, $data['cycle']['days']);
        $this->assertSame(315000.0, $data['working_capital']['inventory']);
        $this->assertSame(300000.0, $data['working_capital']['receivables']);
        $this->assertSame(140000.0, $data['working_capital']['payables']);
        $this->assertSame(475000.0, $data['working_capital']['required']);
        $this->assertSame(525000.0, $data['coverage']['headroom']);
        $this->assertTrue($data['coverage']['covered']);
        $this->assertSame(6.0, $data['financing']['rate']);
        $this->assertSame(28500.0, $data['coverage']['annual_cost']);
        $this->assertSame(600.0, $data['coverage']['saving_per_dso_day']);
    }

    public function test_cycle_only_counts_revolving_and_overdraft_lines_of_the_currency(): void
    {
        $this->revolvingLine(['nombre' => 'REV USD', 'monto_maximo' => 500000]);
        $this->revolvingLine(['nombre' => 'SOBREGIRO USD', 'tipo_linea' => 'SOBREGIRO', 'monto_maximo' => 100000]);

        $data = app(CashConversionCycleReport::class)->build(['currency' => 'DOLARES', 'daily_sales' => 1, 'daily_cost' => 1, 'dio' => 1, 'dso' => 1, 'dpo' => 1]);

        $this->assertSame(['REV USD', 'SOBREGIRO USD'], $data['lines']->pluck('line')->all());
        $this->assertSame(600000.0, $data['financing']['limit']);
    }

    public function test_cycle_flags_a_requirement_above_the_credit_and_has_a_sensitivity_table(): void
    {
        $this->revolvingLine(['monto_maximo' => 100000]);

        $data = app(CashConversionCycleReport::class)->build(['currency' => 'DOLARES', 'daily_sales' => 10000, 'daily_cost' => 7000, 'dio' => 45, 'dso' => 30, 'dpo' => 20]);

        $this->assertFalse($data['coverage']['covered']);
        $this->assertSame('Urgente', $data['alerts']->first()['label']);
        $this->assertCount(7, $data['sensitivity']);
        $this->assertSame(475000.0 - 150000.0, $data['sensitivity']->firstWhere('delta', -15)['required']);
    }

    public function test_cycle_without_financing_lines_says_so_and_the_page_and_excel_work(): void
    {
        $data = app(CashConversionCycleReport::class)->build(['currency' => 'DOLARES', 'daily_sales' => 100, 'daily_cost' => 80, 'dio' => 10, 'dso' => 10, 'dpo' => 5]);

        $this->assertTrue($data['lines']->isEmpty());
        $this->assertSame('Informativo', $data['alerts']->first()['label']);

        $query = ['slug' => 'ciclo-conversion-efectivo', 'moneda' => 'DOLARES', 'ventas_diarias' => 100, 'costo_diario' => 80, 'dio' => 10, 'dso' => 10, 'dpo' => 5];
        $this->get(route('reportes.show', $query))->assertOk()->assertSee('Capital de trabajo requerido');
        $this->get(route('reportes.excel', $query))->assertOk()->assertDownload('ciclo-conversion-efectivo-dolares-20261118.xlsx');
    }

    public function test_statement_lists_the_loans_and_asks_to_pick_one(): void
    {
        $report = app(AccountStatementReport::class);

        $data = $report->build($report->filters([]));

        $this->assertNull($data['loan']);
        $this->assertCount(2, $data['loans']);
        $this->get(route('reportes.show', 'estado-cuenta'))->assertOk()->assertSee('Seleccione un sub préstamo para ver su estado de cuenta.');
        $this->assertNull($report->filters(['prestamo' => 99999])['loan_id']);
    }

    public function test_statement_shows_summary_plan_and_movements_with_running_balance(): void
    {
        Recibo::factory()->create(['prestamo_id' => $this->bctLoan->id, 'numero_documento' => 'TRF-77', 'banco_id' => $this->bctLine->banco_id]);
        Recibo::factory()->voided()->create(['prestamo_id' => $this->bctLoan->id, 'numero_cuota' => 2, 'fecha_pago' => '2026-05-01']);

        $report = app(AccountStatementReport::class);
        $data = $report->build($report->filters(['prestamo' => $this->bctLoan->id]));

        $this->assertSame('9090', $data['loan']['number']);
        $this->assertSame('BCT', $data['loan']['bank']);
        $this->assertSame(6000000.0, $data['loan']['original']);
        $this->assertEqualsWithDelta(53135.65, $data['loan']['paid_principal'], 0.01);
        $this->assertEqualsWithDelta(5946864.35, $data['loan']['balance'], 0.01);

        $this->assertCount(2, $data['movements']);
        $active = $data['movements']->firstWhere('active', true);
        $this->assertSame('TRF-77', $active['document']);
        $this->assertSame('BCT', $active['bank']);
        $this->assertEqualsWithDelta(5946864.35, $active['balance_after'], 0.01);
        $this->assertNull($data['movements']->firstWhere('active', false)['balance_after']);
        $this->assertGreaterThan(90, $data['plan']->count());

        $this->get(route('reportes.show', ['slug' => 'estado-cuenta', 'prestamo' => $this->bctLoan->id]))
            ->assertOk()->assertSee('TRF-77')->assertSee('Saldo de principal');
        $this->get(route('reportes.excel', ['slug' => 'estado-cuenta', 'prestamo' => $this->bctLoan->id]))
            ->assertOk()->assertDownload('estado-cuenta-9090-20261118.xlsx');
    }
}
