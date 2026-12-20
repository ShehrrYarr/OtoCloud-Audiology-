<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Lab;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'lab_id' => Lab::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => Role::Customer,
            'remember_token' => Str::random(10),
        ];
    }

    public function superAdmin(): static
    {
        return $this->state(fn () => ['role' => Role::SuperAdmin, 'lab_id' => null]);
    }

    public function labAdmin(): static
    {
        return $this->state(fn () => ['role' => Role::LabAdmin]);
    }

    public function customer(): static
    {
        return $this->state(fn () => ['role' => Role::Customer]);
    }
}
