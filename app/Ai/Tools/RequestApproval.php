<?php

namespace App\Ai\Tools;

use App\Models\AgentRun;
use App\Services\Agent\AgentApprovalRequests;
use App\Services\Agent\Exceptions\ToolRefused;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * Tell the approvers about this run's drafts (once per post). Drafts not
 * announced by the end of the run are announced then.
 */
class RequestApproval extends AgentTool
{
    public function __construct(protected AgentApprovalRequests $requests) {}

    public function name(): string
    {
        return 'request_approval';
    }

    public function description(): string
    {
        return 'Notify the approvers about drafts you created in this run. Call it once, after the last draft.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'post_ids' => $schema->array()->items($schema->integer())->max(20),
        ];
    }

    public function execute(array $input, AgentRun $run): array
    {
        $ids = array_map('intval', array_filter((array) ($input['post_ids'] ?? []), 'is_numeric'));
        $announced = $this->requests->announce($run, $ids === [] ? null : $ids);

        if ($ids !== [] && $announced === [] && ! $this->requests->allAnnounced($run, $ids)) {
            throw new ToolRefused('None of these posts are drafts of this run waiting for approval.');
        }

        return ['notified_about' => $announced];
    }
}
