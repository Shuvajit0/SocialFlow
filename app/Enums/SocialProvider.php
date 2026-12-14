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
}
