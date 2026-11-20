<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_type_id')->constrained()->restrictOnDelete();
            $table->string('number', 50)->unique();   // room number or name, e.g. "101" or "Sea View"
            $table->unsignedTinyInteger('capacity')->default(2);
            // Money is stored in whole taka (BDT); no decimals are used anywhere.
            $table->unsignedInteger('general_rent');  // per night
            $table->unsignedInteger('weekend_rent');  // per night
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rooms');
    }
};
