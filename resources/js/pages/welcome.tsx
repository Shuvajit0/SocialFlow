import { Link, usePage } from '@inertiajs/react';
import { ApprovalDemo } from '@/components/marketing/approval-demo';
import { ChannelFigures } from '@/components/marketing/channel-figures';
import { FaqList } from '@/components/marketing/faq-list';
import { HeroWeekDemo } from '@/components/marketing/hero-week-demo';
import { Highlight } from '@/components/ui/highlight';
import type { HighlightTone } from '@/components/ui/highlight';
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

const sectionTitle = 'font-display text-section font-extrabold text-balance';

export default function Welcome({ seo, faq, platforms }: Props) {
    const { t } = useTranslation();
    const { auth } = usePage().props;
    const cta = auth.user ? dashboard() : register();
    const ctaLabel = auth.user ? t('Go to your dashboard') : t('Start free');

    // AI drafts, the Agent and approvals: what they really do.
    const statements: Array<[string, HighlightTone, string, string]> = [
        [
            t('When'),
            'yellow',
            t('you write a short brief'),
            t(', the AI drafts a post in your brand voice.'),
        ],
        [
            t('When'),
            'coral',
            t('you give the Agent a goal'),
            t(
                ', it writes a batch of drafts and sends every one for approval.',
            ),
        ],
        [
            t('When'),
            'sky',
            t('an editor submits a post'),
            t(', an approver or your client approves it or asks for changes.'),
        ],
    ];

    return (
        <PublicLayout seo={seo}>
            {/* Hero: the headline, the call to action and the week. */}
            <section className="container-page pt-[clamp(36px,5vw,64px)] pb-[clamp(56px,7vw,88px)]">
                <div className="flex flex-wrap items-end justify-between gap-x-14 gap-y-7">
                    <h1 className="flex-[1_1_560px] font-display text-hero font-extrabold text-balance">
                        {t('Plan on Monday. Post all week.')}
                    </h1>
                    <div className="flex max-w-[400px] flex-[1_1_320px] flex-col gap-[22px]">
                        <p className="text-lead">
                            {t(
                                'SocialFlow puts your posts on one calendar, fits each one to its channel, and publishes on time once the right people approve.',
                            )}
                        </p>
                        <p
                            className="-mt-2 text-small text-muted-foreground"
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
                        <div className="flex flex-wrap gap-3">
                            <Link
                                href={cta}
                                data-testid="hero-cta"
                                className="rounded-lg bg-blue px-6 py-3.5 font-bold text-white no-underline hover:bg-blue/90"
                            >
                                {ctaLabel}
                            </Link>
                            <Link
                                href={pricing()}
                                className="px-2 py-3.5 font-semibold underline underline-offset-[5px]"
                            >
                                {t('See pricing')}
                            </Link>
                        </div>
                    </div>
                </div>
                <HeroWeekDemo platforms={platforms} />
            </section>

            {/* Per-channel versions of one post. */}
            <section id="features" className="scroll-mt-5 bg-card">
                <div className="container-page py-section">
                    <h2 className={`max-w-[820px] ${sectionTitle}`}>
                        {t(
                            'Write it once. It arrives dressed for every channel.',
                        )}
                    </h2>
                    <p className="mt-5 max-w-[560px] text-body-lg">
                        {t(
                            'Each channel gets its own version of the post. Edit one without touching the others, stay inside every network’s limits, and see a preview before anything goes out.',
                        )}
                    </p>
                    <ChannelFigures />
                </div>
            </section>

            {/* The AI assistant, the Agent and approvals. */}
            <section
                id="how-it-works"
                className="scroll-mt-5 bg-blue text-white"
            >
                <div className="container-page py-section">
                    <div className="flex flex-wrap items-end justify-between gap-x-12 gap-y-5">
                        <h2 className={`flex-[0_1_700px] ${sectionTitle}`}>
                            {t('AI that drafts, people who decide')}
                        </h2>
                        <Link
                            href={pricing()}
                            className="py-2.5 font-semibold text-white underline underline-offset-[5px]"
                        >
                            {t('See which plans include the Agent')}
                        </Link>
                    </div>
                    <div className="mt-11 font-display text-statement font-medium">
                        {statements.map(([before, tone, marked, after]) => (
                            <p
                                key={marked}
                                className="border-t-[1.5px] border-periwinkle py-[26px]"
                            >
                                {before}{' '}
                                <Highlight tone={tone}>{marked}</Highlight>
                                {after}
                            </p>
                        ))}
                    </div>
                </div>
            </section>

            {/* Approvals. */}
            <section className="container-page flex flex-wrap items-center gap-x-20 gap-y-12 py-section">
                <div className="flex-[1_1_380px]">
                    <h2 className={sectionTitle}>
                        {t('Nothing goes out that you haven’t seen')}
                    </h2>
                    <p className="mt-5 max-w-[480px] text-body-lg">
                        {t(
                            'Turn on approvals and posts from editors wait for an approver. Clients review their own posts without taking a seat, and drafts from the Agent always wait for a person.',
                        )}
                    </p>
                </div>
                <ApprovalDemo />
            </section>

            {/* Questions: native <details>, no JavaScript needed. */}
            <section id="questions" className="scroll-mt-5 bg-card">
                <div className="container-page flex flex-wrap gap-x-20 gap-y-9 py-[clamp(60px,8vw,96px)]">
                    <h2 className="flex-[1_1_280px] font-display text-section-sm font-extrabold">
                        {t('Before you connect anything')}
                    </h2>
                    <FaqList items={faq} />
                </div>
            </section>

            {/* Closing call to action. */}
            <section className="bg-coral text-navy">
                <div className="container-page flex flex-wrap items-center justify-between gap-x-12 gap-y-7 py-[clamp(56px,7vw,88px)]">
                    <h2 className="flex-[1_1_520px] font-display text-closer font-extrabold">
                        {t('Get your week back.')}
                    </h2>
                    <Link
                        href={cta}
                        className="rounded-lg bg-navy px-[30px] py-[18px] text-lead font-bold text-white no-underline hover:bg-navy/90"
                    >
                        {ctaLabel}
                    </Link>
                </div>
            </section>
        </PublicLayout>
    );
}
