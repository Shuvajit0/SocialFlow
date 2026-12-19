import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

const TONES = {
    yellow: 'bg-yellow',
    coral: 'bg-coral-soft',
    sky: 'bg-sky',
    lavender: 'bg-lavender',
} as const;

export type HighlightTone = keyof typeof TONES;

/**
 * The marker-pen span: a coloured band behind a few words, ink text on
 * top. The colours are fixed, so it reads the same in dark mode.
 */
export function Highlight({
    tone = 'yellow',
    className,
    children,
}: {
    tone?: HighlightTone;
    className?: string;
    children: ReactNode;
}) {
    return (
        <span
            className={cn(
                'rounded-mark px-2.5 text-navy [box-decoration-break:clone]',
                TONES[tone],
                className,
            )}
        >
            {children}
        </span>
    );
}
