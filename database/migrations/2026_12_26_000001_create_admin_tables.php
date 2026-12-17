<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Super-admin panel (docs/PLAN.md, "Super-admin panel"): the append-only
 * audit log, plan overrides, suspensions, AI credit bonuses and last login.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('admin_email');
            $table->string('action', 64);
            $table->string('subject_type', 32)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label')->nullable();
            $table->text('reason');
            $table->json('metadata')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['subject_type', 'subject_id']);
            $table->index(['action', 'created_at']);
            $table->index('created_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspended_reason', 1000)->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
        });

        Schema::table('workspaces', function (Blueprint $table) {
            $table->string('plan_override')->nullable();
            $table->timestamp('plan_override_ends_at')->nullable();
            $table->string('plan_before_override')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspended_reason', 1000)->nullable();

            $table->index('plan_override_ends_at');
        });

        Schema::table('ai_credit_balances', function (Blueprint $table) {
            $table->unsignedInteger('text_credits_bonus')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('ai_credit_balances', function (Blueprint $table) {
            $table->dropColumn('text_credits_bonus');
        });

        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropIndex(['plan_override_ends_at']);
            $table->dropColumn(['plan_override', 'plan_override_ends_at', 'plan_before_override', 'suspended_at', 'suspended_reason']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['suspended_at', 'suspended_reason', 'last_login_at', 'last_login_ip']);
        });

        Schema::dropIfExists('admin_audit_logs');
    }
};
