<?php

namespace App\Services\Plans;

use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Illuminate\Validation\ValidationException;

/**
 * Everything a workspace's plan allows, read from config/plans.php.
 * (Channel limits and AI credits will live here too.)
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
     * Members other than the workspace owner (any role, so promoting someone
     * to owner does not free a seat).
     */
    public function membersUsingSeats(Workspace $workspace): int
    {
        return $workspace->users()->whereKeyNot($workspace->owner_id)->count();
    }

    /**
     * Members using a seat plus pending (unexpired) invitations of any role.
     */
    public function seatsUsed(Workspace $workspace, ?string $exceptEmail = null): int
    {
        $pending = WorkspaceInvitation::acrossWorkspaces()
            ->where('workspace_id', $workspace->id)
            ->pending()
            ->when($exceptEmail !== null, fn ($q) => $q->where('email', '!=', WorkspaceInvitation::normalizeEmail($exceptEmail)))
            ->count();

        return $this->membersUsingSeats($workspace) + $pending;
    }

    /**
     * Can one more invitation be sent? A re-invite of $email replaces its
     * pending invitation, so that one is not counted.
     */
    public function canInvite(Workspace $workspace, ?string $email = null): bool
    {
        $max = $this->maxMembers($workspace);

        return $max === null || $this->seatsUsed($workspace, $email) < $max;
    }

    /**
     * @throws ValidationException
     */
    public function assertCanInvite(Workspace $workspace, ?string $email = null): void
    {
        if (! $this->canInvite($workspace, $email)) {
            throw ValidationException::withMessages(['email' => $this->seatLimitMessage($workspace)]);
        }
    }

    /**
     * Can one more member join right now? (Pending invitations don't count:
     * the one being accepted must not block itself.)
     */
    public function canAddMember(Workspace $workspace): bool
    {
        $max = $this->maxMembers($workspace);

        return $max === null || $this->membersUsingSeats($workspace) < $max;
    }

    public function seatLimitMessage(Workspace $workspace): string
    {
        $max = (int) $this->maxMembers($workspace);

        return "Your plan allows {$max} ".($max === 1 ? 'member' : 'members').'. Upgrade to invite more.';
    }
}
