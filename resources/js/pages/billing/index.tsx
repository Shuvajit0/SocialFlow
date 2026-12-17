import { Head, router } from '@inertiajs/react';
import { Check, CreditCard, Lock, Minus } from 'lucide-react';
import { useState } from 'react';
import BillingController from '@/actions/App/Http/Controllers/Billing/BillingController';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';

type Interval = 'monthly' | 'yearly';

type BillingState = {
    plan: string;
    status: 'active' | 'trial' | 'grace' | 'cancelling' | 'free';
    interval: Interval | null;
    subscribed_plan: string | null;
    trial_ends_at: string | null;
    grace_ends_at: string | null;
    payment_method_due_at: string | null;
    ends_at: string | null;
    has_subscription: boolean;
    has_customer: boolean;
    checkout: 'success' | null;
};

type Meter = { used: number; limit: number | null };

type Usage = {
    channels: Meter;
    seats: Meter;
    clients: Meter;
    ai_credits: {
        used: number;
        limit: number;
        remaining: number;
        resets_at: string;
    };
};

type BillingChannel = {
    id: number;
    name: string;
    provider: string;
    locked: boolean;
    keep_active: boolean;
};

type PlanCard = {
    key: string;
    name: string;
    channels: number | null;
    members: number | null;
    clients: number | null;
    ai_text_credits: number;
    agent: boolean;
    scheduled_reports: boolean;
    prices: Record<
        Interval,
        { amount: number | null; available: boolean } | null
    >;
};

const ORDER = ['free', 'starter', 'pro', 'agency'];

function formatDate(iso: string | null): string {
    if (!iso) {
        return '';
    }

    return new Date(iso).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

function formatMoney(amount: number, currency: string): string {
    return new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency: currency.toUpperCase(),
        maximumFractionDigits: amount % 100 === 0 ? 0 : 2,
    }).format(amount / 100);
}

function UsageBar({
    label,
    used,
    limit,
    testId,
    overNote = "Over the plan's limit: everyone stays, but new invitations are blocked until you upgrade.",
}: {
    label: string;
    used: number;
    limit: number | null;
    testId: string;
    overNote?: string;
}) {
    const pct =
        limit === null || limit === 0
            ? 0
            : Math.min(100, Math.round((used / limit) * 100));
    const over = limit !== null && used > limit;

    return (
        <div className="space-y-1" data-testid={testId}>
            <div className="flex justify-between text-sm">
                <span>{label}</span>
                <span className={over ? 'font-medium text-destructive' : ''}>
                    {used.toLocaleString()} /{' '}
                    {limit === null ? 'Unlimited' : limit.toLocaleString()}
                </span>
            </div>
            <div className="h-2 overflow-hidden rounded-full bg-muted">
                <div
                    className={`h-full rounded-full ${over ? 'bg-destructive' : 'bg-primary'}`}
                    style={{ width: `${limit === null ? 0 : pct}%` }}
                />
            </div>
            {over && (
                <p className="text-xs text-muted-foreground">{overNote}</p>
            )}
        </div>
    );
}

/**
 * Channels beyond the plan's limit are locked. The owner picks which stay
 * active (up to the limit); unpicked slots go to the oldest channels.
 */
