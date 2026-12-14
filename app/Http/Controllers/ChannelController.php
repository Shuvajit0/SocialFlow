<?php

namespace App\Http\Controllers;

use App\Enums\ChannelStatus;
use App\Enums\SocialProvider as Platform;
use App\Enums\WorkspaceRole;
use App\Models\Channel;
use App\Services\Social\SocialProviderManager;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Channel list and the OAuth connect flow. authorizeUrl()/handleCallback() are
 * part of the user's browser redirect, so they are the one place a provider is
 * used from a controller; publishing, refresh and analytics only run in jobs.
 */
class ChannelController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('channels/index', [
            'channels' => Channel::query()
                ->orderBy('name')
                ->get(['id', 'provider', 'name', 'avatar', 'status', 'token_expires_at']),
            'providers' => collect(Platform::cases())
                ->map(fn (Platform $p) => ['value' => $p->value, 'label' => $p->name])
                ->values(),
            'canManage' => $this->canManage($request),
            'fake' => config('social.driver') === 'fake',
            'status' => $request->session()->get('status'),
        ]);
    }

    public function connect(Request $request, Platform $provider, SocialProviderManager $providers): HttpResponse
    {
        abort_unless($this->canManage($request), 403);

        $state = Str::random(40);
        $request->session()->put('channel_oauth_state', [
            'state' => $state,
            'provider' => $provider->value,
            'workspace_id' => app(CurrentWorkspace::class)->id(),
        ]);

        return Inertia::location($providers->for($provider)->authorizeUrl($state));
    }

    public function callback(Request $request, Platform $provider, SocialProviderManager $providers): RedirectResponse
    {
        abort_unless($this->canManage($request), 403);

        $expected = $request->session()->pull('channel_oauth_state');

        abort_unless(
            is_array($expected)
            && hash_equals((string) $expected['state'], (string) $request->query('state'))
            && $expected['provider'] === $provider->value
            && $expected['workspace_id'] === app(CurrentWorkspace::class)->id(),
            403,
            'Invalid OAuth state.',
        );

        try {
            $account = $providers->for($provider)->handleCallback($request->query());
        } catch (InvalidArgumentException) {
            abort(422, 'Could not connect the channel.');
        }

        $channel = Channel::updateOrCreate(
            ['provider' => $provider, 'external_id' => $account->externalId],
            [
                'name' => $account->name,
                'avatar' => $account->avatar,
                'access_token' => $account->accessToken,
                'refresh_token' => $account->refreshToken,
                'token_expires_at' => $account->expiresAt,
                'status' => ChannelStatus::Active,
            ],
        );

        return redirect()->route('channels.index')->with('status', "Connected {$channel->name}.");
    }

    protected function canManage(Request $request): bool
    {
        $workspace = app(CurrentWorkspace::class)->get();
        $role = $workspace === null ? null : $request->user()->roleIn($workspace);

        return in_array($role, [WorkspaceRole::Owner, WorkspaceRole::Admin], true);
    }
}
