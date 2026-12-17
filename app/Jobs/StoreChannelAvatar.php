<?php

namespace App\Jobs;

use App\Jobs\Concerns\RunsLong;
use App\Models\Channel;
use App\Services\Media\AvatarFetcher;
use App\Services\Media\Exceptions\AvatarRejected;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Copies a channel's avatar from the platform (avatar_source_url) to the media
 * disk (avatars/{workspace}/{channel}-{hash}.webp), served by
 * GET /channels/{channel}/avatar. Runs on connect / reconnect and weekly
 * (channels:refresh-avatars). A refused or failed download keeps the previous
 * copy; with none, the UI shows the channel's initials.
 */
class StoreChannelAvatar implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable, RunsLong;

    public int $tries = 3;

    public int $timeout = 60;

    /** @var array<int, int> */
    public array $backoff = [60, 600];

    public function __construct(public int $channelId)
    {
        $this->onQueue((string) config('media.queue', 'media'));
        $this->onLongConnection();
    }

    public function uniqueId(): string
    {
        return (string) $this->channelId;
    }

    public function handle(AvatarFetcher $fetcher): void
    {
        $channel = Channel::acrossWorkspaces()->find($this->channelId);

        if ($channel === null) {
            return;
        }

        if (blank($channel->avatar_source_url)) {
            $this->replace($channel, null);

            return;
        }

        try {
            $webp = $fetcher->fetch($channel->avatar_source_url);
        } catch (AvatarRejected $e) {
            // Refused for good (not an image, private address...): no retry.
            // Only the channel id and the class: the URL may carry a token.
            Log::warning('Channel avatar refused', ['channel_id' => $channel->id, 'reason' => $e->getMessage()]);

            return;
        }

        $path = 'avatars/'.$channel->workspace_id.'/'.$channel->id.'-'.substr(hash('sha256', $webp), 0, 16).'.webp';

        if ($path === $channel->avatar_path) {
            return;
        }

        Storage::disk((string) config('media.disk'))->put($path, $webp);
        $this->replace($channel, $path);
    }

    protected function replace(Channel $channel, ?string $path): void
    {
        $old = $channel->avatar_path;

        $channel->forceFill(['avatar_path' => $path])->saveQuietly();

        if ($old !== null && $old !== $path) {
            Storage::disk((string) config('media.disk'))->delete($old);
        }
    }
}
