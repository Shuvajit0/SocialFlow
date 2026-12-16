<?php

/*
|--------------------------------------------------------------------------
| AI assistant (composer helper) and AI credits
|--------------------------------------------------------------------------
|
| docs/PLAN.md, "AI captions and Agent mode" and "Monthly AI credits".
| The AI provider itself (OpenAI / Anthropic / Gemini, keys) is configured
| in config/ai.php (laravel/ai); AI_PROVIDER picks the default one.
|
| driver: "fake" = App\Services\Ai\FakeAiWriter (deterministic, no network;
| tests and e2e); "sdk" = App\Services\Ai\SdkAiWriter through laravel/ai.
|
| Prompts and AI answers are never logged or stored: the ledger keeps only
| the action, model, provider, token counts and credits.
|
*/

return [
    'driver' => env('AI_DRIVER', 'fake'),

    // null = laravel/ai's default for the provider. Must be a model the
    // provider in AI_PROVIDER serves.
    'provider' => env('AI_PROVIDER'),
    'model' => env('AI_MODEL'),

    // Seconds the composer waits for the provider (the call is synchronous).
    'timeout' => (int) env('AI_TIMEOUT', 30),

    // Upper bound on the answer per action; also the output part of the
    // credit reservation.
    'max_output_tokens' => [
        'caption' => 400,
        'rewrite' => 500,
        'shorten' => 400,
        'hashtags' => 150,
        'translate' => 1000,
        'variants' => 1200,
    ],

    'credits' => [
        // 1 text credit = about 1,000 tokens (input + output).
        'tokens_per_credit' => 1000,

        // Reservation estimate for the input: UTF-8 bytes per token. Bytes,
        // not characters, so Bangla / Hindi / CJK text (3 bytes a character,
        // and more tokens a character) is not underestimated.
        'bytes_per_token' => 2,

        // Pricier models use more credits per token. Keys are fnmatch
        // patterns against the model name; the first match wins.
        'model_multipliers' => [
            'claude-opus-*' => 3,
            'gpt-*-pro*' => 3,
            'gemini-*-pro*' => 2,
        ],

        // A reservation older than this (the request died mid-call) is refunded
        // by ai:release-stale-reservations.
        'stale_reservation_minutes' => 10,
    ],

    // AI requests per user per workspace per minute.
    'rate_limit_per_minute' => (int) env('AI_RATE_LIMIT_PER_MINUTE', 20),

    'limits' => [
        'brief' => 2000,
        'text' => 5000,
        'brand_field' => 2000,
    ],

    'fake' => [
        // Tests flip this to make FakeAiWriter throw like a provider outage.
        'fail' => (bool) env('AI_FAKE_FAIL', false),
    ],
];
