<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Onboarding (docs/PLAN.md, "Landing, pricing and onboarding"): the
 * dashboard checklist's progress per workspace, and the welcome / tips
 * emails sent once per user. Existing workspaces and users are marked as
 * done, so current customers neither see the checklist nor get these emails.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->json('onboarding')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('welcome_sent_at')->nullable();
            $table->timestamp('tips_sent_at')->nullable();
        });

        $now = now();

        DB::table('workspaces')->update(['onboarding' => json_encode(['dismissed_at' => $now->toIso8601String()])]);
        DB::table('users')->update(['welcome_sent_at' => $now, 'tips_sent_at' => $now]);
    }

    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropColumn('onboarding');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['welcome_sent_at', 'tips_sent_at']);
        });
    }
};
