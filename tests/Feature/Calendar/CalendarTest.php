<?php

use App\Enums\PostStatus;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Wednesday 2027-03-10 12:00 in Dhaka.
    $this->travelTo(CarbonImmutable::parse('2027-03-10 06:00', 'UTC'));

    $this->user = User::factory()->withWorkspace()->create(['timezone' => 'Asia/Dhaka']);
    $this->workspace = $this->user->currentWorkspace;
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook, ['name' => 'Dhaka Bakes']);
});

it('shows the month grid range in the user timezone with local times', function () {
    // 2027-03-14 20:00 UTC = 2027-03-15 02:00 Dhaka.
    $post = postOn([$this->facebook], PostStatus::Scheduled, '2027-03-14 20:00:00', ['content' => 'আজকের অফার']);
    postOn([$this->facebook], PostStatus::Scheduled, '2027-05-01 10:00:00'); // out of range

    $this->actingAs($this->user)
        ->get(route('calendar', ['date' => '2027-03-01']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('calendar/index')
            ->where('view', 'month')
            ->where('timezone', 'Asia/Dhaka')
            ->where('range.start', '2027-03-01')
            ->where('range.end', '2027-04-04')
            ->has('posts', 1)
            ->where('posts.0.id', $post->id)
            ->where('posts.0.local_date', '2027-03-15')
            ->where('posts.0.local_time', '02:00')
            ->where('posts.0.excerpt', 'আজকের অফার')
            ->where('posts.0.channels.0.provider', 'facebook')
            ->where('posts.0.channels.0.name', 'Dhaka Bakes'));
});

it('shows a Monday to Sunday week', function () {
    postOn([$this->facebook], PostStatus::Scheduled, '2027-03-07 18:30:00'); // Mon 00:30 Dhaka -> in week
    postOn([$this->facebook], PostStatus::Scheduled, '2027-03-07 17:30:00'); // Sun 23:30 Dhaka -> previous week

    $this->actingAs($this->user)
        ->get(route('calendar', ['view' => 'week', 'date' => '2027-03-10']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('view', 'week')
            ->where('range.start', '2027-03-08')
            ->where('range.end', '2027-03-14')
            ->has('posts', 1)
            ->where('posts.0.local_date', '2027-03-08')
            ->where('posts.0.local_time', '00:30'));
});

it('defaults to the current month and ignores a bad date', function () {
    $this->actingAs($this->user)
        ->get(route('calendar', ['date' => 'nope']))
        ->assertInertia(fn (Assert $page) => $page->where('date', '2027-03-10')->where('today', '2027-03-10'));
});

it('hides posts of other workspaces', function () {
    $other = User::factory()->withWorkspace()->create();
    postOn([channelIn($other->currentWorkspace)], PostStatus::Scheduled, '2027-03-12 10:00:00');

    $this->actingAs($this->user)
        ->get(route('calendar'))
        ->assertInertia(fn (Assert $page) => $page->has('posts', 0));
});

it('lets editors drag only posts that are still editable', function () {
    $scheduled = postOn([$this->facebook], PostStatus::Scheduled, '2027-03-12 10:00:00');
    $draft = postOn([$this->facebook], PostStatus::Draft, '2027-03-13 10:00:00');
    $publishing = postOn([$this->facebook], PostStatus::Publishing, '2027-03-10 05:59:00');
    $published = postOn([$this->facebook], PostStatus::Published, '2027-03-09 10:00:00');

    $editor = memberOf($this->workspace, WorkspaceRole::Editor);

    $this->actingAs($editor)
        ->get(route('calendar'))
        ->assertInertia(function (Assert $page) use ($scheduled, $draft, $publishing, $published) {
            $page->where('canEdit', true);
            $draggable = collect($page->toArray()['props']['posts'])->pluck('draggable', 'id');

            expect($draggable[$scheduled->id])->toBeTrue()
                ->and($draggable[$draft->id])->toBeTrue()
                ->and($draggable[$publishing->id])->toBeFalse()
                ->and($draggable[$published->id])->toBeFalse();
        });
});

it('makes every chip non-draggable for roles that cannot edit', function (WorkspaceRole $role, int $visible) {
    postOn([$this->facebook], PostStatus::Scheduled, '2027-03-12 10:00:00');
    postOn([$this->facebook], PostStatus::Draft, '2027-03-13 10:00:00');
    postOn([$this->facebook], PostStatus::Failed, '2027-03-09 10:00:00');

    $this->actingAs(memberOf($this->workspace, $role))
        ->get(route('calendar'))
        ->assertInertia(function (Assert $page) use ($visible) {
            $page->where('canEdit', false)->has('posts', $visible);

            expect(collect($page->toArray()['props']['posts'])->pluck('draggable')->unique()->all())->toBe([false]);
        });
})->with([
    'approver' => [WorkspaceRole::Approver, 3],
    // Clients never see drafts.
    'client' => [WorkspaceRole::Client, 2],
]);
