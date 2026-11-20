<?php

namespace Database\Factories;

use App\Models\Guest;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Guest> */
class GuestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            // Bangladeshi mobile format: 01[3-9]XXXXXXXX
            'phone' => '01'.fake()->numberBetween(3, 9).fake()->numerify('########'),
            'address' => fake()->randomElement(['Dhaka', 'Chattogram', "Cox's Bazar", 'Sylhet', 'Khulna', 'Rajshahi']),
            'id_number' => fake()->optional()->numerify('##########'),
        ];
    }
}
