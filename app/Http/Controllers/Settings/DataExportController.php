<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Jobs\BuildDataExport;
use App\Models\DataExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Download your data" (GDPR): queued zip (BuildDataExport), signed link by
 * bell and email, valid privacy.export_days days, for its owner only.
 */
class DataExportController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        $pending = DataExport::query()->where('user_id', $user->id)->where('status', DataExport::PENDING)
            ->where('created_at', '>', now()->subHour())->exists();

        if (! $pending) {
            $export = DataExport::query()->create([
                'user_id' => $user->id,
                'uuid' => (string) Str::uuid(),
                'status' => DataExport::PENDING,
                'expires_at' => now()->addDays((int) config('privacy.export_days', 7)),
            ]);

            BuildDataExport::dispatch($export->id);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "We're preparing your data. You'll get an email and a notification when it's ready."]);

        return back();
    }

    /**
     * Signed (relative) link, and only the export's owner: a leaked link
     * opened by anyone else is a 403.
     */
    public function download(Request $request, DataExport $export): StreamedResponse
    {
        abort_unless($export->user_id === $request->user()->id, 403);
        abort_unless($export->status === DataExport::READY && $export->path !== null && $export->expires_at?->isFuture(), 404);

        return Storage::disk((string) $export->disk)->download(
            (string) $export->path,
            Str::slug((string) config('app.name')).'-data-'.$export->created_at?->format('Y-m-d').'.zip',
            ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store'],
        );
    }
}
