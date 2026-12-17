<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Billing (docs/PLAN.md, "Billing"). Laravel Cashier's tables, adapted so the
 * workspace (not the user) is the Stripe customer, plus the trial / grace
 * columns and the processed webhook events (idempotency).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->string('stripe_id')->nullable()->index();
            $table->string('pm_type')->nullable();
            $table->string('pm_last_four', 4)->nullable();
            // Card-free trial (no Stripe subscription).
            $table->timestamp('trial_ends_at')->nullable()->index();
            $table->timestamp('trial_reminded_at')->nullable();
            // A payment failed: the paid plan stays until billing_grace_ends_at.
            $table->timestamp('payment_failed_at')->nullable();
            $table->timestamp('billing_grace_ends_at')->nullable()->index();
            // Unknown Stripe price the billing owner was told about (once).
            $table->string('billing_unknown_price')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            // A user gets the card-free trial once, on their first workspace.
            $table->timestamp('trial_used_at')->nullable();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('stripe_id')->unique();
            $table->string('stripe_status');
            $table->string('stripe_price')->nullable();
            $table->integer('quantity')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            // `created` of the newest Stripe event applied, so an older event
            // delivered late can't overwrite newer state.
            $table->timestamp('stripe_event_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'stripe_status']);
        });

        Schema::create('subscription_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->string('stripe_id')->unique();
            $table->string('stripe_product');
            $table->string('stripe_price');
            $table->string('meter_id')->nullable();
            $table->integer('quantity')->nullable();
            $table->string('meter_event_name')->nullable();
            $table->timestamps();
        });

        Schema::create('stripe_webhook_events', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('type');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stripe_webhook_events');
        Schema::dropIfExists('subscription_items');
        Schema::dropIfExists('subscriptions');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('trial_used_at');
        });

        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropIndex(['stripe_id']);
            $table->dropIndex(['trial_ends_at']);
            $table->dropIndex(['billing_grace_ends_at']);
            $table->dropColumn([
                'stripe_id', 'pm_type', 'pm_last_four', 'trial_ends_at', 'trial_reminded_at',
                'payment_failed_at', 'billing_grace_ends_at', 'billing_unknown_price',
            ]);
        });
    }
};
