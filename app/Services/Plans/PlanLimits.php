<?php

namespace App\Services\Plans;

use App\Enums\MetricCheckpoint;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Everything a workspace's plan allows, read from config/plans.php.
 * (Channel limits will live here too.)
 *
 * Metrics sync frequency: metricCheckpoints() and channelSyncEveryDays().
 * Reports: scheduledReports() and reportPoweredBy().
 * AI credits per month: aiTextCredits() and aiImageCredits().
 */
class PlanLimits
{
    /**
     * @return array<string, mixed>
     */
    public function plan(Workspace $workspace): array
    {
        $plans = (array) config('plans.plans', []);

        return $plans[$workspace->plan] ?? $plans[config('plans.default', 'free')] ?? [];
    }

    /**
     * Snapshots taken after a post on this platform is published.
     *
     * @return array<int, MetricCheckpoint>
     */
    public function metricCheckpoints(Workspace $workspace, SocialProvider $platform): array
    {
        $metrics = (array) ($this->plan($workspace)['metrics'] ?? []);
        $values = $metrics['platform_post_checkpoints'][$platform->value] ?? $metrics['post_checkpoints'] ?? [];

        return array_values(array_filter(array_map(
            fn (mixed $value) => is_string($value) ? MetricCheckpoint::tryFrom($value) : null,
            (array) $values,
        )));
    }

    /**
     * How often (in days) the channel's followers are read; null = never.
     */
    public function channelSyncEveryDays(Workspace $workspace, SocialProvider $platform): ?int
    {
        $metrics = (array) ($this->plan($workspace)['metrics'] ?? []);
        $overrides = (array) ($metrics['platform_channel_sync_every_days'] ?? []);
        $days = array_key_exists($platform->value, $overrides)
            ? $overrides[$platform->value]
            : ($metrics['channel_sync_every_days'] ?? null);

        return $days === null ? null : max(1, (int) $days);
    }

    /**
     * May the workspace send the weekly / monthly report email?
     */
    public function scheduledReports(Workspace $workspace): bool
    {
        return (bool) (((array) ($this->plan($workspace)['reports'] ?? []))['scheduled'] ?? false);
    }

    public function scheduledReportsMessage(): string
    {
        return 'Scheduled report emails are available on the Pro and Agency plans. Upgrade to send them automatically.';
    }

    /**
     * Does the PDF report carry the "Made with SocialFlow" footer link?
     */
    public function reportPoweredBy(Workspace $workspace): bool
    {
        return (bool) (((array) ($this->plan($workspace)['reports'] ?? []))['powered_by'] ?? false);
    }

    /**
     * Text AI credits per month (composer helper, later Agent mode).
     */
    public function aiTextCredits(Workspace $workspace): int
    {
        return max(0, (int) (((array) ($this->plan($workspace)['ai'] ?? []))['text_credits'] ?? 0));
    }

    /**
     * Image AI credits per month (image generation is not built yet).
     */
    public function aiImageCredits(Workspace $workspace): int
    {
        return max(0, (int) (((array) ($this->plan($workspace)['ai'] ?? []))['image_credits'] ?? 0));
    }

    /**
     * Agent mode (docs/PLAN.md, "Agent mode") is part of the plan.
     */
    public function agentEnabled(Workspace $workspace): bool
    {
        return (bool) (((array) ($this->plan($workspace)['agent'] ?? []))['enabled'] ?? false);
    }

    /**
     * Tokens one agent run may use; falls back to config('agent.token_budget').
     */
    public function agentTokenBudget(Workspace $workspace): int
    {
        $budget = ((array) ($this->plan($workspace)['agent'] ?? []))['token_budget'] ?? null;

        return max(0, (int) ($budget ?: config('agent.token_budget', 40000)));
    }

    public function agentMessage(): string
    {
        return 'Agent mode is not part of your plan. Upgrade to let the agent draft posts for you.';
    }

    public function aiCreditsMessage(): string
    {
        return "You've used all of this month's AI credits. Upgrade your plan for more; scheduled posts keep publishing as usual.";
    }

    public function upgradeUrl(): string
    {
        return (string) config('plans.upgrade_url', '/billing');
    }

    /**
     * The upgrade link for this user: only the billing owner can open the
     * billing page, so everyone else gets null (the UI asks them to contact
     * the owner instead of linking to a 403).
     */
    public function upgradeUrlFor(?User $user, Workspace $workspace): ?string
    {
        return $user !== null && Gate::forUser($user)->allows('manageBilling', $workspace) ? $this->upgradeUrl() : null;
    }

