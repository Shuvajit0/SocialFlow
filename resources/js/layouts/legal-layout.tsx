import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { CookieNotice } from '@/components/legal/cookie-notice';
import { SeoHead } from '@/components/seo-head';
import type { Seo } from '@/types/marketing';

import { LEGAL_LINKS } from '@/lib/legal-links';

export { LEGAL_LINKS };

/** Placeholders the company fills in before launch. */
export const COMPANY = '[COMPANY NAME]';
export const ADDRESS = '[COMPANY ADDRESS]';
export const EMAIL = '[CONTACT EMAIL]';
export const PRIVACY_EMAIL = '[PRIVACY EMAIL]';

/**
 * Public legal pages (privacy, terms, data deletion, cookies). These are
 * templates: the banner stays until a lawyer has reviewed them.
 */
export default function LegalLayout({
    title,
    updated,
    children,
}: {
    title: string;
    updated: string;
    children: ReactNode;
}) {
    const { seo } = usePage<{ seo?: Seo }>().props;

    return (
        <>
            {seo ? <SeoHead seo={seo} /> : <Head title={title} />}
            <div className="min-h-screen bg-background text-foreground">
                <header className="border-b">
                    <div className="mx-auto flex max-w-3xl items-center justify-between gap-4 px-6 py-4">
                        <Link
                            href="/"
                            className="flex items-center gap-2 font-semibold"
                        >
                            <AppLogoIcon className="size-6 fill-current" />
                            SocialFlow
                        </Link>
                        <nav className="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground">
                            {LEGAL_LINKS.map((link) => (
                                <Link
                                    key={link.href}
                                    href={link.href}
                                    className="hover:text-foreground"
                                >
                                    {link.label}
                                </Link>
                            ))}
                        </nav>
                    </div>
                </header>

                <main className="mx-auto max-w-3xl px-6 py-10">
                    <div
                        role="note"
                        data-testid="legal-review-note"
                        className="mb-8 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100"
                    >
                        <strong>Template, not legal advice.</strong> This page
                        must be reviewed by a lawyer before launch. Replace
                        every placeholder in [BRACKETS] with your company's
                        details.
                    </div>

                    <article className="legal space-y-4 text-sm leading-6 [&_h2]:mt-8 [&_h2]:text-lg [&_h2]:font-semibold [&_h3]:mt-4 [&_h3]:font-medium [&_li]:ml-5 [&_li]:list-disc [&_table]:w-full [&_td]:border [&_td]:p-2 [&_td]:align-top [&_th]:border [&_th]:p-2 [&_th]:text-left">
                        <h1 className="text-2xl font-semibold">{title}</h1>
                        <p className="text-muted-foreground">
                            Last updated: {updated}
                        </p>
                        {children}
                    </article>
                </main>

                <footer className="border-t">
                    <div className="mx-auto max-w-3xl px-6 py-6 text-xs text-muted-foreground">
                        © {COMPANY}. SocialFlow is operated by {COMPANY},{' '}
                        {ADDRESS}. Contact: {EMAIL}.
                    </div>
                </footer>
            </div>
            <CookieNotice />
        </>
    );
}
