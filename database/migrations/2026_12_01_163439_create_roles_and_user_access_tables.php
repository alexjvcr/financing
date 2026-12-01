<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 30)->unique();
            $table->string('nombre', 60);
            $table->string('descripcion', 255)->nullable();
            $table->boolean('es_administrador')->default(false);
            $table->json('permisos')->nullable();
            $table->timestamps();
        });

        Schema::create('usuario_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('rol_id')->constrained('roles')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'rol_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->json('permisos_concedidos')->nullable();
            $table->json('permisos_denegados')->nullable();
        });

        $now = now();
        $roles = [
            [
                'clave' => 'administrativo',
                'nombre' => 'Administrativo',
                'descripcion' => 'Acceso total. Puede dar y quitar acceso a las opciones del menú por usuario.',
                'es_administrador' => true,
                'permisos' => null,
            ],
            [
                'clave' => 'operaciones',
                'nombre' => 'Operaciones',
                'descripcion' => 'Crea líneas de crédito y sub préstamos y registra pagos de recibos.',
                'es_administrador' => false,
                'permisos' => json_encode(['dashboard', 'prestamos', 'recibos', 'pagos', 'lineas']),
            ],
            [
                'clave' => 'consultas',
                'nombre' => 'Consultas',
                'descripcion' => 'Solo consulta los reportes.',
                'es_administrador' => false,
                'permisos' => json_encode([
                    'reportes.posicion-deuda', 'reportes.flujo-efectivo', 'reportes.estado-cuenta', 'reportes.alertas-vencimiento', 'reportes.ciclo-conversion-efectivo',
                ]),
            ],
        ];

        DB::table('roles')->insert(array_map(fn (array $role): array => $role + ['created_at' => $now, 'updated_at' => $now], $roles));
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['permisos_concedidos', 'permisos_denegados']);
        });

        Schema::dropIfExists('usuario_roles');
        Schema::dropIfExists('roles');
    }
};