    /**
     * Seats besides the workspace owner; null = unlimited.
     */
    public function maxMembers(Workspace $workspace): ?int
    {
        $plan = $this->plan($workspace);

        if (! array_key_exists('max_members', $plan)) {
            return 0;
        }

        return $plan['max_members'] === null ? null : (int) $plan['max_members'];
    }

    /**
     * Client (guest) members allowed; null = unlimited. Clients never use a seat.
     */
    public function maxClients(Workspace $workspace): ?int
    {
        $plan = $this->plan($workspace);

        if (! array_key_exists('max_clients', $plan)) {
            return 0;
        }

        return $plan['max_clients'] === null ? null : (int) $plan['max_clients'];
    }

    /**
     * Members other than the workspace owner and clients (any other role, so
     * promoting someone to owner does not free a seat).
     */
    public function membersUsingSeats(Workspace $workspace): int
    {
        return $workspace->users()
            ->whereKeyNot($workspace->owner_id)
            ->wherePivot('role', '!=', WorkspaceRole::Client->value)
            ->count();
    }

    public function clientMembers(Workspace $workspace): int
    {
        return $workspace->users()
            ->whereKeyNot($workspace->owner_id)
            ->wherePivot('role', WorkspaceRole::Client->value)
            ->count();
    }

    /**
     * Members using a seat plus pending (unexpired) non-client invitations.
     */
    public function seatsUsed(Workspace $workspace, ?string $exceptEmail = null): int
    {
        return $this->membersUsingSeats($workspace) + $this->pendingInvitations($workspace, false, $exceptEmail);
    }

    /**
     * Client members plus pending client invitations.
     */
    public function clientsUsed(Workspace $workspace, ?string $exceptEmail = null): int
    {
        return $this->clientMembers($workspace) + $this->pendingInvitations($workspace, true, $exceptEmail);
    }

    /**
     * Can one more invitation for this role be sent? A re-invite of $email
     * replaces its pending invitation, so that one is not counted.
     */
    public function canInvite(Workspace $workspace, ?string $email = null, WorkspaceRole $role = WorkspaceRole::Editor): bool
    {
        if ($role === WorkspaceRole::Client) {
            $max = $this->maxClients($workspace);

            return $max === null || $this->clientsUsed($workspace, $email) < $max;
        }

        $max = $this->maxMembers($workspace);

        return $max === null || $this->seatsUsed($workspace, $email) < $max;
    }

    /**
     * @throws ValidationException
     */
    public function assertCanInvite(Workspace $workspace, ?string $email = null, WorkspaceRole $role = WorkspaceRole::Editor): void
    {
        if (! $this->canInvite($workspace, $email, $role)) {
            throw ValidationException::withMessages(['email' => $this->limitMessage($workspace, $role)]);
        }
    }

    /**
     * Can one more member of this role join right now? (Pending invitations
     * don't count: the one being accepted must not block itself.)
     */
    public function canAddMember(Workspace $workspace, WorkspaceRole $role = WorkspaceRole::Editor): bool
    {
        if ($role === WorkspaceRole::Client) {
            $max = $this->maxClients($workspace);

            return $max === null || $this->clientMembers($workspace) < $max;
        }

        $max = $this->maxMembers($workspace);

        return $max === null || $this->membersUsingSeats($workspace) < $max;
    }

    public function limitMessage(Workspace $workspace, WorkspaceRole $role): string
    {
        return $role === WorkspaceRole::Client ? $this->clientLimitMessage($workspace) : $this->seatLimitMessage($workspace);
    }

    public function clientLimitMessage(Workspace $workspace): string
    {
        $max = (int) $this->maxClients($workspace);

        return "Your plan allows {$max} ".($max === 1 ? 'client' : 'clients').'. Upgrade to invite more.';
    }

    protected function pendingInvitations(Workspace $workspace, bool $clients, ?string $exceptEmail): int
    {
        return WorkspaceInvitation::acrossWorkspaces()
            ->where('workspace_id', $workspace->id)
            ->pending()
            ->where('role', $clients ? '=' : '!=', WorkspaceRole::Client->value)
            ->when($exceptEmail !== null, fn ($q) => $q->where('email', '!=', WorkspaceInvitation::normalizeEmail($exceptEmail)))
            ->count();
    }

    public function seatLimitMessage(Workspace $workspace): string
    {
        $max = (int) $this->maxMembers($workspace);

        return "Your plan allows {$max} ".($max === 1 ? 'member' : 'members').'. Upgrade to invite more.';
    }
}
