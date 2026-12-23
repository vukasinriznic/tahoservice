<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

class UserFactory extends Factory
{
    /**
     * The password every factory-made user gets ("password"); hashed once per run.
     */
    protected static ?string $password = null;

    /**
     * Define the model's default state: a verified client.
     */
    public function definition(): array
    {
        return [
            'name' => fake()->firstName(),
            'surname' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'phone' => fake()->phoneNumber(),
            'role' => 'klijent',
            'remember_token' => \Illuminate\Support\Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function serviser(): static
    {
        return $this->state(fn (array $attributes) => ['role' => 'serviser']);
    }

    public function administrator(): static
    {
        return $this->state(fn (array $attributes) => ['role' => 'administrator']);
    }
}
