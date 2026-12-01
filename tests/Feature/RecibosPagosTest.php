<?php

namespace Tests\Feature;

use App\Models\Banco;
use App\Models\LineaPrestamo;
use App\Models\Prestamo;
use App\Models\Recibo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RecibosPagosTest extends TestCase
{
    use RefreshDatabase;

    protected Banco $bank;

    protected LineaPrestamo $line;

    protected Prestamo $loan;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-18');
        $this->actingAs(User::factory()->create());

        $this->bank = Banco::factory()->create(['nombre_banco' => 'BCT', 'moneda' => 'USD']);
        $this->line = LineaPrestamo::factory()->create(['nombre' => 'BCT DOLARES', 'banco_id' => $this->bank->id]);
        $this->loan = Prestamo::factory()->create(['id_lineas_prestamos' => $this->line->id, 'numero_prestamo' => '9090']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function payment(array $overrides = []): array
    {
        return $overrides + [
            'prestamo_id' => $this->loan->id,
            'tipo' => 'CUOTA_COMPLETA',
            'fecha_pago' => '2026-04-01',
            'numero_cuota' => 1,
            'monto_principal' => 53135.65,
            'monto_interes' => 20000,
            'banco_id' => $this->bank->id,
            'numero_documento' => 'TRF-0001',
        ];
    }

    public function test_menu_links_to_the_payments_screen(): void
    {
        $this->get(route('recibos.index'))->assertOk()->assertSee('href="'.route('recibos.pagos').'"', false)->assertSee('Pagos de recibos');
    }

    public function test_screen_offers_lines_loans_and_pending_installments_from_the_plan(): void
    {
        $catalog = $this->get(route('recibos.pagos'))->assertOk()->viewData('catalog');

        $this->assertCount(1, $catalog);
        $this->assertSame('BCT DOLARES', $catalog[0]['name']);
        $this->assertSame($this->bank->id, $catalog[0]['bankId']);
        $this->assertSame('9090', $catalog[0]['loans'][0]['number']);

        $installments = $catalog[0]['loans'][0]['installments'];
        $this->assertSame(1, $installments[0]['number']);
        $this->assertTrue($installments[0]['payable']);
        $this->assertFalse($installments[1]['payable']);
    }

    public function test_settled_loans_and_inactive_lines_are_not_offered(): void
    {
        Prestamo::factory()->settled()->create(['id_lineas_prestamos' => $this->line->id]);
        Prestamo::factory()->create(['id_lineas_prestamos' => LineaPrestamo::factory()->inactive()->create()->id]);

        $catalog = $this->get(route('recibos.pagos'))->viewData('catalog');

        $this->assertCount(1, $catalog);
        $this->assertCount(1, $catalog[0]['loans']);
    }

    public function test_payment_is_registered_with_bank_and_document_number(): void
    {
        $this->post(route('recibos.store'), $this->payment())
            ->assertRedirect(route('prestamos.show', $this->loan))
            ->assertSessionHasNoErrors();

        $receipt = Recibo::firstOrFail();
        $this->assertSame($this->bank->id, $receipt->banco_id);
        $this->assertSame('TRF-0001', $receipt->numero_documento);

        $this->get(route('recibos.index'))->assertOk()->assertSee('TRF-0001');
    }

    public function test_bank_and_document_number_are_required_on_the_payments_screen(): void
    {
        $this->post(route('recibos.store'), $this->payment(['banco_id' => null, 'numero_documento' => null]))
            ->assertSessionHasErrors(['banco_id', 'numero_documento']);

        $this->assertSame(0, Recibo::count());
    }

    public function test_only_the_next_pending_installment_can_be_paid(): void
    {
        $this->post(route('recibos.store'), $this->payment(['numero_cuota' => 2]))->assertSessionHasErrors('numero_cuota');
    }

    public function test_banks_with_payments_cannot_be_deleted(): void
    {
        $this->post(route('recibos.store'), $this->payment());

        $this->delete(route('bancos.destroy', $this->bank->id))->assertSessionHasErrors('delete');
    }
}
