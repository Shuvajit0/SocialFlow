import { router } from '@inertiajs/react';

/**
 * CJK fallback fonts (Noto Sans JP / SC / KR) for the UI font stack. Their
 * @font-face CSS is ~300 kB (hundreds of unicode-range subsets), so it is
 * a separate chunk, loaded once and only when CJK text shows up: on page
 * load, after an Inertia navigation, or while typing in the composer. The
 * browser then downloads only the font subsets the text needs. Once loaded,
 * every check stops.
 */
const CJK =
    /[\p{Script=Han}\p{Script=Hiragana}\p{Script=Katakana}\p{Script=Hangul}]/u;

let loading: Promise<void> | null = null;
let stopNavigationCheck: (() => void) | null = null;

export function needsCjk(text: string): boolean {
    return CJK.test(text);
}

export function cjkFontsLoaded(): boolean {
    return loading !== null;
}

export function loadCjkFonts(): Promise<void> {
    if (loading === null) {
        stopNavigationCheck?.();
        stopNavigationCheck = null;
        loading = Promise.all([
            import('@fontsource/noto-sans-jp/400.css'),
            import('@fontsource/noto-sans-sc/400.css'),
            import('@fontsource/noto-sans-kr/400.css'),
        ]).then(() => undefined);
    }

    return loading;
}

/** Load the chunk if `text` has CJK; a no-op once it is loaded. */
export function loadCjkFontsFor(text: string): void {
    if (!cjkFontsLoaded() && needsCjk(text)) {
        void loadCjkFonts();
    }
}

function checkPage(): void {
    loadCjkFontsFor(document.body?.innerText ?? '');
}

/**
 * Check the current page now and after every Inertia navigation, until the
 * chunk is loaded (then the listener is removed).
 */
export function watchForCjk(): void {
    if (cjkFontsLoaded() || stopNavigationCheck !== null) {
        return;
    }

    stopNavigationCheck = router.on('navigate', () => {
        // After React has rendered the new page.
        requestAnimationFrame(checkPage);
    });
    requestAnimationFrame(checkPage);
}

/**
 * Debounced (300 ms) check for an input: returns a handler to call with the
 * current text. Does nothing once the chunk is loaded.
 */
export function debouncedCjkCheck(delay = 300): (text: string) => void {
    let timer: ReturnType<typeof setTimeout> | undefined;

    return (text: string) => {
        if (cjkFontsLoaded()) {
            return;
        }

        clearTimeout(timer);
        timer = setTimeout(() => loadCjkFontsFor(text), delay);
    };
}
