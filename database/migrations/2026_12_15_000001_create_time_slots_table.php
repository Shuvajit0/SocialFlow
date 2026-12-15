<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Buffer-style queue slots: "every Monday at 09:00 Asia/Dhaka" per channel.
     */
    public function up(): void
    {
        Schema::create('time_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_id')->constrained()->cascadeOnDelete();
            // 0 = Sunday ... 6 = Saturday (Carbon dayOfWeek).
            $table->unsignedTinyInteger('day_of_week');
            // Wall-clock "HH:MM" in `timezone`.
            $table->string('time', 5);
            $table->string('timezone');
            $table->timestamps();

            $table->unique(['channel_id', 'day_of_week', 'time']);
            $table->index('workspace_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_slots');
    }
};
