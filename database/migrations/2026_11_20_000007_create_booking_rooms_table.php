<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A booking can hold several rooms for the same date range.
        Schema::create('booking_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['booking_id', 'room_id']);
            $table->index('room_id');
        });

        // The final rent charged for each night of each booked room (after any custom override).
        Schema::create('booking_nights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_room_id')->constrained()->cascadeOnDelete();
            // Copied from booking_rooms so the database itself can stop double bookings (see below).
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->date('night_date');                 // the night that starts on this date
            $table->unsignedInteger('rent');            // whole taka
            $table->boolean('is_weekend')->default(false);
            $table->boolean('is_custom')->default(false);
            // 1 while the booking is confirmed, NULL when cancelled. Kept in sync by the models.
            $table->unsignedTinyInteger('active_flag')->nullable()->default(1);
            $table->timestamps();

            $table->unique(['booking_room_id', 'night_date']);
            // DB-level double-booking guard: a room can have only ONE active night per date.
            // NULLs never collide in a unique index, so cancelled nights do not block anything.
            $table->unique(['room_id', 'night_date', 'active_flag'], 'booking_nights_room_night_active_unique');
            $table->index('night_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_nights');
        Schema::dropIfExists('booking_rooms');
    }
};
