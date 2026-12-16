<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Monthly AI credits (docs/PLAN.md, "Monthly AI credits").
     *
     * ai_credit_balances: one row per workspace and month (UTC calendar month,
     * period_start = the 1st). Text and image are separate buckets. `reserved`
     * holds credits of AI calls in flight: a reservation succeeds only while
     * used + reserved + n <= limit (one conditional UPDATE), so concurrent
     * requests can never spend more than the limit.
     *
     * ai_credit_ledger: one row per AI call, reserved → charged | refunded.
     * Never holds the prompt or the answer: only action, model, tokens, credits.
     */
    public function up(): void
    {
        Schema::create('ai_credit_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->date('period_start');
            $table->unsignedInteger('text_credits_limit')->default(0);
            $table->unsignedInteger('text_credits_used')->default(0);
            $table->unsignedInteger('text_credits_reserved')->default(0);
            $table->unsignedInteger('image_credits_limit')->default(0);
            $table->unsignedInteger('image_credits_used')->default(0);
            $table->unsignedInteger('image_credits_reserved')->default(0);
            $table->timestamps();

            $table->unique(['workspace_id', 'period_start']);
        });

        Schema::create('ai_credit_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('balance_id')->constrained('ai_credit_balances')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Agent mode (later); no FK until agent_runs exists.
            $table->unsignedBigInteger('agent_run_id')->nullable();
            $table->string('type', 8);
            $table->string('action', 32);
            $table->string('status', 16);
            $table->unsignedInteger('reserved_credits');
            $table->unsignedInteger('credits')->default(0);
            $table->string('provider', 32)->nullable();
            $table->string('model', 128)->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            // Exception class + a short generic reason; never provider output.
            $table->string('error')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_credit_ledger');
        Schema::dropIfExists('ai_credit_balances');
    }
};
