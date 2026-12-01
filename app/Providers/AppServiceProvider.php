<?php

namespace App\Providers;

use App\Models\User;
use App\Support\DateFormat;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Registra los servicios de la aplicación.
     */
    public function register(): void
    {
        //
    }

    /**
     * Inicializa los servicios de la aplicación.
     */
    public function boot(): void
    {
        // @can('permiso', 'pagos') muestra el bloque solo a quien tiene acceso a esa opción de menú.
        Gate::define('permiso', fn (User $user, string $permission): bool => $user->hasPermission($permission));

        // @fecha($date) imprime una fecha en el formato definido por DATE_FORMAT; @fechahora($date) agrega la hora.
        Blade::directive('fecha', fn (string $expression): string => '<?php echo e('.DateFormat::class.'::format('.$expression.')); ?>');
        Blade::directive('fechahora', fn (string $expression): string => '<?php echo e('.DateFormat::class.'::formatDateTime('.$expression.')); ?>');
    }
}
