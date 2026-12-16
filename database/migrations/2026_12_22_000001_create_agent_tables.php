<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agent mode, Assistant (docs/PLAN.md, "AI captions and Agent mode").
     *
     * agent_runs: one row per goal a user gave the agent. goal, plan and the
     * steps' input / output are workspace data the user sees; they never go
     * to system logs or the credit ledger. Old steps' input / output are
     * cleared by agent:prune.
     *
     * agent_steps: every tool call of a run (audit log shown in the UI).
     *
     * brand_examples: each channel's best posts by engagement rate (auto),
     * plus pinned and pasted (manual) examples; the text is a snapshot.
     */
    public function up(): void
    {
        Schema::create('agent_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('goal');
            $table->unsignedTinyInteger('requested_posts');
            $table->string('mode', 16)->default('assistant');
            $table->string('status', 16)->default('queued');
            $table->jsonb('plan')->nullable();
            $table->string('stop_reason', 32)->nullable();
            $table->unsignedInteger('token_budget')->default(0);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('reserved_credits')->default(0);
            $table->unsignedInteger('credits_used')->default(0);
            $table->unsignedSmallInteger('steps_count')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('agent_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_run_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('tool', 64);
            $table->jsonb('input')->nullable();
            $table->jsonb('output')->nullable();
            $table->string('status', 16);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('created_at')->nullable();

            $table->index(['agent_run_id', 'sequence']);
            $table->index('created_at');
        });

        Schema::create('brand_examples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_target_id')->nullable()->constrained()->nullOnDelete();
            $table->text('content_snapshot');
            $table->decimal('engagement_rate', 10, 6)->nullable();
            $table->string('source', 8);
            $table->boolean('excluded')->default(false);
            $table->timestamps();

            $table->unique(['channel_id', 'post_target_id']);
            $table->index(['workspace_id', 'channel_id']);
        });

        Schema::table('ai_credit_ledger', function (Blueprint $table) {
            $table->foreign('agent_run_id')->references('id')->on('agent_runs')->nullOnDelete();
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->foreign('agent_run_id')->references('id')->on('agent_runs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('posts', fn (Blueprint $table) => $table->dropForeign(['agent_run_id']));
        Schema::table('ai_credit_ledger', fn (Blueprint $table) => $table->dropForeign(['agent_run_id']));
        Schema::dropIfExists('brand_examples');
        Schema::dropIfExists('agent_steps');
        Schema::dropIfExists('agent_runs');
    }
};
