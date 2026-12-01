<?php

namespace Database\Seeders;

use App\Models\Rol;
use App\Models\User;
use App\Services\ActiveDirectoryAuthenticator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Asigna los roles iniciales. Es idempotente y no quita roles que ya se hayan dado desde la pantalla de usuarios.
 */
class AccesoInicialSeeder extends Seeder
{
    /**
     * Usuario del dominio => claves de sus roles.
     *
     * @var array<string, array<int, string>>
     */
    private const ASSIGNMENTS = [
        'c-aljimenez' => [Rol::ADMINISTRATOR],
        'c-cvindas' => [Rol::OPERATIONS, Rol::READ_ONLY],
    ];

    public function run(ActiveDirectoryAuthenticator $directory): void
    {
        foreach (self::ASSIGNMENTS as $account => $roleKeys) {
            $user = User::firstOrCreate(
                ['email' => $directory->emailFor($account)],
                ['name' => $account, 'password' => Str::random(40)],
            );

            $user->roles()->syncWithoutDetaching(Rol::whereIn('clave', $roleKeys)->pluck('id')->all());
        }
    }
}
