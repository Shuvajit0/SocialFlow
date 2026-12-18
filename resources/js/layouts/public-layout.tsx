import { Link, usePage } from '@inertiajs/react';
import { Monitor, Moon, Sun } from 'lucide-react';
import type { ReactNode } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { CookieNotice } from '@/components/legal/cookie-notice';
import { SeoHead } from '@/components/seo-head';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import { LEGAL_LINKS } from '@/lib/legal-links';
import { useTranslation } from '@/lib/i18n';
import { dashboard, home, login, pricing, register } from '@/routes';
import type { Seo } from '@/types/marketing';

const NEXT: Record<Appearance, Appearance> = {
    light: 'dark',
    dark: 'system',
    system: 'light',
};

function ThemeToggle() {
    const { t } = useTranslation();
    const { appearance, updateAppearance } = useAppearance();
    const labels: Record<Appearance, string> = {
        light: t('Light'),
        dark: t('Dark'),
        system: t('System'),
    };
    const Icon =
        appearance === 'light' ? Sun : appearance === 'dark' ? Moon : Monitor;

    return (
        <button
            type="button"
            data-testid="theme-toggle"
            data-appearance={appearance}
            onClick={() => updateAppearance(NEXT[appearance])}
            className="inline-flex size-9 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            aria-label={t('Theme: :mode. Switch to :next.', {
                mode: labels[appearance],
                next: labels[NEXT[appearance]],
            })}
            title={labels[appearance]}
        >
            <Icon className="size-4" aria-hidden="true" />
        </button>
    );
}

export const linkClass =
    'rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

/**
 * Landing and pricing: a light shell (no sidebar, no charts), the theme
 * toggle, and the legal links in the footer.
 */
export default function PublicLayout({
    seo,
    children,
}: {
    seo: Seo;
    children: ReactNode;
}) {
    const { t } = useTranslation();
    const { auth, name } = usePage().props;

    return (
        <>
            <SeoHead seo={seo} />
            <a
                href="#main"
                className="sr-only rounded-md bg-background px-3 py-2 focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50"
            >
                {t('Skip to content')}
            </a>
            <div className="flex min-h-screen flex-col bg-background text-foreground">
                <header className="sticky top-0 z-40 border-b bg-background/85 backdrop-blur supports-[backdrop-filter]:bg-background/70">
                    <div className="mx-auto flex h-16 max-w-6xl items-center gap-3 px-4 sm:px-6">
                        <Link
                            href={home()}
                            className={`flex items-center gap-2 font-semibold ${linkClass}`}
                        >
                            <span className="flex size-8 items-center justify-center rounded-md bg-primary text-primary-foreground">
                                <AppLogoIcon className="size-5 fill-current" />
                            </span>
                            {name}
                        </Link>
                        <nav
                            aria-label={t('Main')}
                            className="ml-4 hidden items-center gap-5 text-sm text-muted-foreground md:flex"
                        >
                            <a
                                href={`${home.url()}#features`}
                                className={`hover:text-foreground ${linkClass}`}
                            >
                                {t('Features')}
                            </a>
                            <a
                                href={`${home.url()}#how-it-works`}
                                className={`hover:text-foreground ${linkClass}`}
                            >
                                {t('How it works')}
                            </a>
                            <Link
                                href={pricing()}
                                className={`hover:text-foreground ${linkClass}`}
                            >
                                {t('Pricing')}
                            </Link>
                            <a
                                href={`${home.url()}#faq`}
                                className={`hover:text-foreground ${linkClass}`}
                            >
                                {t('FAQ')}
                            </a>
                        </nav>
                        <div className="ml-auto flex items-center gap-1 sm:gap-2">
                            <Link
                                href={pricing()}
                                className={`px-2 py-1.5 text-sm text-muted-foreground hover:text-foreground md:hidden ${linkClass}`}
                            >
                                {t('Pricing')}
                            </Link>
                            <ThemeToggle />
                            {auth.user ? (
                                <Link
                                    href={dashboard()}
                                    className="inline-flex h-9 items-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                >
                                    {t('Dashboard')}
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href={login()}
                                        className={`hidden px-2 py-1.5 text-sm font-medium sm:inline ${linkClass}`}
                                    >
                                        {t('Log in')}
                                    </Link>
                                    <Link
                                        href={register()}
                                        className="inline-flex h-9 items-center rounded-md bg-primary px-3 text-sm font-medium whitespace-nowrap text-primary-foreground hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none sm:px-4"
                                    >
                                        {t('Start free trial')}
                                    </Link>
                                </>
                            )}
                        </div>
                    </div>
                </header>

                <main id="main" className="flex-1">
                    {children}
                </main>

                <footer className="border-t">
                    <div className="mx-auto grid max-w-6xl gap-8 px-4 py-10 text-sm sm:grid-cols-3 sm:px-6">
                        <div className="space-y-2">
                            <p className="font-semibold">{name}</p>
                            <p className="text-muted-foreground">
                                {t(
                                    'Plan, approve and publish social media posts from one calendar.',
                                )}
                            </p>
                        </div>
                        <nav aria-label={t('Product')} className="space-y-2">
                            <p className="font-medium">{t('Product')}</p>
                            <ul className="space-y-1.5 text-muted-foreground">
                                <li>
                                    <a
                                        href={`${home.url()}#features`}
                                        className={`hover:text-foreground ${linkClass}`}
                                    >
                                        {t('Features')}
                                    </a>
                                </li>
                                <li>
                                    <Link
                                        href={pricing()}
                                        className={`hover:text-foreground ${linkClass}`}
                                    >
                                        {t('Pricing')}
                                    </Link>
                                </li>
                                <li>
                                    <Link
                                        href={register()}
                                        className={`hover:text-foreground ${linkClass}`}
                                    >
                                        {t('Sign up')}
                                    </Link>
                                </li>
                                <li>
                                    <Link
                                        href={login()}
                                        className={`hover:text-foreground ${linkClass}`}
                                    >
                                        {t('Log in')}
                                    </Link>
                                </li>
                            </ul>
                        </nav>
                        <nav aria-label={t('Legal')} className="space-y-2">
                            <p className="font-medium">{t('Legal')}</p>
                            <ul
                                className="space-y-1.5 text-muted-foreground"
                                data-testid="legal-links"
                            >
                                {LEGAL_LINKS.map((link) => (
                                    <li key={link.href}>
                                        <Link
                                            href={link.href}
                                            className={`hover:text-foreground ${linkClass}`}
                                        >
                                            {t(link.label)}
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </nav>
                    </div>
                    <div className="border-t">
                        <p className="mx-auto max-w-6xl px-4 py-4 text-xs text-muted-foreground sm:px-6">
                            © {new Date().getFullYear()} {name}
                        </p>
                    </div>
                </footer>
            </div>
            <CookieNotice />
        </>
    );
}
