<?php

use App\Http\Controllers\AnulacionController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BancoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmpresaController;
use App\Http\Controllers\LineaPrestamoController;
use App\Http\Controllers\PrestamoController;
use App\Http\Controllers\ReciboController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RevisionController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\TipoPagoController;
use App\Http\Controllers\TipoTasaController;
use App\Http\Controllers\UsuarioController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function () {
    Route::get('/', DashboardController::class)->middleware('permiso:dashboard')->name('dashboard');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::resource('empresas', EmpresaController::class)->except('show')->parameters(['empresas' => 'record'])->middleware('permiso:empresas');
    Route::resource('bancos', BancoController::class)->except('show')->parameters(['bancos' => 'record'])->middleware('permiso:bancos');
    Route::resource('tipos-tasa', TipoTasaController::class)->except('show')->parameters(['tipos-tasa' => 'record'])->middleware('permiso:tipos-tasa');
    Route::resource('tipos-pago', TipoPagoController::class)->except('show')->parameters(['tipos-pago' => 'record'])->middleware('permiso:tipos-pago');
    Route::resource('lineas', LineaPrestamoController::class)->except('show')->parameters(['lineas' => 'record'])->middleware('permiso:lineas');

    Route::resource('prestamos', PrestamoController::class)->middleware('permiso:prestamos');
    Route::get('prestamos/{prestamo}/cotizacion', [PrestamoController::class, 'quote'])->middleware('permiso:prestamos,pagos')->name('prestamos.cotizacion');
    Route::post('prestamos/{prestamo}/recibos', [ReciboController::class, 'store'])->middleware('permiso:pagos')->name('prestamos.recibos.store');
    Route::post('prestamos/{prestamo}/revisiones', [RevisionController::class, 'store'])->middleware('permiso:prestamos')->name('prestamos.revisiones.store');

    Route::get('recibos', [ReciboController::class, 'index'])->middleware('permiso:recibos')->name('recibos.index');
    Route::get('recibos/pagos', [ReciboController::class, 'payments'])->middleware('permiso:pagos')->name('recibos.pagos');
    Route::post('recibos', [ReciboController::class, 'storePayment'])->middleware('permiso:pagos')->name('recibos.store');

    Route::middleware('permiso:anulaciones')->group(function () {
        Route::get('anulaciones', [AnulacionController::class, 'index'])->name('anulaciones.index');
        Route::post('recibos/{recibo}/anular', [ReciboController::class, 'void'])->name('recibos.anular');
        Route::post('revisiones/{revision}/anular', [RevisionController::class, 'void'])->name('revisiones.anular');
    });

    // El acceso a cada reporte se valida en ReportController según su slug.
    Route::get('reportes', [ReportController::class, 'index'])->name('reportes.index');
    Route::get('reportes/{slug}', [ReportController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('reportes.show');
    Route::get('reportes/{slug}/excel', [ReportController::class, 'download'])->where('slug', '[a-z0-9-]+')->name('reportes.excel');

    Route::middleware('permiso:administracion')->prefix('administracion')->group(function () {
        Route::get('roles', [RolController::class, 'index'])->name('roles.index');
        Route::put('roles/{rol}', [RolController::class, 'update'])->name('roles.update');
        Route::get('usuarios', [UsuarioController::class, 'index'])->name('usuarios.index');
        Route::post('usuarios', [UsuarioController::class, 'store'])->name('usuarios.store');
        Route::get('usuarios/{usuario}/editar', [UsuarioController::class, 'edit'])->name('usuarios.edit');
        Route::put('usuarios/{usuario}', [UsuarioController::class, 'update'])->name('usuarios.update');
    });
});
