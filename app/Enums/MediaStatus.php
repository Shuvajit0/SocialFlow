<?php

namespace App\Enums;

enum MediaStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Ready = 'ready';
    // Processing was not possible (e.g. no ffmpeg); the original is still usable.
    case Skipped = 'skipped';
    case Failed = 'failed';

    public function isReadyForPublishing(): bool
    {
        return $this === self::Ready || $this === self::Skipped;
    }

    public function isProcessing(): bool
    {
        return $this === self::Pending || $this === self::Processing;
    }
}
