const integer = new Intl.NumberFormat('en-US');
const compact = new Intl.NumberFormat('en-US', {
    notation: 'compact',
    maximumFractionDigits: 1,
});

export const EMPTY = '—';

export function formatNumber(value: number | null): string {
    return value === null ? EMPTY : integer.format(value);
}

export function formatCompact(value: number | null): string {
    return value === null ? EMPTY : compact.format(value);
}

/** A fraction (0.0352) as "3.52%". */
export function formatRate(value: number | null, digits = 2): string {
    return value === null ? EMPTY : `${(value * 100).toFixed(digits)}%`;
}

/** Signed follower change: "+1,010". */
export function formatSigned(value: number | null): string {
    if (value === null) {
        return EMPTY;
    }

    return `${value > 0 ? '+' : ''}${integer.format(value)}`;
}

/** "+12.3%" / "−4.0%" for a change already in percent. */
export function formatChange(value: number): string {
    const sign = value > 0 ? '+' : value < 0 ? '−' : '';

    return `${sign}${Math.abs(value).toFixed(1)}%`;
}

/** "2026-12-15" -> "Dec 15" (a calendar date, no timezone shift). */
export function formatDay(ymd: string): string {
    const [y, m, d] = ymd.split('-').map(Number);

    return new Date(Date.UTC(y, m - 1, d)).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        timeZone: 'UTC',
    });
}
