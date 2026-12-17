<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;

/**
 * Billing news for the workspace's billing owner (workspaces.owner_id) only:
 * bell and email (billing mail can't be turned off).
 */
class BillingNotification extends WorkspaceNotification
{
    public const PAYMENT_FAILED = 'payment_failed';

    public const DOWNGRADED = 'downgraded';

    public const TRIAL_ENDING = 'trial_ending';

    public const UNKNOWN_PRICE = 'unknown_price';

    /** Daily digest: scheduled posts failed because their channel is locked by the plan. */
    public const CHANNELS_LOCKED = 'channels_locked';

    /** Ownership transfer: the new billing owner must add a card ($date: next renewal). */
    public const OWNERSHIP_RECEIVED = 'ownership_received';

    /**
     * @param  string|null  $date  ISO 8601: when the grace period / trial ends
     */
    public function __construct(
        int $workspaceId,
        string $workspaceName,
        public string $kind,
        public ?string $date = null,
        public ?string $plan = null,
        public ?int $count = null,
    ) {
        parent::__construct($workspaceId, $workspaceName);
    }

    public static function for(Workspace $workspace, string $kind, ?string $date = null, ?string $plan = null, ?int $count = null): self
    {
        return new self($workspace->id, $workspace->name, $kind, $date, $plan, $count);
    }

    public function type(): NotificationType
    {
        return NotificationType::Billing;
    }

    public function title(): string
    {
        return match ($this->kind) {
            self::PAYMENT_FAILED => 'A payment failed',
            self::DOWNGRADED => 'Your workspace is now on the Free plan',
            self::TRIAL_ENDING => 'Your trial ends soon',
            self::UNKNOWN_PRICE => 'We could not match your subscription to a plan',
            self::OWNERSHIP_RECEIVED => 'You are now the billing owner',
            self::CHANNELS_LOCKED => (int) $this->count === 1
                ? '1 scheduled post failed: channel locked by plan'
                : ((int) $this->count).' scheduled posts failed: channel locked by plan',
            default => 'Billing update',
        };
    }

    public function body(): string
    {
        $date = $this->formattedDate();
        $plan = ucfirst((string) ($this->plan ?? 'paid'));

        return match ($this->kind) {
            self::PAYMENT_FAILED => "We couldn't charge your card. Your {$plan} plan stays until {$date}; update your payment method before then to keep it.",
            self::DOWNGRADED => 'Your paid plan has ended. Posts, channels, members and clients stay, but new invitations, Agent mode and scheduled reports follow the Free plan limits, and channels beyond its limit are locked (their scheduled posts don\'t publish) until you upgrade.',
            self::TRIAL_ENDING => "Your {$plan} trial ends on {$date}. Choose a plan to keep its limits; otherwise the workspace moves to the Free plan.",
            self::CHANNELS_LOCKED => 'Your plan allows fewer channels than this workspace has, so posts scheduled on the locked channels were not published. No data was removed. Upgrade, or choose which channels stay active on the billing page.',
            self::OWNERSHIP_RECEIVED => $this->date === null
                ? 'You are now the billing owner of this workspace: plan changes, invoices and deleting the workspace are yours.'
                : "You are now the billing owner of this workspace. The previous owner's card was removed: add your payment method before {$date}, when the subscription renews. Without one, the renewal fails and the workspace moves to the Free plan after the grace period.",
            self::UNKNOWN_PRICE => 'Your subscription uses a price this app does not know, so the workspace is on the Free plan for now. Please contact support; no data was removed.',
            default => 'Open billing for details.',
        };
    }

    public function url(): string
    {
        return route('billing.show', absolute: false);
    }

    public function actionText(): string
    {
        return 'Open billing';
    }

    protected function canReceive(User $user, WorkspaceRole $role): bool
    {
        return Workspace::query()->whereKey($this->workspaceId)->value('owner_id') === $user->id;
    }

    protected function formattedDate(): string
    {
        if ($this->date === null) {
            return 'soon';
        }

        return now()->parse($this->date)->utc()->format('M j, Y');
    }
}
