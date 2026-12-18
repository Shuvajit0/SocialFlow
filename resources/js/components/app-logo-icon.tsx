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
 * The full lettermark: letters on a rounded tile, near-black in light mode
 * and inverted in dark mode (app sidebar and header, auth, legal and public
 * pages).
 */
export function AppLogoMark({
    className,
    ...props
}: SVGAttributes<SVGElement>) {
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
            <rect
                width="32"
                height="32"
                rx="7"
                className="fill-neutral-950 dark:fill-neutral-50"
            />
            <g
                className="stroke-neutral-50 dark:stroke-neutral-950"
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
