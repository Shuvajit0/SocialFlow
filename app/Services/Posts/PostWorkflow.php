<?php

namespace App\Services\Posts;

use App\Enums\PostStatus;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ApprovalSettings;

/**
 * Decides the status a composer action leads to.
 *
 * draft -> draft. Schedule / publish now / queue -> scheduled, or
 * pending_approval when the workspace requires approval for this user and
 * these channels (docs/PLAN.md, "Team, roles and approval workflow"). Every
 * save goes through here, so editing an approved (scheduled) post sends it
 * back for approval.
 */
class PostWorkflow
{
    public const ACTION_DRAFT = 'draft';

    public const ACTION_SCHEDULE = 'schedule';

    public const ACTION_PUBLISH_NOW = 'publish_now';

    /** Schedule at each channel's next free queue slot (QueueScheduler). */
    public const ACTION_QUEUE = 'queue';

    /** @var array<int, string> */
    public const ACTIONS = [self::ACTION_DRAFT, self::ACTION_SCHEDULE, self::ACTION_PUBLISH_NOW, self::ACTION_QUEUE];

    /**
     * @param  array<int, int>  $channelIds  the post's channels after this save
     */
    public function statusFor(string $action, Workspace $workspace, User $user, array $channelIds): PostStatus
    {
        return match ($action) {
            self::ACTION_DRAFT => PostStatus::Draft,
            self::ACTION_SCHEDULE, self::ACTION_PUBLISH_NOW, self::ACTION_QUEUE => $this->requiresApproval($workspace, $user, $channelIds)
                ? PostStatus::PendingApproval
                : PostStatus::Scheduled,
        };
    }

    /**
     * @param  array<int, int>  $channelIds
     */
    public function requiresApproval(Workspace $workspace, User $user, array $channelIds): bool
    {
        return ApprovalSettings::fromWorkspace($workspace)->coversChannels($channelIds)
            && $this->appliesToUser($workspace, $user);
    }

    /**
     * Is approval on and does it apply to this user (on at least some channels)?
     */
    public function appliesToUser(Workspace $workspace, User $user): bool
    {
        $settings = ApprovalSettings::fromWorkspace($workspace);

        if (! $settings->required) {
            return false;
        }

        $role = $user->roleIn($workspace);

        return ! ($settings->adminsBypass && in_array($role, [WorkspaceRole::Owner, WorkspaceRole::Admin], true));
    }
}
