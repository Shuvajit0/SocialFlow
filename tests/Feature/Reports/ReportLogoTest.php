<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Support\ReportBranding;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config(['media.disk' => 'local']);

    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
});

it('uploads, replaces and removes the PDF logo on the media disk', function () {
    $this->actingAs($this->owner)->post(route('workspace-settings.logo.store'), [
        'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
    ])->assertSessionHasNoErrors();

    $first = ReportBranding::logo($this->workspace->fresh());
    expect($first)->toMatchArray(['disk' => 'local', 'mime' => 'image/png']);
    Storage::disk('local')->assertExists($first['path']);

    $this->actingAs($this->owner)->post(route('workspace-settings.logo.store'), [
        'logo' => UploadedFile::fake()->image('logo.jpg', 100, 100),
    ])->assertSessionHasNoErrors();

    $second = ReportBranding::logo($this->workspace->fresh());
    expect($second['mime'])->toBe('image/jpeg');
    Storage::disk('local')->assertMissing($first['path']);

    $this->actingAs($this->owner)->delete(route('workspace-settings.logo.destroy'))->assertRedirect();
    expect(ReportBranding::logo($this->workspace->fresh()))->toBeNull();
    Storage::disk('local')->assertMissing($second['path']);
});

it('rejects other file types, big files, and non-admins', function () {
    $this->actingAs($this->owner)->post(route('workspace-settings.logo.store'), [
        'logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'),
    ])->assertSessionHasErrors('logo');

    $this->actingAs($this->owner)->post(route('workspace-settings.logo.store'), [
        'logo' => UploadedFile::fake()->image('big.png')->size(2048),
    ])->assertSessionHasErrors('logo');

    $editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->actingAs($editor)->post(route('workspace-settings.logo.store'), [
        'logo' => UploadedFile::fake()->image('logo.png'),
    ])->assertForbidden();

    expect(ReportBranding::logo($this->workspace->fresh()))->toBeNull();
});
