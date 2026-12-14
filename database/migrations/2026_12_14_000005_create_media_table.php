<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            // The disk the file lives on, so changing MEDIA_DISK never breaks old rows.
            $table->string('disk');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime');
            $table->string('type'); // image / video
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->float('duration')->nullable();
            // Preview variants only (thumb / large / thumbnail); publishing uses the original.
            $table->jsonb('variants')->nullable();
            $table->string('status')->default('pending');
            $table->text('error')->nullable();
            // null = keep; set = CleanupExpiredMedia deletes it after this time.
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_attached_at')->nullable();
            $table->timestamp('expiry_notified_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['workspace_id', 'created_at']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};
