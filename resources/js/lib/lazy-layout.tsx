import { lazy, Suspense } from 'react';
import type { ComponentType } from 'react';

export type LazyLayout<P extends object> = ComponentType<P> & {
    /** Starts the download; resolves once the layout can render at once. */
    preload: () => Promise<void>;
};

/**
 * A layout loaded on demand, so public pages (landing, pricing, legal) never
 * download the app shell (sidebar, notifications, admin).
 *
 * Once loaded it renders directly, without Suspense, so a page whose layout
 * was preloaded (app.tsx does it before the first render, and the server
 * adds a modulepreload link for it) never shows an empty frame first.
 */
export function lazyLayout<P extends object>(
    load: () => Promise<{ default: ComponentType<P> }>,
): LazyLayout<P> {
    let Loaded: ComponentType<P> | null = null;
    let promise: Promise<{ default: ComponentType<P> }> | null = null;
    const once = () =>
        (promise ??= load().then((module) => {
            Loaded = module.default;

            return module;
        }));
    const Lazy = lazy(once) as unknown as ComponentType<P>;

    function LazyLayoutComponent(props: P) {
        if (Loaded) {
            return <Loaded {...props} />;
        }

        return (
            <Suspense fallback={null}>
                <Lazy {...props} />
            </Suspense>
        );
    }

    return Object.assign(LazyLayoutComponent, {
        preload: () => once().then(() => undefined),
    });
}
