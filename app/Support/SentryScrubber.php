<?php

namespace App\Support;

use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\UserDataBag;

/**
 * Keeps user content out of Sentry (docs/PLAN.md, "Privacy"): post text, AI
 * briefs / prompts / answers, agent goals, comments, tokens, passwords and
 * emails never leave the app. Wired in config/sentry.php (static callables,
 * so `config:cache` works).
 *
 * - request: only method, URL path (no query string) and a few headers;
 *   no body, cookies, query string, IP or env.
 * - user: id only.
 * - extra / contexts / tags: keys that may hold content or secrets dropped.
 * - exception messages and messages: SQL (with its bindings) cut off, emails,
 *   URLs' query strings and long token-like strings redacted, capped.
 * - breadcrumbs: messages redacted the same way, metadata reduced to safe keys.
 */
class SentryScrubber
{
    /** Keys whose values may be user content or secrets (matched as substrings). */
    protected const SENSITIVE_KEY = '/content|brief|text|goal|prompt|body|message|caption|comment|token|secret|password|passwd|email|cookie|authorization|session|signature|key|answer|input|output|plan/i';

    /** Request headers worth keeping (no cookies, auth, IPs). */
    protected const SAFE_HEADERS = ['content-type', 'accept', 'user-agent', 'x-inertia', 'x-requested-with'];

    /** Breadcrumb metadata keys that never carry content. */
    protected const SAFE_METADATA = ['method', 'status_code', 'job', 'queue', 'connection', 'attempts', 'command', 'exit_code', 'channel', 'notification', 'notifiable', 'level', 'duration', 'executionTimeMs', 'name'];

    protected const MAX_MESSAGE = 300;

    public static function beforeSend(Event $event, ?EventHint $hint = null): ?Event
    {
        $event->setRequest(self::request($event->getRequest()));

        $user = $event->getUser();
        $event->setUser($user?->getId() !== null ? UserDataBag::createFromUserIdentifier($user->getId()) : null);

        $event->setExtra(self::filterKeys($event->getExtra()));
        $event->setTags(array_map(fn ($v) => self::redact((string) $v), self::filterKeys($event->getTags())));

        foreach ($event->getContexts() as $name => $data) {
            if (is_array($data) && ! in_array($name, ['os', 'runtime', 'trace', 'app', 'device'], true)) {
                $event->setContext((string) $name, self::filterKeys($data));
            }
        }

        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(self::redact($exception->getValue()));
        }

        if ($event->getMessage() !== null) {
            $event->setMessage(self::redact($event->getMessage()));
        }

        $event->setBreadcrumb(array_values(array_filter(array_map(
            fn (Breadcrumb $b) => self::beforeBreadcrumb($b),
            $event->getBreadcrumbs(),
        ))));

        return $event;
    }

    public static function beforeBreadcrumb(Breadcrumb $breadcrumb): ?Breadcrumb
    {
        $clean = new Breadcrumb(
            $breadcrumb->getLevel(),
            $breadcrumb->getType(),
            $breadcrumb->getCategory(),
            $breadcrumb->getMessage() !== null ? self::redact($breadcrumb->getMessage()) : null,
            array_map(
                fn ($v) => is_scalar($v) ? self::redact((string) $v) : null,
                array_intersect_key($breadcrumb->getMetadata(), array_flip(self::SAFE_METADATA)),
            ),
            $breadcrumb->getTimestamp(),
        );

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    protected static function request(array $request): array
    {
        $headers = [];

        foreach ($request['headers'] ?? [] as $name => $value) {
            if (in_array(strtolower((string) $name), self::SAFE_HEADERS, true)) {
                $headers[$name] = $value;
            }
        }

        return array_filter([
            'method' => $request['method'] ?? null,
            'url' => isset($request['url']) ? strtok((string) $request['url'], '?') : null,
            'headers' => $headers,
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    protected static function filterKeys(array $data): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::SENSITIVE_KEY, $key)) {
                continue;
            }

            $clean[$key] = match (true) {
                is_array($value) => self::filterKeys($value),
                is_string($value) => self::redact($value),
                default => $value,
            };
        }

        return $clean;
    }

    /**
     * Messages may quote user data: a QueryException's message ends with the
     * SQL and its bindings (post text), provider errors may echo request URLs
     * with access tokens. Keep the head, redact the rest.
     */
    public static function redact(string $text): string
    {
        // Laravel's QueryException: "SQLSTATE[...] ... (Connection: x, SQL: insert ...)".
        $text = (string) preg_replace('/,?\s*SQL:\s.*$/s', ' [SQL removed])', $text);
        $text = (string) preg_replace('/[^\s@<>"\']+@[^\s@<>"\']+\.[a-z]{2,}/i', '[email]', $text);
        $text = (string) preg_replace('#(https?://[^\s?"\']+)\?[^\s"\']*#i', '$1?[query]', $text);
        $text = (string) preg_replace('/\b(bearer|token|key|secret|password)([=:\s]+)\S+/i', '$1$2[redacted]', $text);
        $text = (string) preg_replace('/[A-Za-z0-9_\-\.=+\/]{40,}/', '[redacted]', $text);
        $text = (string) preg_replace('/"[^"]{40,}"/', '"[text]"', $text);

        return mb_strlen($text) > self::MAX_MESSAGE ? mb_substr($text, 0, self::MAX_MESSAGE).'…' : $text;
    }
}