function LockedChannels({
    channels,
    limit,
}: {
    channels: BillingChannel[];
    limit: number;
}) {
    const [picked, setPicked] = useState<number[]>(() =>
        channels.filter((c) => !c.locked).map((c) => c.id),
    );
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const locked = channels.filter((c) => c.locked);

    const toggle = (id: number) =>
        setPicked((ids) =>
            ids.includes(id)
                ? ids.filter((x) => x !== id)
                : ids.length < limit
                  ? [...ids, id]
                  : ids,
        );

    const save = () => {
        setSaving(true);
        setError(null);
        router.put(
            BillingController.keepChannels().url,
            { channel_ids: picked },
            {
                preserveScroll: true,
                onError: (errors) =>
                    setError(Object.values(errors)[0] ?? 'Please try again.'),
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <section
            className="space-y-3 rounded-xl border border-amber-300 p-4 dark:border-amber-900"
            data-testid="locked-channels"
        >
            <h2 className="text-sm font-medium">Locked channels</h2>
            <p className="text-sm text-muted-foreground">
                Your plan allows {limit} {limit === 1 ? 'channel' : 'channels'}.
                Locked channels keep their posts and analytics, but take no new
                posts and their scheduled posts don&apos;t publish. Upgrade to
                unlock them, or choose which channels stay active.
            </p>
            <ul className="space-y-1 text-sm">
                {locked.map((c) => (
                    <li key={c.id} className="flex items-center gap-2">
                        <Lock className="size-3.5 text-muted-foreground" />
                        {c.name}
                        <span className="text-xs text-muted-foreground">
                            {c.provider}
                        </span>
                    </li>
                ))}
            </ul>
            <div className="space-y-2">
                <p className="text-sm font-medium">
                    Choose which channels stay active ({picked.length} / {limit}
                    )
                </p>
                <div className="grid gap-1 sm:grid-cols-2">
                    {channels.map((c) => (
                        <label
                            key={c.id}
                            className="flex items-center gap-2 text-sm"
                        >
                            <input
                                type="checkbox"
                                checked={picked.includes(c.id)}
                                disabled={
                                    !picked.includes(c.id) &&
                                    picked.length >= limit
                                }
                                onChange={() => toggle(c.id)}
                            />
                            {c.name}
                            <span className="text-xs text-muted-foreground">
                                {c.provider}
                            </span>
                        </label>
                    ))}
                </div>
                {error && <p className="text-sm text-destructive">{error}</p>}
                <Button
                    size="sm"
                    onClick={save}
                    disabled={saving || picked.length === 0}
                >
                    Save active channels
                </Button>
            </div>
        </section>
    );
}

/**
 * Billing (owner only): current plan, usage against its limits, plans to
 * upgrade to (Stripe Checkout, or the Customer Portal for an existing
 * subscription) and the portal for cards, cancelling and invoices.
 */
export default function BillingIndex({
    billing,
    usage,
    channels,
    status,
    plans,
    currency,
}: {
    billing: BillingState;
    usage: Usage;
    channels: BillingChannel[];
    status?: string | null;
    plans: PlanCard[];
    currency: string;
}) {
    const [interval, setInterval] = useState<Interval>(
        billing.interval ?? 'monthly',
    );
    const [busy, setBusy] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const currentRank = ORDER.indexOf(billing.plan);

    const choose = (plan: string) => {
        setBusy(plan);
        setError(null);
        router.post(
            BillingController.checkout().url,
            { plan, interval },
            {
                preserveScroll: true,
                onError: (errors) =>
                    setError(Object.values(errors)[0] ?? 'Please try again.'),
                onFinish: () => setBusy(null),
            },
        );
    };

    const openPortal = () => {
        setBusy('portal');
        router.post(
            BillingController.portal().url,
            {},
            { onFinish: () => setBusy(null) },
        );
    };

    return (
        <>
            <Head title="Billing" />
            <div className="flex h-full max-w-5xl flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Billing"
                    description="Your workspace's plan, usage and payment details. Payments, cards and invoices are handled securely by Stripe."
                />

                {status && (
                    <p className="text-sm font-medium text-green-600">
                        {status}
                    </p>
                )}

                {billing.checkout === 'success' && (
                    <p
                        className="rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-100"
                        role="status"
                    >
                        Thanks! Your payment went through. The new plan applies
                        as soon as Stripe confirms it, usually within a minute;
                        refresh this page to see it.
                    </p>
                )}

                {billing.status === 'grace' && (
                    <p
                        className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100"
                        role="alert"
                        data-testid="billing-grace"
                    >
                        Your last payment failed. Update your payment method by{' '}
                        {formatDate(billing.grace_ends_at)} to keep the{' '}
                        <span className="capitalize">{billing.plan}</span> plan;
                        after that the workspace moves to Free.
                    </p>
                )}

                {billing.payment_method_due_at && (
                    <p
                        className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100"
                        role="alert"
                        data-testid="billing-payment-method-due"
                    >
                        You are now the billing owner. Add your payment method
                        in the payment portal before{' '}
                        {formatDate(billing.payment_method_due_at)}, when the
                        subscription renews; without one the renewal fails and
                        the workspace moves to Free after the grace period.
                    </p>
                )}

                <section className="grid gap-4 md:grid-cols-2">
                    <div className="space-y-3 rounded-xl border p-4">
                        <h2 className="text-sm font-medium text-muted-foreground">
                            Current plan
                        </h2>
                        <p
                            className="text-2xl font-semibold capitalize"
                            data-testid="billing-plan"
                        >
                            {billing.plan}
                        </p>
                        <p
                            className="text-sm text-muted-foreground"
                            data-testid="billing-status"
                        >
                            {billing.status === 'trial' &&
                                `Free trial until ${formatDate(billing.trial_ends_at)}. No card needed; choose a plan to keep these limits.`}
                            {billing.status === 'active' &&
                                (billing.has_subscription
                                    ? `Billed ${billing.interval ?? 'monthly'}.`
                                    : 'Active.')}
                            {billing.status === 'cancelling' &&
                                `Cancelled: the plan stays until ${formatDate(billing.ends_at)}, then the workspace moves to Free.`}
                            {billing.status === 'grace' && 'Payment overdue.'}
                            {billing.status === 'free' &&
                                'Free forever. Upgrade any time.'}
                        </p>
                        {billing.has_customer && (
                            <Button
                                variant="outline"
                                onClick={openPortal}
                                disabled={busy !== null}
                                data-testid="billing-portal"
                            >
                                <CreditCard className="size-4" />
                                Manage payment &amp; invoices
                            </Button>
                        )}
                    </div>

                    <div className="space-y-4 rounded-xl border p-4">
                        <h2 className="text-sm font-medium text-muted-foreground">
                            Usage
                        </h2>
                        <UsageBar
                            label="Channels"
                            used={usage.channels.used}
                            limit={usage.channels.limit}
                            testId="usage-channels"
                            overNote="Over the plan's limit: the extra channels are locked (nothing is deleted) until you upgrade."
                        />
                        <UsageBar
                            label="Team seats"
                            used={usage.seats.used}
                            limit={usage.seats.limit}
                            testId="usage-seats"
                        />
                        <UsageBar
                            label="Clients"
                            used={usage.clients.used}
                            limit={usage.clients.limit}
                            testId="usage-clients"
                        />
                        <UsageBar
                            label={`AI credits (renews ${formatDate(usage.ai_credits.resets_at)})`}
                            used={usage.ai_credits.used}
                            limit={usage.ai_credits.limit}
                            testId="usage-ai-credits"
                        />
                    </div>
                </section>

                {usage.channels.limit !== null &&
                    channels.some((c) => c.locked) && (
                        <LockedChannels
                            channels={channels}
                            limit={usage.channels.limit}
                        />
                    )}

                <section className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 className="text-lg font-semibold">Plans</h2>
                        <div
                            className="inline-flex rounded-lg border p-0.5 text-sm"
                            role="group"
                            aria-label="Billing interval"
                        >
                            {(['monthly', 'yearly'] as Interval[]).map((i) => (
                                <button
                                    key={i}
                                    type="button"
                                    onClick={() => setInterval(i)}
                                    aria-pressed={interval === i}
                                    className={`rounded-md px-3 py-1 capitalize ${interval === i ? 'bg-primary text-primary-foreground' : ''}`}
                                >
                                    {i}
                                </button>
                            ))}
                        </div>
                    </div>

                    {error && (
                        <p className="text-sm text-destructive" role="alert">
                            {error}
                        </p>
                    )}

                    <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                        {plans.map((p) => {
                            const price = p.prices[interval];
                            const isCurrent =
                                p.key === billing.plan &&
                                (p.key === 'free' ||
                                    !billing.has_subscription ||
                                    billing.interval === interval);
                            const rank = ORDER.indexOf(p.key);
                            const label =
                                rank > currentRank || billing.status === 'trial'
                                    ? `Upgrade to ${p.name}`
                                    : `Switch to ${p.name}`;

                            return (
                                <div
                                    key={p.key}
                                    className={`flex flex-col gap-3 rounded-xl border p-4 ${isCurrent ? 'border-primary ring-1 ring-primary' : ''}`}
                                    data-testid={`plan-card-${p.key}`}
                                >
                                    <div>
                                        <h3 className="font-semibold">
                                            {p.name}
                                        </h3>
                                        <p className="text-2xl font-semibold">
                                            {price?.amount != null
                                                ? formatMoney(
                                                      price.amount,
                                                      currency,
                                                  )
                                                : formatMoney(0, currency)}
                                            <span className="text-sm font-normal text-muted-foreground">
                                                {' '}
                                                /{' '}
                                                {interval === 'monthly'
                                                    ? 'month'
                                                    : 'year'}
                                            </span>
                                        </p>
                                    </div>
                                    <ul className="flex-1 space-y-1 text-sm">
                                        <li>
                                            {p.channels === null
                                                ? 'Unlimited'
                                                : p.channels}{' '}
                                            {p.channels === 1
                                                ? 'channel'
                                                : 'channels'}
                                        </li>
                                        <li>
                                            {p.members === null
                                                ? 'Unlimited'
                                                : p.members}{' '}
                                            team{' '}
                                            {p.members === 1 ? 'seat' : 'seats'}
                                        </li>
                                        <li>
                                            {p.clients === null
                                                ? 'Unlimited'
                                                : p.clients}{' '}
                                            {p.clients === 1
                                                ? 'client'
                                                : 'clients'}
                                        </li>
                                        <li>
                                            {p.ai_text_credits.toLocaleString()}{' '}
                                            AI credits / month
                                        </li>
                                        <li className="flex items-center gap-1">
                                            {p.agent ? (
                                                <Check className="size-4" />
                                            ) : (
                                                <Minus className="size-4 text-muted-foreground" />
                                            )}
                                            Agent mode
                                        </li>
                                        <li className="flex items-center gap-1">
                                            {p.scheduled_reports ? (
                                                <Check className="size-4" />
                                            ) : (
                                                <Minus className="size-4 text-muted-foreground" />
                                            )}
                                            Scheduled report emails
                                        </li>
                                    </ul>
                                    {isCurrent && billing.status !== 'trial' ? (
                                        <p className="text-sm font-medium">
                                            Current plan
                                        </p>
                                    ) : p.key === 'free' ? (
                                        billing.has_subscription ? (
                                            <p className="text-sm text-muted-foreground">
                                                Cancel in the payment portal to
                                                move to Free.
                                            </p>
                                        ) : null
                                    ) : (
                                        <Button
                                            onClick={() => choose(p.key)}
                                            disabled={
                                                busy !== null ||
                                                !price?.available
                                            }
                                            data-testid={`plan-choose-${p.key}`}
                                        >
                                            {busy === p.key
                                                ? 'Opening Stripe…'
                                                : price?.available
                                                  ? label
                                                  : 'Not available yet'}
                                        </Button>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                    <p className="text-xs text-muted-foreground">
                        Stripe works out VAT / sales tax for your country at
                        checkout, where you can also enter your business name
                        and VAT ID for invoices. Downgrading keeps all your
                        posts, members and clients; only new invitations and
                        features above the plan's limits stop.
                    </p>
                </section>
            </div>
        </>
    );
}
