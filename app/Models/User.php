<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Permiso;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'permisos_concedidos', 'permisos_denegados'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** @var array<int, string>|null */
    protected ?array $resolvedPermissions = null;

    /**
     * Obtiene los atributos que deben convertirse (cast).
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'permisos_concedidos' => 'array',
            'permisos_denegados' => 'array',
        ];
    }

    /**
     * @return BelongsToMany<Rol, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'usuario_roles', 'user_id', 'rol_id');
    }

    public function isAdministrator(): bool
    {
        return $this->roles->contains(fn (Rol $role): bool => $role->es_administrador);
    }

    /**
     * Opciones de menú a las que tiene acceso: las de sus roles más las que se le concedieron,
     * menos las que se le denegaron. Un administrativo tiene todas.
     *
     * @return array<int, string>
     */
    public function permissions(): array
    {
        if ($this->resolvedPermissions !== null) {
            return $this->resolvedPermissions;
        }

        if ($this->isAdministrator()) {
            return $this->resolvedPermissions = Permiso::values();
        }

        $granted = $this->roles->flatMap(fn (Rol $role): array => $role->grantedPermissions())
            ->merge($this->permisos_concedidos ?? [])
            ->unique()
            ->diff($this->permisos_denegados ?? []);

        return $this->resolvedPermissions = array_values(array_intersect(Permiso::values(), $granted->all()));
    }

    /**
     * Permisos que aportan solo sus roles, sin las excepciones por usuario.
     *
     * @return array<int, string>
     */
    public function rolePermissions(): array
    {
        return $this->roles->flatMap(fn (Rol $role): array => $role->grantedPermissions())->unique()->values()->all();
    }

    public function hasPermission(Permiso|string $permission): bool
    {
        $value = $permission instanceof Permiso ? $permission->value : $permission;

        return in_array($value, $this->permissions(), true);
    }

    /**
     * Indica si tiene acceso a alguno de los permisos dados.
     */
    public function hasAnyPermission(Permiso|string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Primera pantalla del menú a la que puede entrar, o null si no tiene acceso a ninguna.
     */
    public function homeUrl(): ?string
    {
        foreach (Permiso::cases() as $permission) {
            if ($this->hasPermission($permission)) {
                return $permission->url();
            }
        }

        return null;
    }

    /**
     * Descarta los roles y permisos calculados, para volver a leerlos tras un cambio.
     */
    public function refreshAccess(): void
    {
        $this->resolvedPermissions = null;
        $this->unsetRelation('roles');
    }
}
