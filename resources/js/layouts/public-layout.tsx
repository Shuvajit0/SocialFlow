import type { ReactNode } from 'react';
import { CookieNotice } from '@/components/legal/cookie-notice';
import { SiteFooter } from '@/components/marketing/site-footer';
import { SiteHeader } from '@/components/marketing/site-header';
import { SeoHead } from '@/components/seo-head';
import { useTranslation } from '@/lib/i18n';
import type { Seo } from '@/types/marketing';

/**
 * Landing, pricing and legal: sky page, ink text at 17/1.5, the brand
 * header and the navy footer. No sidebar, no charts.
 */
export default function PublicLayout({
    seo,
    children,
}: {
    seo: Seo;
    children: ReactNode;
}) {
    const { t } = useTranslation();

    return (
        <>
            <SeoHead seo={seo} />
            <div className="site flex min-h-screen flex-col bg-background font-sans text-body text-foreground">
                <a
                    href="#main"
                    className="sr-only rounded-lg bg-card px-4 py-2.5 font-semibold focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50"
                >
                    {t('Skip to content')}
                </a>
                <SiteHeader />
                <main id="main" className="flex-1">
                    {children}
                </main>
                <SiteFooter />
            </div>
            <CookieNotice />
        </>
    );
}
