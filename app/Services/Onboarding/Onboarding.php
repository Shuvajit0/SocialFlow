<?php

namespace App\Services\Onboarding;

use App\Models\BrandProfile;
use App\Models\Channel;
use App\Models\Post;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * The new-workspace checklist on the dashboard (docs/PLAN.md, "Onboarding").
 *
 * Progress lives in `workspaces.onboarding`:
 * {"steps": {"channel": "<ISO time>", ...}, "skipped": {"brand": "..."}, "dismissed_at": "..."}.
 *
 * Ticks are sticky: a step is detected from the data (a channel exists, a
 * post exists...) and its time saved the first time it is seen, so deleting
 * that channel later does not untick it. Every write happens under a lock on
 * the workspace row, so concurrent requests can't drop each other's keys.
 */
class Onboarding
{
    public const WORKSPACE = 'workspace';

    public const CHANNEL = 'channel';

    public const BRAND = 'brand';

    public const POST = 'post';

    public const INVITE = 'invite';

    /** Display order. */
    public const STEPS = [self::WORKSPACE, self::CHANNEL, self::BRAND, self::POST, self::INVITE];

    /** Steps that can be skipped. */
    public const OPTIONAL = [self::BRAND, self::INVITE];

    /**
     * The checklist, after saving any newly detected step.
     *
     * @return array{steps: array<int, array{key: string, optional: bool, done: bool, skipped: bool}>, done: int, total: int, completed: bool, dismissed: bool}
     */
    public function state(Workspace $workspace): array
    {
        $data = $this->sync($workspace);

        $steps = array_map(fn (string $key) => [
            'key' => $key,
            'optional' => in_array($key, self::OPTIONAL, true),
            'done' => isset($data['steps'][$key]),
            'skipped' => ! isset($data['steps'][$key]) && isset($data['skipped'][$key]),
        ], self::STEPS);

        $finished = array_filter($steps, fn (array $s) => $s['done'] || $s['skipped']);

        return [
            'steps' => $steps,
            'done' => count(array_filter($steps, fn (array $s) => $s['done'])),
            'total' => count($steps),
            'completed' => count($finished) === count($steps),
            'dismissed' => isset($data['dismissed_at']),
        ];
    }

    /**
     * What the dashboard shows: null when the card is hidden (dismissed or
     * finished) or the user can't act on it (only owners and admins can).
     *
     * @return array<string, mixed>|null
     */
    public function forDashboard(Workspace $workspace, User $user): ?array
    {
        if (Gate::forUser($user)->denies('manageSettings', $workspace)) {
            return null;
        }

        if (isset(($workspace->onboarding ?? [])['dismissed_at'])) {
            return null;
        }

        $state = $this->state($workspace);

        if ($state['completed'] || $state['dismissed']) {
            return null;
        }

        return [
            ...$state,
            'workspace_name' => $workspace->name,
            'timezone' => $user->timezone ?: 'UTC',
        ];
    }

    public function complete(Workspace $workspace, string $step): void
    {
        $this->assertStep($step);

        $this->update($workspace, function (array $data) use ($step): array {
            $data['steps'][$step] ??= now()->toIso8601String();

            return $data;
        });
    }

    public function skip(Workspace $workspace, string $step): void
    {
        if (! in_array($step, self::OPTIONAL, true)) {
            throw new InvalidArgumentException("Step [{$step}] can't be skipped.");
        }

        $this->update($workspace, function (array $data) use ($step): array {
            $data['skipped'][$step] ??= now()->toIso8601String();

            return $data;
        });
    }

    public function dismiss(Workspace $workspace): void
    {
        $this->update($workspace, function (array $data): array {
            $data['dismissed_at'] ??= now()->toIso8601String();

            return $data;
        });
    }

    /**
     * Steps not done (nor skipped) yet, in order: for the tips email.
     *
     * @return array<int, string>
     */
    public function remaining(Workspace $workspace): array
    {
        return array_values(array_map(
            fn (array $s) => $s['key'],
            array_filter($this->state($workspace)['steps'], fn (array $s) => ! $s['done'] && ! $s['skipped']),
        ));
    }

    /**
     * Saves steps detected from the data, writing only when something new
     * was found.
     *
     * @return array<string, mixed>
     */
    protected function sync(Workspace $workspace): array
    {
        $data = $this->normalize($workspace->onboarding);
        $detected = array_diff($this->detect($workspace), array_keys($data['steps']));

        if ($detected === []) {
            return $data;
        }

        return $this->update($workspace, function (array $data) use ($detected): array {
            foreach ($detected as $step) {
                $data['steps'][$step] ??= now()->toIso8601String();
            }

            return $data;
        });
    }

    /**
     * Steps whose data exists now. Queries name the workspace explicitly, so
     * this also works outside a request (the tips email command).
     *
     * @return array<int, string>
     */
    protected function detect(Workspace $workspace): array
    {
        $id = $workspace->id;
        $steps = [];

        if (Channel::acrossWorkspaces()->where('workspace_id', $id)->exists()) {
            $steps[] = self::CHANNEL;
        }

        $brand = BrandProfile::acrossWorkspaces()->where('workspace_id', $id)->first();

        if ($brand !== null && ! $brand->isEmpty()) {
            $steps[] = self::BRAND;
        }

        if (Post::acrossWorkspaces()->where('workspace_id', $id)->exists()) {
            $steps[] = self::POST;
        }

        $members = DB::table('workspace_user')->where('workspace_id', $id)->count();

        if ($members > 1 || WorkspaceInvitation::acrossWorkspaces()->where('workspace_id', $id)->pending()->exists()) {
            $steps[] = self::INVITE;
        }

        return $steps;
    }

    /**
     * @param  callable(array<string, mixed>): array<string, mixed>  $change
     * @return array<string, mixed>
     */
    protected function update(Workspace $workspace, callable $change): array
    {
        return DB::transaction(function () use ($workspace, $change): array {
            $locked = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            $data = $change($this->normalize($locked->onboarding));

            $locked->forceFill(['onboarding' => $data])->save();
            $workspace->setAttribute('onboarding', $data);
            $workspace->syncOriginalAttribute('onboarding');

            return $data;
        });
    }

    /**
     * @return array{steps: array<string, string>, skipped: array<string, string>, dismissed_at?: string}
     */
    protected function normalize(mixed $value): array
    {
        $data = is_array($value) ? $value : [];

        $clean = [
            'steps' => array_intersect_key((array) ($data['steps'] ?? []), array_flip(self::STEPS)),
            'skipped' => array_intersect_key((array) ($data['skipped'] ?? []), array_flip(self::OPTIONAL)),
        ];

        if (isset($data['dismissed_at']) && is_string($data['dismissed_at'])) {
            $clean['dismissed_at'] = $data['dismissed_at'];
        }

        return $clean;
    }

    protected function assertStep(string $step): void
    {
        if (! in_array($step, self::STEPS, true)) {
            throw new InvalidArgumentException("Unknown onboarding step [{$step}].");
        }
    }
}
