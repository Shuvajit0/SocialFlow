<?php

namespace App\Services\Reports;

use App\Models\PostTarget;
use App\Services\Analytics\AnalyticsDashboard;
use App\Services\Analytics\DateRange;
use App\Services\Analytics\MetricMath;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Post-level CSV of a dashboard period: one row per published target, with
 * the same rules as the dashboard (AnalyticsDashboard::targetsQuery(): no
 * drafts; latest snapshot as of the period's `now`).
 *
 * Streamed: targets are read in chunks (oldest first) and written straight to the output,
 * so the file is never held in memory. Starts with a UTF-8 BOM so Excel
 * opens Bangla (and every other non-Latin script) correctly.
 */
class PostCsvExporter
{
    public const BOM = "\xEF\xBB\xBF";

    public const HEADER = ['Published at', 'Channel', 'Platform', 'Content', 'Reach', 'Impressions', 'Engagements', 'Engagement rate', 'URL'];

    public const CHUNK = 500;

    public const EXCERPT = 200;

    public function __construct(protected AnalyticsDashboard $dashboard) {}

    /**
     * Write the whole CSV to `$out` (a stream resource).
     *
     * @param  resource  $out
     */
    public function write($out, DateRange $range, ?int $channelId): void
    {
        fwrite($out, self::BOM);
        fputcsv($out, self::HEADER, escape: '');

        $this->dashboard->targetsQuery($range->start, $range->end, $channelId)
            ->orderBy('published_at')
            ->orderBy('id')
            ->chunk(self::CHUNK, function (Collection $targets) use ($out, $range): void {
                /** @var Collection<int, PostTarget> $targets */
                $rows = $this->dashboard->withMetrics($targets, $range->now);

                foreach ($rows as $row) {
                    fputcsv($out, $this->line($row, $range->timezone), escape: '');
                }
            });
    }

    /**
     * @param  array{target: PostTarget, likes: int, comments: int, shares: int, reach: int, impressions: int}  $row
     * @return array<int, string|int>
     */
    protected function line(array $row, string $timezone): array
    {
        $target = $row['target'];
        $engagements = $row['likes'] + $row['comments'] + $row['shares'];
        $rate = MetricMath::engagementRate($row['likes'], $row['comments'], $row['shares'], $row['reach']);
        $content = Str::limit(trim((string) preg_replace('/\s+/u', ' ', $target->content())), self::EXCERPT);

        return [
            $target->published_at === null ? '' : CarbonImmutable::instance($target->published_at)->setTimezone($timezone)->format('Y-m-d H:i'),
            CsvSafe::cell($target->channel->name),
            CsvSafe::cell($target->channel->provider->label()),
            CsvSafe::cell($content),
            $row['reach'],
            $row['impressions'],
            $engagements,
            $rate === null ? '' : number_format($rate * 100, 2, '.', '').'%',
            CsvSafe::cell($target->url),
        ];
    }

    public function fileName(string $workspaceSlug, DateRange $range): string
    {
        $period = $range->toArray();

        return "{$workspaceSlug}-posts-{$period['start']}-{$period['end']}.csv";
    }
}
