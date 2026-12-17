<?php

namespace App\Http\Presenters;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Ai\AiCredits;
use App\Services\Plans\PlanLimits;
use App\Support\AiSettings;
use Illuminate\Support\Facades\Gate;

/**
 * AI state for the composer and workspace settings. `remaining` is never
 * negative (AiCredits::remaining()).
 */
class AiPresenter
{
    public function __construct(protected AiCredits $credits, protected PlanLimits $limits) {}

    /**
     * @return array{enabled: bool, can_use: bool, credits: array<string, mixed>, upgrade_url: string|null, message: string|null}
     */
    public function composer(User $user, Workspace $workspace): array
    {
        $enabled = AiSettings::fromWorkspace($workspace)->enabled
            && Gate::forUser($user)->allows('editContent', $workspace);
        $credits = $this->credits->summary($workspace);

        return [
            'enabled' => $enabled,
            'can_use' => $enabled && $credits['remaining'] > 0,
            'credits' => $credits,
            'upgrade_url' => $this->limits->upgradeUrlFor($user, $workspace),
            'message' => $credits['remaining'] > 0 ? null : $this->limits->aiCreditsMessage(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(User $user, Workspace $workspace): array
    {
        return [
            'name' => $workspace->plan,
            'credits' => $this->credits->summary($workspace),
            'upgrade_url' => $this->limits->upgradeUrlFor($user, $workspace),
        ];
    }
}
