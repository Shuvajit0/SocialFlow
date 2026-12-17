<?php

namespace App\Services\Ai;

use App\Models\AiCreditBalance;
use App\Models\AiCreditLedgerEntry;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Ai\Exceptions\InsufficientAiCredits;
use App\Services\Plans\PlanLimits;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Monthly AI credits (docs/PLAN.md, "Monthly AI credits").
 *
 * Every AI call: reserve() an estimate before calling the provider, then
 * charge() the real token cost on success or refund() on failure. All three
 * are single conditional UPDATEs on ai_credit_balances, so concurrent
 * requests can't spend past the limit, and charge / refund are idempotent
 * (guarded status transition on the ledger row).
 *
 * A charge is never capped at the reservation: if the real cost is higher,
 * `used` may end above the limit for that one call; the next reserve() then
 * fails. remaining() is never negative.
 *
 * Periods are UTC calendar months; a new month gets a fresh row (no carry-over).
 * Publishing never touches credits.
 */
class AiCredits
{
    public function __construct(protected PlanLimits $limits) {}

    public function periodStart(?CarbonImmutable $at = null): CarbonImmutable
    {
        return ($at ?? CarbonImmutable::now())->utc()->startOfMonth();
    }

    /**
     * The current month's balance, created if missing (idempotent, safe under
     * concurrency: insertOrIgnore on the unique key). Limits follow the
     * workspace's current plan, so an upgrade applies at once.
     */
    public function balanceFor(Workspace $workspace, ?CarbonImmutable $at = null): AiCreditBalance
    {
        $period = $this->periodStart($at)->toDateString();
        $text = $this->limits->aiTextCredits($workspace);
        $image = $this->limits->aiImageCredits($workspace);
        $now = CarbonImmutable::now();

        DB::table('ai_credit_balances')->insertOrIgnore([
            'workspace_id' => $workspace->id,
            'period_start' => $period,
            'text_credits_limit' => $text,
            'image_credits_limit' => $image,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $balance = AiCreditBalance::acrossWorkspaces()
            ->where('workspace_id', $workspace->id)
            ->whereDate('period_start', $period)
            ->firstOrFail();

        // Admin-granted bonus credits (super-admin panel) count for this month only.
        $text += (int) $balance->text_credits_bonus;

        if ($balance->text_credits_limit !== $text || $balance->image_credits_limit !== $image) {
            DB::table('ai_credit_balances')->where('id', $balance->id)->update([
                'text_credits_limit' => $text,
                'image_credits_limit' => $image,
                'updated_at' => $now,
            ]);
            $balance->refresh();
        }

        return $balance;
    }

    /**
     * Bonus text credits for this month (super-admin panel); they raise the
     * limit at once and end with the month.
     */
    public function grantBonus(Workspace $workspace, int $credits): AiCreditBalance
    {
        $balance = $this->balanceFor($workspace);

        DB::table('ai_credit_balances')->where('id', $balance->id)->update([
            'text_credits_bonus' => DB::raw('text_credits_bonus + '.max(0, $credits)),
            'updated_at' => CarbonImmutable::now(),
        ]);

        return $this->balanceFor($workspace);
    }

    public function remaining(AiCreditBalance $balance, string $type = AiCreditLedgerEntry::TYPE_TEXT): int
    {
        $prefix = $this->prefix($type);

        return max(0, $balance->{"{$prefix}_limit"} - $balance->{"{$prefix}_used"} - $balance->{"{$prefix}_reserved"});
    }

    /**
     * What the composer and settings show (remaining is never negative).
     *
     * @return array{remaining: int, limit: int, used: int, resets_at: string, image_remaining: int, image_limit: int}
     */
    public function summary(Workspace $workspace): array
    {
        $balance = $this->balanceFor($workspace);

        return [
            'remaining' => $this->remaining($balance),
            'limit' => $balance->text_credits_limit,
            'used' => $balance->text_credits_used,
            'resets_at' => $this->periodStart()->addMonth()->toIso8601String(),
            'image_remaining' => $this->remaining($balance, AiCreditLedgerEntry::TYPE_IMAGE),
            'image_limit' => $balance->image_credits_limit,
        ];
    }

    /**
     * Credits to reserve for a call: input estimated from UTF-8 bytes (so
     * non-Latin text is not underestimated) plus the maximum answer.
     */
    public function estimate(string $input, int $maxOutputTokens, ?string $model = null): int
    {
        $bytesPerToken = max(1, (int) config('assistant.credits.bytes_per_token', 2));
        $inputTokens = (int) ceil(strlen($input) / $bytesPerToken);

        return $this->creditsFor($inputTokens + max(0, $maxOutputTokens), $model);
    }

    public function creditsFor(int $tokens, ?string $model = null): int
    {
        $perCredit = max(1, (int) config('assistant.credits.tokens_per_credit', 1000));

        return max(1, (int) ceil(max(0, $tokens) * $this->multiplier($model) / $perCredit));
    }

    public function multiplier(?string $model): float
    {
        if ($model === null || $model === '') {
            return 1.0;
        }

        foreach ((array) config('assistant.credits.model_multipliers', []) as $pattern => $multiplier) {
            if (fnmatch((string) $pattern, $model)) {
                return max(0.0, (float) $multiplier);
            }
        }

        return 1.0;
    }

    /**
     * @throws InsufficientAiCredits
     */
    public function reserve(Workspace $workspace, ?User $user, string $action, int $credits, string $type = AiCreditLedgerEntry::TYPE_TEXT, ?int $agentRunId = null): AiCreditLedgerEntry
    {
        $prefix = $this->prefix($type);
        $credits = max(1, $credits);
        $balance = $this->balanceFor($workspace);

        return DB::transaction(function () use ($workspace, $user, $action, $credits, $type, $prefix, $balance, $agentRunId): AiCreditLedgerEntry {
            $reserved = DB::table('ai_credit_balances')
                ->where('id', $balance->id)
                ->whereRaw("{$prefix}_used + {$prefix}_reserved + ? <= {$prefix}_limit", [$credits])
                ->update([
                    "{$prefix}_reserved" => DB::raw("{$prefix}_reserved + {$credits}"),
                    'updated_at' => CarbonImmutable::now(),
                ]);

            if ($reserved === 0) {
                throw new InsufficientAiCredits($credits, $this->remaining($balance->refresh(), $type));
            }

            $entry = new AiCreditLedgerEntry([
                'balance_id' => $balance->id,
                'user_id' => $user?->id,
                'agent_run_id' => $agentRunId,
                'type' => $type,
                'action' => $action,
                'status' => AiCreditLedgerEntry::STATUS_RESERVED,
                'reserved_credits' => $credits,
            ]);
            $entry->workspace_id = $workspace->id;
            $entry->save();

            return $entry;
        });
    }

    /**
     * Charge the real cost (tokens × model multiplier), release the
     * reservation. No-op unless the entry is still reserved.
     */
    public function charge(AiCreditLedgerEntry $entry, int $inputTokens, int $outputTokens, ?string $provider = null, ?string $model = null): AiCreditLedgerEntry
    {
        $credits = $this->creditsFor($inputTokens + $outputTokens, $model);
        $prefix = $this->prefix($entry->type);

        DB::transaction(function () use ($entry, $credits, $prefix, $inputTokens, $outputTokens, $provider, $model): void {
            $moved = DB::table('ai_credit_ledger')
                ->where('id', $entry->id)
                ->where('status', AiCreditLedgerEntry::STATUS_RESERVED)
                ->update([
                    'status' => AiCreditLedgerEntry::STATUS_CHARGED,
                    'credits' => $credits,
                    'input_tokens' => max(0, $inputTokens),
                    'output_tokens' => max(0, $outputTokens),
                    'provider' => $provider === null ? null : mb_substr($provider, 0, 32),
                    'model' => $model === null ? null : mb_substr($model, 0, 128),
                    'updated_at' => CarbonImmutable::now(),
                ]);

            if ($moved === 0) {
                return;
            }

            $reserved = (int) $entry->reserved_credits;

            DB::table('ai_credit_balances')->where('id', $entry->balance_id)->update([
                "{$prefix}_reserved" => DB::raw("CASE WHEN {$prefix}_reserved > {$reserved} THEN {$prefix}_reserved - {$reserved} ELSE 0 END"),
                "{$prefix}_used" => DB::raw("{$prefix}_used + {$credits}"),
                'updated_at' => CarbonImmutable::now(),
            ]);
        });

        return $entry->refresh();
    }

    /**
     * Release the reservation. No-op unless the entry is still reserved.
     * $reason must never contain provider output or user text.
     */
    public function refund(AiCreditLedgerEntry $entry, ?string $reason = null): AiCreditLedgerEntry
    {
        $prefix = $this->prefix($entry->type);

        DB::transaction(function () use ($entry, $prefix, $reason): void {
            $moved = DB::table('ai_credit_ledger')
                ->where('id', $entry->id)
                ->where('status', AiCreditLedgerEntry::STATUS_RESERVED)
                ->update([
                    'status' => AiCreditLedgerEntry::STATUS_REFUNDED,
                    'credits' => 0,
                    'error' => $reason === null ? null : mb_substr($reason, 0, 255),
                    'updated_at' => CarbonImmutable::now(),
                ]);

            if ($moved === 0) {
                return;
            }

            $reserved = (int) $entry->reserved_credits;

            DB::table('ai_credit_balances')->where('id', $entry->balance_id)->update([
                "{$prefix}_reserved" => DB::raw("CASE WHEN {$prefix}_reserved > {$reserved} THEN {$prefix}_reserved - {$reserved} ELSE 0 END"),
                'updated_at' => CarbonImmutable::now(),
            ]);
        });

        return $entry->refresh();
    }

    /**
     * Refund reservations whose request died mid-call. Returns how many.
     */
    public function releaseStale(?int $minutes = null): int
    {
        $minutes ??= (int) config('assistant.credits.stale_reservation_minutes', 10);
        $released = 0;

        // An agent run reserves for its whole run (queued job, up to
        // agent.max_run_minutes): only stale once the run has ended or is
        // older than that.
        $agentCutoff = CarbonImmutable::now()->subMinutes(max($minutes, (int) config('agent.max_run_minutes', 15) + 5));

        AiCreditLedgerEntry::acrossWorkspaces()
            ->where('status', AiCreditLedgerEntry::STATUS_RESERVED)
            ->where('created_at', '<', CarbonImmutable::now()->subMinutes($minutes))
            ->where(fn ($q) => $q->whereNull('agent_run_id')
                ->orWhere('created_at', '<', $agentCutoff)
                ->orWhereNotExists(fn ($runs) => $runs->select(DB::raw(1))
                    ->from('agent_runs')
                    ->whereColumn('agent_runs.id', 'ai_credit_ledger.agent_run_id')
                    ->whereIn('agent_runs.status', ['queued', 'running'])))
            ->orderBy('id')
            ->each(function (AiCreditLedgerEntry $entry) use (&$released): void {
                if ($this->refund($entry, 'stale reservation')->status === AiCreditLedgerEntry::STATUS_REFUNDED) {
                    $released++;
                }
            });

        return $released;
    }

    protected function prefix(string $type): string
    {
        return match ($type) {
            AiCreditLedgerEntry::TYPE_TEXT => 'text_credits',
            AiCreditLedgerEntry::TYPE_IMAGE => 'image_credits',
            default => throw new InvalidArgumentException("Unknown AI credit type [{$type}]."),
        };
    }
}
