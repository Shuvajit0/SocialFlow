import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { fetchSummary } from '@/lib/notifications';
import {
    readAll as readAllRoute,
    read as readRoute,
    summary as summaryRoute,
} from '@/routes/notifications';
import type { NotificationSummary } from '@/types/notifications';

const EMPTY: NotificationSummary = { unread: 0, recent: [] };

/**
 * The bell's state. Seeded from the shared `notifications` prop (and again
 * on every page visit); afterwards updated from the lightweight
 * /notifications/summary endpoint: on a Reverb ping (see
 * NotificationRealtime) or, without Reverb, every `pollSeconds`.
 */
export function useNotifications() {
    const shared = usePage().props.notifications;
    const [state, setState] = useState<NotificationSummary>(
        shared ? { unread: shared.unread, recent: shared.recent } : EMPTY,
    );

    useEffect(() => {
        if (shared) {
            setState({ unread: shared.unread, recent: shared.recent });
        }
    }, [shared]);

    const refresh = useCallback(async () => {
        const next = await fetchSummary(summaryRoute.url());

        if (next) {
            setState(next);
        }
    }, []);

    const pollSeconds = shared?.pollSeconds ?? 60;
    const polling = !!shared && !shared.realtime;

    useEffect(() => {
        if (!polling) {
            return;
        }

        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                void refresh();
            }
        }, pollSeconds * 1000);

        return () => window.clearInterval(timer);
    }, [polling, pollSeconds, refresh]);

    const markRead = useCallback(async (id: string) => {
        const next = await fetchSummary(readRoute.url(id), 'POST');

        if (next) {
            setState(next);
        }
    }, []);

    const markAllRead = useCallback(async () => {
        const next = await fetchSummary(readAllRoute.url(), 'POST');

        if (next) {
            setState(next);
        }
    }, []);

    return {
        ...state,
        realtime: !!shared?.realtime,
        refresh,
        markRead,
        markAllRead,
    };
}
