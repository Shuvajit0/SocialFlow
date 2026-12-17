<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\DataExport;
use App\Services\Privacy\AccountEraser;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request, AccountEraser $eraser): Response
    {
        $user = $request->user();
        $export = DataExport::query()->where('user_id', $user->id)->latest('id')->first();

        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            // Account deletion is blocked while the user owns these.
            'ownedWorkspaces' => $eraser->blockingWorkspaces($user)->map(fn ($w) => ['id' => $w->id, 'name' => $w->name])->values(),
            'dataExport' => $export === null ? null : [
                'status' => $export->status,
                'created_at' => $export->created_at?->toIso8601String(),
                'download_url' => $export->status === DataExport::READY && $export->expires_at?->isFuture()
                    ? DataExport::downloadUrl($export->id, $export->expires_at)
                    : null,
                'expires_at' => $export->expires_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's account (AccountEraser): blocked while they are the
     * billing owner of a workspace; password + typed DELETE.
     */
    public function destroy(ProfileDeleteRequest $request, AccountEraser $eraser): RedirectResponse
    {
        $user = $request->user();

        $eraser->ensureErasable($user);

        // Log out first: logging out saves the user (remember token), which
        // would write the row back after the delete.
        Auth::logout();

        $eraser->erase($user->fresh() ?? $user);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
