<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Account / data deletion and export (docs/PLAN.md, "Deploy, privacy and data
 * deletion").
 */
return new class extends Migration
{
    public function up(): void
    {
        // "Download your data": a zip on the media disk, built by BuildDataExport.
        Schema::create('data_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('status')->default('pending');
            $table->string('disk')->nullable();
            $table->string('path')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('expires_at');
        });

        // Meta's data deletion callback: one row per request, looked up by the
        // confirmation code on the public status page. The Facebook user ID is
        // only stored as a keyed hash.
        Schema::create('data_deletion_requests', function (Blueprint $table) {
            $table->id();
            $table->string('provider');
            $table->string('provider_user_hash', 64);
            $table->string('confirmation_code', 32)->unique();
            $table->string('status')->default('pending');
            $table->unsignedInteger('channels_deleted')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        // The platform account (e.g. the Facebook user) that connected the
        // channel, so a platform's deletion request can find its channels.
        Schema::table('channels', function (Blueprint $table) {
            $table->string('provider_user_id')->nullable()->after('external_id');
            $table->index(['provider', 'provider_user_id']);
        });

        // After a billing ownership transfer: the new owner must add a card
        // before this date (the next renewal); cleared by Stripe webhooks.
        Schema::table('workspaces', function (Blueprint $table) {
            $table->timestamp('payment_method_due_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropColumn('payment_method_due_at');
        });

        Schema::table('channels', function (Blueprint $table) {
            $table->dropIndex(['provider', 'provider_user_id']);
            $table->dropColumn('provider_user_id');
        });

        Schema::dropIfExists('data_deletion_requests');
        Schema::dropIfExists('data_exports');
    }
};
