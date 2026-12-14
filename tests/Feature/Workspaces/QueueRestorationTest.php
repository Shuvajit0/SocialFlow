<?php

use App\Models\Channel;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RecordsRestoredChannel implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** @var array<int, string> */
    public static array $seen = [];

    public function __construct(public Channel $channel) {}

    public function handle(CurrentWorkspace $current): void
    {
        static::$seen[] = $this->channel->name.'|'.($current->has() ? 'scoped' : 'unscoped');
    }
}

class SerializableChannelHolder
{
    use SerializesModels;

    public function __construct(public Channel $channel) {}
}

beforeEach(function () {
    $workspace = Workspace::factory()->create();
    $this->channel = Channel::factory()->for($workspace)->create(['name' => 'Acme Page']);
    RecordsRestoredChannel::$seen = [];
});

it('restores a serialized channel when no workspace is current', function () {
    $current = app(CurrentWorkspace::class);
    expect($current->has())->toBeFalse();

    $restored = unserialize(serialize(new SerializableChannelHolder($this->channel)));

    expect($restored->channel->id)->toBe($this->channel->id)
        ->and($restored->channel->name)->toBe('Acme Page')
        // The scope itself is still fail-closed for normal queries.
        ->and(Channel::find($this->channel->id))->toBeNull();
});

it('restores a channel for a job dispatched to the sync queue without a current workspace', function () {
    RecordsRestoredChannel::dispatch($this->channel);

    expect(RecordsRestoredChannel::$seen)->toBe(['Acme Page|unscoped']);
});

it('restores a channel of another workspace while a different one is current', function () {
    $other = Workspace::factory()->create();
    app(CurrentWorkspace::class)->set($other);

    $restored = unserialize(serialize(new SerializableChannelHolder($this->channel)));

    expect($restored->channel->id)->toBe($this->channel->id);
});
