<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige que el usuario tenga acceso a alguna de las opciones de menú indicadas: permiso:pagos,prestamos.
 */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if ($user?->hasAnyPermission(...$permissions)) {
            return $next($request);
        }

        // Quien no ve el dashboard entra por la primera opción de menú que sí tiene.
        $home = $request->routeIs('dashboard') ? $user?->homeUrl() : null;

        if ($home !== null) {
            return redirect($home);
        }

        abort(403, 'No tiene acceso a esta opción. Solicite el acceso a un administrador.');
    }
}
