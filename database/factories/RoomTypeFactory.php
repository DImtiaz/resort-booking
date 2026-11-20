<?php

namespace Database\Factories;

use App\Models\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RoomType> */
class RoomTypeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->randomElement(['Standard', 'Deluxe', 'Family', 'Sea View', 'Suite', 'Economy', 'Twin', 'Cottage']),
            'description' => null,
            'is_active' => true,
        ];
    }
}
