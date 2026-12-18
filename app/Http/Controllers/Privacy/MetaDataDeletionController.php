<?php

namespace App\Http\Controllers\Privacy;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessMetaDataDeletion;
use App\Models\DataDeletionRequest;
use App\Services\Privacy\MetaSignedRequest;
use App\Support\Seo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Meta's "Data Deletion Request Callback" (App Dashboard → Settings → Basic).
 * When a person removes the app in their Facebook settings and asks for
 * their data to be deleted, Meta POSTs a signed_request with their
 * app-scoped user ID. We verify the signature (400 otherwise), record the
 * request, delete the Facebook / Instagram channels that person connected
 * (queued: ProcessMetaDataDeletion) and answer with a status URL and a
 * confirmation code, as Meta requires.
 */
class MetaDataDeletionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $payload = MetaSignedRequest::parse($request->input('signed_request'), config('privacy.meta.app_secret'));
        $userId = $payload['user_id'] ?? null;

        if ($payload === null || ! (is_string($userId) || is_int($userId)) || (string) $userId === '') {
            return response()->json(['error' => 'Invalid signed_request.'], 400);
        }

        $deletion = DataDeletionRequest::query()->create([
            'provider' => 'meta',
            'provider_user_hash' => DataDeletionRequest::hashUserId('meta', (string) $userId),
            'confirmation_code' => Str::upper(Str::random(20)),
            'status' => DataDeletionRequest::PENDING,
        ]);

        ProcessMetaDataDeletion::dispatch($deletion->id, (string) $userId);

        return response()->json([
            'url' => route('data-deletion.status', $deletion->confirmation_code),
            'confirmation_code' => $deletion->confirmation_code,
        ]);
    }

    /**
     * Public status page for a confirmation code: status and dates only.
     */
    public function show(string $code): Response
    {
        $deletion = DataDeletionRequest::query()->where('confirmation_code', $code)->first();

        return Inertia::render('legal/deletion-status', [
            // One person's status page: not for search engines.
            'seo' => Seo::for(__('Data deletion status'), __('The status of a data deletion request.'), '/data-deletion/status/'.$code, index: false),
            'code' => $code,
            'request' => $deletion === null ? null : [
                'status' => $deletion->status,
                'requested_at' => $deletion->created_at?->toIso8601String(),
                'completed_at' => $deletion->completed_at?->toIso8601String(),
            ],
        ]);
    }
}
