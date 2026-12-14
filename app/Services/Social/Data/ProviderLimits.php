<?php

namespace App\Services\Social\Data;

/**
 * What a platform accepts. Used by the composer (live counter, warnings) and by
 * App\Services\Posts\PostValidator (server-side, at save time), so a post that
 * would be rejected by the platform is caught before it is scheduled.
 */
final readonly class ProviderLimits
{
    public const LENGTH_CODE_POINTS = 'code_points';

    /** twitter-text weighted length: URL = 23, most non-Latin characters = 2. */
    public const LENGTH_X_WEIGHTED = 'x_weighted';

    public function __construct(
        public int $maxCharacters,
        public ?int $postsPer24h = null,
        public bool $requiresMedia = false,
        public int $maxMedia = 10,
        public ?int $maxVideoDurationSeconds = null,
        public ?int $maxVideoSizeBytes = null,
        public bool $allowsMixedMedia = true,
        public int $maxVideos = 1,
        public string $lengthCounter = self::LENGTH_CODE_POINTS,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'max_characters' => $this->maxCharacters,
            'posts_per_24h' => $this->postsPer24h,
            'requires_media' => $this->requiresMedia,
            'max_media' => $this->maxMedia,
            'max_video_duration_seconds' => $this->maxVideoDurationSeconds,
            'max_video_size_bytes' => $this->maxVideoSizeBytes,
            'allows_mixed_media' => $this->allowsMixedMedia,
            'max_videos' => $this->maxVideos,
            'length_counter' => $this->lengthCounter,
        ];
    }
}
