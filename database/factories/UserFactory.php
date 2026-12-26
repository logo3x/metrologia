<?php

namespace Database\Factories;

use App\Enums\RolSistema;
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
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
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
            'activo' => true,
            'debe_cambiar_contrasena' => false,
        ];
    }

    /** Con un rol del sistema (los roles deben estar sembrados). */
    public function conRol(RolSistema ...$roles): static
    {
        return $this->afterCreating(
            fn (User $user) => $user->assignRole(array_map(fn (RolSistema $r) => $r->value, $roles)),
        );
    }

    public function inactivo(): static
    {
        return $this->state(fn () => ['activo' => false]);
    }

    public function conContrasenaTemporal(): static
    {
        return $this->state(fn () => ['debe_cambiar_contrasena' => true]);
    }

    public function conDocumento(?string $documento = null): static
    {
        return $this->state(fn () => ['documento_identidad' => $documento ?? (string) fake()->unique()->numberBetween(10000000, 1999999999)]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
