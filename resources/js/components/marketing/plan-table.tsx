import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Interval, PlanCard } from '@/types/marketing';

export type PlanCta = {
    href: NonNullable<InertiaLinkProps['href']>;
    label: string;
};

type Props = {
    plans: PlanCard[];
    interval: Interval;
    money: (minor: number) => string;
    cta: (plan: PlanCard) => PlanCta;
};

/** Short lines under each plan name, by plan key (config/plans.php). */
const DESCRIPTIONS: Record<string, string> = {
    free: 'For trying it out on a few channels.',
    starter: 'For a small team getting organised.',
    pro: 'For a growing team sharing one calendar.',
    agency: 'For teams posting on behalf of clients.',
};

function Check({ label }: { label: string }) {
    return (
        <svg
            width="22"
            height="22"
            viewBox="0 0 22 22"
            role="img"
            aria-label={label}
            className="block"
        >
            <path
                d="M4 11.5l5 5L18 6"
                fill="none"
                stroke="currentColor"
                strokeWidth="3"
            />
        </svg>
    );
}

/**
 * Every plan side by side: name, price and button in the head, limits and
 * features below. The trial plan is the yellow column. Values come only
 * from PlanCatalog (config), never from this file.
 */
export function PlanTable({ plans, interval, money, cta }: Props) {
    const { t, locale } = useTranslation();
    const number = (n: number) => new Intl.NumberFormat(locale).format(n);
    const limit = (n: number | null) =>
        n === null ? t('Unlimited') : number(n);

    const included = (yes: boolean, highlight: boolean): ReactNode =>
        yes ? (
            <Check label={t('Included')} />
        ) : (
            <span className={highlight ? 'text-slate-soft' : 'text-ink-faint'}>
                {t('Not included')}
            </span>
        );

    const rows: {
        label: string;
        cell: (p: PlanCard, hl: boolean) => ReactNode;
    }[] = [
        { label: t('Connected channels'), cell: (p) => limit(p.channels) },
        { label: t('Team seats besides you'), cell: (p) => limit(p.members) },
        { label: t('Clients (no seat needed)'), cell: (p) => limit(p.clients) },
        {
            label: t('AI credits a month'),
            cell: (p) => number(p.ai_text_credits),
        },
        {
            label: t('AI Agent'),
            cell: (p, hl) =>
                p.agent
                    ? t(':tokens tokens per run', {
                          tokens: number(p.agent_token_budget),
                      })
                    : included(false, hl),
        },
        {
            label: t('Scheduled email reports'),
            cell: (p, hl) => included(p.scheduled_reports, hl),
        },
        {
            label: t('Unbranded PDF reports'),
            cell: (p, hl) => included(!p.powered_by, hl),
        },
        {
            label: t('Calendar, queue and approvals'),
            cell: (_, hl) => included(true, hl),
        },
        {
            label: t('Analytics, CSV and PDF export'),
            cell: (_, hl) => included(true, hl),
        },
    ];

    const cellBase = 'px-6 py-4 border-b-[1.5px] max-lg:px-3';
    // Below 1024px the label column stays put while the plans scroll past.
    const sticky =
        'max-lg:sticky max-lg:left-0 max-lg:z-10 max-lg:w-[120px] max-lg:bg-card max-lg:shadow-[inset_-1.5px_0_0_var(--border)]';
    const cellTone = (hl: boolean) =>
        hl ? 'bg-yellow text-navy border-yellow-edge' : 'bg-card border-border';

    return (
        // relative: sr-only text stays inside the scroll box.
        <div className="relative mt-[clamp(32px,4vw,52px)] overflow-x-auto rounded-xl">
            <table
                data-testid="compare-table"
                className="w-full min-w-[1120px] border-separate border-spacing-0 [overflow:clip] rounded-xl bg-card text-ui max-lg:w-[720px] max-lg:min-w-[720px] max-lg:table-fixed"
            >
                <caption className="sr-only">{t('Plan comparison')}</caption>
                <thead>
                    <tr>
                        <th
                            scope="col"
                            className={cn(
                                'w-[24%] border-b-2 border-foreground px-6 py-7 text-left align-bottom font-semibold max-lg:px-3',
                                sticky,
                            )}
                        >
                            {t('What you get')}
                        </th>
                        {plans.map((plan) => {
                            const hl = plan.trial;
                            const price = plan.prices[interval];
                            const action = cta(plan);
                            const available =
                                plan.key === 'free' ||
                                Boolean(price?.available);
                            const amount =
                                plan.key === 'free'
                                    ? 0
                                    : interval === 'yearly'
                                      ? (price?.per_month ??
                                        price?.amount ??
                                        null)
                                      : (price?.amount ?? null);

                            let billed: string;

                            if (plan.key === 'free') {
                                billed = t('free forever');
                            } else if (
                                !price ||
                                price.amount == null ||
                                !price.available
                            ) {
                                billed = t('Not available yet');
                            } else if (interval === 'yearly') {
                                billed =
                                    t('per month, :amount billed yearly', {
                                        amount: money(price.amount),
                                    }) +
                                    ((price.saving_percent ?? 0) > 0
                                        ? ` · ${t('save :percent%', { percent: price.saving_percent ?? 0 })}`
                                        : '');
                            } else {
                                billed = t('per month');
                            }

                            return (
                                <th
                                    key={plan.key}
                                    scope="col"
                                    data-testid={`plan-${plan.key}`}
                                    data-available={
                                        available ? 'true' : 'false'
                                    }
                                    className={cn(
                                        'w-[19%] border-b-2 border-foreground px-6 py-7 text-left align-top font-normal max-lg:w-[150px] max-lg:px-3',
                                        hl ? 'bg-yellow text-navy' : 'bg-card',
                                    )}
                                >
                                    <div className="flex flex-col gap-1.5">
                                        <span className="font-display text-[32px] leading-[1.1] font-extrabold tracking-[-0.03em] max-lg:text-[26px]">
                                            {plan.name}
                                        </span>
                                        <span className="min-h-12 text-ui max-lg:text-small">
                                            {DESCRIPTIONS[plan.key]
                                                ? t(DESCRIPTIONS[plan.key])
                                                : ''}
                                        </span>
                                        <span
                                            className="mt-2.5 font-display text-[30px] font-bold max-lg:text-[26px]"
                                            data-testid={`price-${plan.key}`}
                                        >
                                            {amount == null
                                                ? '—'
                                                : money(amount)}
                                        </span>
                                        <span
                                            className="text-small"
                                            data-testid={`billed-${plan.key}`}
                                        >
                                            {billed}
                                        </span>
                                        <Link
                                            href={action.href}
                                            data-testid={`cta-${plan.key}`}
                                            className={cn(
                                                'mt-3.5 rounded-lg px-[18px] py-3 text-center text-ui font-bold no-underline max-lg:px-2 max-lg:text-small',
                                                hl
                                                    ? 'bg-navy text-white hover:bg-navy/90 focus-visible:outline-blue'
                                                    : 'bg-card text-foreground shadow-[inset_0_0_0_1.5px_var(--foreground)] hover:bg-accent hover:text-accent-foreground',
                                            )}
                                        >
                                            {action.label}
                                        </Link>
                                    </div>
                                </th>
                            );
                        })}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => (
                        <tr key={row.label}>
                            <th
                                scope="row"
                                className={cn(
                                    cellBase,
                                    'border-border bg-card text-left font-semibold',
                                    sticky,
                                )}
                            >
                                {row.label}
                            </th>
                            {plans.map((plan) => (
                                <td
                                    key={plan.key}
                                    className={`${cellBase} ${cellTone(plan.trial)}`}
                                >
                                    {row.cell(plan, plan.trial)}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
