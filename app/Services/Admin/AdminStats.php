<?php

namespace App\Services\Admin;

use App\Enums\PostTargetStatus;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Ai\AiCredits;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

/**
 * The super-admin dashboard numbers, across every workspace.
 */
class AdminStats
{
    public function __construct(protected AiCredits $credits) {}

    /**
     * @return array<string, mixed>
     */
    public function dashboard(): array
    {
        $today = now()->startOfDay();
        $since30 = now()->subDays(30);

        $plans = Workspace::query()
            ->selectRaw('plan, count(*) as aggregate')
            ->groupBy('plan')
            ->pluck('aggregate', 'plan')
            ->map(fn ($count) => (int) $count);

        $activeByPost = Post::acrossWorkspaces()->where('created_at', '>=', $since30)->distinct()->pluck('workspace_id');
        $activeByLogin = DB::table('workspace_user')
            ->join('users', 'users.id', '=', 'workspace_user.user_id')
            ->where('users.last_login_at', '>=', $since30)
            ->distinct()
            ->pluck('workspace_user.workspace_id');

        return [
            'signups' => [
                'days7' => User::query()->where('created_at', '>=', now()->subDays(7))->count(),
                'days30' => User::query()->where('created_at', '>=', $since30)->count(),
            ],
            'workspaces' => [
                'total' => (int) $plans->sum(),
                'active30' => $activeByPost->merge($activeByLogin)->unique()->count(),
                'byPlan' => collect(array_keys((array) config('plans.plans', [])))
                    ->mapWithKeys(fn (string $plan) => [$plan => (int) ($plans[$plan] ?? 0)])
                    ->all(),
                'trials' => Workspace::query()->where('trial_ends_at', '>', now())->count(),
                'overrides' => Workspace::query()->whereNotNull('plan_override')->where('plan_override_ends_at', '>', now())->count(),
                'suspended' => Workspace::query()->whereNotNull('suspended_at')->count(),
            ],
            'today' => [
                'published' => PostTarget::acrossWorkspaces()->where('status', PostTargetStatus::Published)->where('published_at', '>=', $today)->count(),
                'failed' => PostTarget::acrossWorkspaces()->where('status', PostTargetStatus::Failed)->where('updated_at', '>=', $today)->count(),
                'unknown' => PostTarget::acrossWorkspaces()->where('status', PostTargetStatus::Unknown)->where('updated_at', '>=', $today)->count(),
            ],
            'aiCredits' => [
                'used' => (int) DB::table('ai_credit_balances')->whereDate('period_start', $this->credits->periodStart()->toDateString())->sum('text_credits_used'),
                'bonus' => (int) DB::table('ai_credit_balances')->whereDate('period_start', $this->credits->periodStart()->toDateString())->sum('text_credits_bonus'),
            ],
            'queues' => $this->queues(),
        ];
    }

    /**
     * Jobs waiting per Horizon queue; size null when the connection is down.
     *
     * @return array<int, array{queue: string, connection: string, size: int|null}>
     */
    public function queues(): array
    {
        $rows = [];
        $down = [];

        foreach ((array) config('horizon.defaults', []) as $supervisor) {
            $connection = (string) ($supervisor['connection'] ?? 'redis');

            foreach ((array) ($supervisor['queue'] ?? []) as $queue) {
                $size = null;

                if (! isset($down[$connection])) {
                    try {
                        $size = Queue::connection($connection)->size((string) $queue);
                    } catch (Throwable) {
                        $down[$connection] = true;
                    }
                }

                $rows[] = ['queue' => (string) $queue, 'connection' => $connection, 'size' => $size];
            }
        }

        return $rows;
    }
}
