<?php

namespace App\Services\Posts;

use App\Enums\PostStatus;
use App\Models\Channel;
use App\Models\PostTarget;
use App\Models\TimeSlot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Buffer-style queue: finds a channel's next free weekly time slot.
 *
 * - Slots are wall-clock times in their own timezone. The result is that
 *   instant, expressed in the slot's timezone (call ->utc() to store it).
 * - A local time that does not exist (DST spring-forward gap, e.g. 02:30 in
 *   America/New_York on the March change day) is skipped for that day. On the
 *   fall-back day an ambiguous time resolves to its first occurrence.
 * - A slot is taken when a post that will publish (anything but draft or
 *   failed) already targets this channel at exactly that time: one post per
 *   slot, never two posts at once on one channel.
 */
class QueueScheduler
{
    /** How far ahead to look for a free slot. */
    public const HORIZON_DAYS = 56;

    /**
     * @param  array<int, CarbonImmutable>  $reserved  UTC times to treat as taken
     */
    public function nextSlot(Channel $channel, array $reserved = [], ?int $ignorePostId = null): ?CarbonImmutable
    {
        $now = CarbonImmutable::now('UTC');
        $until = $now->addDays(self::HORIZON_DAYS + 1);

        $taken = $this->takenTimes($channel, $now, $until, $ignorePostId);

        foreach ($reserved as $time) {
            $taken[$time->utc()->format('Y-m-d H:i:s')] = true;
        }

        return $this->candidates($channel, $now)
            ->first(fn (CarbonImmutable $at) => ! isset($taken[$at->utc()->format('Y-m-d H:i:s')]));
    }

    /**
     * Every slot occurrence after $now within the horizon, ascending (each in
     * its slot's timezone).
     *
     * @return Collection<int, CarbonImmutable>
     */
    public function candidates(Channel $channel, CarbonImmutable $now): Collection
    {
        $slots = TimeSlot::acrossWorkspaces()->where('channel_id', $channel->getKey())->get();
        $times = [];

        foreach ($slots as $slot) {
            $day = $now->setTimezone($slot->timezone)->startOfDay();

            for ($i = 0; $i <= self::HORIZON_DAYS; $i++) {
                $date = $day->addDays($i);

                if ($date->dayOfWeek !== $slot->day_of_week) {
                    continue;
                }

                $wall = $date->format('Y-m-d').' '.$slot->time;
                $local = CarbonImmutable::createFromFormat('Y-m-d H:i', $wall, $slot->timezone);

                // Non-existent local time (DST gap): PHP moves it forward; skip it.
                if ($local === null || $local->format('Y-m-d H:i') !== $wall) {
                    continue;
                }

                $local = $local->startOfMinute();
                $key = $local->utc()->format('Y-m-d H:i:s');

                if ($local->greaterThan($now) && ! isset($times[$key])) {
                    $times[$key] = $local;
                }
            }
        }

        ksort($times);

        return collect(array_values($times));
    }

    /**
     * @return array<string, true> UTC "Y-m-d H:i:s" => true
     */
    protected function takenTimes(Channel $channel, CarbonImmutable $from, CarbonImmutable $until, ?int $ignorePostId): array
    {
        return PostTarget::acrossWorkspaces()
            ->where('post_targets.channel_id', $channel->getKey())
            ->join('posts', 'posts.id', '=', 'post_targets.post_id')
            ->whereNotIn('posts.status', [PostStatus::Draft->value, PostStatus::Failed->value])
            ->whereBetween('posts.scheduled_at', [$from->format('Y-m-d H:i:s'), $until->format('Y-m-d H:i:s')])
            ->when($ignorePostId, fn ($q, int $id) => $q->where('posts.id', '!=', $id))
            ->pluck('posts.scheduled_at')
            ->mapWithKeys(fn ($at) => [CarbonImmutable::parse($at, 'UTC')->format('Y-m-d H:i:s') => true])
            ->all();
    }
}
