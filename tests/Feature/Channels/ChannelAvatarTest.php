<?php

use App\Enums\SocialProvider;
use App\Jobs\StoreChannelAvatar;
use App\Models\Channel;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Media\AvatarFetcher;
use App\Services\Media\Exceptions\AvatarRejected;
use App\Services\Net\HostResolver;
use App\Support\CurrentWorkspace;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Interfaces\ImageManagerInterface;
use Psr\Http\Message\RequestInterface;

/**
 * DNS answers per host; every lookup is recorded. A list of lists answers
 * the n-th lookup with the n-th list (DNS rebinding).
 */
class ScriptedResolver implements HostResolver
{
    /** @var list<string> */
    public array $lookups = [];

    /** @param array<string, list<string>|list<list<string>>> $answers */
    public function __construct(public array $answers) {}

    public function resolve(string $host): array
    {
        $this->lookups[] = $host;
        $answer = $this->answers[$host] ?? [];

        if (isset($answer[0]) && is_array($answer[0])) {
            $n = count(array_keys($this->lookups, $host, true)) - 1;

            return $answer[min($n, count($answer) - 1)];
        }

        return $answer;
    }
}

function pngBytes(int $w = 300, int $h = 200, int $red = 200): string
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, $red, 30, 30));
    ob_start();
    imagepng($img);

    return (string) ob_get_clean();
}

/**
 * @param  array<string, Response|callable(RequestInterface): Response>  $responses  by URL
 * @param  list<array{request: RequestInterface, options: array<string, mixed>}>  $sent
 */
function avatarFetcher(ScriptedResolver $resolver, array $responses, array &$sent = []): AvatarFetcher
{
    $handler = function (RequestInterface $request, array $options) use ($responses, &$sent) {
        $sent[] = ['request' => $request, 'options' => $options];
        $response = $responses[(string) $request->getUri()] ?? new Response(404);

        return Create::promiseFor(is_callable($response) ? $response($request) : $response);
    };

    return new AvatarFetcher($resolver, app(ImageManagerInterface::class), $handler);
}

function bindAvatarFetcher(AvatarFetcher $fetcher): void
{
    app()->instance(AvatarFetcher::class, $fetcher);
}

beforeEach(function () {
    Storage::fake('local');
    config(['media.disk' => 'local']);
});

it('pins the connection to the address it checked', function () {
    $resolver = new ScriptedResolver(['cdn.example.com' => ['151.101.1.1']]);
    $sent = [];

    $webp = avatarFetcher($resolver, ['https://cdn.example.com/a.png' => new Response(200, [], pngBytes())], $sent)
        ->fetch('https://cdn.example.com/a.png');

    expect(substr($webp, 8, 4))->toBe('WEBP')
        ->and($resolver->lookups)->toBe(['cdn.example.com'])
        ->and($sent)->toHaveCount(1)
        ->and($sent[0]['options']['curl'][CURLOPT_RESOLVE])->toBe(['cdn.example.com:443:151.101.1.1'])
        ->and($sent[0]['options']['allow_redirects'])->toBeFalse()
        ->and($sent[0]['options']['proxy'])->toBe('');
});

it('resolves once per hop, so DNS rebinding cannot reach a private address', function () {
    // First answer public, every later one loopback (a rebind).
    $resolver = new ScriptedResolver(['cdn.example.com' => [['151.101.1.1'], ['127.0.0.1']]]);
    $sent = [];

    avatarFetcher($resolver, ['https://cdn.example.com/a.png' => new Response(200, [], pngBytes())], $sent)
        ->fetch('https://cdn.example.com/a.png');

    expect($resolver->lookups)->toBe(['cdn.example.com'])
        ->and($sent[0]['options']['curl'][CURLOPT_RESOLVE])->toBe(['cdn.example.com:443:151.101.1.1']);
});

it('re-checks and re-pins every redirect hop', function () {
    $resolver = new ScriptedResolver(['a.example.com' => ['151.101.1.1'], 'b.example.com' => ['151.101.2.2']]);
    $sent = [];

    avatarFetcher($resolver, [
        'https://a.example.com/x' => new Response(302, ['Location' => 'https://b.example.com/y.png']),
        'https://b.example.com/y.png' => new Response(200, [], pngBytes()),
    ], $sent)->fetch('https://a.example.com/x');

    expect($resolver->lookups)->toBe(['a.example.com', 'b.example.com'])
        ->and($sent[1]['options']['curl'][CURLOPT_RESOLVE])->toBe(['b.example.com:443:151.101.2.2']);
});

