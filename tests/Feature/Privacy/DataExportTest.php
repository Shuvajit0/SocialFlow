<?php

use App\Enums\WorkspaceRole;
use App\Models\DataExport;
use App\Models\Post;
use App\Models\User;
use App\Notifications\DataExportReadyNotification;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('local');
    config(['media.disk' => 'local']);
    [$this->workspace, $this->owner] = teamWorkspace('pro');
    $this->owner->switchWorkspace($this->workspace);
    $this->user = memberOf($this->workspace, WorkspaceRole::Editor);
});

/** @return array<string, mixed> json files of the user's latest export, by name */
function exportContents(User $user): array
{
    $export = DataExport::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
    $tmp = tempnam(sys_get_temp_dir(), 'zip');
    file_put_contents($tmp, Storage::disk($export->disk)->get($export->path));

    $zip = new ZipArchive;
    $zip->open($tmp);
    $files = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        $files[$name] = str_ends_with($name, '.json') ? json_decode((string) $zip->getFromIndex($i), true) : $zip->getFromIndex($i);
    }

    $zip->close();
    unlink($tmp);

    return $files;
}

it('builds a zip of the user\'s own data and tells them', function () {
    Notification::fake();

    [$mine, $theirs] = app(CurrentWorkspace::class)->runAs($this->workspace, function () {
        $channel = channelIn($this->workspace);

        return [
            Post::factory()->create(['workspace_id' => $this->workspace->id, 'author_id' => $this->user->id, 'content' => 'My winter menu post']),
            Post::factory()->create(['workspace_id' => $this->workspace->id, 'author_id' => $this->owner->id, 'content' => 'Owner only post']),
        ];
    });
    storedMedia($this->workspace, ['uploaded_by' => $this->user->id, 'original_name' => 'menu.jpg']);

    $this->actingAs($this->user)->post(route('data-export.store'))->assertRedirect();

    $export = DataExport::query()->where('user_id', $this->user->id)->sole();
    expect($export->status)->toBe(DataExport::READY)
        ->and($export->path)->toBe("exports/{$this->user->id}/{$export->uuid}.zip")
        ->and($export->expires_at->isSameDay(now()->addDays(7)))->toBeTrue();

    $files = exportContents($this->user);

    expect(array_keys($files))->toContain('profile.json', 'workspaces.json', 'posts.json', 'media.json', 'README.txt')
        ->and($files['profile.json']['email'])->toBe($this->user->email)
        ->and($files['workspaces.json'][0]['name'])->toBe($this->workspace->name)
        ->and(array_column($files['posts.json'], 'content'))->toBe(['My winter menu post'])
        ->and($files['media.json'][0]['file_name'])->toBe('menu.jpg');

    // Never secrets.
    $all = json_encode($files);
    expect($all)->not->toContain('Owner only post')
        ->not->toContain('access_token')
        ->not->toContain('two_factor_secret')
        ->not->toContain($this->user->password);

    Notification::assertSentTo($this->user, DataExportReadyNotification::class, function ($n) {
        return in_array('mail', $n->via($this->user), true);
    });
});

it('does not start a second export while one is being prepared', function () {
    DataExport::query()->create(['user_id' => $this->user->id, 'uuid' => (string) Str::uuid(), 'status' => DataExport::PENDING, 'expires_at' => now()->addDays(7)]);

    $this->actingAs($this->user)->post(route('data-export.store'))->assertRedirect();

    expect(DataExport::query()->where('user_id', $this->user->id)->count())->toBe(1);
});

it('downloads only through a signed link, for the export owner, before it expires', function () {
    $this->actingAs($this->user)->post(route('data-export.store'));
    $export = DataExport::query()->where('user_id', $this->user->id)->sole();
    $url = DataExport::downloadUrl($export->id, $export->expires_at);

    $this->actingAs($this->user)->get($url)->assertOk()->assertHeader('Content-Type', 'application/zip');

    // Same link, someone else.
    $this->actingAs($this->owner)->get($url)->assertForbidden();

    // Unsigned / tampered.
    $this->actingAs($this->user)->get(route('data-export.download', $export))->assertForbidden();
    $this->actingAs($this->user)->get($url.'x')->assertForbidden();

    // Expired.
    $this->travel(8)->days();
    $this->actingAs($this->user)->get($url)->assertForbidden();
});

it('prunes expired and stuck exports with their files', function () {
    $this->actingAs($this->user)->post(route('data-export.store'));
    $ready = DataExport::query()->where('user_id', $this->user->id)->sole();
    $stuck = DataExport::query()->create(['user_id' => $this->user->id, 'uuid' => (string) Str::uuid(), 'status' => DataExport::PENDING, 'expires_at' => now()->addDays(7)]);

    $this->travel(2)->days();
    $this->artisan('exports:prune')->assertSuccessful();

    expect(DataExport::find($stuck->id))->toBeNull()
        ->and(DataExport::find($ready->id))->not->toBeNull();
    Storage::disk('local')->assertExists($ready->path);

    $this->travel(6)->days();
    $this->artisan('exports:prune')->assertSuccessful();

    expect(DataExport::find($ready->id))->toBeNull();
    Storage::disk('local')->assertMissing($ready->path);
});
