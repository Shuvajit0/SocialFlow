<?php

use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Models\Channel;
use App\Models\TimeSlot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Wednesday 12:00 in Dhaka.
    $this->travelTo(CarbonImmutable::parse('2027-03-10 06:00:00', 'UTC'));

    $this->owner = User::factory()->withWorkspace()->create(['timezone' => 'Asia/Dhaka']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook, ['name' => 'Page A']);
    $this->facebook2 = channelIn($this->workspace, SocialProvider::Facebook, ['name' => 'Page B']);
    $this->linkedin = channelIn($this->workspace, SocialProvider::LinkedIn);
});

/** UTC times of some Dhaka cells (first week of the window). */
const SUGGEST_CELLS = [
    'tue19' => '2026-12-15 13:00', // Tuesday 19:00 Dhaka
    'wed20' => '2026-12-16 14:00', // Wednesday 20:00
    'thu21' => '2026-12-17 15:00', // Thursday 21:00
    'fri12' => '2026-12-18 06:00', // Friday 12:00
];

/**
 * `$count` weekly posts in one cell, each with 1,000 reach and `$likes` likes.
 */
function cellPosts(Channel $channel, string $cell, int $likes, int $count = 5): void
{
    foreach (range(0, $count - 1) as $w) {
        insightPost($channel, CarbonImmutable::parse(SUGGEST_CELLS[$cell], 'UTC')->addWeeks($w)->toDateTimeString(), ['reach' => 1000, 'likes' => $likes]);
    }
}

/**
 * @return array<string, mixed>
 */
function settingsSuggestions(User $user, Channel $channel): array
{
    $props = null;

    test()->actingAs($user)->get(route('channels.settings', $channel))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$props) {
            $props = $page->toArray()['props']['suggestions'];
        });

    return $props;
}

/**
 * @return array<int, array{day_of_week: int, time: string}>
 */
function postedSlots(array $suggestions): array
{
    return array_map(fn (array $s) => ['day_of_week' => $s['day_of_week'], 'time' => $s['time']], $suggestions['slots']);
}

function slotKeys(Channel $channel): array
{
    return TimeSlot::acrossWorkspaces()->where('channel_id', $channel->id)
        ->orderBy('day_of_week')->orderBy('time')->get()
        ->map(fn (TimeSlot $s) => "{$s->day_of_week} {$s->time} {$s->timezone}")
        ->all();
}

it('suggests the channel\'s own best times and adds them in the user\'s timezone', function () {
    cellPosts($this->facebook, 'tue19', 80);
    cellPosts($this->facebook, 'wed20', 60);
    cellPosts($this->facebook, 'thu21', 40);
    cellPosts($this->facebook, 'fri12', 10);

    $s = settingsSuggestions($this->owner, $this->facebook);

    expect($s['source'])->toBe('channel')
        ->and($s['source_label'])->toBe('Based on this channel')
        ->and(postedSlots($s))->toBe([
            ['day_of_week' => 2, 'time' => '19:00'],
            ['day_of_week' => 3, 'time' => '20:00'],
            ['day_of_week' => 4, 'time' => '21:00'],
        ])
        ->and($s['slots'][0])->toMatchArray(['label' => 'Tuesday 7 PM', 'posts' => 5, 'exists' => false]);

    $this->actingAs($this->owner)
        ->post(route('channels.time-slots.suggested', $this->facebook), ['slots' => postedSlots($s)])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Added 3 suggested slots.');

    expect(slotKeys($this->facebook))->toBe(['2 19:00 Asia/Dhaka', '3 20:00 Asia/Dhaka', '4 21:00 Asia/Dhaka']);
});

it('never duplicates a slot: a second click and existing slots add nothing', function () {
    cellPosts($this->facebook, 'tue19', 80);
    cellPosts($this->facebook, 'wed20', 60);
    cellPosts($this->facebook, 'thu21', 40);
    // Already a slot (in another timezone: the unique key is day + time).
    slotFor($this->facebook, 2, '19:00', 'UTC');

    $s = settingsSuggestions($this->owner, $this->facebook);
    expect(collect($s['slots'])->pluck('exists')->all())->toBe([true, false, false]);

    $this->actingAs($this->owner)
        ->post(route('channels.time-slots.suggested', $this->facebook), ['slots' => postedSlots($s)])
        ->assertSessionHas('status', 'Added 2 suggested slots. 1 already existed.');

    $this->actingAs($this->owner)
        ->post(route('channels.time-slots.suggested', $this->facebook), ['slots' => postedSlots($s)])
        ->assertSessionHas('status', 'No new slots added. 3 already existed.');

    expect(slotKeys($this->facebook))->toBe(['2 19:00 UTC', '3 20:00 Asia/Dhaka', '4 21:00 Asia/Dhaka'])
        ->and(collect(settingsSuggestions($this->owner, $this->facebook)['slots'])->every(fn (array $x) => $x['exists']))->toBeTrue();
});

it('skips a confirmed slot that is no longer a best time', function () {
    cellPosts($this->facebook, 'tue19', 80);
    cellPosts($this->facebook, 'wed20', 60);
    cellPosts($this->facebook, 'thu21', 40);

    $shown = settingsSuggestions($this->owner, $this->facebook);

    // New data since the dialog opened: Friday noon now beats Thursday 21:00.
    cellPosts($this->facebook, 'fri12', 120);

    $this->actingAs($this->owner)
        ->post(route('channels.time-slots.suggested', $this->facebook), ['slots' => postedSlots($shown)])
        ->assertSessionHas('status', 'Added 2 suggested slots. Skipped 1 that is no longer a best time.');

    expect(slotKeys($this->facebook))->toBe(['2 19:00 Asia/Dhaka', '3 20:00 Asia/Dhaka']);
});

