<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class VehicleFactory extends Factory
{
    /**
     * Define the model's default state.
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'registration' => strtoupper(fake()->unique()->bothify('??-###-??')),
            'brand' => fake()->randomElement(['Volkswagen', 'Mercedes', 'Ford', 'Iveco']),
            'model' => fake()->word(),
        ];
    }
}
