<?php

use App\Enums\PostStatus;
use App\Enums\SocialProvider;
use App\Models\Workspace;
use App\Services\Posts\QueueScheduler;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->workspace = Workspace::factory()->create();
    $this->channel = channelIn($this->workspace, SocialProvider::Facebook);
    $this->scheduler = app(QueueScheduler::class);
});

function nextUtc(QueueScheduler $scheduler, $channel): ?string
{
    return $scheduler->nextSlot($channel)?->utc()->format('Y-m-d H:i');
}

it('finds the next slot in a zone without DST (Asia/Dhaka, UTC+6)', function () {
    // Monday 2027-01-04 06:00 in Dhaka.
    $this->travelTo(CarbonImmutable::parse('2027-01-04 00:00', 'UTC'));
    slotFor($this->channel, 1, '05:00', 'Asia/Dhaka'); // already passed today
    slotFor($this->channel, 1, '09:00', 'Asia/Dhaka');

    $next = $this->scheduler->nextSlot($this->channel);

    expect($next->utc()->format('Y-m-d H:i'))->toBe('2027-01-04 03:00')
        ->and($next->getTimezone()->getName())->toBe('Asia/Dhaka')
        ->and($next->format('H:i'))->toBe('09:00');
});

it('moves a passed slot to next week', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 04:00', 'UTC')); // Mon 10:00 Dhaka
    slotFor($this->channel, 1, '09:00', 'Asia/Dhaka');

    expect(nextUtc($this->scheduler, $this->channel))->toBe('2027-01-11 03:00');
});

it('follows America/New_York across the March DST change', function () {
    slotFor($this->channel, 1, '09:00', 'America/New_York');

    // Monday 2027-03-08: still EST (UTC-5).
    $this->travelTo(CarbonImmutable::parse('2027-03-08 12:00', 'UTC'));
    expect(nextUtc($this->scheduler, $this->channel))->toBe('2027-03-08 14:00');

    // Monday 2027-03-15: EDT (UTC-4) after the 14 March change.
    $this->travelTo(CarbonImmutable::parse('2027-03-15 12:00', 'UTC'));
    expect(nextUtc($this->scheduler, $this->channel))->toBe('2027-03-15 13:00');
});

it('skips a slot that falls in the spring-forward gap', function () {
    // Sunday 2027-03-14 02:30 does not exist in New York.
    $this->travelTo(CarbonImmutable::parse('2027-03-13 12:00', 'UTC'));
    slotFor($this->channel, 0, '02:30', 'America/New_York');

    expect(nextUtc($this->scheduler, $this->channel))->toBe('2027-03-21 06:30');
});

it('uses the first occurrence of an ambiguous fall-back time', function () {
    // Sunday 2027-11-07 01:30 happens twice in New York; the first is EDT.
    $this->travelTo(CarbonImmutable::parse('2027-11-06 12:00', 'UTC'));
    slotFor($this->channel, 0, '01:30', 'America/New_York');

    expect(nextUtc($this->scheduler, $this->channel))->toBe('2027-11-07 05:30');
});

it('takes the following slot when the next one already has a post on the channel', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 00:00', 'UTC')); // Monday
    slotFor($this->channel, 1, '09:00');
    slotFor($this->channel, 3, '09:00');
    postOn([$this->channel], PostStatus::Scheduled, '2027-01-04 09:00:00');

    expect(nextUtc($this->scheduler, $this->channel))->toBe('2027-01-06 09:00');
});

it('treats pending approval and publishing posts as taking the slot', function (PostStatus $status) {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 00:00', 'UTC'));
    slotFor($this->channel, 1, '09:00');
    postOn([$this->channel], $status, '2027-01-04 09:00:00');

    expect(nextUtc($this->scheduler, $this->channel))->toBe('2027-01-11 09:00');
})->with([PostStatus::PendingApproval, PostStatus::Publishing]);

it('does not count drafts or failed posts as taking a slot', function (PostStatus $status) {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 00:00', 'UTC'));
    slotFor($this->channel, 1, '09:00');
    postOn([$this->channel], $status, '2027-01-04 09:00:00');

    expect(nextUtc($this->scheduler, $this->channel))->toBe('2027-01-04 09:00');
})->with([PostStatus::Draft, PostStatus::Failed]);

it('ignores other channels\' posts and slots', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 00:00', 'UTC'));
    $other = channelIn($this->workspace, SocialProvider::X);
    slotFor($this->channel, 1, '09:00');
    slotFor($other, 1, '07:00');
    postOn([$other], PostStatus::Scheduled, '2027-01-04 09:00:00');

    expect(nextUtc($this->scheduler, $this->channel))->toBe('2027-01-04 09:00');
});

it('treats reserved times as taken', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 00:00', 'UTC'));
    slotFor($this->channel, 1, '09:00');
    slotFor($this->channel, 2, '09:00');

    $next = $this->scheduler->nextSlot($this->channel, [CarbonImmutable::parse('2027-01-04 09:00', 'UTC')]);

    expect($next->utc()->format('Y-m-d H:i'))->toBe('2027-01-05 09:00');
});

it('returns null without slots', function () {
    expect($this->scheduler->nextSlot($this->channel))->toBeNull();
});
