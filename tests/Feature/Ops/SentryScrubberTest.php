<?php

use App\Support\SentryScrubber;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\SentrySdk;
use Sentry\UserDataBag;

function sentryEvent(): Event
{
    $event = Event::createEvent();

    $event->setRequest([
        'method' => 'POST',
        'url' => 'https://app.socialflow.app/ai/compose?token=abc',
        'data' => ['brief' => 'Our secret launch: Spring Mango Cake', 'content' => 'Big news!'],
        'cookies' => ['socialflow_session' => 'xyz'],
        'query_string' => 'token=abc',
        'env' => ['REMOTE_ADDR' => '203.0.113.9'],
        'headers' => ['Authorization' => 'Bearer sk-live', 'Cookie' => 'a=b', 'Content-Type' => 'application/json', 'X-Forwarded-For' => '203.0.113.9'],
    ]);
    $event->setUser(UserDataBag::createFromArray(['id' => 42, 'email' => 'owner@bakery.test', 'ip_address' => '203.0.113.9', 'username' => 'Rahim']));
    $event->setExtra(['post_content' => 'Big news!', 'workspace_id' => 7, 'nested' => ['access_token' => 'EAAB', 'job' => 'PublishToChannel']]);
    $event->setContext('agent', ['goal' => '3 posts about mangoes', 'run_id' => 5]);
    $event->setTags(['workspace' => '7', 'email' => 'owner@bakery.test']);
    $event->setExceptions([new ExceptionDataBag(new RuntimeException(
        'SQLSTATE[22001]: String data, right truncated (Connection: pgsql, SQL: insert into "posts" ("content") values (Our secret launch: Spring Mango Cake))',
    ))]);
    $event->setBreadcrumb([
        new Breadcrumb('info', 'http', 'http', 'GET https://graph.facebook.com/v21.0/me?access_token=EAABsecret', ['url' => 'https://graph.facebook.com/v21.0/me?access_token=EAABsecret', 'method' => 'GET', 'status_code' => 200]),
    ]);

    return $event;
}

it('keeps post content, prompts, tokens and emails out of Sentry', function () {
    $event = SentryScrubber::beforeSend(sentryEvent());
    $payload = json_encode([
        $event->getRequest(), $event->getExtra(), $event->getContexts(), $event->getTags(),
        array_map(fn ($e) => $e->getValue(), $event->getExceptions()),
        array_map(fn (Breadcrumb $b) => [$b->getMessage(), $b->getMetadata()], $event->getBreadcrumbs()),
        $event->getUser()?->getIpAddress(), $event->getUser()?->getEmail(), $event->getUser()?->getUsername(),
    ]);

    foreach (['Mango', 'Big news', 'xyz', 'sk-live', 'EAAB', 'owner@bakery.test', '203.0.113.9', 'Rahim', 'token=abc', '3 posts about'] as $secret) {
        expect($payload)->not->toContain($secret);
    }
});

it('keeps what is useful for debugging', function () {
    $event = SentryScrubber::beforeSend(sentryEvent());

    expect($event->getUser()?->getId())->toBe(42)
        ->and($event->getRequest())->toBe([
            'method' => 'POST',
            'url' => 'https://app.socialflow.app/ai/compose',
            'headers' => ['Content-Type' => 'application/json'],
        ])
        ->and($event->getExtra()['workspace_id'])->toBe(7)
        ->and($event->getExtra()['nested'])->toBe(['job' => 'PublishToChannel'])
        ->and($event->getContexts()['agent'])->toBe(['run_id' => 5])
        ->and($event->getExceptions()[0]->getValue())->toStartWith('SQLSTATE[22001]: String data, right truncated')
        ->and($event->getBreadcrumbs()[0]->getMetadata())->toBe(['method' => 'GET', 'status_code' => '200']);
});

it('caps long messages', function () {
    expect(mb_strlen(SentryScrubber::redact(str_repeat('word ', 200))))->toBeLessThanOrEqual(301);
});

it('is wired into the Sentry config with privacy-sensitive integrations off', function () {
    expect(config('sentry.send_default_pii'))->toBeFalse()
        ->and(config('sentry.before_send'))->toBe([SentryScrubber::class, 'beforeSend'])
        ->and(config('sentry.before_breadcrumb'))->toBe([SentryScrubber::class, 'beforeBreadcrumb'])
        ->and(config('sentry.breadcrumbs.sql_bindings'))->toBeFalse()
        ->and(config('sentry.breadcrumbs.http_client_requests'))->toBeFalse()
        ->and(config('sentry.tracing.gen_ai'))->toBeFalse()
        ->and(config('sentry.tracing.gen_ai_chat'))->toBeFalse();
});

it('does nothing without a DSN', function () {
    config(['sentry.dsn' => null]);

    expect(SentrySdk::getCurrentHub()->getClient()?->getOptions()->getDsn())->toBeNull();
});
