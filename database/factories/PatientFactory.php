<?php

namespace Database\Factories;

use App\Models\Lab;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Patient>
 */
class PatientFactory extends Factory
{
    public function definition(): array
    {
        return [
            'lab_id' => Lab::factory(),
            'person_id' => fake()->unique()->numerify('######0#'),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'birth_date' => fake()->dateTimeBetween('-80 years', '-5 years')->format('Y-m-d'),
            'gender' => fake()->randomElement(['male', 'female']),
            'mobile' => '03'.fake()->numerify('#########'),
            'cnic' => fake()->numerify('#############'),
            'email' => fake()->unique()->safeEmail(),
            'country' => 'Pakistan',
        ];
    }
}
