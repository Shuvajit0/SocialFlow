<?php

namespace App\Jobs;

use App\Enums\SocialProvider;
use App\Models\Channel;
use App\Models\DataDeletionRequest;
use App\Services\Privacy\StoredFiles;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * Deletes every Facebook / Instagram channel connected by the Meta user of a
 * data deletion request, in every workspace: the channel row (encrypted
 * tokens), its post targets, metrics, time slots and brand examples cascade;
 * its avatar file is deleted. Posts themselves stay (they belong to the
 * workspace and may target other platforms). Nothing is sent to Meta.
 */
class ProcessMetaDataDeletion implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 5;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 600];

    public function __construct(public int $requestId, public string $metaUserId) {}

    public function handle(StoredFiles $storedFiles): void
    {
        $request = DataDeletionRequest::query()->find($this->requestId);

        if ($request === null || $request->status === DataDeletionRequest::COMPLETED) {
            return;
        }

        $channels = Channel::acrossWorkspaces()
            ->whereIn('provider', [SocialProvider::Facebook, SocialProvider::Instagram])
            ->where('provider_user_id', $this->metaUserId)
            ->get();

        $files = $channels->flatMap(fn (Channel $c) => $storedFiles->forChannel($c))->values()->all();

        DB::transaction(function () use ($channels, $request): void {
            Channel::acrossWorkspaces()->whereKey($channels->modelKeys())->delete();

            $request->forceFill([
                'status' => DataDeletionRequest::COMPLETED,
                'channels_deleted' => $channels->count(),
                'completed_at' => now(),
            ])->save();
        });

        if ($files !== []) {
            DeleteStoredFiles::dispatch($files);
        }
    }
}
