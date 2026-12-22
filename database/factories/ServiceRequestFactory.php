<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

class ServiceRequestFactory extends Factory
{
    /**
     * Define the model's default state: a freshly booked request by a client
     * for one of that client's own vehicles, with no technician assigned yet.
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'vehicle_id' => fn (array $attributes) => Vehicle::factory()->create([
                'user_id' => $attributes['user_id'],
            ])->id,
            'serviser_id' => null,
            'tachograph_type' => fake()->randomElement(['analogni', 'digitalni']),
            'description' => fake()->sentence(),
            'desired_date' => now()->addDays(3),
            'phone' => fake()->phoneNumber(),
            'status' => 'zakazano',
        ];
    }

    public function status(string $status): static
    {
        return $this->state(fn (array $attributes) => ['status' => $status]);
    }
}
