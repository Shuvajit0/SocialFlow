import { Link } from '@inertiajs/react';
import * as Dialog from '@radix-ui/react-dialog';
import { X } from 'lucide-react';
import { useRef } from 'react';
import { SiteLogo } from '@/components/marketing/site-logo';
import { ThemeToggle } from '@/components/marketing/theme-toggle';
import { useTranslation } from '@/lib/i18n';

export const MENU_ID = 'site-menu';

export type MenuItem = { label: string; href: string; hash: boolean };

const itemClass =
    'flex min-h-14 items-center font-display text-[26px] font-extrabold tracking-[-0.02em] no-underline';

/**
 * The phone menu: a modal panel over the page (focus trap, Escape and a
 * click outside close it, the page behind does not scroll). Loaded only
 * when someone reaches for the menu button, so the dialog code stays out
 * of the first page load.
 */
export default function SiteMenu({
    open,
    onOpenChange,
    items,
    name,
    returnFocus,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    items: MenuItem[];
    name: string;
    returnFocus: () => void;
}) {
    const { t } = useTranslation();
    // A menu link that moves the page: don't pull focus (and the scroll
    // position) back to the menu button.
    const navigating = useRef(false);

    const close = () => {
        navigating.current = true;
        onOpenChange(false);
    };

    return (
        <Dialog.Root open={open} onOpenChange={onOpenChange}>
            <Dialog.Portal>
                <Dialog.Overlay className="fixed inset-0 z-50 bg-navy/70 md:hidden" />
                <Dialog.Content
                    id={MENU_ID}
                    data-testid="site-menu"
                    aria-describedby={undefined}
                    onCloseAutoFocus={(event) => {
                        // No Dialog.Trigger here: hand focus back ourselves.
                        event.preventDefault();

                        if (!navigating.current) {
                            returnFocus();
                        }

                        navigating.current = false;
                    }}
                    className="site fixed inset-x-0 top-0 z-50 max-h-dvh overflow-y-auto border-b-2 border-foreground bg-background font-sans text-body text-foreground md:hidden"
                >
                    <Dialog.Title className="sr-only">{t('Menu')}</Dialog.Title>
                    <div className="container-page flex items-center justify-between gap-x-4 py-2.5">
                        <SiteLogo name={name} />
                        <Dialog.Close
                            data-testid="menu-close"
                            aria-label={t('Close menu')}
                            className="inline-flex size-11 shrink-0 items-center justify-center rounded-lg bg-card text-foreground shadow-[inset_0_0_0_1.5px_var(--foreground)] hover:bg-accent hover:text-accent-foreground"
                        >
                            <X className="size-5" aria-hidden="true" />
                        </Dialog.Close>
                    </div>
                    <nav
                        aria-label={t('Menu')}
                        className="container-page pt-3 pb-6"
                    >
                        <ul className="border-b-2 border-foreground">
                            {items.map((item) => (
                                <li
                                    key={item.label}
                                    className="border-t-2 border-foreground"
                                >
                                    {item.hash ? (
                                        <a
                                            href={item.href}
                                            onClick={close}
                                            className={itemClass}
                                        >
                                            {item.label}
                                        </a>
                                    ) : (
                                        <Link
                                            href={item.href}
                                            onClick={close}
                                            className={itemClass}
                                        >
                                            {item.label}
                                        </Link>
                                    )}
                                </li>
                            ))}
                        </ul>
                        <div className="mt-5 flex items-center justify-between gap-4 font-semibold">
                            <span>{t('Theme')}</span>
                            <ThemeToggle />
                        </div>
                    </nav>
                </Dialog.Content>
            </Dialog.Portal>
        </Dialog.Root>
    );
}
