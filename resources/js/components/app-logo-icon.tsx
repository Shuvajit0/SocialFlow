import type { SVGAttributes } from 'react';
import { MARK_F, MARK_S, MARK_STROKE } from '@/lib/brand';

/**
 * The "SF" letters alone, in currentColor: for a spot that draws its own
 * tile with fixed colours (the split auth panel, the admin bar).
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            viewBox="0 0 32 32"
            xmlns="http://www.w3.org/2000/svg"
            fill="none"
            aria-hidden="true"
            data-testid="app-logo"
            {...props}
        >
            <g
                stroke="currentColor"
                strokeWidth={MARK_STROKE}
                strokeLinecap="round"
                strokeLinejoin="round"
            >
                <path d={MARK_S} />
                <path d={MARK_F} />
            </g>
        </svg>
    );
}

/**
 * The full lettermark: letters on a rounded tile. On light surfaces a navy
 * tile with a white S and a coral F; on dark surfaces (dark mode, or
 * `onDark` for the always-navy footer) a sky tile with a navy S and a blue F.
 */
export function AppLogoMark({
    className,
    onDark = false,
    ...props
}: SVGAttributes<SVGElement> & { onDark?: boolean }) {
    const tile = onDark ? 'fill-sky' : 'fill-navy dark:fill-sky';
    const s = onDark ? 'stroke-navy' : 'stroke-white dark:stroke-navy';
    const f = onDark ? 'stroke-blue' : 'stroke-coral dark:stroke-blue';

    return (
        <svg
            viewBox="0 0 32 32"
            xmlns="http://www.w3.org/2000/svg"
            fill="none"
            aria-hidden="true"
            data-testid="app-logo"
            className={className}
            {...props}
        >
            <rect width="32" height="32" rx="7" className={tile} />
            <g
                strokeWidth={MARK_STROKE}
                strokeLinecap="round"
                strokeLinejoin="round"
            >
                <path d={MARK_S} className={s} />
                <path d={MARK_F} className={f} />
            </g>
        </svg>
    );
}
