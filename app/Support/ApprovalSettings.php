<?php

namespace App\Support;

use App\Models\Workspace;

/**
 * The workspace's approval settings, stored in `workspaces.settings.approval`.
 *
 * - required: posts need an approver's OK before they are scheduled.
 * - channelIds: only posts on these channels need approval; empty = every channel.
 * - adminsBypass: owners and admins schedule without approval.
 * - allowSelfApproval: the person who submitted a post may approve it too.
 */
final readonly class ApprovalSettings
{
    /**
     * @param  array<int, int>  $channelIds
     */
    public function __construct(
        public bool $required = false,
        public array $channelIds = [],
        public bool $adminsBypass = true,
        public bool $allowSelfApproval = false,
    ) {}

    public static function fromWorkspace(Workspace $workspace): self
    {
        $data = (array) (($workspace->settings ?? [])['approval'] ?? []);

        return new self(
            required: (bool) ($data['required'] ?? false),
            channelIds: array_values(array_map('intval', (array) ($data['channel_ids'] ?? []))),
            adminsBypass: (bool) ($data['admins_bypass'] ?? true),
            allowSelfApproval: (bool) ($data['allow_self_approval'] ?? false),
        );
    }

    /**
     * Does a post on these channels need approval (ignoring who wrote it)?
     *
     * @param  array<int, int>  $channelIds
     */
    public function coversChannels(array $channelIds): bool
    {
        if (! $this->required) {
            return false;
        }

        return $this->channelIds === [] || array_intersect($this->channelIds, $channelIds) !== [];
    }

    /**
     * @return array{required: bool, channel_ids: array<int, int>, admins_bypass: bool, allow_self_approval: bool}
     */
    public function toArray(): array
    {
        return [
            'required' => $this->required,
            'channel_ids' => $this->channelIds,
            'admins_bypass' => $this->adminsBypass,
            'allow_self_approval' => $this->allowSelfApproval,
        ];
    }

    public function saveTo(Workspace $workspace): void
    {
        $workspace->settings = [...($workspace->settings ?? []), 'approval' => $this->toArray()];
        $workspace->save();
    }
}
