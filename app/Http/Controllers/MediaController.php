<?php

namespace App\Http\Controllers;

use App\Enums\MediaStatus;
use App\Enums\MediaType;
use App\Http\Controllers\Concerns\ChecksWorkspaceRole;
use App\Http\Requests\Media\StoreMediaRequest;
use App\Jobs\ProcessMedia;
use App\Models\Media;
use App\Services\Media\MediaRetention;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Media library: list, upload, delete. Processing (variants, metadata) runs in
 * the ProcessMedia job on the `media` queue.
 */
class MediaController extends Controller
{
    use ChecksWorkspaceRole;

    public function index(Request $request): Response
    {
        $media = Media::query()->latest()->paginate(48);

        return Inertia::render('media/index', [
            'media' => $media->through(fn (Media $m) => [
                'id' => $m->id,
                'name' => $m->original_name,
                'type' => $m->type->value,
                'mime' => $m->mime,
                'size' => $m->size,
                'width' => $m->width,
                'height' => $m->height,
                'duration' => $m->duration,
                'status' => $m->status->value,
                'error' => $m->error,
                'url' => $m->url(),
                'thumb_url' => $m->url($m->type === MediaType::Image ? 'thumb' : 'thumbnail'),
                'expires_at' => $m->expires_at?->toIso8601String(),
                'created_at' => $m->created_at?->toIso8601String(),
            ]),
            'canManage' => $this->canEditContent($request),
            'accept' => collect(config('media.types'))->pluck('mimes')->flatten()->implode(','),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(StoreMediaRequest $request, MediaRetention $retention, CurrentWorkspace $current): RedirectResponse
    {
        abort_unless($this->canEditContent($request), 403);

        $file = $request->file('file');
        $mime = (string) $file->getMimeType();
        $type = MediaType::fromMime($mime);
        abort_if($type === null, 422);

        $disk = (string) config('media.disk');
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');
        $path = $file->storeAs("workspaces/{$current->id()}/media", Str::uuid().'.'.$extension, $disk);

        if ($path === false) {
            throw ValidationException::withMessages(['file' => 'The file could not be stored.']);
        }

        $media = new Media([
            'uploaded_by' => $request->user()->id,
            'disk' => $disk,
            'path' => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'mime' => $mime,
            'type' => $type,
            'size' => (int) $file->getSize(),
            'status' => MediaStatus::Pending,
        ]);
        $retention->onUpload($media);
        $media->save();

        ProcessMedia::dispatch($media->id);

        return back()
            ->with('status', "Uploaded {$media->original_name}.")
            // The composer attaches a fresh upload automatically.
            ->with('uploaded_media_id', $media->id);
    }

    public function destroy(Request $request, Media $media, MediaRetention $retention): RedirectResponse
    {
        abort_unless($this->canEditContent($request), 403);

        DB::transaction(function () use ($media, $retention): void {
            $media = Media::query()->whereKey($media->id)->lockForUpdate()->firstOrFail();

            if ($retention->isHeld($media)) {
                throw ValidationException::withMessages([
                    'media' => 'This media is used by a scheduled or published post.',
                ]);
            }

            // Draft references stay so the composer shows "media removed".
            $media->deleteFiles();
            $media->delete();
        });

        return back()->with('status', 'Media deleted.');
    }
}
