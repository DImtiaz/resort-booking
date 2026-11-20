<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 30);                  // created, updated, cancelled, deleted
            // Not a foreign key: the subject may have been deleted.
            $table->string('subject_type', 50);            // booking, payment, room, user ...
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('description');                 // e.g. "Booking HB-0042 for Rahim"
            $table->json('changes')->nullable();           // {"before": {...}, "after": {...}}
            $table->timestamp('created_at')->nullable();

            $table->index(['subject_type', 'subject_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
