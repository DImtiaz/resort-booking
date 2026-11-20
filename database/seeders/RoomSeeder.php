<?php

namespace Database\Seeders;

use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Database\Seeder;

/** Demo room types and 10 rooms. Safe to run twice. */
class RoomSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            'Standard' => ['capacity' => 2, 'general' => 2000, 'weekend' => 2500, 'rooms' => ['101', '102', '103', '104']],
            'Deluxe' => ['capacity' => 2, 'general' => 3000, 'weekend' => 3800, 'rooms' => ['201', '202', '203']],
            'Family' => ['capacity' => 4, 'general' => 4000, 'weekend' => 5000, 'rooms' => ['301', '302']],
            'Sea View' => ['capacity' => 3, 'general' => 5000, 'weekend' => 6500, 'rooms' => ['401']],
        ];

        $order = 0;
        foreach ($types as $name => $t) {
            $type = RoomType::query()->firstOrCreate(['name' => $name]);

            foreach ($t['rooms'] as $number) {
                Room::query()->firstOrCreate(['number' => $number], [
                    'room_type_id' => $type->id,
                    'capacity' => $t['capacity'],
                    'general_rent' => $t['general'],
                    'weekend_rent' => $t['weekend'],
                    'sort_order' => ++$order,
                ]);
            }
        }
    }
}
