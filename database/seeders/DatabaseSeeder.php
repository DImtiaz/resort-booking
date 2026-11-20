<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Base data is always seeded. Demo rooms and bookings are only added outside production,
     * so `php artisan db:seed` on the hotel laptop (APP_ENV=production) gives a clean system.
     */
    public function run(): void
    {
        $this->call([UserSeeder::class, SettingSeeder::class]);

        if (! app()->isProduction()) {
            $this->call([RoomSeeder::class, DemoBookingSeeder::class]);
        }
    }
}
