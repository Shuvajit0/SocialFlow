<?php

namespace App\Events;

use App\Models\Media;
use App\Models\Workspace;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Collection;

/**
 * Unused media in this workspace will be deleted in
 * config('media.warn_before_days') days. Notification listeners are added later.
 */
class MediaExpiringSoon
{
    use Dispatchable;

    /**
     * @param  Collection<int, Media>  $media
     */
    public function __construct(public Workspace $workspace, public Collection $media) {}
}
