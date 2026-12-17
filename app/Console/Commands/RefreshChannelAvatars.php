<?php

namespace App\Console\Commands;

use App\Enums\ChannelStatus;
use App\Jobs\StoreChannelAvatar;
use App\Models\Channel;
use App\Services\Plans\PlanLimits;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('channels:refresh-avatars')]
#[Description('Re-download the avatar of every active, unlocked channel (weekly)')]
class RefreshChannelAvatars extends Command
{
    public function handle(PlanLimits $limits): int
    {
        $count = 0;

        Channel::acrossWorkspaces()
            ->where('status', ChannelStatus::Active)
            ->whereNotNull('avatar_source_url')
            ->with('workspace')
            ->chunkById(200, function ($channels) use ($limits, &$count): void {
                foreach ($channels as $channel) {
                    if ($channel->workspace === null || in_array($channel->id, $limits->lockedChannelIds($channel->workspace), true)) {
                        continue;
                    }

                    StoreChannelAvatar::dispatch($channel->id);
                    $count++;
                }
            });

        $this->info("Queued {$count} avatar refreshes.");

        return self::SUCCESS;
    }
}
