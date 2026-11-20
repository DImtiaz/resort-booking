<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Payment> */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'amount' => fake()->randomElement([500, 1000, 2000, 3000]),
            'method' => fake()->randomElement(PaymentMethod::cases()),
            'paid_on' => today(),
            'reference' => null,
        ];
    }
}
