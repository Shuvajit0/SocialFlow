<?php

namespace App\Models;

use App\Enums\ReportKind;
use App\Enums\ReportStatus;
use App\Models\Concerns\BelongsToWorkspace;
use App\Services\Analytics\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * A generated PDF report (manual from the dashboard, or scheduled).
 *
 * @property int $id
 * @property int $workspace_id
 * @property int|null $requested_by
 * @property ReportKind $kind
 * @property string|null $period_key
 * @property array{channel?: int|null, range?: int|null, previous_start?: string}|null $filters
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property Carbon $as_of
 * @property string $timezone
 * @property ReportStatus $status
 * @property string|null $disk
 * @property string|null $path
 * @property string|null $error
 * @property Carbon|null $generated_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Report extends Model
{
    use BelongsToWorkspace;

    // workspace_id is forced by BelongsToWorkspace; everything else is set by code.
    protected $guarded = ['id', 'workspace_id'];

    protected $attributes = [
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'kind' => ReportKind::class,
            'status' => ReportStatus::class,
            'filters' => 'array',
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'as_of' => 'datetime',
            'generated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function channelId(): ?int
    {
        $id = $this->filters['channel'] ?? null;

        return $id === null ? null : (int) $id;
    }

    /**
     * The period exactly as it was when the report was requested.
     */
    public function dateRange(): DateRange
    {
        $tz = $this->timezone;
        $start = CarbonImmutable::instance($this->period_start)->setTimezone($tz);
        $end = CarbonImmutable::instance($this->period_end)->setTimezone($tz);
        $previousStart = isset($this->filters['previous_start'])
            ? CarbonImmutable::parse($this->filters['previous_start'], $tz)
            : $start->subDays((int) round($start->diffInDays($end)));

        return DateRange::between($start, $end, $previousStart, $tz, $this->as_of);
    }

    /**
     * Relative signed link (works with the bell's safePath and, through url(),
     * in mail), valid for reports.link_days.
     */
    public function downloadUrl(bool $absolute = false): string
    {
        $path = URL::temporarySignedRoute(
            'reports.download',
            now()->addDays((int) config('reports.link_days', 7)),
            ['report' => $this->id],
            absolute: false,
        );

        return $absolute ? url($path) : $path;
    }

    public function fileName(): string
    {
        $workspace = Workspace::find($this->workspace_id);
        $start = CarbonImmutable::instance($this->period_start)->setTimezone($this->timezone)->toDateString();
        $end = CarbonImmutable::instance($this->period_end)->setTimezone($this->timezone)->subSecond()->toDateString();

        return ($workspace?->slug ?? 'workspace')."-report-{$start}-{$end}.pdf";
    }
}
