<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Channel avatars are downloaded and served by us (StoreChannelAvatar), never
 * hot-linked from a social CDN: `avatar_source_url` is the platform's URL,
 * `avatar_path` our copy on the media disk.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('channels', function (Blueprint $table) {
            $table->string('avatar_source_url', 2048)->nullable()->after('name');
            $table->string('avatar_path')->nullable()->after('avatar_source_url');
        });

        DB::table('channels')->whereNotNull('avatar')->update(['avatar_source_url' => DB::raw('avatar')]);

        Schema::table('channels', function (Blueprint $table) {
            $table->dropColumn('avatar');
        });
    }

    public function down(): void
    {
        Schema::table('channels', function (Blueprint $table) {
            $table->string('avatar', 2048)->nullable()->after('name');
        });

        DB::table('channels')->whereNotNull('avatar_source_url')->update(['avatar' => DB::raw('avatar_source_url')]);

        Schema::table('channels', function (Blueprint $table) {
            $table->dropColumn(['avatar_source_url', 'avatar_path']);
        });
    }
};
