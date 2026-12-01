<?php

namespace App\Http\Controllers;

use App\Enums\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Services\ActiveDirectoryAuthenticator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Usuarios y accesos: asigna roles a cada usuario y le concede o le quita opciones de menú.
 */
class UsuarioController extends Controller
{
    public function __construct(protected ActiveDirectoryAuthenticator $directory) {}

    public function index(): View
    {
        return view('administracion.usuarios.index', [
            'users' => User::with('roles')->orderBy('name')->get(),
            'roles' => Rol::orderBy('id')->get(),
            'total' => count(Permiso::cases()),
        ]);
    }

    /**
     * Da de alta un usuario del dominio antes de su primer inicio de sesión.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'usuario' => ['required', 'string', 'max:100'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['integer', Rule::exists('roles', 'id')],
        ]);

        $account = $this->directory->normalizeUsername($data['usuario']);

        if (! preg_match('/^[a-z0-9._-]+$/', $account)) {
            throw ValidationException::withMessages(['usuario' => 'Indique el usuario del dominio, por ejemplo c-jperez.']);
        }

        $user = User::firstOrCreate(
            ['email' => $this->directory->emailFor($account)],
            ['name' => $account, 'password' => Str::random(40)],
        );
        $user->roles()->syncWithoutDetaching($data['roles'] ?? []);

        return redirect()->route('usuarios.edit', $user)->with('status', "Usuario {$user->email} listo. Ajuste sus accesos si lo necesita.");
    }

    public function edit(User $usuario): View
    {
        $usuario->load('roles');

        $overrides = [];
        foreach (Permiso::values() as $permission) {
            $overrides[$permission] = match (true) {
                in_array($permission, $usuario->permisos_concedidos ?? [], true) => 'conceder',
                in_array($permission, $usuario->permisos_denegados ?? [], true) => 'denegar',
                default => 'rol',
            };
        }

        return view('administracion.usuarios.edit', [
            'usuario' => $usuario,
            'roles' => Rol::orderBy('id')->get(),
            'groups' => Permiso::grouped(),
            'fromRoles' => $usuario->rolePermissions(),
            'effective' => $usuario->permissions(),
            'overrides' => $overrides,
        ]);
    }

    public function update(Request $request, User $usuario): RedirectResponse
    {
        $data = $request->validate([
            'roles' => ['nullable', 'array'],
            'roles.*' => ['integer', Rule::exists('roles', 'id')],
            'acceso' => ['nullable', 'array'],
            'acceso.*' => [Rule::in(['rol', 'conceder', 'denegar'])],
        ]);

        $roleIds = array_map('intval', $data['roles'] ?? []);
        $administratorIds = Rol::where('es_administrador', true)->pluck('id')->all();

        if ($usuario->is($request->user()) && $usuario->isAdministrator() && array_intersect($roleIds, $administratorIds) === []) {
            throw ValidationException::withMessages(['roles' => 'No puede quitarse a sí mismo el rol administrativo.']);
        }

        $access = array_intersect_key($data['acceso'] ?? [], array_flip(Permiso::values()));

        $usuario->roles()->sync($roleIds);
        $usuario->update([
            'permisos_concedidos' => array_keys(array_filter($access, fn (string $choice): bool => $choice === 'conceder')),
            'permisos_denegados' => array_keys(array_filter($access, fn (string $choice): bool => $choice === 'denegar')),
        ]);

        return redirect()->route('usuarios.index')->with('status', "Accesos de {$usuario->name} actualizados.");
    }
}
