<?php

namespace App\Jobs;

use App\Enums\PostTargetStatus;
use App\Models\PostTarget;
use App\Models\Workspace;
use App\Notifications\BillingNotification;
use App\Services\Plans\ChannelLockDigest;
use App\Services\Plans\PlanLimits;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Tells the billing owner how many scheduled posts failed because their
 * channel is locked by the plan since the last digest (ChannelLockDigest).
 */
class SendChannelLockDigest implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct(public int $workspaceId) {}

    public function handle(): void
    {
        $workspace = Workspace::find($this->workspaceId);

        if ($workspace === null) {
            return;
        }

        $now = now();
        $last = Cache::get(ChannelLockDigest::lastSentKey($workspace->id));
        $since = is_string($last) ? Carbon::parse($last) : $now->copy()->subDays(2);

        $posts = PostTarget::acrossWorkspaces()
            ->where('workspace_id', $workspace->id)
            ->where('status', PostTargetStatus::Failed)
            ->where('error', PlanLimits::CHANNEL_LOCKED_ERROR)
            ->where('updated_at', '>', $since)
            ->distinct()
            ->count('post_id');

        Cache::put(ChannelLockDigest::lastSentKey($workspace->id), $now->toIso8601String(), now()->addDays(30));

        if ($posts === 0) {
            return;
        }

        $workspace->owner?->notify(BillingNotification::for($workspace, BillingNotification::CHANNELS_LOCKED, count: $posts));
    }
}
