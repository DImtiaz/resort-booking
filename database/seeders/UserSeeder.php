<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(['email' => 'owner@hotel.local'], [
            'name' => 'Owner',
            'password' => 'password',
            'role' => Role::Owner,
            'locale' => 'bn',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        User::query()->updateOrCreate(['email' => 'staff@hotel.local'], [
            'name' => 'Staff',
            'password' => 'password',
            'role' => Role::Staff,
            'locale' => 'bn',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }
}
