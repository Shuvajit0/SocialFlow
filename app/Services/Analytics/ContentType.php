<?php

namespace App\Services\Analytics;

use App\Enums\MediaType;
use App\Models\Media;

/**
 * What a post is made of, for the content type comparison: classified from
 * the media attached to it (any video wins, then the number of images).
 */
enum ContentType: string
{
    case Text = 'text';
    case Image = 'image';
    case MultipleImages = 'multiple_images';
    case Video = 'video';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Text only',
            self::Image => 'Single image',
            self::MultipleImages => 'Multiple images',
            self::Video => 'Video',
        };
    }

    /**
     * @param  iterable<Media|MediaType>  $media
     */
    public static function classify(iterable $media): self
    {
        $images = 0;

        foreach ($media as $item) {
            $type = $item instanceof Media ? $item->type : $item;

            if ($type === MediaType::Video) {
                return self::Video;
            }

            if ($type === MediaType::Image) {
                $images++;
            }
        }

        return match (true) {
            $images >= 2 => self::MultipleImages,
            $images === 1 => self::Image,
            default => self::Text,
        };
    }
}
