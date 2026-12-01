<?php

namespace Database\Factories;

use App\Models\Rol;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * La contraseña actual que usa la fábrica.
     */
    protected static ?string $password;

    /**
     * Define el estado por defecto del modelo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Los usuarios de prueba son administrativos para poder usar toda la aplicación;
     * para probar otro nivel de acceso se reemplazan sus roles con roles()->sync().
     */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            $user->roles()->syncWithoutDetaching(Rol::where('clave', Rol::ADMINISTRATOR)->pluck('id')->all());
        });
    }

    /**
     * Indica que el correo electrónico del modelo debe quedar sin verificar.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
