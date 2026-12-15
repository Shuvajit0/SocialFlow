import { Head, Link, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { fetchSummary, timeAgo } from '@/lib/notifications';
import { cn } from '@/lib/utils';
import {
    index as notificationsIndex,
    open,
    readAll,
} from '@/routes/notifications';
import type { NotificationItem } from '@/types/notifications';

type Page = {
    data: NotificationItem[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export default function NotificationsIndex({
    notifications,
}: {
    notifications: Page;
}) {
    const markAll = async () => {
        await fetchSummary(readAll.url(), 'POST');
        router.reload();
    };

    return (
        <>
            <Head title="Notifications" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Notifications"
                        description="Updates from all your workspaces."
                    />
                    {notifications.data.some((n) => !n.read) && (
                        <Button variant="outline" size="sm" onClick={markAll}>
                            Mark all read
                        </Button>
                    )}
                </div>

                {notifications.data.length === 0 ? (
                    <p
                        className="rounded-lg border p-8 text-center text-sm text-muted-foreground"
                        data-testid="notifications-empty"
                    >
                        No notifications yet.
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {notifications.data.map((n) => (
                            <li key={n.id}>
                                <Link
                                    href={open.url(n.id)}
                                    className={cn(
                                        'flex flex-col gap-1 px-4 py-3 hover:bg-muted/50',
                                        !n.read &&
                                            'bg-blue-50/50 dark:bg-blue-950/20',
                                    )}
                                    data-testid="notification-row"
                                >
                                    <span className="flex items-center gap-2">
                                        {!n.read && (
                                            <span className="size-2 shrink-0 rounded-full bg-blue-600" />
                                        )}
                                        <span
                                            className={cn(
                                                'text-sm',
                                                !n.read && 'font-semibold',
                                            )}
                                        >
                                            {n.title}
                                        </span>
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {n.body}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {n.workspace_name} ·{' '}
                                        {timeAgo(n.created_at)}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}

                {notifications.last_page > 1 && (
                    <div className="flex items-center justify-between text-sm">
                        <span className="text-muted-foreground">
                            Page {notifications.current_page} of{' '}
                            {notifications.last_page}
                        </span>
                        <div className="flex gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={!notifications.prev_page_url}
                                asChild={!!notifications.prev_page_url}
                            >
                                {notifications.prev_page_url ? (
                                    <Link href={notifications.prev_page_url}>
                                        Previous
                                    </Link>
                                ) : (
                                    'Previous'
                                )}
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={!notifications.next_page_url}
                                asChild={!!notifications.next_page_url}
                            >
                                {notifications.next_page_url ? (
                                    <Link href={notifications.next_page_url}>
                                        Next
                                    </Link>
                                ) : (
                                    'Next'
                                )}
                            </Button>
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

NotificationsIndex.layout = {
    breadcrumbs: [{ title: 'Notifications', href: notificationsIndex() }],
};
