<?php

namespace App\Ai\Tools;

use App\Models\AgentRun;
use App\Services\Analytics\AnalyticsDashboard;
use App\Services\Analytics\DateRange;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * Recent performance: totals and the top posts of the last N days.
 */
class GetAnalytics extends AgentTool
{
    public function __construct(protected AnalyticsDashboard $dashboard) {}

    public function name(): string
    {
        return 'get_analytics';
    }

    public function description(): string
    {
        return 'Recent post performance of the workspace: reach, engagement rate and the top posts of the last N days (7 to 90, default 30).';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'days' => $schema->integer()->min(7)->max(90),
        ];
    }

    public function execute(array $input, AgentRun $run): array
    {
        $days = max(7, min(90, $this->int($input, 'days', 30)));
        $data = $this->dashboard->build(DateRange::forDays($days, $run->user?->timezone ?: 'UTC'));

        return [
            'days' => $days,
            'posts' => $data['posts'],
            'reach' => $data['kpis']['reach']['value'] ?? null,
            'engagement_rate' => $data['kpis']['engagement_rate']['value'] ?? null,
            'top_posts' => array_map(fn (array $p) => [
                'platform' => $p['platform'],
                'excerpt' => $p['excerpt'],
                'engagement_rate' => $p['engagement_rate'] === null ? null : round($p['engagement_rate'], 4),
                'reach' => $p['reach'],
                'published_at' => $p['published_at'],
            ], $data['top_posts']),
            'platforms' => array_map(fn (array $p) => [
                'platform' => $p['platform'],
                'posts' => $p['posts'],
                'engagement_rate' => $p['engagement_rate'] === null ? null : round($p['engagement_rate'], 4),
            ], $data['platforms']),
        ];
    }
}
