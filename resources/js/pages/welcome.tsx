import { Link, usePage } from '@inertiajs/react';
import {
    BarChart3,
    CalendarDays,
    CheckCircle2,
    Languages,
    Link2,
    Send,
    ShieldCheck,
    Sparkles,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import PublicLayout from '@/layouts/public-layout';
import { useTranslation } from '@/lib/i18n';
import { dashboard, pricing, register } from '@/routes';
import type { FaqItem, Platform, Seo, Trial } from '@/types/marketing';

type Props = {
    seo: Seo;
    faq: FaqItem[];
    platforms: Platform[];
    trial: Trial;
};

const primaryButton =
    'inline-flex h-11 items-center justify-center rounded-md bg-primary px-5 text-sm font-medium text-primary-foreground shadow-sm hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none';
const secondaryButton =
    'inline-flex h-11 items-center justify-center rounded-md border bg-background px-5 text-sm font-medium hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none';

/**
 * A static picture of the product in HTML and CSS (no images, no chart
 * library), so the hero paints at once.
 */
function ProductMock() {
    const { t } = useTranslation();
    const days = [t('Mon'), t('Tue'), t('Wed'), t('Thu'), t('Fri')];
    const posts: Record<number, { label: string; tone: string }> = {
        0: {
            label: t('Product launch'),
            tone: 'bg-indigo-100 text-indigo-900 dark:bg-indigo-950 dark:text-indigo-100',
        },
        2: {
            label: t('Behind the scenes'),
            tone: 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-100',
        },
        3: {
            label: t('Customer story'),
            tone: 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-100',
        },
    };

    return (
        <div
            aria-hidden="true"
            className="relative mx-auto w-full max-w-lg rounded-xl border bg-card p-4 shadow-xl shadow-black/5 dark:shadow-black/40"
        >
            <div className="mb-3 flex items-center justify-between text-xs text-muted-foreground">
                <span className="font-medium text-foreground">
                    {t('This week')}
                </span>
                <span className="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-100">
                    <CheckCircle2 className="size-3" />
                    {t('Approved')}
                </span>
            </div>
            <div className="grid grid-cols-5 gap-2">
                {days.map((day, i) => (
                    <div
                        key={day}
                        className="min-h-24 rounded-md border bg-background p-1.5"
                    >
                        <p className="mb-1 text-[11px] text-muted-foreground">
                            {day}
                        </p>
                        {posts[i] && (
                            <p
                                className={`rounded px-1.5 py-1 text-[11px] leading-tight ${posts[i].tone}`}
                            >
                                {posts[i].label}
                            </p>
                        )}
                    </div>
                ))}
            </div>
            <div className="mt-3 grid grid-cols-3 gap-2 text-xs">
                <div className="rounded-md border bg-background p-2">
                    <p className="text-muted-foreground">{t('Reach')}</p>
                    <svg viewBox="0 0 60 20" className="mt-1 h-5 w-full">
                        <polyline
                            points="0,16 10,13 20,14 30,9 40,10 50,5 60,3"
                            fill="none"
                            stroke="currentColor"
                            strokeWidth="2"
                            className="text-indigo-500"
                        />
                    </svg>
                </div>
                <div className="col-span-2 rounded-md border bg-background p-2">
                    <p className="flex items-center gap-1 text-muted-foreground">
                        <Sparkles className="size-3" />
                        {t('AI draft')}
                    </p>
                    <p className="mt-1 line-clamp-2 text-foreground">
                        {t(
                            'New flavours drop Friday. Which one are you trying first?',
                        )}
                    </p>
                </div>
            </div>
        </div>
    );
}

function Feature({
    icon: Icon,
    title,
    children,
}: {
    icon: LucideIcon;
    title: string;
    children: string;
}) {
    return (
        <li className="rounded-xl border bg-card p-6">
            <span className="mb-4 inline-flex size-10 items-center justify-center rounded-lg bg-primary/5 text-foreground ring-1 ring-border">
                <Icon className="size-5" aria-hidden="true" />
            </span>
            <h3 className="mb-2 font-semibold">{title}</h3>
            <p className="text-sm leading-6 text-muted-foreground">
                {children}
            </p>
        </li>
    );
}

export default function Welcome({ seo, faq, platforms, trial }: Props) {
    const { t } = useTranslation();
    const { auth } = usePage().props;
    const cta = auth.user ? dashboard() : register();
    const ctaLabel = auth.user
        ? t('Go to your dashboard')
        : trial.days > 0
          ? t('Start your free trial')
          : t('Get started free');

    const steps = [
        {
            icon: Link2,
            title: t('Connect your channels'),
            body: t(
                'Add the social accounts you post to. Each one keeps its own settings, limits and time slots.',
            ),
        },
        {
            icon: Sparkles,
            title: t('Create with AI'),
            body: t(
                'Write a one-line brief and the assistant drafts a post that fits each channel, in your brand voice.',
            ),
        },
        {
            icon: Send,
            title: t('Approve and publish'),
            body: t(
                'Your team or client approves, SocialFlow publishes on schedule, and the results show up on your dashboard.',
            ),
        },
    ];

    return (
        <PublicLayout seo={seo}>
            {/* Hero */}
            <section className="border-b bg-gradient-to-b from-muted/60 to-background">
                <div className="mx-auto grid max-w-6xl items-center gap-12 px-4 py-16 sm:px-6 md:py-24 lg:grid-cols-2">
                    <div>
                        {trial.days > 0 && !auth.user && (
                            <p className="mb-4 inline-flex rounded-full border bg-background px-3 py-1 text-xs font-medium text-muted-foreground">
                                {t(':days-day :plan trial · No card needed', {
                                    days: trial.days,
                                    plan: trial.plan_name ?? '',
                                })}
                            </p>
                        )}
                        <h1 className="text-4xl font-semibold tracking-tight text-balance sm:text-5xl">
                            {t(
                                'Plan, approve and publish your social posts in one place.',
                            )}
                        </h1>
                        <p className="mt-5 max-w-xl text-lg text-muted-foreground">
                            {t(
                                'Schedule on a calendar, get sign-off from your team or clients, measure what works, and let AI write the first draft.',
                            )}
                        </p>
                        <div className="mt-8 flex flex-col gap-3 sm:flex-row">
                            <Link
                                href={cta}
                                className={primaryButton}
                                data-testid="hero-cta"
                            >
                                {ctaLabel}
                            </Link>
                            <Link href={pricing()} className={secondaryButton}>
                                {t('See pricing')}
                            </Link>
                        </div>
                        <p
                            className="mt-6 text-sm text-muted-foreground"
                            data-testid="platforms"
                        >
                            {platforms.length > 0
                                ? t('Publishes to: :platforms.', {
                                      platforms: platforms
                                          .map((p) => p.label)
                                          .join(', '),
                                  })
                                : t(
                                      'Publishing to your social channels: connections open one network at a time as each platform review finishes. Coming soon.',
                                  )}
                        </p>
                    </div>
                    <ProductMock />
                </div>
            </section>

            {/* Features */}
            <section
                id="features"
                aria-labelledby="features-title"
                className="mx-auto max-w-6xl scroll-mt-20 px-4 py-16 sm:px-6 md:py-24"
            >
                <div className="mb-10 max-w-2xl">
                    <h2
                        id="features-title"
                        className="text-3xl font-semibold tracking-tight"
                    >
                        {t('Everything a social calendar needs, nothing extra')}
                    </h2>
                    <p className="mt-3 text-muted-foreground">
                        {t(
                            'Built for small businesses, creators and agencies that post for more than one brand.',
                        )}
                    </p>
                </div>
                {/* Desktop: 3 per row on a 6-column grid, so a last row of 2
                    (the second-to-last card starting a row) can sit centered. */}
                <ul
                    className="grid gap-4 sm:grid-cols-2 lg:grid-cols-6 lg:[&>li]:col-span-2 lg:[&>li:nth-child(3n+1):nth-last-child(2)]:col-start-2"
                    data-testid="feature-grid"
                >
                    <Feature
                        icon={CalendarDays}
                        title={t('Scheduling and calendar')}
                    >
                        {t(
                            'Write once and adjust per channel, with checks for each platform’s limits. Schedule on a drag-and-drop calendar or fill a weekly queue of time slots.',
                        )}
                    </Feature>
                    <Feature
                        icon={ShieldCheck}
                        title={t('Approvals and a client role')}
                    >
                        {t(
                            'Editors submit, approvers approve or ask for changes, and every decision is kept. Invite clients to review their own posts; clients never take a team seat.',
                        )}
                    </Feature>
                    <Feature
                        icon={BarChart3}
                        title={t('Analytics and PDF reports')}
                    >
                        {t(
                            'Reach, engagement and the best time to post, per channel. Export CSV or a branded PDF report, or email it every week or month on plans that include it.',
                        )}
                    </Feature>
                    <Feature
                        icon={Sparkles}
                        title={t('AI assistant and Agent')}
                    >
                        {t(
                            'Draft from a brief, rewrite, shorten to fit and suggest hashtags. The Agent writes a batch of drafts toward a goal, and every one waits for a person to approve it.',
                        )}
                    </Feature>
                    <Feature icon={Languages} title={t('Multi-language posts')}>
                        {t(
                            'The AI writes and translates posts in any language, and Bangla and other scripts display correctly in posts and PDF reports. The app itself is in English for now.',
                        )}
                    </Feature>
                </ul>
            </section>

            {/* How it works */}
            <section
                id="how-it-works"
                aria-labelledby="how-title"
                className="scroll-mt-20 border-y bg-muted/40"
            >
                <div className="mx-auto max-w-6xl px-4 py-16 sm:px-6 md:py-24">
                    <h2
                        id="how-title"
                        className="mb-10 text-3xl font-semibold tracking-tight"
                    >
                        {t('How it works')}
                    </h2>
                    <ol className="grid gap-6 md:grid-cols-3">
                        {steps.map((step, i) => (
                            <li
                                key={step.title}
                                className="rounded-xl border bg-card p-6"
                            >
                                <p className="mb-4 flex items-center gap-3">
                                    <span className="flex size-8 items-center justify-center rounded-full bg-primary text-sm font-semibold text-primary-foreground">
                                        {i + 1}
                                    </span>
                                    <step.icon
                                        className="size-5 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </p>
                                <h3 className="mb-2 font-semibold">
                                    {step.title}
                                </h3>
                                <p className="text-sm leading-6 text-muted-foreground">
                                    {step.body}
                                </p>
                            </li>
                        ))}
                    </ol>
                </div>
            </section>

            {/* FAQ: native <details>, no JavaScript needed. */}
            <section
                id="faq"
                aria-labelledby="faq-title"
                className="mx-auto max-w-3xl scroll-mt-20 px-4 py-16 sm:px-6 md:py-24"
            >
                <h2
                    id="faq-title"
                    className="mb-8 text-3xl font-semibold tracking-tight"
                >
                    {t('Frequently asked questions')}
                </h2>
                <div className="divide-y rounded-xl border">
                    {faq.map((item) => (
                        <details key={item.question} className="group p-5">
                            <summary className="flex cursor-pointer list-none items-center justify-between gap-4 font-medium focus-visible:outline-none [&::-webkit-details-marker]:hidden">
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

            {/* Final call to action */}
            <section className="border-t bg-muted/40">
                <div className="mx-auto flex max-w-6xl flex-col items-start gap-6 px-4 py-16 sm:px-6 md:flex-row md:items-center md:justify-between">
                    <div>
                        <h2 className="text-2xl font-semibold tracking-tight">
                            {trial.days > 0
                                ? t('Try :plan free for :days days', {
                                      plan: trial.plan_name ?? '',
                                      days: trial.days,
                                  })
                                : t('Start planning your posts today')}
                        </h2>
                        <p className="mt-2 text-muted-foreground">
                            {t(
                                'No card needed. Keep the Free plan afterwards, or pick the plan that fits.',
                            )}
                        </p>
                    </div>
                    <div className="flex flex-col gap-3 sm:flex-row">
                        <Link href={cta} className={primaryButton}>
                            {ctaLabel}
                        </Link>
                        <Link href={pricing()} className={secondaryButton}>
                            {t('Compare plans')}
                        </Link>
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
