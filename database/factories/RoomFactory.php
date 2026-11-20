<?php

namespace Database\Factories;

use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Room> */
class RoomFactory extends Factory
{
    public function definition(): array
    {
        $general = fake()->randomElement([1500, 2000, 2500, 3000, 3500]);

        return [
            'room_type_id' => RoomType::factory(),
            'number' => (string) fake()->unique()->numberBetween(100, 999),
            'capacity' => fake()->numberBetween(2, 4),
            'general_rent' => $general,
            'weekend_rent' => $general + 500,
            'is_active' => true,
            'sort_order' => 0,
            'notes' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
