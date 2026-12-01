<?php

namespace App\Models;

use App\Enums\Permiso;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Rol de acceso: un conjunto de opciones de menú (permisos). El rol administrativo tiene acceso total.
 */
#[Table('roles')]
#[Fillable(['clave', 'nombre', 'descripcion', 'es_administrador', 'permisos'])]
class Rol extends Model
{
    public const ADMINISTRATOR = 'administrativo';

    public const OPERATIONS = 'operaciones';

    public const READ_ONLY = 'consultas';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'es_administrador' => 'boolean',
            'permisos' => 'array',
        ];
    }

    /**
     * Permisos del rol; el administrativo los tiene todos.
     *
     * @return array<int, string>
     */
    public function grantedPermissions(): array
    {
        return $this->es_administrador ? Permiso::values() : array_values(array_intersect(Permiso::values(), $this->permisos ?? []));
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'usuario_roles', 'rol_id', 'user_id');
    }
}
