<?php

namespace App\Enums;

enum SocialProvider: string
{
    case Facebook = 'facebook';
    case Instagram = 'instagram';
    case LinkedIn = 'linkedin';
    case X = 'x';
    case YouTube = 'youtube';
    case Pinterest = 'pinterest';
    case TikTok = 'tiktok';

    /**
     * The Horizon queue that publish jobs for this provider run on.
     */
    public function publishQueue(): string
    {
        return 'publish-'.$this->value;
    }

    /**
     * The Horizon queue that metrics sync jobs for this provider run on. Kept
     * apart from the publish queues, so a metrics backlog never delays posts.
     */
    public function metricsQueue(): string
    {
        return 'metrics-'.$this->value;
    }

    public function label(): string
    {
        return match ($this) {
            self::Facebook => 'Facebook',
            self::Instagram => 'Instagram',
            self::LinkedIn => 'LinkedIn',
            self::X => 'X',
            self::YouTube => 'YouTube',
            self::Pinterest => 'Pinterest',
            self::TikTok => 'TikTok',
        };
    }
}
