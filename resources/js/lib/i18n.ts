import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';

export type Replacements = Record<string, string | number>;

/**
 * Replaces `:name` placeholders like Laravel's __(): `:Name` capitalises the
 * value and `:NAME` upper-cases it. Longer names are replaced first, so
 * `:days` never eats `:day`.
 */
export function translate(
    translations: Record<string, string>,
    key: string,
    replacements: Replacements = {},
): string {
    let line = translations[key] ?? key;

    const names = Object.keys(replacements).sort((a, b) => b.length - a.length);

    for (const name of names) {
        const value = String(replacements[name]);

        line = line
            .replaceAll(`:${name.toUpperCase()}`, value.toUpperCase())
            .replaceAll(
                `:${name.charAt(0).toUpperCase()}${name.slice(1)}`,
                value.charAt(0).toUpperCase() + value.slice(1),
            )
            .replaceAll(`:${name}`, value);
    }

    return line;
}

/**
 * UI strings: `t('Connect a channel')`, keyed by the English text, with the
 * current locale's lang/{locale}.json shared by HandleInertiaRequests. A
 * missing key shows the English text, so English needs no file at all.
 */
export function useTranslation(): {
    t: (key: string, replacements?: Replacements) => string;
    locale: string;
} {
    const { translations, locale } = usePage().props;
    const strings = translations ?? {};

    const t = useCallback(
        (key: string, replacements?: Replacements) =>
            translate(strings, key, replacements),
        [strings],
    );

    return { t, locale: locale ?? 'en' };
}
