<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_targets', function (Blueprint $table) {
            $table->id();
            // Denormalized from the post, for the workspace global scope.
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $table->text('override_content')->nullable();
            $table->jsonb('settings')->nullable();
            $table->string('status')->default('pending');
            $table->string('external_post_id')->nullable();
            $table->string('url', 2048)->nullable();
            $table->text('error')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            // Crash recovery (docs/PLAN.md): who holds the row and since when.
            $table->timestamp('locked_at')->nullable();
            $table->uuid('job_uuid')->nullable();
            // Set right before the platform API call.
            $table->timestamp('publish_started_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['post_id', 'channel_id']);
            $table->index(['status', 'locked_at']);
            $table->index('channel_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_targets');
    }
};
