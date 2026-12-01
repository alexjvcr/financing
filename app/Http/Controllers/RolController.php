<?php

namespace App\Http\Controllers;

use App\Enums\Permiso;
use App\Models\Rol;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Roles: qué opciones de menú incluye cada uno. El rol administrativo siempre tiene acceso total.
 */
class RolController extends Controller
{
    public function index(): View
    {
        return view('administracion.roles.index', [
            'roles' => Rol::withCount('usuarios')->orderBy('id')->get(),
            'groups' => Permiso::grouped(),
        ]);
    }

    public function update(Request $request, Rol $rol): RedirectResponse
    {
        if ($rol->es_administrador) {
            throw ValidationException::withMessages(['rol' => 'El rol administrativo siempre tiene acceso total.']);
        }

        $data = $request->validate([
            'permisos' => ['nullable', 'array'],
            'permisos.*' => [Rule::in(Permiso::values())],
        ]);

        $rol->update(['permisos' => array_values($data['permisos'] ?? [])]);

        return redirect()->route('roles.index')->with('status', "Rol {$rol->nombre} actualizado.");
    }
}
