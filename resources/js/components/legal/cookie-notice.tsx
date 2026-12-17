import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';

const KEY = 'cookie-notice-dismissed';

/**
 * We only set strictly necessary cookies (session, CSRF, appearance), so no
 * consent is needed: a dismissible notice on public pages is enough.
 */
export function CookieNotice() {
    const [visible, setVisible] = useState(false);

    useEffect(() => {
        try {
            setVisible(window.localStorage.getItem(KEY) !== '1');
        } catch {
            setVisible(true);
        }
    }, []);

    if (!visible) {
        return null;
    }

    return (
        <div
            role="region"
            aria-label="Cookie notice"
            data-testid="cookie-notice"
            className="fixed inset-x-4 bottom-4 z-50 mx-auto flex max-w-xl flex-col gap-3 rounded-lg border bg-background p-4 text-sm shadow-lg sm:flex-row sm:items-center"
        >
            <p className="flex-1 text-muted-foreground">
                We use only the cookies needed to sign you in and keep your
                settings. No advertising or tracking cookies.{' '}
                <Link href="/cookies" className="underline">
                    Cookie notice
                </Link>
            </p>
            <Button
                size="sm"
                onClick={() => {
                    try {
                        window.localStorage.setItem(KEY, '1');
                    } catch {
                        // Private mode: the notice just shows again next time.
                    }

                    setVisible(false);
                }}
            >
                OK
            </Button>
        </div>
    );
}
