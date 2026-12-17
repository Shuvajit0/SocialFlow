<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('channels', function (Blueprint $table) {
            // The billing owner's pick of channels that stay active when the
            // plan allows fewer channels than are connected (PlanLimits).
            $table->boolean('keep_active')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('channels', function (Blueprint $table) {
            $table->dropColumn('keep_active');
        });
    }
};