it('refuses a redirect to a private address', function () {
    $resolver = new ScriptedResolver(['a.example.com' => ['151.101.1.1'], 'internal.example.com' => ['10.0.0.5']]);
    $sent = [];
    $fetcher = avatarFetcher($resolver, [
        'https://a.example.com/x' => new Response(302, ['Location' => 'https://internal.example.com/secret']),
    ], $sent);

    expect(fn () => $fetcher->fetch('https://a.example.com/x'))->toThrow(AvatarRejected::class, 'non-public');

    expect($sent)->toHaveCount(1);
});

it('refuses unsafe URLs and addresses before connecting', function (string $url, array $dns, string $message) {
    $sent = [];
    $fetcher = avatarFetcher(new ScriptedResolver($dns), [], $sent);

    expect(fn () => $fetcher->fetch($url))
        ->toThrow(AvatarRejected::class, $message);

    expect($sent)->toBe([]);
})->with([
    'http' => ['http://cdn.example.com/a.png', ['cdn.example.com' => ['151.101.1.1']], 'Only https'],
    'loopback' => ['https://cdn.example.com/a.png', ['cdn.example.com' => ['127.0.0.1']], 'non-public'],
    'metadata IP' => ['https://169.254.169.254/latest', ['169.254.169.254' => ['169.254.169.254']], 'non-public'],
    'private' => ['https://cdn.example.com/a.png', ['cdn.example.com' => ['192.168.1.10']], 'non-public'],
    'mixed answer' => ['https://cdn.example.com/a.png', ['cdn.example.com' => ['151.101.1.1', '10.0.0.5']], 'non-public'],
    'IPv4-mapped IPv6' => ['https://cdn.example.com/a.png', ['cdn.example.com' => ['::ffff:127.0.0.1']], 'non-public'],
    'IPv6 unique local' => ['https://cdn.example.com/a.png', ['cdn.example.com' => ['fd00::1']], 'non-public'],
    'unresolvable' => ['https://nowhere.example.com/a.png', [], 'does not resolve'],
    'credentials' => ['https://u:p@cdn.example.com/a.png', ['cdn.example.com' => ['151.101.1.1']], 'Credentials in the URL'],
    'other port' => ['https://cdn.example.com:8080/a.png', ['cdn.example.com' => ['151.101.1.1']], 'Only port 443'],
]);

it('accepts only images, sniffed from the bytes', function (string $body, string $contentType) {
    $resolver = new ScriptedResolver(['cdn.example.com' => ['151.101.1.1']]);

    expect(fn () => avatarFetcher($resolver, ['https://cdn.example.com/a' => new Response(200, ['Content-Type' => $contentType], $body)])
        ->fetch('https://cdn.example.com/a'))->toThrow(AvatarRejected::class, 'allowed image type');
})->with([
    'html posing as png' => ['<html><script>alert(1)</script></html>', 'image/png'],
    'svg' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'image/svg+xml'],
    'pdf' => ["%PDF-1.4\n%âãÏÓ\n1 0 obj<<>>endobj", 'image/jpeg'],
]);

it('refuses avatars that are too large', function () {
    config(['media.avatars.max_bytes' => 1000]);
    $resolver = new ScriptedResolver(['cdn.example.com' => ['151.101.1.1']]);

    expect(fn () => avatarFetcher($resolver, ['https://cdn.example.com/a.png' => new Response(200, [], pngBytes(400, 400).str_repeat('x', 2000))])
        ->fetch('https://cdn.example.com/a.png'))->toThrow(AvatarRejected::class, 'too large');
});

it('refuses error responses and endless redirects', function () {
    $resolver = new ScriptedResolver(['cdn.example.com' => ['151.101.1.1']]);

    expect(fn () => avatarFetcher($resolver, ['https://cdn.example.com/a.png' => new Response(403)])
        ->fetch('https://cdn.example.com/a.png'))->toThrow(AvatarRejected::class, '403');

    expect(fn () => avatarFetcher($resolver, ['https://cdn.example.com/loop' => new Response(301, ['Location' => '/loop'])])
        ->fetch('https://cdn.example.com/loop'))->toThrow(AvatarRejected::class, 'Too many redirects');
});

it('stores the avatar on the media disk when a channel connects', function () {
    $user = User::factory()->withWorkspace()->create();
    config(['social.fake.avatar_url' => 'https://cdn.example.com/me.png']);
    bindAvatarFetcher(avatarFetcher(new ScriptedResolver(['cdn.example.com' => ['151.101.1.1']]), [
        'https://cdn.example.com/me.png' => new Response(200, [], pngBytes()),
    ]));

    $redirect = $this->actingAs($user)->post(route('channels.connect', 'facebook'));
    $this->get($redirect->headers->get('Location'))->assertRedirect(route('channels.index'));

    $channel = Channel::acrossWorkspaces()->firstOrFail();

    expect($channel->avatar_source_url)->toBe('https://cdn.example.com/me.png')
        ->and($channel->avatar_path)->toStartWith("avatars/{$channel->workspace_id}/{$channel->id}-")
        ->and($channel->avatar_path)->toEndWith('.webp');

    Storage::disk('local')->assertExists($channel->avatar_path);

    // Served by us, same origin.
    $this->get($channel->avatarUrl())->assertOk()->assertHeader('Content-Type', 'image/webp');
});

