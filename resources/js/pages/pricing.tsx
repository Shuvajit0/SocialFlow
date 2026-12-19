import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { FaqList } from '@/components/marketing/faq-list';
import { PlanTable } from '@/components/marketing/plan-table';
import type { PlanCta } from '@/components/marketing/plan-table';
import { StartEmailForm } from '@/components/marketing/start-email-form';
import PublicLayout from '@/layouts/public-layout';
import { useTranslation } from '@/lib/i18n';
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
    const bestSaving = Math.max(
        0,
        ...plans.map((p) => p.prices.yearly?.saving_percent ?? 0),
    );

    const ctaFor = (plan: PlanCard): PlanCta => {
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
                plan.key === 'free'
                    ? t('Start free')
                    : t('Choose :plan', { plan: plan.name }),
        };
    };

    return (
        <PublicLayout seo={seo}>
            <section className="container-page pt-[clamp(36px,5vw,64px)] pb-[clamp(60px,8vw,96px)]">
                <h1 className="max-w-[900px] font-display text-title font-extrabold text-balance">
                    {t('Pay for the team you have')}
                </h1>
                <p className="mt-[22px] max-w-[540px] text-lead">
                    {trial.days > 0
                        ? t(
                              'Start free, or try :plan for :days days without a card. Pick a plan when you need more.',
                              {
                                  days: trial.days,
                                  plan: trial.plan_name ?? '',
                              },
                          )
                        : t('Start free and pick a plan when you need more.')}
                </p>

                <div
                    role="radiogroup"
                    aria-label={t('Billing period')}
                    className="mt-[22px] flex flex-wrap gap-2"
                >
                    {(['monthly', 'yearly'] as const).map((value) => {
                        const checked = interval === value;

                        return (
                            <button
                                key={value}
                                type="button"
                                role="radio"
                                aria-checked={checked}
                                tabIndex={checked ? 0 : -1}
                                data-value={value}
                                data-testid={`interval-${value}`}
                                onClick={() => choose(value)}
                                onKeyDown={onPeriodKey}
                                className={`inline-flex min-h-11 items-center gap-2 rounded-lg border-[1.5px] border-foreground px-4 text-small font-semibold ${checked ? 'bg-foreground text-card' : 'bg-card text-foreground'}`}
                            >
                                {value === 'monthly'
                                    ? t('Monthly')
                                    : t('Yearly')}
                                {value === 'yearly' && bestSaving > 0 && (
                                    <span className="rounded-mark bg-yellow px-2 text-navy">
                                        {t('Save up to :percent%', {
                                            percent: bestSaving,
                                        })}
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>

                <PlanTable
                    plans={plans}
                    interval={interval}
                    money={money}
                    cta={ctaFor}
                />
                <p className="mt-4 text-small text-muted-foreground">
                    {t(
                        'Prices in :currency. Taxes may be added at checkout depending on where you are.',
                        { currency: currency.toUpperCase() },
                    )}
                </p>
            </section>

            <section aria-labelledby="pricing-faq-title" className="bg-card">
                <div className="container-page flex flex-wrap gap-x-20 gap-y-9 py-[clamp(60px,8vw,96px)]">
                    <h2
                        id="pricing-faq-title"
                        className="flex-[1_1_280px] font-display text-section-sm font-extrabold"
                    >
                        {t('Pricing questions')}
                    </h2>
                    <FaqList items={faq} />
                </div>
            </section>

            <section id="start" className="bg-coral text-navy">
                <div className="container-page flex flex-wrap items-center justify-between gap-x-16 gap-y-8 py-[clamp(56px,7vw,96px)]">
                    <h2 className="flex-[1_1_440px] font-display text-closer-sm font-extrabold text-balance">
                        {t('Fill your first week free')}
                    </h2>
                    <div className="max-w-[520px] flex-[1_1_400px]">
                        {auth.user ? (
                            <Link
                                href={dashboard()}
                                className="inline-block rounded-lg bg-navy px-6 py-3.5 font-bold text-white no-underline hover:bg-navy/90"
                            >
                                {t('Go to your dashboard')}
                            </Link>
                        ) : (
                            <StartEmailForm />
                        )}
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
