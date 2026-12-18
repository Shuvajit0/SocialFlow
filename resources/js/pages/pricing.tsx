import { Link, usePage } from '@inertiajs/react';
import { Check, Minus } from 'lucide-react';
import { useState } from 'react';
import PublicLayout from '@/layouts/public-layout';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { dashboard, register } from '@/routes';
import { show as billing } from '@/routes/billing';
import type {
    FaqItem,
    Interval,
    PlanCard,
    Seo,
    Trial,
} from '@/types/marketing';

type Props = {
    seo: Seo;
    plans: PlanCard[];
    currency: string;
    trial: Trial;
    interval: Interval;
    faq: FaqItem[];
};

/** Minor units (cents) -> "$15" / "$12.50". */
export function formatMoney(
    minor: number,
    currency: string,
    locale: string,
): string {
    return new Intl.NumberFormat(locale, {
        style: 'currency',
        currency: currency.toUpperCase(),
        minimumFractionDigits: minor % 100 === 0 ? 0 : 2,
        maximumFractionDigits: 2,
    }).format(minor / 100);
}

function Included({ value, label }: { value: boolean; label: string }) {
    const { t } = useTranslation();

    return value ? (
        <>
            <Check
                className="mx-auto size-4 text-emerald-600 dark:text-emerald-400"
                aria-hidden="true"
            />
            <span className="sr-only">
                {t(':feature: included', { feature: label })}
            </span>
        </>
    ) : (
        <>
            <Minus
                className="mx-auto size-4 text-muted-foreground"
                aria-hidden="true"
            />
            <span className="sr-only">
                {t(':feature: not included', { feature: label })}
            </span>
        </>
    );
}

