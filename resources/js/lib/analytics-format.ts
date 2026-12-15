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

/**
 * A KPI change: relative percent "+12.3%" / "−4.0%", or percentage points
 * "+0.05 pp" for a rate.
 */
export function formatChange(
    value: number,
    unit: 'percent' | 'pp' = 'percent',
): string {
    const digits = unit === 'pp' ? 2 : 1;
    const rounded = Number(value.toFixed(digits));
    const sign = rounded > 0 ? '+' : rounded < 0 ? '−' : '';
    const magnitude = Math.abs(rounded).toFixed(digits);

    return unit === 'pp' ? `${sign}${magnitude} pp` : `${sign}${magnitude}%`;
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
