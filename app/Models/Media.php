<?php

namespace App\Models;

use App\Enums\MediaStatus;
use App\Enums\MediaType;
use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\MediaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * An uploaded image or video in a workspace's media library.
 *
 * `variants` holds preview files only (WebP thumb / large for images, a WebP
 * thumbnail for videos): {name: {path, width, height, size, mime}}. Publishing
 * always uses the original file at `path`.
 *
 * `expires_at` null = keep; set = CleanupExpiredMedia deletes it after that time
 * (see App\Services\Media\MediaRetention).
 *
 * @property int $id
 * @property int $workspace_id
 * @property int|null $uploaded_by
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property MediaType $type
 * @property int $size
 * @property int|null $width
 * @property int|null $height
 * @property float|null $duration
 * @property array<string, array<string, mixed>>|null $variants
 * @property MediaStatus $status
 * @property string|null $error
 * @property Carbon|null $expires_at
 * @property Carbon|null $last_attached_at
 * @property Carbon|null $expiry_notified_at
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['uploaded_by', 'disk', 'path', 'original_name', 'mime', 'type', 'size', 'width', 'height', 'duration', 'variants', 'status', 'error', 'expires_at'])]
class Media extends Model
{
    use BelongsToWorkspace;

    /** @use HasFactory<MediaFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $table = 'media';

    protected $attributes = [
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'type' => MediaType::class,
            'status' => MediaStatus::class,
            'variants' => 'array',
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'duration' => 'float',
            'expires_at' => 'datetime',
            'last_attached_at' => 'datetime',
            'expiry_notified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsToMany<Post, $this>
     */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'media_post')
            ->withPivot('order')
            ->withTimestamps();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isReadyForPublishing(): bool
    {
        return $this->status->isReadyForPublishing();
    }

    public function variantPath(string $name): ?string
    {
        return $this->variants[$name]['path'] ?? null;
    }

    /**
     * Every file this media owns on its disk: the original plus all variants.
     *
     * @return array<int, string>
     */
    public function allPaths(): array
    {
        $variantPaths = collect($this->variants ?? [])->pluck('path')->filter()->all();

        return array_values(array_unique([$this->path, ...$variantPaths]));
    }

    /**
     * Viewable URL of the original or a variant. Signed / temporary where the
     * disk supports it (local with `serve`, S3/R2), plain URL otherwise.
     */
    public function url(?string $variant = null): ?string
    {
        $path = $variant === null ? $this->path : $this->variantPath($variant);

        if ($path === null) {
            return null;
        }

        $disk = Storage::disk($this->disk);

        try {
            return $disk->providesTemporaryUrls()
                ? $disk->temporaryUrl($path, now()->addMinutes(30))
                : $disk->url($path);
        } catch (\RuntimeException) {
            return null;
        }
    }

    /**
     * Delete the original and every variant from the disk.
     */
    public function deleteFiles(): void
    {
        Storage::disk($this->disk)->delete($this->allPaths());
    }
}