it('skips a slot that was never suggested', function () {
    cellPosts($this->facebook, 'tue19', 80);
    cellPosts($this->facebook, 'wed20', 60);
    cellPosts($this->facebook, 'thu21', 40);

    $this->actingAs($this->owner)
        ->post(route('channels.time-slots.suggested', $this->facebook), ['slots' => [['day_of_week' => 0, 'time' => '03:00']]])
        ->assertSessionHas('status', 'No new slots added. Skipped 1 that is no longer a best time.');

    expect(slotKeys($this->facebook))->toBe([]);
});

it('falls back to all channels of the same platform when the channel has too little data', function () {
    // Page A: one qualifying hour only. Page B (also Facebook): three.
    cellPosts($this->facebook, 'fri12', 90);
    cellPosts($this->facebook2, 'tue19', 80);
    cellPosts($this->facebook2, 'wed20', 60);
    cellPosts($this->facebook2, 'thu21', 40);
    // LinkedIn data must not count at the platform level.
    cellPosts($this->linkedin, 'tue19', 1);

    $s = settingsSuggestions($this->owner, $this->facebook);

    expect($s['source'])->toBe('platform')
        ->and($s['source_label'])->toBe('Based on all Facebook channels')
        ->and(postedSlots($s))->toBe([
            ['day_of_week' => 5, 'time' => '12:00'],
            ['day_of_week' => 2, 'time' => '19:00'],
            ['day_of_week' => 3, 'time' => '20:00'],
        ]);

    $this->actingAs($this->owner)
        ->post(route('channels.time-slots.suggested', $this->facebook), ['slots' => postedSlots($s)])
        ->assertSessionHas('status', 'Added 3 suggested slots.');

    expect(slotKeys($this->facebook))->toHaveCount(3)
        ->and(slotKeys($this->facebook2))->toBe([]);
});

it('falls back to the whole workspace, even with fewer than three best times', function () {
    cellPosts($this->linkedin, 'wed20', 60);
    cellPosts($this->linkedin, 'tue19', 30);

    $s = settingsSuggestions($this->owner, $this->facebook);

    expect($s['source'])->toBe('workspace')
        ->and($s['source_label'])->toBe('Based on all your channels')
        ->and(postedSlots($s))->toBe([
            ['day_of_week' => 3, 'time' => '20:00'],
            ['day_of_week' => 2, 'time' => '19:00'],
        ]);
});

it('shows an empty state and adds nothing when no level has a best time', function () {
    // 4 posts: coloured in the heatmap, but below best_min_posts (5).
    cellPosts($this->facebook, 'tue19', 80, 4);

    $s = settingsSuggestions($this->owner, $this->facebook);
    expect($s)->toBe(['source' => null, 'source_label' => null, 'slots' => []]);

    $this->actingAs($this->owner)
        ->post(route('channels.time-slots.suggested', $this->facebook), ['slots' => [['day_of_week' => 2, 'time' => '19:00']]])
        ->assertSessionHas('status', 'No new slots added. Skipped 1 that is no longer a best time.');

    expect(TimeSlot::acrossWorkspaces()->count())->toBe(0);
});

it('ignores other workspaces\' data at every level', function () {
    $other = User::factory()->withWorkspace()->create()->currentWorkspace;
    $foreign = channelIn($other, SocialProvider::Facebook);
    cellPosts($foreign, 'tue19', 80);
    cellPosts($foreign, 'wed20', 60);
    cellPosts($foreign, 'thu21', 40);

    expect(settingsSuggestions($this->owner, $this->facebook)['source'])->toBeNull();
});

it('validates the confirmed slots', function (array $slots) {
    $this->actingAs($this->owner)
        ->post(route('channels.time-slots.suggested', $this->facebook), ['slots' => $slots])
        ->assertSessionHasErrors();
})->with([
    'none' => [[]],
    'bad day' => [[['day_of_week' => 7, 'time' => '19:00']]],
    'bad time' => [[['day_of_week' => 1, 'time' => '7pm']]],
    'too many' => [array_map(fn (int $h) => ['day_of_week' => 1, 'time' => sprintf('%02d:00', $h)], range(1, 4))],
]);

it('forbids roles that cannot manage channels', function (WorkspaceRole $role) {
    cellPosts($this->facebook, 'tue19', 80);
    cellPosts($this->facebook, 'wed20', 60);
    cellPosts($this->facebook, 'thu21', 40);
    $member = memberOf($this->workspace, $role);

    $this->actingAs($member)
        ->post(route('channels.time-slots.suggested', $this->facebook), ['slots' => [['day_of_week' => 2, 'time' => '19:00']]])
        ->assertForbidden();

    expect(TimeSlot::acrossWorkspaces()->count())->toBe(0);
})->with([WorkspaceRole::Editor, WorkspaceRole::Approver, WorkspaceRole::Client]);

it('returns 404 for another workspace\'s channel', function () {
    $foreign = channelIn(User::factory()->withWorkspace()->create()->currentWorkspace);

    $this->actingAs($this->owner)
        ->post(route('channels.time-slots.suggested', $foreign), ['slots' => [['day_of_week' => 2, 'time' => '19:00']]])
        ->assertNotFound();
});
