import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { CookieNotice } from '@/components/legal/cookie-notice';
import { SiteFooter } from '@/components/marketing/site-footer';
import { SiteHeader } from '@/components/marketing/site-header';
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
    const { props, url } = usePage<{ seo?: Seo }>();
    const { seo } = props;

    return (
        <>
            {seo ? <SeoHead seo={seo} /> : <Head title={title} />}
            <div className="site flex min-h-screen flex-col bg-background font-sans text-body text-foreground">
                <a
                    href="#main"
                    className="sr-only rounded-lg bg-card px-4 py-2.5 font-semibold focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50"
                >
                    Skip to content
                </a>
                <SiteHeader />

                <main
                    id="main"
                    className="container-page flex-1 pt-[clamp(36px,5vw,64px)] pb-section"
                >
                    {/* One centred column: 856px card, 760px of prose inside. */}
                    <div className="mx-auto max-w-[856px]">
                        <nav
                            aria-label="Legal"
                            className="flex flex-wrap gap-2"
                        >
                            {LEGAL_LINKS.map((link) => {
                                const current = url === link.href;

                                return (
                                    <Link
                                        key={link.href}
                                        href={link.href}
                                        aria-current={
                                            current ? 'page' : undefined
                                        }
                                        className={`inline-flex min-h-11 items-center rounded-lg border-[1.5px] border-foreground px-4 text-small font-semibold no-underline ${current ? 'bg-foreground text-card' : 'bg-card'}`}
                                    >
                                        {link.label}
                                    </Link>
                                );
                            })}
                        </nav>

                        <div
                            role="note"
                            data-testid="legal-review-note"
                            className="mt-8 rounded-xl bg-yellow p-5 text-ui text-navy"
                        >
                            <strong>Template, not legal advice.</strong> This
                            page must be reviewed by a lawyer before launch.
                            Replace every placeholder in [BRACKETS] with your
                            company's details.
                        </div>

                        <article className="legal mt-6 space-y-4 rounded-xl bg-card p-[clamp(24px,4vw,48px)] text-ui [&_a]:underline [&_a]:underline-offset-[5px] [&_h2]:mt-10 [&_h2]:font-display [&_h2]:text-[26px] [&_h2]:leading-[1.15] [&_h2]:font-extrabold [&_h2]:tracking-[-0.02em] [&_h3]:mt-6 [&_h3]:font-bold [&_li]:ml-5 [&_li]:list-disc [&_table]:w-full [&_table]:text-small [&_td]:border-b-[1.5px] [&_td]:border-border [&_td]:p-2.5 [&_td]:align-top [&_td]:[overflow-wrap:break-word] [&_th]:border-b-2 [&_th]:border-foreground [&_th]:p-2.5 [&_th]:text-left [&_th]:align-bottom">
                            <h1 className="font-display text-[clamp(36px,5vw,56px)] leading-[1] font-extrabold tracking-[-0.03em] text-balance">
                                {title}
                            </h1>
                            <p className="text-muted-foreground">
                                Last updated: {updated}
                            </p>
                            {children}
                            <p className="border-t-[1.5px] border-border pt-4 text-small text-muted-foreground">
                                © {COMPANY}. SocialFlow is operated by {COMPANY}
                                , {ADDRESS}. Contact: {EMAIL}.
                            </p>
                        </article>
                    </div>
                </main>

                <SiteFooter />
            </div>
            <CookieNotice />
        </>
    );
}
