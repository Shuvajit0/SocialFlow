import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { ActionDialog } from '@/components/admin/action-dialog';
import { PostContentDialog } from '@/components/admin/post-content-dialog';
import { AuditTable, Pill, Section, formatDate } from '@/components/admin/ui';
import AdminWorkspaceController from '@/actions/App/Http/Controllers/Admin/AdminWorkspaceController';
import { show as userShow } from '@/routes/admin/users';
import type { AdminAuditEntry } from '@/types/admin';

type Limit = { used: number; max: number | null };

type Props = {
    workspace: {
        id: number;
        name: string;
        slug: string;
        created_at: string | null;
        owner: { id: number; name: string; email: string } | null;
        plan: string;
        plan_override: string | null;
        plan_override_ends_at: string | null;
        plan_before_override: string | null;
        trial_ends_at: string | null;
        payment_failed_at: string | null;
        billing_grace_ends_at: string | null;
        stripe_customer: boolean;
        subscription: {
            status: string;
            plan: string | null;
            ends_at: string | null;
        } | null;
        agent_paused: boolean;
        suspended_at: string | null;
        suspended_reason: string | null;
    };
    counts: { members: number; clients: number; channels: number };
    members: { id: number; name: string; email: string; role: string }[];
    channels: { id: number; name: string; provider: string; status: string }[];
    usage: {
        channels: Limit;
        seats: Limit;
        clients: Limit;
        ai: { remaining: number; limit: number; used: number; bonus: number };
    };
    failedTargets: {
        id: number;
        post_id: number;
        status: string;
        error: string | null;
        attempts: number;
        channel: string | null;
        provider: string | null;
        updated_at: string | null;
    }[];
    plans: string[];
    audit: AdminAuditEntry[];
};

const inputClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs';

function limit(l: Limit): string {
    return `${l.used} / ${l.max === null ? '∞' : l.max}`;
}

function utcDay(iso: string | null): string {
    return iso
        ? new Date(iso).toLocaleDateString('en-US', {
              dateStyle: 'medium',
              timeZone: 'UTC',
          })
        : '—';
}

function inDays(days: number): string {
    const d = new Date();
    d.setDate(d.getDate() + days);

    return d.toISOString().slice(0, 10);
}

