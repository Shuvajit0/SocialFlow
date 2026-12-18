import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Section } from '@/components/admin/ui';
import { useTranslation } from '@/lib/i18n';

type Stats = {
    signups: { days7: number; days30: number };
    workspaces: {
        total: number;
        active30: number;
        byPlan: Record<string, number>;
        trials: number;
        overrides: number;
        suspended: number;
    };
    today: { published: number; failed: number; unknown: number };
    aiCredits: { used: number; bonus: number };
    queues: { queue: string; connection: string; size: number | null }[];
    /** App\\Services\\Admin\\AdminStats::activation(); rates are null for an empty cohort. */
    activation: {
        window_days: number;
        cohort_days: number;
        cohort: number;
        channel: number;
        post: number;
        activated: number;
        rate: number | null;
        channel_rate: number | null;
        post_rate: number | null;
    };
};

function Activation({ activation }: { activation: Stats['activation'] }) {
    const { t } = useTranslation();
    const pct = (rate: number | null) => (rate === null ? '—' : `${rate}%`);
    const rows = [
        {
            label: t('Connected a channel'),
            count: activation.channel,
            rate: activation.channel_rate,
        },
        {
            label: t('Created a first post'),
            count: activation.post,
            rate: activation.post_rate,
        },
    ];

    return (
        <Section
            title={t('Activation (:days days)', {
                days: activation.window_days,
            })}
        >
            <div data-testid="stat-activation">
                <p className="text-3xl font-semibold tabular-nums">
                    {pct(activation.rate)}
                </p>
                <p className="mt-1 text-sm text-muted-foreground">
                    {t(
                        ':activated of :cohort new workspaces connected a channel and created a post within :days days (created :from to :until days ago).',
                        {
                            activated: activation.activated,
                            cohort: activation.cohort,
                            days: activation.window_days,
                            from:
                                activation.cohort_days + activation.window_days,
                            until: activation.window_days,
                        },
                    )}
                </p>
                <ul className="mt-3 divide-y text-sm">
                    {rows.map((row) => (
                        <li
                            key={row.label}
                            className="flex justify-between py-1.5"
                        >
                            <span>{row.label}</span>
                            <span className="tabular-nums">
                                {pct(row.rate)} ({row.count})
                            </span>
                        </li>
                    ))}
                </ul>
            </div>
        </Section>
    );
}

function Tile({
    label,
    value,
    hint,
    testId,
}: {
    label: string;
    value: number | string;
    hint?: string;
    testId?: string;
}) {
    return (
        <div className="rounded-lg border p-4" data-testid={testId}>
            <div className="text-xs text-muted-foreground uppercase">
                {label}
            </div>
            <div className="mt-1 text-2xl font-semibold tabular-nums">
                {value}
            </div>
            {hint && (
                <div className="mt-1 text-xs text-muted-foreground">{hint}</div>
            )}
        </div>
    );
}

export default function AdminDashboard({
    stats,
    horizonUrl,
}: {
    stats: Stats;
    horizonUrl: string;
}) {
    const backlog = stats.queues.reduce((sum, q) => sum + (q.size ?? 0), 0);
    const queuesDown = stats.queues.some((q) => q.size === null);

    return (
        <>
            <Head title="Admin" />
            <div className="space-y-6">
                <Heading
                    title="Dashboard"
                    description="Across every workspace. Dates in UTC."
                />

                <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                    <Tile
                        label="Signups, 7 days"
                        value={stats.signups.days7}
                        testId="stat-signups-7"
                    />
                    <Tile
                        label="Signups, 30 days"
                        value={stats.signups.days30}
                        testId="stat-signups-30"
                    />
                    <Tile
                        label="Active workspaces"
                        value={stats.workspaces.active30}
                        hint={`a post or a login in 30 days · ${stats.workspaces.total} total`}
                    />
                    <Tile
                        label="Trials running"
                        value={stats.workspaces.trials}
                        hint={`${stats.workspaces.overrides} plan overrides · ${stats.workspaces.suspended} suspended`}
                    />
                    <Tile
                        label="Published today"
                        value={stats.today.published}
                    />
                    <Tile label="Failed today" value={stats.today.failed} />
                    <Tile
                        label="Unknown today"
                        value={stats.today.unknown}
                        hint="publish started, result not known"
                    />
                    <Tile
                        label="AI credits this month"
                        value={stats.aiCredits.used.toLocaleString()}
                        hint={`${stats.aiCredits.bonus.toLocaleString()} bonus granted`}
                    />
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    <Activation activation={stats.activation} />
                    <Section title="Workspaces by plan">
                        <ul className="divide-y text-sm">
                            {Object.entries(stats.workspaces.byPlan).map(
                                ([plan, count]) => (
                                    <li
                                        key={plan}
                                        className="flex justify-between py-1.5"
                                    >
                                        <span className="capitalize">
                                            {plan}
                                        </span>
                                        <span className="tabular-nums">
                                            {count}
                                        </span>
                                    </li>
                                ),
                            )}
                        </ul>
                    </Section>
                    <Section
                        title={`Queue backlog: ${backlog}`}
                        actions={
                            <a
                                href={horizonUrl}
                                className="text-sm font-medium underline"
                            >
                                Open Horizon
                            </a>
                        }
                    >
                        {queuesDown && (
                            <p className="text-sm text-amber-700 dark:text-amber-300">
                                Some queue connections could not be read.
                            </p>
                        )}
                        <ul className="divide-y text-sm">
                            {stats.queues.map((q) => (
                                <li
                                    key={`${q.connection}:${q.queue}`}
                                    className="flex justify-between py-1.5"
                                >
                                    <span className="font-mono text-xs">
                                        {q.queue}
                                    </span>
                                    <span className="tabular-nums">
                                        {q.size ?? '?'}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Section>
                </div>
            </div>
        </>
    );
}
