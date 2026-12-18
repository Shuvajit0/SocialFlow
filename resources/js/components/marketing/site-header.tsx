import { Link, usePage } from '@inertiajs/react';
import { Menu } from 'lucide-react';
import { lazy, Suspense, useEffect, useRef, useState } from 'react';
import { SiteLogo } from '@/components/marketing/site-logo';
import { ThemeToggle } from '@/components/marketing/theme-toggle';
import { useTranslation } from '@/lib/i18n';
import { dashboard, home, login, pricing, register } from '@/routes';

const loadMenu = () => import('@/components/marketing/site-menu');
const SiteMenu = lazy(loadMenu);

const navLink = 'py-2.5 no-underline';
// Same id as MENU_ID in site-menu.tsx (kept here so the header doesn't
// import the menu module up front).
const MENU_ID = 'site-menu';

/**
 * The public header. From 768px it is the design's single row; below that
 * it keeps the logo, the call to action and a menu button on one line, and
 * the other links and the theme toggle move into a menu panel.
 */
export function SiteHeader() {
    const { t } = useTranslation();
    const { auth, name } = usePage().props;
    const [open, setOpen] = useState(false);
    // Mount the (lazily loaded) menu on first use and keep it, so closing
    // runs through the dialog and focus returns to the button.
    const [used, setUsed] = useState(false);
    const button = useRef<HTMLButtonElement>(null);

    const items = [
        { label: t('Features'), href: `${home.url()}#features`, hash: true },
        { label: t('Pricing'), href: pricing.url(), hash: false },
        { label: t('Questions'), href: `${home.url()}#questions`, hash: true },
        auth.user
            ? { label: t('Dashboard'), href: dashboard.url(), hash: false }
            : { label: t('Log in'), href: login.url(), hash: false },
    ];

    // The menu exists only below 768px: close it if the window grows past.
    useEffect(() => {
        const wide = window.matchMedia('(min-width: 768px)');
        const onChange = () => wide.matches && setOpen(false);
        wide.addEventListener('change', onChange);

        return () => wide.removeEventListener('change', onChange);
    }, []);

    return (
        <header className="container-page flex items-center justify-between gap-x-4 py-2.5 md:flex-wrap md:gap-x-8 md:gap-y-3 md:py-5">
            <SiteLogo name={name} />
            <nav
                aria-label={t('Main')}
                className="flex items-center gap-x-2 text-ui font-semibold max-md:shrink-0 md:flex-wrap md:gap-x-7 md:gap-y-1"
            >
                <a
                    href={`${home.url()}#features`}
                    className={`${navLink} max-md:hidden`}
                >
                    {t('Features')}
                </a>
                <Link href={pricing()} className={`${navLink} max-md:hidden`}>
                    {t('Pricing')}
                </Link>
                <a
                    href={`${home.url()}#questions`}
                    className={`${navLink} max-md:hidden`}
                >
                    {t('Questions')}
                </a>
                {!auth.user && (
                    <Link href={login()} className={`${navLink} max-md:hidden`}>
                        {t('Log in')}
                    </Link>
                )}
                <ThemeToggle className="max-md:hidden" />
                <Link
                    href={auth.user ? dashboard() : register()}
                    data-testid="header-cta"
                    className="rounded-lg bg-primary px-5 py-2.5 text-primary-foreground no-underline hover:bg-primary/90 max-md:inline-flex max-md:min-h-11 max-md:items-center max-md:px-4"
                >
                    {auth.user ? t('Dashboard') : t('Start free')}
                </Link>
                <button
                    ref={button}
                    type="button"
                    data-testid="menu-open"
                    aria-label={t('Open menu')}
                    aria-haspopup="dialog"
                    aria-expanded={open}
                    aria-controls={MENU_ID}
                    // Fetch the menu code as soon as a hand heads for it.
                    onPointerEnter={loadMenu}
                    onTouchStart={loadMenu}
                    onFocus={loadMenu}
                    onClick={() => {
                        setUsed(true);
                        setOpen(true);
                    }}
                    className="inline-flex size-11 shrink-0 items-center justify-center rounded-lg bg-card text-foreground shadow-[inset_0_0_0_1.5px_var(--foreground)] hover:bg-accent hover:text-accent-foreground md:hidden"
                >
                    <Menu className="size-5" aria-hidden="true" />
                </button>
            </nav>
            {used && (
                <Suspense fallback={null}>
                    <SiteMenu
                        open={open}
                        onOpenChange={setOpen}
                        items={items}
                        name={name}
                        returnFocus={() => button.current?.focus()}
                    />
                </Suspense>
            )}
        </header>
    );
}
