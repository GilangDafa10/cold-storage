<?php

namespace Database\Factories;

use App\Models\User;
use App\UserRole;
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
            'username' => fake()->unique()->userName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            // Eloquent tidak refresh model dari DB setelah insert, jadi
            // andalkan default kolom DB (`admin`) saja tidak cukup --
            // $user->role akan null di memori kalau tidak diisi eksplisit
            // di sini (ketauan lewat 47 test gagal begitu policy role
            // ditambahkan, bukan diasumsikan). Default Supervisor supaya
            // test lama yang butuh akses penuh ke semua resource tetap
            // jalan tanpa perlu diubah satu-satu.
            'role' => UserRole::SUPERVISOR,
        ];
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

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::ADMIN]);
    }

    public function supervisor(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::SUPERVISOR]);
    }

    public function forkliftDriver(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::FORKLIFT_DRIVER]);
    }

    public function gateSecurity(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::GATE_SECURITY]);
    }
}
