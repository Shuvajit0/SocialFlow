import { Link, usePage } from '@inertiajs/react';
import { AppLogoMark } from '@/components/app-logo-icon';
import { ThemeToggle } from '@/components/marketing/theme-toggle';
import { useTranslation } from '@/lib/i18n';
import { dashboard, home, login, pricing, register } from '@/routes';

const navLink = 'py-2.5 no-underline';

export function SiteHeader() {
    const { t } = useTranslation();
    const { auth, name } = usePage().props;

    return (
        <header className="container-page flex flex-wrap items-center justify-between gap-x-8 gap-y-3 py-5">
            <Link
                href={home()}
                className="flex min-h-11 items-center gap-2.5 font-display text-[26px] font-extrabold tracking-[-0.02em] no-underline"
            >
                <AppLogoMark className="size-[30px] shrink-0" />
                {name}
            </Link>
            <nav
                aria-label={t('Main')}
                className="flex flex-wrap items-center gap-x-7 gap-y-1 text-ui font-semibold"
            >
                <a href={`${home.url()}#features`} className={navLink}>
                    {t('Features')}
                </a>
                <Link href={pricing()} className={navLink}>
                    {t('Pricing')}
                </Link>
                <a href={`${home.url()}#questions`} className={navLink}>
                    {t('Questions')}
                </a>
                {!auth.user && (
                    <Link href={login()} className={navLink}>
                        {t('Log in')}
                    </Link>
                )}
                <ThemeToggle />
                <Link
                    href={auth.user ? dashboard() : register()}
                    data-testid="header-cta"
                    className="rounded-lg bg-primary px-5 py-2.5 text-primary-foreground no-underline hover:bg-primary/90"
                >
                    {auth.user ? t('Dashboard') : t('Start free')}
                </Link>
            </nav>
        </header>
    );
}
