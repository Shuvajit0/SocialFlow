<?php

namespace App\Http\Controllers;

use App\Enums\ChannelStatus;
use App\Enums\SocialProvider as Platform;
use App\Http\Controllers\Concerns\ChecksWorkspaceRole;
use App\Jobs\StoreChannelAvatar;
use App\Models\Channel;
use App\Models\Workspace;
use App\Services\Plans\PlanLimits;
use App\Services\Social\SocialProviderManager;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
    use ChecksWorkspaceRole;

    public function index(Request $request, PlanLimits $limits): Response
    {
        $workspace = app(CurrentWorkspace::class)->get() ?? abort(404);
        $locked = $limits->lockedChannelIds($workspace);

        return Inertia::render('channels/index', [
            'channels' => Channel::query()
                ->orderBy('name')
                ->get(['id', 'provider', 'name', 'avatar_path', 'status', 'token_expires_at'])
                ->map(fn (Channel $c) => [...$c->toArray(), 'avatar_url' => $c->avatarUrl(), 'locked' => in_array($c->id, $locked, true)]),
            'usage' => ['used' => $limits->channelsUsed($workspace), 'limit' => $limits->maxChannels($workspace)],
            'limitMessage' => $limits->canConnectChannel($workspace) ? null : $limits->channelLimitMessage($workspace),
            'upgradeUrl' => $limits->upgradeUrlFor($request->user(), $workspace),
            'providers' => collect(Platform::cases())
                ->map(fn (Platform $p) => ['value' => $p->value, 'label' => $p->name])
                ->values(),
            'canManage' => $this->canManageChannels($request),
            'fake' => config('social.driver') === 'fake',
            'status' => $request->session()->get('status'),
        ]);
    }

    public function connect(Request $request, Platform $provider, SocialProviderManager $providers): HttpResponse
    {
        abort_unless($this->canManageChannels($request), 403);

        $state = Str::random(40);
        $request->session()->put('channel_oauth_state', [
            'state' => $state,
            'provider' => $provider->value,
            'workspace_id' => app(CurrentWorkspace::class)->id(),
        ]);

        return Inertia::location($providers->for($provider)->authorizeUrl($state));
    }

    public function callback(Request $request, Platform $provider, SocialProviderManager $providers, PlanLimits $limits): RedirectResponse
    {
        abort_unless($this->canManageChannels($request), 403);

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

        $channel = DB::transaction(function () use ($provider, $account, $limits): Channel {
            // Serialize connects per workspace, so two callbacks can't both
            // take the last free channel.
            $workspace = Workspace::query()->lockForUpdate()->findOrFail(app(CurrentWorkspace::class)->id());

            $exists = Channel::query()
                ->where('provider', $provider)
                ->where('external_id', $account->externalId)
                ->exists();

            // Reconnecting a channel that is already there never counts.
            if (! $exists && ! $limits->canConnectChannel($workspace)) {
                abort(422, $limits->channelLimitMessage($workspace));
            }

            return Channel::updateOrCreate(
                ['provider' => $provider, 'external_id' => $account->externalId],
                [
                    'name' => $account->name,
                    'avatar_source_url' => $account->avatar,
                    'provider_user_id' => $account->providerUserId,
                    'access_token' => $account->accessToken,
                    'refresh_token' => $account->refreshToken,
                    'token_expires_at' => $account->expiresAt,
                    'status' => ChannelStatus::Active,
                ],
            );
        });

        // Our own copy of the avatar (never hot-linked from the platform's CDN).
        StoreChannelAvatar::dispatch($channel->id);

        return redirect()->route('channels.index')->with('status', "Connected {$channel->name}.");
    }
}
