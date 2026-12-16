<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Generated PDF reports (docs/PLAN.md, "Analytics dashboard → Reports").
     * A scheduled report has a `period_key` ("weekly:2026-12-07",
     * "monthly:2026-11"); the unique index makes one report per workspace and
     * period, however often the scheduler runs. Manual reports have none.
     *
     * report_deliveries: one row per recipient of a scheduled report, written
     * before the mail is queued, so a retried job never mails anyone twice.
     */
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 16);
            $table->string('period_key', 32)->nullable();
            $table->json('filters')->nullable();
            $table->timestamp('period_start');
            $table->timestamp('period_end');
            $table->timestamp('as_of');
            $table->string('timezone', 64);
            $table->string('status', 16)->default('pending');
            $table->string('disk', 32)->nullable();
            $table->string('path')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'period_key']);
            $table->index(['workspace_id', 'created_at']);
        });

        Schema::create('report_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('sent_at');

            $table->unique(['report_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_deliveries');
        Schema::dropIfExists('reports');
    }
};
