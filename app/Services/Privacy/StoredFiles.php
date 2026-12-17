<?php

namespace App\Services\Privacy;

use App\Models\Channel;
use App\Models\Media;
use App\Models\Report;
use App\Models\Workspace;
use App\Support\ReportBranding;

/**
 * Every file on a disk that belongs to a workspace or channel, so erasing
 * the rows can also erase the files (DeleteStoredFiles).
 */
class StoredFiles
{
    /**
     * @return list<array{disk: string, path: string}>
     */
    public function forWorkspace(Workspace $workspace): array
    {
        $files = [];

        Media::acrossWorkspaces()->withTrashed()
            ->where('workspace_id', $workspace->id)
            ->select(['id', 'disk', 'path', 'variants'])
            ->chunkById(500, function ($chunk) use (&$files): void {
                foreach ($chunk as $media) {
                    array_push($files, ...$this->forMedia($media));
                }
            });

        Report::acrossWorkspaces()
            ->where('workspace_id', $workspace->id)
            ->whereNotNull('path')
            ->get(['id', 'disk', 'path'])
            ->each(function (Report $report) use (&$files): void {
                $files[] = ['disk' => (string) ($report->disk ?? config('media.disk')), 'path' => (string) $report->path];
            });

        if ($logo = ReportBranding::logo($workspace)) {
            $files[] = ['disk' => $logo['disk'], 'path' => $logo['path']];
        }

        Channel::acrossWorkspaces()
            ->where('workspace_id', $workspace->id)
            ->get(['id', 'avatar_path'])
            ->each(function (Channel $channel) use (&$files): void {
                array_push($files, ...$this->forChannel($channel));
            });

        return $files;
    }

    /**
     * @return list<array{disk: string, path: string}>
     */
    public function forMedia(Media $media): array
    {
        $files = [['disk' => $media->disk, 'path' => $media->path]];

        foreach ($media->variants ?? [] as $variant) {
            if (is_array($variant) && is_string($variant['path'] ?? null)) {
                $files[] = ['disk' => $media->disk, 'path' => $variant['path']];
            }
        }

        return $files;
    }

    /**
     * @return list<array{disk: string, path: string}>
     */
    public function forChannel(Channel $channel): array
    {
        return $channel->avatar_path === null
            ? []
            : [['disk' => (string) config('media.disk'), 'path' => $channel->avatar_path]];
    }
}
