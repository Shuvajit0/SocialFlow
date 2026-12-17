<?php

namespace App\Services\Media;

use App\Services\Media\Exceptions\AvatarRejected;
use App\Services\Net\HostResolver;
use App\Services\Net\PublicAddress;
use Closure;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;
use Intervention\Image\Interfaces\ImageManagerInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Downloads a channel avatar from the platform's URL and returns it as a
 * square WebP we can store and serve ourselves (StoreChannelAvatar).
 *
 * The URL comes from a third party, so it is treated as hostile (SSRF):
 * - https on port 443 only, no user:password in the URL.
 * - The host is resolved ONCE and every address must be public
 *   (App\Services\Net\PublicAddress). The request is then pinned to that
 *   address with CURLOPT_RESOLVE, so a DNS rebind between the check and the
 *   connection can't send it to 127.0.0.1 or the cloud metadata IP. TLS still
 *   verifies the certificate against the original host name.
 * - No proxy (a proxy would resolve the name itself), no automatic redirects:
 *   a redirect is followed by hand at most media.avatars.max_redirects times,
 *   and each hop is checked, resolved and pinned again.
 * - At most media.avatars.max_bytes (Content-Length and bytes actually read),
 *   media.avatars.timeout seconds.
 * - The type is sniffed from the bytes (finfo), never taken from
 *   Content-Type; only JPEG / PNG / WebP / GIF. The image is decoded and
 *   re-encoded, which drops metadata and anything that is not pixels.
 */
class AvatarFetcher
{
    /**
     * @param  (Closure(RequestInterface, array<string, mixed>): PromiseInterface)|null  $handler  Guzzle handler (tests)
     */
    public function __construct(
        protected HostResolver $resolver,
        protected ImageManagerInterface $images,
        protected ?Closure $handler = null,
    ) {}

    /**
     * @return string WebP bytes
     *
     * @throws AvatarRejected
     */
    public function fetch(string $url): string
    {
        $maxRedirects = (int) config('media.avatars.max_redirects', 2);

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            $response = $this->request($url);
            $status = $response->getStatusCode();

            if ($status >= 300 && $status < 400 && $response->hasHeader('Location')) {
                $url = (string) UriResolver::resolve(Utils::uriFor($url), Utils::uriFor($response->getHeaderLine('Location')));

                continue;
            }

            if ($status !== 200) {
                throw new AvatarRejected("Unexpected status {$status}.");
            }

            return $this->reencode($this->body($response));
        }

        throw new AvatarRejected('Too many redirects.');
    }

    /**
     * One pinned request, no redirects followed.
     */
    protected function request(string $url): ResponseInterface
    {
        [$host, $port] = $this->target($url);
        $ip = $this->pinnedAddress($host);
        $max = (int) config('media.avatars.max_bytes');
        $timeout = (float) config('media.avatars.timeout', 5);

        try {
            return $this->client()->request('GET', $url, [
                'allow_redirects' => false,
                'http_errors' => false,
                'stream' => true,
                'timeout' => $timeout,
                'connect_timeout' => $timeout,
                'read_timeout' => $timeout,
                // An empty proxy turns off any HTTP(S)_PROXY from the
                // environment: the proxy would resolve the host itself.
                'proxy' => '',
                'headers' => ['Accept' => 'image/*', 'User-Agent' => 'SocialFlow-AvatarFetcher/1.0'],
                'curl' => [
                    CURLOPT_RESOLVE => [$host.':'.$port.':'.(str_contains($ip, ':') ? '['.$ip.']' : $ip)],
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                    CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
                    CURLOPT_FOLLOWLOCATION => false,
                ],
                'on_headers' => function (ResponseInterface $response) use ($max): void {
                    $length = $response->getHeaderLine('Content-Length');

                    if ($length !== '' && (int) $length > $max) {
                        throw new AvatarRejected('Avatar too large.');
                    }
                },
            ]);
        } catch (GuzzleException $e) {
            $previous = $e->getPrevious();

            throw $previous instanceof AvatarRejected ? $previous : new AvatarRejected('Download failed ('.class_basename($e).').', 0, $e);
        }
    }

    /**
     * @return array{0: string, 1: int}
     */
    protected function target(string $url): array
    {
        $parts = parse_url($url);

        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || blank($parts['host'] ?? null)) {
            throw new AvatarRejected('Only https URLs are allowed.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new AvatarRejected('Credentials in the URL are not allowed.');
        }

        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            throw new AvatarRejected('Only port 443 is allowed.');
        }

        return [strtolower(trim((string) $parts['host'], '[]')), 443];
    }

    /**
     * Resolve once; every answer must be public (a mixed answer is refused:
     * curl could pick any of them). Returns the address to connect to.
     */
    protected function pinnedAddress(string $host): string
    {
        $ips = $this->resolver->resolve($host);

        if ($ips === []) {
            throw new AvatarRejected('Host does not resolve.');
        }

        foreach ($ips as $ip) {
            if (! PublicAddress::check($ip)) {
                throw new AvatarRejected('Host resolves to a non-public address.');
            }
        }

        return $ips[0];
    }

    protected function body(ResponseInterface $response): string
    {
        $max = (int) config('media.avatars.max_bytes');
        $stream = $response->getBody();
        $bytes = '';

        try {
            while (! $stream->eof()) {
                $bytes .= $stream->read(65536);

                if (strlen($bytes) > $max) {
                    throw new AvatarRejected('Avatar too large.');
                }
            }
        } finally {
            $stream->close();
        }

        if ($bytes === '') {
            throw new AvatarRejected('Empty response.');
        }

        return $bytes;
    }

    protected function reencode(string $bytes): string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);

        if (! in_array($mime, (array) config('media.avatars.mimes'), true)) {
            throw new AvatarRejected('Not an allowed image type.');
        }

        $size = (int) config('media.avatars.size', 256);

        try {
            return (string) $this->images->read($bytes)
                ->cover($size, $size)
                ->toWebp(quality: (int) config('media.webp_quality', 80));
        } catch (Throwable $e) {
            throw new AvatarRejected('Image could not be decoded.', 0, $e);
        }
    }

    protected function client(): Client
    {
        return new Client($this->handler !== null ? ['handler' => HandlerStack::create($this->handler)] : []);
    }
}