it('keeps initials when the avatar is refused', function () {
    $workspace = Workspace::factory()->create();
    $channel = app(CurrentWorkspace::class)->runAs($workspace, fn () => channelIn($workspace, SocialProvider::Facebook, ['avatar_source_url' => 'https://cdn.example.com/page.html']));

    bindAvatarFetcher(avatarFetcher(new ScriptedResolver(['cdn.example.com' => ['151.101.1.1']]), [
        'https://cdn.example.com/page.html' => new Response(200, ['Content-Type' => 'image/png'], '<html></html>'),
    ]));

    StoreChannelAvatar::dispatchSync($channel->id);

    expect($channel->fresh()->avatar_path)->toBeNull()
        ->and($channel->fresh()->avatarUrl())->toBeNull();
});

it('replaces the old file on refresh and keeps it when a refresh fails', function () {
    $workspace = Workspace::factory()->create();
    $channel = app(CurrentWorkspace::class)->runAs($workspace, fn () => channelIn($workspace, SocialProvider::Facebook, ['avatar_source_url' => 'https://cdn.example.com/a.png']));

    bindAvatarFetcher(avatarFetcher(new ScriptedResolver(['cdn.example.com' => ['151.101.1.1']]), ['https://cdn.example.com/a.png' => new Response(200, [], pngBytes(300, 200))]));
    StoreChannelAvatar::dispatchSync($channel->id);
    $first = $channel->fresh()->avatar_path;

    bindAvatarFetcher(avatarFetcher(new ScriptedResolver(['cdn.example.com' => ['151.101.1.1']]), ['https://cdn.example.com/a.png' => new Response(200, [], pngBytes(320, 320, 20))]));
    $this->artisan('channels:refresh-avatars')->assertSuccessful();
    $second = $channel->fresh()->avatar_path;

    expect($second)->not->toBe($first);
    Storage::disk('local')->assertMissing($first);
    Storage::disk('local')->assertExists($second);

    // The platform is down: the last good copy stays.
    bindAvatarFetcher(avatarFetcher(new ScriptedResolver(['cdn.example.com' => ['151.101.1.1']]), ['https://cdn.example.com/a.png' => new Response(500)]));
    StoreChannelAvatar::dispatchSync($channel->id);

    expect($channel->fresh()->avatar_path)->toBe($second);
});

it('serves an avatar only inside its workspace', function () {
    $owner = User::factory()->withWorkspace()->create();
    $other = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;

    $channel = app(CurrentWorkspace::class)->runAs($workspace, fn () => channelIn($workspace));
    Storage::disk('local')->put("avatars/{$workspace->id}/{$channel->id}-x.webp", 'RIFF....WEBP');
    $channel->forceFill(['avatar_path' => "avatars/{$workspace->id}/{$channel->id}-x.webp"])->save();

    $this->actingAs($owner)->get($channel->avatarUrl())->assertOk()->assertHeader('Cache-Control', 'max-age=86400, private');
    $this->actingAs($other)->get($channel->avatarUrl())->assertNotFound();
});

it('never exposes the platform avatar URL to the browser', function () {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    app(CurrentWorkspace::class)->runAs($workspace, fn () => channelIn($workspace, SocialProvider::Facebook, ['avatar_source_url' => 'https://scontent.xx.fbcdn.net/v/t1/abc.jpg?token=secret']));

    $html = $this->actingAs($user)->get('/channels')->assertOk()->getContent();

    expect($html)->not->toContain('fbcdn')->not->toContain('token=secret');
});

it('gives up on a slow avatar host', function () {
    config(['media.avatars.timeout' => 2]);
    $resolver = new ScriptedResolver(['cdn.example.com' => ['151.101.1.1']]);
    $sent = [];
    $fetcher = avatarFetcher($resolver, [
        'https://cdn.example.com/a.png' => fn (RequestInterface $request) => throw new ConnectException('Operation timed out', $request),
    ], $sent);

    expect(fn () => $fetcher->fetch('https://cdn.example.com/a.png'))->toThrow(AvatarRejected::class, 'ConnectException');
    expect($sent[0]['options']['timeout'])->toEqual(2)
        ->and($sent[0]['options']['connect_timeout'])->toEqual(2);
});
