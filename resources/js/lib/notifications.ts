import type { NotificationSummary } from '@/types/notifications';

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * GET or POST one of the bell's JSON endpoints; all of them answer with the
 * summary. Returns null on any failure (the bell just keeps its last state).
 */
export async function fetchSummary(
    url: string,
    method: 'GET' | 'POST' = 'GET',
): Promise<NotificationSummary | null> {
    try {
        const response = await fetch(url, {
            method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(method === 'POST' ? { 'X-XSRF-TOKEN': xsrfToken() } : {}),
            },
        });

        return response.ok
            ? ((await response.json()) as NotificationSummary)
            : null;
    } catch {
        return null;
    }
}

export function timeAgo(iso: string | null): string {
    if (!iso) {
        return '';
    }

    const seconds = Math.max(
        0,
        Math.round((Date.now() - new Date(iso).getTime()) / 1000),
    );

    if (seconds < 60) {
        return 'just now';
    }

    const minutes = Math.round(seconds / 60);

    if (minutes < 60) {
        return `${minutes}m ago`;
    }

    const hours = Math.round(minutes / 60);

    if (hours < 24) {
        return `${hours}h ago`;
    }

    return new Date(iso).toLocaleDateString();
}
