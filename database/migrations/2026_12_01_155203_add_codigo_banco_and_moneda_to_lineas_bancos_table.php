<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lineas_bancos', function (Blueprint $table) {
            $table->char('codigo_banco', 20)->nullable();
            $table->char('moneda', 5)->default('USD');
        });
    }

    public function down(): void
    {
        Schema::table('lineas_bancos', function (Blueprint $table) {
            $table->dropColumn(['codigo_banco', 'moneda']);
        });
    }
};
