<?php

namespace Database\Factories;

use App\Models\Lab;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Lab>
 */
class LabFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->company().' Hearing';

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'code' => Str::upper(Str::random(4)),
            'phone' => '0300'.fake()->numerify('#######'),
            'email' => fake()->companyEmail(),
            'city' => fake()->randomElement(['Bahawalpur', 'Lahore', 'Multan', 'Karachi']),
            'is_active' => true,
        ];
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
