<?php

namespace App\Support;

use App\Models\Workspace;
use Illuminate\Support\Facades\Storage;

/**
 * The workspace logo shown on PDF reports, stored on the media disk at
 * `settings.reports.logo` = {disk, path, mime}.
 */
final class ReportBranding
{
    public const MIMES = ['image/png', 'image/jpeg'];

    /**
     * @return array{disk: string, path: string, mime: string}|null
     */
    public static function logo(Workspace $workspace): ?array
    {
        $logo = (($workspace->settings ?? [])['reports'] ?? [])['logo'] ?? null;

        if (! is_array($logo) || ! isset($logo['disk'], $logo['path'], $logo['mime']) || ! in_array($logo['mime'], self::MIMES, true)) {
            return null;
        }

        return ['disk' => (string) $logo['disk'], 'path' => (string) $logo['path'], 'mime' => (string) $logo['mime']];
    }

    /**
     * A data: URI (never a URL: the PDF renderer loads nothing else).
     */
    public static function logoDataUri(Workspace $workspace): ?string
    {
        $logo = self::logo($workspace);

        if ($logo === null) {
            return null;
        }

        $bytes = Storage::disk($logo['disk'])->get($logo['path']);

        return $bytes === null ? null : 'data:'.$logo['mime'].';base64,'.base64_encode($bytes);
    }

    /**
     * @param  array{disk: string, path: string, mime: string}|null  $logo
     */
    public static function saveLogo(Workspace $workspace, ?array $logo): void
    {
        $settings = $workspace->settings ?? [];
        $reports = (array) ($settings['reports'] ?? []);

        if ($logo === null) {
            unset($reports['logo']);
        } else {
            $reports['logo'] = $logo;
        }

        $settings['reports'] = $reports;
        $workspace->settings = $settings;
        $workspace->save();
    }

    public static function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = array_map(fn (string $w) => mb_substr($w, 0, 1), array_slice($words, 0, 2));

        return mb_strtoupper(implode('', $letters)) ?: '?';
    }
}
