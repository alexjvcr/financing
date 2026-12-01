<?php

namespace Tests\Feature;

use App\Enums\Permiso;
use App\Models\Prestamo;
use App\Models\Recibo;
use App\Models\Rol;
use App\Models\User;
use Database\Seeders\AccesoInicialSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccesoRolesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<int, string>  $roleKeys
     * @param  array<string, mixed>  $attributes
     */
    protected function signInWithRoles(array $roleKeys, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->roles()->sync(Rol::whereIn('clave', $roleKeys)->pluck('id')->all());
        $user->refreshAccess();
        $this->actingAs($user);

        return $user;
    }

    public function test_the_three_roles_are_seeded_with_their_menu_options(): void
    {
        $roles = Rol::all()->keyBy('clave');

        $this->assertTrue($roles[Rol::ADMINISTRATOR]->es_administrador);
        $this->assertSame(Permiso::values(), $roles[Rol::ADMINISTRATOR]->grantedPermissions());
        $this->assertEqualsCanonicalizing(['dashboard', 'prestamos', 'recibos', 'pagos', 'lineas'], $roles[Rol::OPERATIONS]->grantedPermissions());
        $this->assertEqualsCanonicalizing(
            ['reportes.posicion-deuda', 'reportes.flujo-efectivo', 'reportes.estado-cuenta', 'reportes.alertas-vencimiento', 'reportes.ciclo-conversion-efectivo'],
            $roles[Rol::READ_ONLY]->grantedPermissions(),
        );
    }

    public function test_a_consultas_user_only_reaches_the_reports(): void
    {
        $this->signInWithRoles([Rol::READ_ONLY]);

        foreach (['posicion-deuda', 'flujo-efectivo', 'estado-cuenta', 'alertas-vencimiento', 'ciclo-conversion-efectivo'] as $slug) {
            $this->get(route('reportes.show', $slug))->assertOk();
        }
        $this->get(route('reportes.index'))->assertOk();

        foreach (['prestamos.index', 'recibos.index', 'recibos.pagos', 'anulaciones.index', 'lineas.index', 'bancos.index', 'empresas.index', 'roles.index', 'usuarios.index'] as $route) {
            $this->get(route($route))->assertForbidden();
        }

        $this->get(route('dashboard'))->assertRedirect(route('reportes.show', 'posicion-deuda'));
    }

    public function test_the_menu_only_lists_what_the_user_can_open(): void
    {
        $this->signInWithRoles([Rol::READ_ONLY]);
        $menu = $this->get(route('reportes.index'))->assertOk()->getContent();

        $this->assertStringContainsString('Posición consolidada de deuda', $menu);
        $this->assertStringNotContainsString('Sub Préstamo', $menu);
        $this->assertStringNotContainsString('Pagos de recibos', $menu);
        $this->assertStringNotContainsString('Configuración', $menu);
        $this->assertStringNotContainsString('Roles y permisos', $menu);
    }

    public function test_an_operaciones_user_manages_lines_loans_and_payments_but_not_reports_or_the_rest(): void
    {
        $this->signInWithRoles([Rol::OPERATIONS]);

        foreach (['dashboard', 'prestamos.index', 'prestamos.create', 'lineas.index', 'lineas.create', 'recibos.index', 'recibos.pagos'] as $route) {
            $this->get(route($route))->assertOk();
        }

        foreach (['anulaciones.index', 'bancos.index', 'empresas.index', 'tipos-tasa.index', 'tipos-pago.index', 'reportes.index', 'roles.index', 'usuarios.index'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        $this->get(route('reportes.show', 'posicion-deuda'))->assertForbidden();
        $this->get(route('reportes.excel', 'posicion-deuda'))->assertForbidden();
    }

    public function test_an_operaciones_user_can_pay_but_not_void_receipts(): void
    {
        $this->signInWithRoles([Rol::OPERATIONS]);
        $loan = Prestamo::factory()->create();
        $receipt = Recibo::factory()->create(['prestamo_id' => $loan->id]);

        $this->post(route('prestamos.recibos.store', $loan), ['tipo' => 'NO_EXISTE', 'fecha_pago' => 'x'])->assertSessionHasErrors('tipo');
        $this->post(route('recibos.anular', $receipt), ['motivo' => 'x'])->assertForbidden();
        $this->post(route('prestamos.revisiones.store', $loan), [])->assertSessionHasErrors();

        $page = $this->get(route('prestamos.show', $loan))->assertOk()->getContent();
        $this->assertStringContainsString('Registrar recibo', $page);
        $this->assertStringContainsString('Revisión de tasa o plazo', $page);
        $this->assertStringNotContainsString('Anular', $page);
    }

    public function test_the_loan_screen_hides_the_actions_the_user_lacks(): void
    {
        $user = $this->signInWithRoles([Rol::OPERATIONS]);
        $user->update(['permisos_denegados' => ['pagos']]);
        $user->refreshAccess();
        $loan = Prestamo::factory()->create();

        $page = $this->get(route('prestamos.show', $loan))->assertOk()->getContent();

        $this->assertStringNotContainsString('data-panel="receipt"', $page);
        $this->post(route('prestamos.recibos.store', $loan), [])->assertForbidden();
    }

    public function test_a_user_with_operaciones_and_consultas_gets_both_sets(): void
    {
        $user = $this->signInWithRoles([Rol::OPERATIONS, Rol::READ_ONLY]);

        $this->assertTrue($user->hasPermission('pagos'));
        $this->assertTrue($user->hasPermission('reportes.flujo-efectivo'));
        $this->assertFalse($user->hasPermission('bancos'));
        $this->get(route('recibos.pagos'))->assertOk();
        $this->get(route('reportes.show', 'flujo-efectivo'))->assertOk();
        $this->get(route('bancos.index'))->assertForbidden();
    }

    public function test_a_single_report_can_be_granted_or_denied_per_user(): void
    {
        $user = $this->signInWithRoles([Rol::READ_ONLY]);
        $user->update(['permisos_denegados' => ['reportes.ciclo-conversion-efectivo']]);

        $this->get(route('reportes.show', 'ciclo-conversion-efectivo'))->assertForbidden();
        $this->get(route('reportes.excel', 'ciclo-conversion-efectivo'))->assertForbidden();
        $this->get(route('reportes.show', 'flujo-efectivo'))->assertOk();
        $this->get(route('reportes.index'))->assertOk()->assertDontSee(route('reportes.show', 'ciclo-conversion-efectivo'), false);
    }

    public function test_exceptions_grant_or_remove_options_over_the_roles_and_denial_wins(): void
    {
        $user = $this->signInWithRoles([Rol::OPERATIONS]);
        $user->update(['permisos_concedidos' => ['bancos', 'pagos'], 'permisos_denegados' => ['lineas', 'pagos']]);
        $user->refreshAccess();

        $this->assertTrue($user->hasPermission('bancos'));
        $this->assertFalse($user->hasPermission('lineas'));
        $this->assertFalse($user->hasPermission('pagos'));
        $this->get(route('bancos.index'))->assertOk();
        $this->get(route('lineas.index'))->assertForbidden();
    }

    public function test_an_administrator_has_everything_and_cannot_be_restricted(): void
    {
        $user = $this->signInWithRoles([Rol::ADMINISTRATOR]);
        $user->update(['permisos_denegados' => ['bancos']]);
        $user->refreshAccess();

        $this->assertSame(Permiso::values(), $user->permissions());

        foreach (['dashboard', 'prestamos.index', 'recibos.pagos', 'anulaciones.index', 'bancos.index', 'roles.index', 'usuarios.index'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_a_user_without_roles_sees_the_no_access_page(): void
    {
        $this->signInWithRoles([]);

        $this->get(route('dashboard'))->assertForbidden()->assertSee('No tiene acceso');
        $this->get(route('prestamos.index'))->assertForbidden();
    }

    public function test_only_administrators_reach_the_access_screens(): void
    {
        $this->signInWithRoles([Rol::OPERATIONS]);
        $target = User::factory()->create();

        $this->get(route('usuarios.edit', $target))->assertForbidden();
        $this->put(route('usuarios.update', $target), ['roles' => [Rol::first()->id]])->assertForbidden();
        $this->put(route('roles.update', Rol::where('clave', Rol::READ_ONLY)->first()), ['permisos' => ['dashboard']])->assertForbidden();
    }

    public function test_an_administrator_assigns_roles_and_exceptions_to_a_user(): void
    {
        $this->signInWithRoles([Rol::ADMINISTRATOR]);
        $target = User::factory()->create();
        $target->roles()->detach();
        $operations = Rol::where('clave', Rol::OPERATIONS)->first();

        $this->get(route('usuarios.edit', $target))->assertOk()->assertSee('Acceso a las opciones del menú');

        $this->put(route('usuarios.update', $target), [
            'roles' => [$operations->id],
            'acceso' => ['bancos' => 'conceder', 'lineas' => 'denegar', 'pagos' => 'rol', 'inventado' => 'conceder'],
        ])->assertRedirect(route('usuarios.index'));

        $target = $target->fresh();
        $this->assertSame([$operations->id], $target->roles->pluck('id')->all());
        $this->assertSame(['bancos'], $target->permisos_concedidos);
        $this->assertSame(['lineas'], $target->permisos_denegados);
        $this->assertTrue($target->hasPermission('bancos'));
        $this->assertTrue($target->hasPermission('pagos'));
        $this->assertFalse($target->hasPermission('lineas'));
    }

    public function test_the_administrator_cannot_remove_their_own_administrative_role(): void
    {
        $admin = $this->signInWithRoles([Rol::ADMINISTRATOR]);

        $this->put(route('usuarios.update', $admin), ['roles' => [Rol::where('clave', Rol::OPERATIONS)->first()->id]])->assertSessionHasErrors('roles');

        $this->assertTrue($admin->fresh()->isAdministrator());
    }

    public function test_an_administrator_adds_a_domain_user_before_their_first_login(): void
    {
        $this->signInWithRoles([Rol::ADMINISTRATOR]);
        $consultas = Rol::where('clave', Rol::READ_ONLY)->first();

        $this->post(route('usuarios.store'), ['usuario' => 'CORP\\C-Nuevo', 'roles' => [$consultas->id]])->assertSessionHasNoErrors();

        $user = User::where('email', 'c-nuevo@corp.obgroup.com')->firstOrFail();
        $this->assertSame([$consultas->id], $user->roles->pluck('id')->all());

        $this->post(route('usuarios.store'), ['usuario' => 'no valido!'])->assertSessionHasErrors('usuario');
    }

    public function test_an_administrator_edits_the_menu_options_of_a_role_but_not_the_administrative_one(): void
    {
        $this->signInWithRoles([Rol::ADMINISTRATOR]);
        $consultas = Rol::where('clave', Rol::READ_ONLY)->first();

        $this->get(route('roles.index'))->assertOk()->assertSee('Consultas')->assertSee('Acceso total');

        $this->put(route('roles.update', $consultas), ['permisos' => ['reportes.estado-cuenta', 'nada']])->assertSessionHasErrors('permisos.1');
        $this->put(route('roles.update', $consultas), ['permisos' => ['reportes.estado-cuenta']])->assertRedirect(route('roles.index'));
        $this->assertSame(['reportes.estado-cuenta'], $consultas->fresh()->permisos);

        $this->put(route('roles.update', Rol::where('clave', Rol::ADMINISTRATOR)->first()), ['permisos' => []])->assertSessionHasErrors('rol');
    }

    public function test_the_initial_seeder_sets_up_the_two_accounts_and_can_be_repeated(): void
    {
        $this->seed(AccesoInicialSeeder::class);
        $this->seed(AccesoInicialSeeder::class);

        $admin = User::where('email', 'c-aljimenez@corp.obgroup.com')->firstOrFail();
        $operator = User::where('email', 'c-cvindas@corp.obgroup.com')->firstOrFail();

        $this->assertSame(['administrativo'], $admin->roles->pluck('clave')->all());
        $this->assertEqualsCanonicalizing(['operaciones', 'consultas'], $operator->roles->pluck('clave')->all());
        $this->assertTrue($operator->hasPermission('pagos'));
        $this->assertTrue($operator->hasPermission('reportes.estado-cuenta'));
        $this->assertFalse($operator->hasPermission('administracion'));
    }
}
