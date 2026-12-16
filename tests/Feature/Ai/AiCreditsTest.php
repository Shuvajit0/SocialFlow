<?php

use App\Models\AiCreditBalance;
use App\Models\AiCreditLedgerEntry;
use App\Models\Workspace;
use App\Services\Ai\AiCredits;
use App\Services\Ai\Exceptions\InsufficientAiCredits;
use Carbon\CarbonImmutable;

beforeEach(function () {
    [$this->workspace, $this->owner] = teamWorkspace('free');
    $this->credits = app(AiCredits::class);
});

it('gives each plan its monthly text and image credits', function (string $plan, int $text, int $image) {
    $this->workspace->update(['plan' => $plan]);

    $balance = aiBalance($this->workspace);

    expect($balance->text_credits_limit)->toBe($text)
        ->and($balance->image_credits_limit)->toBe($image)
        ->and($balance->period_start->toDateString())->toBe(now()->utc()->startOfMonth()->toDateString());
})->with([
    ['free', 50, 5],
    ['starter', 500, 30],
    ['pro', 2000, 150],
    ['agency', 10000, 500],
]);

it('applies a plan upgrade to the current month at once', function () {
    expect(aiBalance($this->workspace)->text_credits_limit)->toBe(50);

    $this->workspace->update(['plan' => 'pro']);

    expect(aiBalance($this->workspace)->text_credits_limit)->toBe(2000)
        ->and(AiCreditBalance::acrossWorkspaces()->count())->toBe(1);
});

it('reserves, then charges the real token cost', function () {
    $entry = $this->credits->reserve($this->workspace, $this->owner, 'caption', 2);

    expect(aiBalance($this->workspace)->text_credits_reserved)->toBe(2)
        ->and($entry->status)->toBe(AiCreditLedgerEntry::STATUS_RESERVED);

    $this->credits->charge($entry, 700, 200, 'openai', 'gpt-test');

    $balance = aiBalance($this->workspace);
    expect($balance->text_credits_reserved)->toBe(0)
        ->and($balance->text_credits_used)->toBe(1)
        ->and($entry->fresh()->status)->toBe(AiCreditLedgerEntry::STATUS_CHARGED)
        ->and($entry->fresh()->credits)->toBe(1)
        ->and($entry->fresh()->input_tokens)->toBe(700)
        ->and($entry->fresh()->model)->toBe('gpt-test');
});

it('applies the model multiplier', function () {
    $entry = $this->credits->reserve($this->workspace, $this->owner, 'caption', 1);
    $this->credits->charge($entry, 900, 100, 'anthropic', 'claude-opus-5-5');

    expect($entry->fresh()->credits)->toBe(3)
        ->and($this->credits->multiplier('some-small-model'))->toBe(1.0);
});

it('charges the full real cost when it is above the reservation, then blocks the next reservation', function () {
    leaveAiCredits($this->workspace, 2);

    $entry = $this->credits->reserve($this->workspace, $this->owner, 'caption', 1);
    $this->credits->charge($entry, 4000, 1000, 'fake', null);

    $balance = aiBalance($this->workspace);
    expect($entry->fresh()->credits)->toBe(5)
        ->and($balance->text_credits_used)->toBe(53)
        ->and($balance->text_credits_reserved)->toBe(0)
        // Never negative, even after an overage.
        ->and($this->credits->remaining($balance))->toBe(0)
        ->and($this->credits->summary($this->workspace)['remaining'])->toBe(0);

    expect(fn () => $this->credits->reserve($this->workspace, $this->owner, 'caption', 1))
        ->toThrow(InsufficientAiCredits::class);
});

it('lets only one of two concurrent reservations take the last credit', function () {
    leaveAiCredits($this->workspace, 1);

    $first = $this->credits->reserve($this->workspace, $this->owner, 'caption', 1);

    // The second request arrives while the first is still in flight.
    expect(fn () => $this->credits->reserve($this->workspace, $this->owner, 'caption', 1))
        ->toThrow(InsufficientAiCredits::class);

    $this->credits->charge($first, 100, 50);

    $balance = aiBalance($this->workspace);
    expect($balance->text_credits_used)->toBe(50)
        ->and($balance->text_credits_reserved)->toBe(0)
        ->and(AiCreditLedgerEntry::acrossWorkspaces()->count())->toBe(1);
});

it('refunds a reservation, idempotently', function () {
    $entry = $this->credits->reserve($this->workspace, $this->owner, 'rewrite', 3);

    $this->credits->refund($entry, 'RuntimeException');
    $this->credits->refund($entry, 'RuntimeException');
    $this->credits->charge($entry, 1000, 1000);

    $balance = aiBalance($this->workspace);
    expect($balance->text_credits_reserved)->toBe(0)
        ->and($balance->text_credits_used)->toBe(0)
        ->and($entry->fresh()->status)->toBe(AiCreditLedgerEntry::STATUS_REFUNDED)
        ->and($entry->fresh()->credits)->toBe(0);
});

