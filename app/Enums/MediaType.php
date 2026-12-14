<?php

namespace App\Enums;

enum MediaType: string
{
    case Image = 'image';
    case Video = 'video';

    public static function fromMime(string $mime): ?self
    {
        foreach (self::cases() as $type) {
            if (in_array($mime, (array) config("media.types.{$type->value}.mimes"), true)) {
                return $type;
            }
        }

        return null;
    }
}
