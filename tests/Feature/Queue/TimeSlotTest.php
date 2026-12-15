<?php

use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Models\TimeSlot;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->withWorkspace()->create(['timezone' => 'Asia/Dhaka']);
    $this->workspace = $this->user->currentWorkspace;
    $this->channel = channelIn($this->workspace, SocialProvider::Facebook);
});

it('shows the channel settings with its slots', function () {
    slotFor($this->channel, 1, '09:00', 'Asia/Dhaka');

    $this->actingAs($this->user)
        ->get(route('channels.settings', $this->channel))
        ->assertInertia(fn (Assert $page) => $page
            ->component('channels/settings')
            ->where('channel.id', $this->channel->id)
            ->has('slots', 1)
            ->where('slots.0.time', '09:00')
            ->where('timezone', 'Asia/Dhaka')
            ->where('canManage', true));
});

it('lets an admin add and remove a slot', function () {
    $admin = memberOf($this->workspace, WorkspaceRole::Admin);

    $this->actingAs($admin)
        ->post(route('channels.time-slots.store', $this->channel), ['day_of_week' => 1, 'time' => '09:30', 'timezone' => 'Asia/Dhaka'])
        ->assertSessionHasNoErrors();

    $slot = TimeSlot::acrossWorkspaces()->sole();
    expect($slot->channel_id)->toBe($this->channel->id)
        ->and($slot->workspace_id)->toBe($this->workspace->id)
        ->and($slot->day_of_week)->toBe(1)
        ->and($slot->time)->toBe('09:30')
        ->and($slot->timezone)->toBe('Asia/Dhaka');

    $this->actingAs($admin)
        ->delete(route('channels.time-slots.destroy', [$this->channel, $slot]))
        ->assertSessionHasNoErrors();

    expect(TimeSlot::acrossWorkspaces()->count())->toBe(0);
});

it('forbids non-admins', function (WorkspaceRole $role) {
    $slot = slotFor($this->channel, 1, '09:00');
    $member = memberOf($this->workspace, $role);

    $this->actingAs($member)
        ->post(route('channels.time-slots.store', $this->channel), ['day_of_week' => 2, 'time' => '09:00', 'timezone' => 'UTC'])
        ->assertForbidden();
    $this->actingAs($member)
        ->delete(route('channels.time-slots.destroy', [$this->channel, $slot]))
        ->assertForbidden();

    expect(TimeSlot::acrossWorkspaces()->count())->toBe(1);
})->with([WorkspaceRole::Editor, WorkspaceRole::Approver, WorkspaceRole::Client]);

it('rejects a duplicate slot and bad input', function (array $data, string $field) {
    slotFor($this->channel, 1, '09:00');

    $this->actingAs($this->user)
        ->post(route('channels.time-slots.store', $this->channel), [...['day_of_week' => 1, 'time' => '09:00', 'timezone' => 'UTC'], ...$data])
        ->assertSessionHasErrors($field);
})->with([
    'duplicate' => [[], 'time'],
    'day' => [['day_of_week' => 7, 'time' => '10:00'], 'day_of_week'],
    'time' => [['time' => '25:00'], 'time'],
    'timezone' => [['time' => '10:00', 'timezone' => 'Nowhere/City'], 'timezone'],
]);

it('allows the same time on another day or channel', function () {
    slotFor($this->channel, 1, '09:00');
    $other = channelIn($this->workspace, SocialProvider::X);

    $this->actingAs($this->user)->post(route('channels.time-slots.store', $this->channel), ['day_of_week' => 2, 'time' => '09:00', 'timezone' => 'UTC'])->assertSessionHasNoErrors();
    $this->actingAs($this->user)->post(route('channels.time-slots.store', $other), ['day_of_week' => 1, 'time' => '09:00', 'timezone' => 'UTC'])->assertSessionHasNoErrors();

    expect(TimeSlot::acrossWorkspaces()->count())->toBe(3);
});

it('does not delete a slot through another channel', function () {
    $other = channelIn($this->workspace, SocialProvider::X);
    $slot = slotFor($other, 1, '09:00');

    $this->actingAs($this->user)
        ->delete(route('channels.time-slots.destroy', [$this->channel, $slot]))
        ->assertNotFound();

    expect(TimeSlot::acrossWorkspaces()->count())->toBe(1);
});

it('returns 404 for another workspace\'s channel or slot', function () {
    $other = User::factory()->withWorkspace()->create();
    $foreign = channelIn($other->currentWorkspace);
    $slot = slotFor($foreign, 1, '09:00');

    $this->actingAs($this->user)->get(route('channels.settings', $foreign))->assertNotFound();
    $this->actingAs($this->user)
        ->post(route('channels.time-slots.store', $foreign), ['day_of_week' => 2, 'time' => '09:00', 'timezone' => 'UTC'])
        ->assertNotFound();
    $this->actingAs($this->user)->delete(route('channels.time-slots.destroy', [$foreign, $slot]))->assertNotFound();

    expect(TimeSlot::acrossWorkspaces()->count())->toBe(1);
});
