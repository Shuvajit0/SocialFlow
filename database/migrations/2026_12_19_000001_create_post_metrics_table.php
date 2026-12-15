<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Time-series snapshots of one post target's metrics (docs/PLAN.md,
     * "Analytics dashboard"). `bucket_at` is the time the snapshot was due
     * (published_at + checkpoint offset), so retries and double dispatches
     * of the same checkpoint always land on the same row.
     */
    public function up(): void
    {
        Schema::create('post_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_target_id')->constrained()->cascadeOnDelete();
            // Denormalized from the target for channel-filtered dashboard queries.
            $table->foreignId('channel_id')->constrained()->cascadeOnDelete();
            // 1h / 24h / 7d, null for an ad-hoc snapshot.
            $table->string('checkpoint', 8)->nullable();
            $table->unsignedBigInteger('likes')->default(0);
            $table->unsignedBigInteger('comments')->default(0);
            $table->unsignedBigInteger('shares')->default(0);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('reach')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->timestamp('captured_at');
            $table->timestamp('bucket_at');
            $table->timestamps();

            $table->unique(['post_target_id', 'bucket_at']);
            $table->index(['workspace_id', 'channel_id', 'captured_at']);
        });

        Schema::table('post_targets', function (Blueprint $table) {
            $table->index(['workspace_id', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::table('post_targets', function (Blueprint $table) {
            $table->dropIndex(['workspace_id', 'published_at']);
        });

        Schema::dropIfExists('post_metrics');
    }
};