export default function AdminWorkspaceShow({
    workspace,
    counts,
    members,
    channels,
    usage,
    failedTargets,
    plans,
    audit,
}: Props) {
    const w = workspace;
    const overrideActive =
        w.plan_override !== null &&
        w.plan_override_ends_at !== null &&
        new Date(w.plan_override_ends_at) > new Date();
    const trialActive =
        w.trial_ends_at !== null && new Date(w.trial_ends_at) > new Date();

    return (
        <>
            <Head title={`${w.name} · Admin`} />
            <div className="space-y-6">
                <Heading
                    title={w.name}
                    description={`${w.slug} · created ${formatDate(w.created_at)}`}
                />

                {w.suspended_at && (
                    <div
                        className="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200"
                        data-testid="admin-workspace-suspended"
                    >
                        Suspended {formatDate(w.suspended_at)}:{' '}
                        {w.suspended_reason}
                    </div>
                )}

                <Section
                    title="Plan and billing"
                    actions={
                        <>
                            <ActionDialog
                                form={AdminWorkspaceController.overridePlan.form(
                                    w.id,
                                )}
                                trigger="Override plan"
                                title="Give this workspace a plan until a date"
                                description="The plan applies at once, whatever Stripe says. When the date passes, the workspace returns to its real plan."
                                testId="admin-plan-override"
                            >
                                {(errors) => (
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <div className="grid gap-1">
                                            <label
                                                htmlFor="override-plan"
                                                className="text-sm font-medium"
                                            >
                                                Plan
                                            </label>
                                            <select
                                                id="override-plan"
                                                name="plan"
                                                defaultValue="pro"
                                                className={inputClass}
                                                data-testid="admin-override-plan"
                                            >
                                                {plans.map((p) => (
                                                    <option key={p} value={p}>
                                                        {p}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError message={errors.plan} />
                                        </div>
                                        <div className="grid gap-1">
                                            <label
                                                htmlFor="override-ends"
                                                className="text-sm font-medium"
                                            >
                                                Until (end of day, UTC)
                                            </label>
                                            <input
                                                id="override-ends"
                                                type="date"
                                                name="ends_at"
                                                defaultValue={inDays(30)}
                                                min={inDays(1)}
                                                className={inputClass}
                                                data-testid="admin-override-ends"
                                            />
                                            <InputError
                                                message={errors.ends_at}
                                            />
                                        </div>
                                    </div>
                                )}
                            </ActionDialog>
                            {w.plan_override !== null && (
                                <ActionDialog
                                    form={AdminWorkspaceController.clearOverride.form(
                                        w.id,
                                    )}
                                    trigger="End override"
                                    title="End the plan override now?"
                                />
                            )}
                            <ActionDialog
                                form={AdminWorkspaceController.extendTrial.form(
                                    w.id,
                                )}
                                trigger="Extend trial"
                                title="Extend the card-free trial"
                                description={`Adds days to the trial (from today if it has ended); the workspace gets the trial plan meanwhile unless it has a subscription.`}
                            >
                                {(errors) => (
                                    <div className="grid gap-1">
                                        <label
                                            htmlFor="trial-days"
                                            className="text-sm font-medium"
                                        >
                                            Days
                                        </label>
                                        <input
                                            id="trial-days"
                                            type="number"
                                            name="days"
                                            min={1}
                                            max={90}
                                            defaultValue={7}
                                            className={inputClass}
                                        />
                                        <InputError message={errors.days} />
                                    </div>
                                )}
                            </ActionDialog>
                        </>
                    }
                >
                    <dl className="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-3">
                        <div>
                            <dt className="text-muted-foreground">Plan</dt>
                            <dd
                                className="space-x-1"
                                data-testid="admin-workspace-plan"
                            >
                                <Pill tone="blue">{w.plan}</Pill>
                                {overrideActive && (
                                    <Pill tone="amber">
                                        Override until{' '}
                                        {utcDay(w.plan_override_ends_at)} (UTC)
                                    </Pill>
                                )}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                Subscription
                            </dt>
                            <dd>
                                {w.subscription
                                    ? `${w.subscription.plan ?? 'unknown price'} · ${w.subscription.status}${w.subscription.ends_at ? ` · ends ${formatDate(w.subscription.ends_at)}` : ''}`
                                    : w.stripe_customer
                                      ? 'Stripe customer, no subscription'
                                      : 'None'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Trial</dt>
                            <dd>
                                {w.trial_ends_at
                                    ? `${trialActive ? 'Ends' : 'Ended'} ${formatDate(w.trial_ends_at)}`
                                    : '—'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                Failed payment
                            </dt>
                            <dd>
                                {w.payment_failed_at
                                    ? `${formatDate(w.payment_failed_at)} · grace until ${formatDate(w.billing_grace_ends_at)}`
                                    : '—'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                Billing owner
                            </dt>
                            <dd>
                                {w.owner ? (
                                    <Link
                                        href={userShow.url(w.owner.id)}
                                        className="hover:underline"
                                    >
                                        {w.owner.email}
                                    </Link>
                                ) : (
                                    '—'
                                )}
                            </dd>
                        </div>
                        {w.plan_before_override && (
                            <div>
                                <dt className="text-muted-foreground">
                                    Plan after the override
                                </dt>
                                <dd>{w.plan_before_override} (set by hand)</dd>
                            </div>
                        )}
                    </dl>
                </Section>

                <Section
                    title="Usage"
                    actions={
                        <ActionDialog
                            form={AdminWorkspaceController.grantCredits.form(
                                w.id,
                            )}
                            trigger="Add AI credits"
                            title="Add AI text credits for this month"
                            description="Bonus credits raise this month's limit at once and do not carry over."
                        >
                            {(errors) => (
                                <div className="grid gap-1">
                                    <label
                                        htmlFor="bonus-credits"
                                        className="text-sm font-medium"
                                    >
                                        Credits
                                    </label>
                                    <input
                                        id="bonus-credits"
                                        type="number"
                                        name="credits"
                                        min={1}
                                        max={100000}
                                        defaultValue={100}
                                        className={inputClass}
                                    />
                                    <InputError message={errors.credits} />
                                </div>
                            )}
                        </ActionDialog>
                    }
                >
                    <dl className="grid grid-cols-2 gap-x-6 gap-y-2 text-sm sm:grid-cols-4">
                        <div>
                            <dt className="text-muted-foreground">Channels</dt>
                            <dd>{limit(usage.channels)}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Seats</dt>
                            <dd>{limit(usage.seats)}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Clients</dt>
                            <dd>{limit(usage.clients)}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                AI credits this month
                            </dt>
                            <dd>
                                {usage.ai.used} used of {usage.ai.limit}
                                {usage.ai.bonus > 0 &&
                                    ` (incl. ${usage.ai.bonus} bonus)`}
                            </dd>
                        </div>
                    </dl>
                </Section>

                <Section
                    title="Controls"
                    actions={
                        <>
                            {w.agent_paused ? (
                                <ActionDialog
                                    form={AdminWorkspaceController.resumeAgent.form(
                                        w.id,
                                    )}
                                    trigger="Resume agent"
                                    title="Let the AI agent run again?"
                                />
                            ) : (
                                <ActionDialog
                                    form={AdminWorkspaceController.pauseAgent.form(
                                        w.id,
                                    )}
                                    trigger="Pause agent"
                                    title="Pause the AI agent?"
                                    description="Running agent runs stop and approved agent posts go back to approval."
                                />
                            )}
                            {w.suspended_at ? (
                                <ActionDialog
                                    form={AdminWorkspaceController.unsuspend.form(
                                        w.id,
                                    )}
                                    trigger="Unsuspend"
                                    title="Unsuspend this workspace?"
                                    description="Scheduled posts that are more than a few hours overdue go back to drafts and the owner is told; the rest publish as usual."
                                />
                            ) : (
                                <ActionDialog
                                    form={AdminWorkspaceController.suspend.form(
                                        w.id,
                                    )}
                                    trigger="Suspend"
                                    title="Suspend this workspace?"
                                    description="Nothing publishes and the agent stops. Members can still log in and see their data."
                                    destructive
                                />
                            )}
                            <ActionDialog
                                form={AdminWorkspaceController.destroy.form(
                                    w.id,
                                )}
                                trigger="Delete workspace"
                                title={`Delete ${w.name} now?`}
                                description="Cancels the subscription and deletes every post, channel, file and report. It cannot be undone."
                                destructive
                            />
                        </>
                    }
                >
                    <p className="text-sm text-muted-foreground">
                        Agent: {w.agent_paused ? 'paused' : 'on'} · Publishing:{' '}
                        {w.suspended_at ? 'suspended' : 'on'}
                    </p>
                </Section>

                <div className="grid gap-4 md:grid-cols-2">
                    <Section
                        title={`Members (${counts.members} + ${counts.clients} clients)`}
                    >
                        <ul className="divide-y text-sm">
                            {members.map((m) => (
                                <li
                                    key={m.id}
                                    className="flex items-center justify-between gap-2 py-1.5"
                                >
                                    <Link
                                        href={userShow.url(m.id)}
                                        className="hover:underline"
                                    >
                                        {m.email}
                                    </Link>
                                    <Pill>{m.role}</Pill>
                                </li>
                            ))}
                        </ul>
                    </Section>
                    <Section title={`Channels (${counts.channels})`}>
                        <ul className="divide-y text-sm">
                            {channels.map((c) => (
                                <li
                                    key={c.id}
                                    className="flex items-center justify-between gap-2 py-1.5"
                                >
                                    <span>
                                        {c.name}{' '}
                                        <span className="text-muted-foreground">
                                            · {c.provider}
                                        </span>
                                    </span>
                                    <Pill
                                        tone={
                                            c.status === 'active'
                                                ? 'green'
                                                : 'amber'
                                        }
                                    >
                                        {c.status}
                                    </Pill>
                                </li>
                            ))}
                            {channels.length === 0 && (
                                <li className="py-1.5 text-muted-foreground">
                                    No channels.
                                </li>
                            )}
                        </ul>
                    </Section>
                </div>

                <Section title="Recent failed posts">
                    {failedTargets.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Nothing failed recently.
                        </p>
                    ) : (
                        <ul className="divide-y text-sm">
                            {failedTargets.map((t) => (
                                <li
                                    key={t.id}
                                    className="flex flex-wrap items-center justify-between gap-2 py-2"
                                >
                                    <span className="space-y-0.5">
                                        <span className="block">
                                            Post #{t.post_id} on {t.channel}{' '}
                                            <Pill
                                                tone={
                                                    t.status === 'failed'
                                                        ? 'red'
                                                        : 'amber'
                                                }
                                            >
                                                {t.status}
                                            </Pill>
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            {formatDate(t.updated_at)} ·{' '}
                                            {t.attempts} attempts · {t.error}
                                        </span>
                                    </span>
                                    <PostContentDialog postId={t.post_id} />
                                </li>
                            ))}
                        </ul>
                    )}
                </Section>

                <Section title="Admin actions on this workspace">
                    <AuditTable entries={audit} />
                </Section>
            </div>
        </>
    );
}