it('charges only once', function () {
    $entry = $this->credits->reserve($this->workspace, $this->owner, 'rewrite', 1);

    $this->credits->charge($entry, 500, 100);
    $this->credits->charge($entry, 500, 100);

    expect(aiBalance($this->workspace)->text_credits_used)->toBe(1);
});

it('estimates more credits for Bangla and Japanese than for the same English text', function () {
    $english = str_repeat('Fresh bread every morning, delivered to your door. ', 100);
    $bangla = str_repeat('প্রতিদিন সকালে তাজা রুটি, আপনার দরজায় পৌঁছে দেওয়া হয়। ', 100);
    $japanese = str_repeat('毎朝焼きたてのパンをご自宅までお届けします。', 100);

    $en = $this->credits->estimate($english, 400);

    expect($this->credits->estimate($bangla, 400))->toBeGreaterThan($en)
        ->and($this->credits->estimate($japanese, 400))->toBeGreaterThan($en)
        // Bytes, not characters: 3 bytes per Bangla / CJK character.
        ->and($this->credits->estimate(str_repeat('ক', 1000), 0))->toBe(2)
        ->and($this->credits->estimate(str_repeat('k', 1000), 0))->toBe(1);
});

it('keeps the image bucket separate from text', function () {
    $entry = $this->credits->reserve($this->workspace, $this->owner, 'image', 2, AiCreditLedgerEntry::TYPE_IMAGE);
    $this->credits->charge($entry, 0, 0);

    $balance = aiBalance($this->workspace);
    expect($balance->image_credits_used)->toBe(1)
        ->and($balance->text_credits_used)->toBe(0);
});

it('starts a fresh balance each month, idempotently', function () {
    CarbonImmutable::setTestNow('2027-01-20 12:00:00');
    $other = Workspace::factory()->create();
    $entry = $this->credits->reserve($this->workspace, $this->owner, 'caption', 1);
    $this->credits->charge($entry, 3000, 0);

    $this->artisan('ai:credits:rollover')->assertSuccessful();
    $this->artisan('ai:credits:rollover')->assertSuccessful();
    expect(AiCreditBalance::acrossWorkspaces()->count())->toBe(2);

    CarbonImmutable::setTestNow('2027-02-01 00:05:00');
    $this->artisan('ai:credits:rollover')->assertSuccessful();
    $this->artisan('ai:credits:rollover')->assertSuccessful();
    aiBalance($this->workspace); // lazy creation must not duplicate either

    expect(AiCreditBalance::acrossWorkspaces()->count())->toBe(4)
        ->and(AiCreditBalance::acrossWorkspaces()->where('workspace_id', $other->id)->count())->toBe(2);

    $february = aiBalance($this->workspace);
    $january = AiCreditBalance::acrossWorkspaces()->where('workspace_id', $this->workspace->id)
        ->whereDate('period_start', '2027-01-01')->firstOrFail();

    expect($february->period_start->toDateString())->toBe('2027-02-01')
        ->and($february->text_credits_used)->toBe(0)
        ->and($this->credits->remaining($february))->toBe(50)
        // Unused credits don't carry over; last month is untouched.
        ->and($january->text_credits_used)->toBe(3)
        ->and($this->credits->summary($this->workspace)['resets_at'])->toStartWith('2027-03-01');
});

it('settles a reservation made last month against last month', function () {
    CarbonImmutable::setTestNow('2027-01-31 23:59:00');
    $entry = $this->credits->reserve($this->workspace, $this->owner, 'caption', 1);

    CarbonImmutable::setTestNow('2027-02-01 00:01:00');
    $this->credits->charge($entry, 100, 100);

    expect(aiBalance($this->workspace)->text_credits_used)->toBe(0)
        ->and(AiCreditBalance::acrossWorkspaces()->whereKey($entry->balance_id)->value('text_credits_used'))->toBe(1);
});

it('refunds stale reservations of crashed requests', function () {
    $stale = $this->credits->reserve($this->workspace, $this->owner, 'caption', 2);
    $stale->forceFill(['created_at' => now()->subMinutes(11)])->save();
    $fresh = $this->credits->reserve($this->workspace, $this->owner, 'caption', 1);

    $this->artisan('ai:release-stale-reservations')->assertSuccessful();

    expect($stale->fresh()->status)->toBe(AiCreditLedgerEntry::STATUS_REFUNDED)
        ->and($fresh->fresh()->status)->toBe(AiCreditLedgerEntry::STATUS_RESERVED)
        ->and(aiBalance($this->workspace)->text_credits_reserved)->toBe(1);
});

it('never shares balances between workspaces', function () {
    [$other, $otherOwner] = teamWorkspace('free');
    leaveAiCredits($other, 0);

    $this->credits->reserve($this->workspace, $this->owner, 'caption', 1);

    expect(fn () => $this->credits->reserve($other, $otherOwner, 'caption', 1))->toThrow(InsufficientAiCredits::class)
        ->and(aiBalance($this->workspace)->text_credits_reserved)->toBe(1);
});
