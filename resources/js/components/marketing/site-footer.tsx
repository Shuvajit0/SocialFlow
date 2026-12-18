import { Link, usePage } from '@inertiajs/react';
import { AppLogoMark } from '@/components/app-logo-icon';
import { WeekStrip } from '@/components/marketing/week-strip';
import { LEGAL_LINKS } from '@/lib/legal-links';
import { useTranslation } from '@/lib/i18n';
import { dashboard, home, login, pricing, register } from '@/routes';

const item = 'inline-flex min-h-11 items-center';

function Column({
    title,
    children,
    testId,
}: {
    title: string;
    children: React.ReactNode;
    testId?: string;
}) {
    return (
        <div className="flex-[1_1_130px]">
            <h3 className="mb-2.5 text-small font-semibold text-mist">
                {title}
            </h3>
            <ul className="text-body font-medium" data-testid={testId}>
                {children}
            </ul>
        </div>
    );
}

/**
 * Navy footer: the brand and a support address (only when configured),
 * three link columns, the Mon–Sun strip and the copyright line.
 */
export function SiteFooter() {
    const { t } = useTranslation();
    const { name, supportEmail } = usePage().props;

    return (
        <footer className="site-footer bg-footer text-white">
            <div className="container-page pt-[clamp(52px,6vw,80px)] pb-6">
                <div className="flex flex-wrap items-start gap-x-[72px] gap-y-11">
                    <div className="max-w-[460px] flex-[1_1_340px]">
                        <Link
                            href={home()}
                            className="inline-flex min-h-12 items-center gap-3.5 font-display text-[40px] leading-none font-extrabold tracking-[-0.03em]"
                        >
                            <AppLogoMark onDark className="size-11 shrink-0" />
                            {name}
                        </Link>
                        <p className="mt-[18px] max-w-[360px] text-body-lg text-sky">
                            {t(
                                'Your social posts, planned on one calendar, approved by the right people and published on time.',
                            )}
                        </p>
                        {supportEmail && (
                            <p
                                className="mt-[22px] text-body"
                                data-testid="support-email"
                            >
                                {t('Need a hand? Write to')}
                                <br />
                                <strong>
                                    <a href={`mailto:${supportEmail}`}>
                                        {supportEmail}
                                    </a>
                                </strong>
                            </p>
                        )}
                    </div>
                    <nav
                        aria-label={t('Footer')}
                        className="flex flex-[2_1_480px] flex-wrap gap-x-10 gap-y-8"
                    >
                        <Column title={t('Product')}>
                            <li>
                                <a
                                    href={`${home.url()}#features`}
                                    className={item}
                                >
                                    {t('Features')}
                                </a>
                            </li>
                            <li>
                                <Link href={pricing()} className={item}>
                                    {t('Pricing')}
                                </Link>
                            </li>
                            <li>
                                <a
                                    href={`${home.url()}#questions`}
                                    className={item}
                                >
                                    {t('Questions')}
                                </a>
                            </li>
                        </Column>
                        <Column title={t('Your account')}>
                            <li>
                                <Link href={register()} className={item}>
                                    {t('Start free')}
                                </Link>
                            </li>
                            <li>
                                <Link href={login()} className={item}>
                                    {t('Log in')}
                                </Link>
                            </li>
                            <li>
                                <Link href={dashboard()} className={item}>
                                    {t('Dashboard')}
                                </Link>
                            </li>
                        </Column>
                        <Column title={t('Legal')} testId="legal-links">
                            {LEGAL_LINKS.map((link) => (
                                <li key={link.href}>
                                    <Link href={link.href} className={item}>
                                        {t(link.label)}
                                    </Link>
                                </li>
                            ))}
                        </Column>
                    </nav>
                </div>
                <WeekStrip className="mt-[clamp(44px,5vw,64px)]" />
                <div className="mt-7 flex flex-wrap items-center justify-between gap-x-7 gap-y-1 text-small text-sky">
                    <span>
                        © {new Date().getFullYear()} {name}
                    </span>
                    <span className="flex flex-wrap gap-x-7">
                        <Link href="/privacy" className={item}>
                            {t('Privacy')}
                        </Link>
                        <Link href="/terms" className={item}>
                            {t('Terms')}
                        </Link>
                    </span>
                </div>
            </div>
        </footer>
    );
}
