<?php

use App\Enums\SocialProvider;
use App\Models\Channel;
use App\Models\DataDeletionRequest;
use App\Models\Workspace;
use App\Services\Privacy\MetaSignedRequest;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    config(['media.disk' => 'local', 'privacy.meta.app_secret' => 'meta-test-secret']);
});

function metaRequest(array $payload, ?string $secret = 'meta-test-secret'): string
{
    return MetaSignedRequest::make($payload + ['algorithm' => 'HMAC-SHA256', 'issued_at' => time()], $secret);
}

function inWorkspace(Workspace $workspace, SocialProvider $provider, ?string $userId, array $attributes = []): Channel
{
    return app(CurrentWorkspace::class)->runAs($workspace, fn () => channelIn($workspace, $provider, ['provider_user_id' => $userId, ...$attributes]));
}

it('deletes the Facebook and Instagram channels of that person and answers with a code', function () {
    $a = Workspace::factory()->create();
    $b = Workspace::factory()->create();

    $fb = inWorkspace($a, SocialProvider::Facebook, '1234567890', ['avatar_path' => 'avatars/1/fb.webp']);
    Storage::disk('local')->put('avatars/1/fb.webp', 'webp');
    $ig = inWorkspace($b, SocialProvider::Instagram, '1234567890');
    $otherPerson = inWorkspace($a, SocialProvider::Facebook, '999');
    $linkedin = inWorkspace($a, SocialProvider::LinkedIn, '1234567890');

    $response = $this->post('/meta/data-deletion', ['signed_request' => metaRequest(['user_id' => '1234567890'])])
        ->assertOk()
        ->assertJsonStructure(['url', 'confirmation_code']);

    $code = $response->json('confirmation_code');
    expect($response->json('url'))->toBe(route('data-deletion.status', $code))
        ->and($code)->toMatch('/^[A-Z0-9]{20}$/');

    expect(Channel::acrossWorkspaces()->pluck('id')->all())->toEqualCanonicalizing([$otherPerson->id, $linkedin->id]);
    Storage::disk('local')->assertMissing('avatars/1/fb.webp');

    $request = DataDeletionRequest::query()->where('confirmation_code', $code)->sole();
    expect($request->status)->toBe(DataDeletionRequest::COMPLETED)
        ->and($request->channels_deleted)->toBe(2)
        // The Meta user ID itself is not stored.
        ->and($request->provider_user_hash)->not->toContain('1234567890')
        ->and($request->provider_user_hash)->toHaveLength(64);

    // Our SocialFlow accounts and workspaces stay.
    expect($a->fresh())->not->toBeNull()->and($b->fresh())->not->toBeNull();
});

it('still gives a code when nothing matches', function () {
    $this->post('/meta/data-deletion', ['signed_request' => metaRequest(['user_id' => 'unknown'])])
        ->assertOk()->assertJsonStructure(['url', 'confirmation_code']);

    expect(DataDeletionRequest::query()->sole()->channels_deleted)->toBe(0);
});

it('refuses a request that Meta did not sign', function (Closure $body) {
    $this->post('/meta/data-deletion', $body())->assertStatus(400);

    expect(DataDeletionRequest::query()->count())->toBe(0);
})->with([
    'wrong secret' => [fn () => ['signed_request' => metaRequest(['user_id' => '1'], 'not-the-secret')]],
    'tampered payload' => [fn () => ['signed_request' => explode('.', metaRequest(['user_id' => '1']))[0].'.'.rtrim(strtr(base64_encode(json_encode(['user_id' => '2', 'algorithm' => 'HMAC-SHA256'])), '+/', '-_'), '=')]],
    'other algorithm' => [fn () => ['signed_request' => MetaSignedRequest::make(['user_id' => '1', 'algorithm' => 'HMAC-SHA1'], 'meta-test-secret')]],
    'no user id' => [fn () => ['signed_request' => metaRequest([])]],
    'garbage' => [fn () => ['signed_request' => 'not.a-valid-request']],
    'missing' => [fn () => []],
]);

it('refuses everything while no app secret is configured', function () {
    config(['privacy.meta.app_secret' => null]);

    $this->post('/meta/data-deletion', ['signed_request' => metaRequest(['user_id' => '1'], '')])->assertStatus(400);
});

it('needs no session, CSRF token or staging password', function () {
    config(['security.basic_auth.user' => 'staging', 'security.basic_auth.password' => 'secret']);

    $this->post('/meta/data-deletion', ['signed_request' => metaRequest(['user_id' => '1'])])->assertOk();
});

it('shows the status page for a code, and only the status', function () {
    $code = $this->post('/meta/data-deletion', ['signed_request' => metaRequest(['user_id' => '1'])])->json('confirmation_code');

    $this->get(route('data-deletion.status', $code))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('legal/deletion-status')
            ->where('code', $code)
            ->where('request.status', DataDeletionRequest::COMPLETED)
            ->missing('request.provider_user_hash')
            ->missing('request.channels_deleted'));

    $this->get(route('data-deletion.status', 'UNKNOWNCODE'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('request', null));
});
