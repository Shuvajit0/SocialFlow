<?php

namespace App\Services\Reports;

use App\Models\Channel;
use App\Models\Workspace;
use App\Services\Analytics\AnalyticsDashboard;
use App\Services\Analytics\DateRange;
use App\Services\Analytics\PostInsights;
use App\Services\Plans\PlanLimits;
use App\Support\ReportBranding;
use Carbon\CarbonImmutable;

/**
 * Everything the PDF report shows, from the same services as the dashboard
 * (same rules: fair previous-period comparison, aggregate rates, no drafts).
 * Call with the report's workspace as the current one.
 */
class ReportData
{
    public function __construct(
        protected AnalyticsDashboard $dashboard,
        protected PostInsights $insights,
        protected PlanLimits $limits,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Workspace $workspace, DateRange $range, ?Channel $channel = null): array
    {
        $analytics = $this->dashboard->build($range, $channel);
        $insights = $this->insights->build($range->timezone, $channel?->id, null, $range->now);
        $period = $range->toArray();

        return [
            'workspace' => [
                'name' => $workspace->name,
                'initials' => ReportBranding::initials($workspace->name),
                'logo' => ReportBranding::logoDataUri($workspace),
            ],
            'channel' => $channel === null ? null : ['name' => $channel->name, 'platform' => $channel->provider->label()],
            'period' => [
                'label' => $this->label($period['start'], $period['end']),
                'previous_label' => $this->label($period['previous_start'], $period['previous_end']),
                'timezone' => $range->timezone,
            ],
            'generated_at' => CarbonImmutable::now()->setTimezone($range->timezone)->format('M j, Y H:i'),
            'kpis' => $analytics['kpis'],
            'posts' => $analytics['posts'],
            'series' => $analytics['series'],
            'top_posts' => $analytics['top_posts'],
            'platforms' => $analytics['platforms'],
            'insights' => [
                'days' => $insights['days'],
                'posts' => $insights['posts'],
                'heatmap' => $insights['heatmap'],
                'min_rate' => $insights['min_rate'],
                'max_rate' => $insights['max_rate'],
                'best_times' => $insights['best_times'],
                'content_types' => $insights['content_types'],
            ],
            'powered_by' => $this->limits->reportPoweredBy($workspace),
            'app_name' => (string) config('app.name', 'SocialFlow'),
            'app_url' => (string) config('app.url'),
        ];
    }

    /**
     * Every string in the data (for picking fonts).
     *
     * @param  array<string, mixed>  $data
     */
    public static function text(array $data): string
    {
        $text = '';
        array_walk_recursive($data, function (mixed $value, int|string $key) use (&$text): void {
            if (is_string($value) && $key !== 'logo') {
                $text .= $value;
            }
        });

        return $text;
    }

    protected function label(string $start, string $end): string
    {
        $s = CarbonImmutable::parse($start);
        $e = CarbonImmutable::parse($end);

        return $s->year === $e->year
            ? $s->format('M j').' – '.$e->format('M j, Y')
            : $s->format('M j, Y').' – '.$e->format('M j, Y');
    }
}
