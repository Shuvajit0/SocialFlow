/**
 * Date helpers for the calendar. Days are plain "YYYY-MM-DD" strings in the
 * user's timezone (the server sends local dates), so arithmetic runs in UTC
 * and the browser's own zone never shifts a day.
 */

function parse(ymd: string): Date {
    const [y, m, d] = ymd.split('-').map(Number);

    return new Date(Date.UTC(y, m - 1, d));
}

function format(date: Date): string {
    return date.toISOString().slice(0, 10);
}

export function addDays(ymd: string, days: number): string {
    const date = parse(ymd);
    date.setUTCDate(date.getUTCDate() + days);

    return format(date);
}

export function addMonths(ymd: string, months: number): string {
    const date = parse(ymd);
    date.setUTCDate(1);
    date.setUTCMonth(date.getUTCMonth() + months);

    return format(date);
}

/** Every day from start to end, inclusive. */
export function daysBetween(start: string, end: string): string[] {
    const days: string[] = [];

    for (let d = start; d <= end; d = addDays(d, 1)) {
        days.push(d);
    }

    return days;
}

export function monthOf(ymd: string): string {
    return ymd.slice(0, 7);
}

export function dayOfMonth(ymd: string): number {
    return parse(ymd).getUTCDate();
}

export function weekdayShort(ymd: string): string {
    return parse(ymd).toLocaleDateString('en-US', {
        weekday: 'short',
        timeZone: 'UTC',
    });
}

export function monthTitle(ymd: string): string {
    return parse(ymd).toLocaleDateString('en-US', {
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    });
}

export function shortDate(ymd: string): string {
    return parse(ymd).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        timeZone: 'UTC',
    });
}

/** "14:30" -> "2:30 PM". */
export function formatTime(hhmm: string): string {
    const [h, m] = hhmm.split(':').map(Number);
    const suffix = h < 12 ? 'AM' : 'PM';

    return `${h % 12 === 0 ? 12 : h % 12}:${String(m).padStart(2, '0')} ${suffix}`;
}

/** "14:47" -> "14:30": the half-hour row a time falls in. */
export function halfHourOf(hhmm: string): string {
    const [h, m] = hhmm.split(':').map(Number);

    return `${String(h).padStart(2, '0')}:${m < 30 ? '00' : '30'}`;
}

/** "00:00", "00:30", ... "23:30". */
export const HALF_HOURS: string[] = Array.from({ length: 48 }, (_, i) => {
    const h = String(Math.floor(i / 2)).padStart(2, '0');

    return `${h}:${i % 2 === 0 ? '00' : '30'}`;
});
