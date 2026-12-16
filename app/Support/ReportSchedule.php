<?php

namespace App\Support;

use App\Models\Workspace;

/**
 * The workspace's scheduled report email, stored in
 * `workspaces.settings.reports.schedule`.
 *
 * - frequency: off | weekly | monthly.
 * - weekStartsOn: saturday | sunday | monday; null = derived from the
 *   owner's timezone (ReportPeriods::defaultWeekStart()).
 * - recipientIds: workspace members (user ids) who get it. Membership is
 *   re-checked at send time, so a removed member never gets it.
 */
final readonly class ReportSchedule
{
    public const FREQUENCIES = ['off', 'weekly', 'monthly'];

    public const WEEK_STARTS = ['saturday', 'sunday', 'monday'];

    /**
     * @param  array<int, int>  $recipientIds
     */
    public function __construct(
        public string $frequency = 'off',
        public ?string $weekStartsOn = null,
        public array $recipientIds = [],
    ) {}

    public static function fromWorkspace(Workspace $workspace): self
    {
        $data = (array) ((($workspace->settings ?? [])['reports'] ?? [])['schedule'] ?? []);
        $frequency = (string) ($data['frequency'] ?? 'off');
        $weekStart = $data['week_starts_on'] ?? null;

        return new self(
            frequency: in_array($frequency, self::FREQUENCIES, true) ? $frequency : 'off',
            weekStartsOn: in_array($weekStart, self::WEEK_STARTS, true) ? $weekStart : null,
            recipientIds: array_values(array_unique(array_map('intval', (array) ($data['recipient_ids'] ?? [])))),
        );
    }

    public function enabled(): bool
    {
        return $this->frequency !== 'off';
    }

    public function withoutRecipient(int $userId): self
    {
        return new self($this->frequency, $this->weekStartsOn, array_values(array_diff($this->recipientIds, [$userId])));
    }

    /**
     * @return array{frequency: string, week_starts_on: string|null, recipient_ids: array<int, int>}
     */
    public function toArray(): array
    {
        return [
            'frequency' => $this->frequency,
            'week_starts_on' => $this->weekStartsOn,
            'recipient_ids' => $this->recipientIds,
        ];
    }

    /**
     * Call inside a transaction on a row locked for update: other keys in
     * `settings` may change concurrently.
     */
    public function saveTo(Workspace $workspace): void
    {
        $settings = $workspace->settings ?? [];
        $settings['reports'] = [...(array) ($settings['reports'] ?? []), 'schedule' => $this->toArray()];
        $workspace->settings = $settings;
        $workspace->save();
    }
}