export default function Pricing({
    seo,
    plans,
    currency,
    trial,
    interval: initialInterval,
    faq,
}: Props) {
    const { t, locale } = useTranslation();
    const { auth, currentWorkspace } = usePage().props;
    const [interval, setPeriod] = useState<Interval>(initialInterval);

    // Kept in the URL (?interval=yearly) so the choice can be shared and
    // survives a reload, without a server round trip.
    const choose = (value: Interval) => {
        setPeriod(value);
        const url = new URL(window.location.href);

        if (value === 'yearly') {
            url.searchParams.set('interval', 'yearly');
        } else {
            url.searchParams.delete('interval');
        }

        window.history.replaceState(window.history.state, '', url);
    };

    // Radio group keyboard pattern: arrows move and select.
    const onPeriodKey = (event: React.KeyboardEvent<HTMLButtonElement>) => {
        if (
            !['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(
                event.key,
            )
        ) {
            return;
        }

        event.preventDefault();
        const next: Interval = interval === 'monthly' ? 'yearly' : 'monthly';
        choose(next);
        event.currentTarget.parentElement
            ?.querySelector<HTMLButtonElement>(`[data-value="${next}"]`)
            ?.focus();
    };

    const money = (minor: number) => formatMoney(minor, currency, locale);
    const number = (n: number) => new Intl.NumberFormat(locale).format(n);
    const limit = (n: number | null) =>
        n === null ? t('Unlimited') : number(n);
    const bestSaving = Math.max(
        0,
        ...plans.map((p) => p.prices.yearly?.saving_percent ?? 0),
    );

    const ctaFor = (plan: PlanCard) => {
        if (auth.user) {
            return plan.key !== 'free' && currentWorkspace?.can.manageBilling
                ? {
                      href: billing(),
                      label: t('Choose :plan', { plan: plan.name }),
                  }
                : { href: dashboard(), label: t('Go to your dashboard') };
        }

        if (plan.trial && trial.days > 0) {
            return { href: register(), label: t('Start free trial') };
        }

        return {
            href: register(),
            label:
                plan.key === 'free' ? t('Get started free') : t('Get started'),
        };
    };

    const rows: { label: string; cell: (p: PlanCard) => React.ReactNode }[] = [
        { label: t('Connected channels'), cell: (p) => limit(p.channels) },
        {
            label: t('Team seats (besides the owner)'),
            cell: (p) => limit(p.members),
        },
        { label: t('Clients (no seat needed)'), cell: (p) => limit(p.clients) },
        {
            label: t('AI credits per month'),
            cell: (p) => number(p.ai_text_credits),
        },
        {
            label: t('AI Agent'),
            cell: (p) =>
                p.agent ? (
                    t(':tokens tokens per run', {
                        tokens: number(p.agent_token_budget),
                    })
                ) : (
                    <Included value={false} label={t('AI Agent')} />
                ),
        },
        {
            label: t('Scheduled email reports'),
            cell: (p) => (
                <Included
                    value={p.scheduled_reports}
                    label={t('Scheduled email reports')}
                />
            ),
        },
        {
            label: t('PDF reports without SocialFlow branding'),
            cell: (p) => (
                <Included
                    value={!p.powered_by}
                    label={t('PDF reports without SocialFlow branding')}
                />
            ),
        },
        {
            label: t(
                'Calendar, queue, approvals, analytics, CSV and PDF export',
            ),
            cell: () => (
                <Included
                    value
                    label={t(
                        'Calendar, queue, approvals, analytics, CSV and PDF export',
                    )}
                />
            ),
        },
    ];

    return (
        <PublicLayout seo={seo}>
            <section className="mx-auto max-w-6xl px-4 py-16 sm:px-6 md:py-20">
                <div className="mx-auto max-w-2xl text-center">
                    <h1 className="text-4xl font-semibold tracking-tight">
                        {t('Simple pricing that grows with you')}
                    </h1>
                    <p className="mt-4 text-lg text-muted-foreground">
                        {trial.days > 0
                            ? t(
                                  'Every new workspace starts with :days days of :plan, free and without a card.',
                                  {
                                      days: trial.days,
                                      plan: trial.plan_name ?? '',
                                  },
                              )
                            : t('Start free and upgrade when you need more.')}
                    </p>
                </div>

                <div className="mt-10 flex justify-center">
                    <div
                        role="radiogroup"
                        aria-label={t('Billing period')}
                        className="inline-flex rounded-lg border bg-muted p-1"
                    >
                        {(['monthly', 'yearly'] as const).map((value) => (
                            <button
                                key={value}
                                type="button"
                                role="radio"
                                aria-checked={interval === value}
                                tabIndex={interval === value ? 0 : -1}
                                data-value={value}
                                data-testid={`interval-${value}`}
                                onClick={() => choose(value)}
                                onKeyDown={onPeriodKey}
                                className={cn(
                                    'rounded-md px-4 py-1.5 text-sm font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                    interval === value
                                        ? 'bg-background shadow-sm'
                                        : 'text-foreground/75 hover:text-foreground',
                                )}
                            >
                                {value === 'monthly'
                                    ? t('Monthly')
                                    : t('Yearly')}
                                {value === 'yearly' && bestSaving > 0 && (
                                    <span className="ml-2 rounded-full bg-emerald-100 px-2 py-0.5 text-xs text-emerald-900 dark:bg-emerald-950 dark:text-emerald-100">
                                        {t('Save up to :percent%', {
                                            percent: bestSaving,
                                        })}
                                    </span>
                                )}
                            </button>
                        ))}
                    </div>
                </div>

                <ul className="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {plans.map((plan) => {
                        const price = plan.prices[interval];
                        const cta = ctaFor(plan);

                        return (
                            <li
                                key={plan.key}
                                data-testid={`plan-${plan.key}`}
                                data-available={
                                    plan.key === 'free' || price?.available
                                        ? 'true'
                                        : 'false'
                                }
                                className={cn(
                                    'relative flex flex-col rounded-xl border bg-card p-6',
                                    plan.trial &&
                                        'border-primary shadow-lg ring-1 ring-primary',
                                )}
                            >
                                {plan.trial && trial.days > 0 && (
                                    <p className="absolute -top-3 left-6 rounded-full bg-primary px-3 py-0.5 text-xs font-medium text-primary-foreground">
                                        {t(':days-day free trial', {
                                            days: trial.days,
                                        })}
                                    </p>
                                )}
                                <h2 className="text-lg font-semibold">
                                    {plan.name}
                                </h2>
                                <div className="mt-4 min-h-20">
                                    {plan.key === 'free' ? (
                                        <>
                                            <p
                                                className="text-3xl font-semibold"
                                                data-testid={`price-${plan.key}`}
                                            >
                                                {money(0)}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {t('Free forever')}
                                            </p>
                                        </>
                                    ) : price?.amount != null ? (
                                        <>
                                            <p className="text-3xl font-semibold">
                                                <span
                                                    data-testid={`price-${plan.key}`}
                                                >
                                                    {money(
                                                        interval === 'yearly'
                                                            ? (price.per_month ??
                                                                  price.amount)
                                                            : price.amount,
                                                    )}
                                                </span>
                                                <span className="text-base font-normal text-muted-foreground">
                                                    {t('/month')}
                                                </span>
                                            </p>
                                            <p
                                                className="text-sm text-muted-foreground"
                                                data-testid={`billed-${plan.key}`}
                                            >
                                                {interval === 'yearly'
                                                    ? t(
                                                          ':amount billed yearly',
                                                          {
                                                              amount: money(
                                                                  price.amount,
                                                              ),
                                                          },
                                                      ) +
                                                      ((price.saving_percent ??
                                                          0) > 0
                                                          ? ` · ${t('save :percent%', { percent: price.saving_percent ?? 0 })}`
                                                          : '')
                                                    : t('billed monthly')}
                                            </p>
                                            {!price.available && (
                                                <p className="mt-1 text-xs text-amber-700 dark:text-amber-300">
                                                    {t('Not available yet')}
                                                </p>
                                            )}
                                        </>
                                    ) : (
                                        <p className="text-sm text-muted-foreground">
                                            {t('Not available yet')}
                                        </p>
                                    )}
                                </div>
                                <ul className="mt-4 mb-6 flex-1 space-y-2 text-sm">
                                    <li>
                                        {t(
                                            plan.channels === 1
                                                ? ':count connected channel'
                                                : ':count connected channels',
                                            {
                                                count: limit(plan.channels),
                                            },
                                        )}
                                    </li>
                                    <li>
                                        {t(
                                            plan.members === 1
                                                ? ':count team seat + you'
                                                : ':count team seats + you',
                                            {
                                                count: limit(plan.members),
                                            },
                                        )}
                                    </li>
                                    <li>
                                        {t(
                                            plan.clients === 1
                                                ? ':count client'
                                                : ':count clients',
                                            {
                                                count: limit(plan.clients),
                                            },
                                        )}
                                    </li>
                                    <li>
                                        {t(':count AI credits a month', {
                                            count: number(plan.ai_text_credits),
                                        })}
                                    </li>
                                    <li>
                                        {plan.agent
                                            ? t('AI Agent included')
                                            : t('No AI Agent')}
                                    </li>
                                    <li>
                                        {plan.scheduled_reports
                                            ? t('Scheduled email reports')
                                            : t('PDF and CSV export')}
                                    </li>
                                </ul>
                                <Link
                                    href={cta.href}
                                    data-testid={`cta-${plan.key}`}
                                    className={cn(
                                        'inline-flex h-10 items-center justify-center rounded-md px-4 text-sm font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none',
                                        plan.trial
                                            ? 'bg-primary text-primary-foreground hover:bg-primary/90'
                                            : 'border bg-background hover:bg-accent',
                                    )}
                                >
                                    {cta.label}
                                </Link>
                            </li>
                        );
                    })}
                </ul>
                <p className="mt-6 text-center text-xs text-muted-foreground">
                    {t(
                        'Prices in :currency. Taxes may be added at checkout depending on where you are.',
                        { currency: currency.toUpperCase() },
                    )}
                </p>
            </section>

            <section
                aria-labelledby="compare-title"
                className="mx-auto max-w-6xl px-4 pb-16 sm:px-6"
            >
                <h2
                    id="compare-title"
                    className="mb-6 text-2xl font-semibold tracking-tight"
                >
                    {t('Compare plans')}
                </h2>
                {/* relative: the sr-only labels in cells are absolutely positioned and
                    would otherwise escape the scroll box and widen the page. */}
                <div className="relative overflow-x-auto rounded-xl border">
                    <table
                        className="w-full min-w-[640px] text-sm"
                        data-testid="compare-table"
                    >
                        <caption className="sr-only">
                            {t('Plan comparison')}
                        </caption>
                        <thead className="bg-muted/50">
                            <tr>
                                <th
                                    scope="col"
                                    className="sticky left-0 bg-muted px-4 py-3 text-left font-medium"
                                >
                                    {t('Feature')}
                                </th>
                                {plans.map((plan) => (
                                    <th
                                        key={plan.key}
                                        scope="col"
                                        className="px-4 py-3 text-center font-medium"
                                    >
                                        {plan.name}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            <tr>
                                <th
                                    scope="row"
                                    className="sticky left-0 bg-background px-4 py-3 text-left font-normal"
                                >
                                    {interval === 'yearly'
                                        ? t('Price per year')
                                        : t('Price per month')}
                                </th>
                                {plans.map((plan) => {
                                    const amount =
                                        plan.key === 'free'
                                            ? 0
                                            : plan.prices[interval]?.amount;

                                    return (
                                        <td
                                            key={plan.key}
                                            className="px-4 py-3 text-center"
                                        >
                                            {amount == null
                                                ? '—'
                                                : money(amount)}
                                        </td>
                                    );
                                })}
                            </tr>
                            {rows.map((row) => (
                                <tr key={row.label}>
                                    <th
                                        scope="row"
                                        className="sticky left-0 bg-background px-4 py-3 text-left font-normal"
                                    >
                                        {row.label}
                                    </th>
                                    {plans.map((plan) => (
                                        <td
                                            key={plan.key}
                                            className="px-4 py-3 text-center"
                                        >
                                            {row.cell(plan)}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>

            <section
                aria-labelledby="pricing-faq-title"
                className="mx-auto max-w-3xl px-4 pb-20 sm:px-6"
            >
                <h2
                    id="pricing-faq-title"
                    className="mb-6 text-2xl font-semibold tracking-tight"
                >
                    {t('Pricing questions')}
                </h2>
                <div className="divide-y rounded-xl border">
                    {faq.map((item) => (
                        <details key={item.question} className="group p-5">
                            <summary className="flex cursor-pointer list-none items-center justify-between gap-4 font-medium [&::-webkit-details-marker]:hidden">
                                {item.question}
                                <span
                                    aria-hidden="true"
                                    className="text-muted-foreground transition-transform group-open:rotate-45"
                                >
                                    +
                                </span>
                            </summary>
                            <p className="mt-3 text-sm leading-6 text-muted-foreground">
                                {item.answer}
                            </p>
                        </details>
                    ))}
                </div>
            </section>
        </PublicLayout>
    );
}
