import { Link, router, usePage } from '@inertiajs/react';
import {
    configureEcho,
    echoIsConfigured,
    useEchoNotification,
} from '@laravel/echo-react';
import { Bell } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useNotifications } from '@/hooks/use-notifications';
import { timeAgo } from '@/lib/notifications';
import { cn } from '@/lib/utils';
import { index as notificationsIndex, open } from '@/routes/notifications';

// Live notifications only when Reverb is configured; otherwise the bell polls.
// Configured here (the signed-in app shell) rather than in app.tsx, so public
// pages never download Echo and pusher-js.
if (import.meta.env.VITE_REVERB_APP_KEY && !echoIsConfigured()) {
    configureEcho({ broadcaster: 'reverb' });
}

/**
 * Listens on the user's private channel; any notification is just a ping to
 * fetch the summary again. Rendered only when Reverb is configured.
 */
function NotificationRealtime({
    userId,
    onPing,
}: {
    userId: number;
    onPing: () => void;
}) {
    useEchoNotification(`App.Models.User.${userId}`, () => onPing());

    return null;
}

export function NotificationBell() {
    const { auth } = usePage().props;
    const { unread, recent, realtime, refresh, markAllRead } =
        useNotifications();

    return (
        <>
            {realtime && echoIsConfigured() && (
                <NotificationRealtime userId={auth.user.id} onPing={refresh} />
            )}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="ghost"
                        size="icon"
                        className="relative"
                        aria-label={
                            unread > 0
                                ? `Notifications (${unread} unread)`
                                : 'Notifications'
                        }
                        data-testid="notification-bell"
                    >
                        <Bell className="size-5" />
                        {unread > 0 && (
                            <span
                                className="absolute -top-0.5 -right-0.5 flex min-w-4 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] leading-4 font-semibold text-white"
                                data-testid="notification-count"
                            >
                                {unread > 99 ? '99+' : unread}
                            </span>
                        )}
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align="end"
                    className="w-80"
                    data-testid="notification-menu"
                >
                    <div className="flex items-center justify-between pr-1">
                        <DropdownMenuLabel>Notifications</DropdownMenuLabel>
                        {unread > 0 && (
                            <Button
                                variant="link"
                                size="sm"
                                className="h-auto p-0 text-xs"
                                onClick={(e) => {
                                    e.preventDefault();
                                    void markAllRead();
                                }}
                            >
                                Mark all read
                            </Button>
                        )}
                    </div>
                    <DropdownMenuSeparator />
                    {recent.length === 0 && (
                        <p className="px-2 py-6 text-center text-sm text-muted-foreground">
                            You're all caught up.
                        </p>
                    )}
                    {recent.map((n) => (
                        <DropdownMenuItem
                            key={n.id}
                            className="flex cursor-pointer flex-col items-start gap-0.5"
                            data-testid="notification-item"
                            data-read={n.read ? 'true' : 'false'}
                            onSelect={() => router.visit(open.url(n.id))}
                        >
                            <span className="flex w-full items-center gap-2">
                                {!n.read && (
                                    <span className="size-2 shrink-0 rounded-full bg-blue-600" />
                                )}
                                <span
                                    className={cn(
                                        'truncate text-sm',
                                        !n.read && 'font-semibold',
                                    )}
                                >
                                    {n.title}
                                </span>
                            </span>
                            <span className="line-clamp-2 text-xs text-muted-foreground">
                                {n.body}
                            </span>
                            <span className="text-[11px] text-muted-foreground">
                                {n.workspace_name} · {timeAgo(n.created_at)}
                            </span>
                        </DropdownMenuItem>
                    ))}
                    <DropdownMenuSeparator />
                    <DropdownMenuItem asChild>
                        <Link
                            href={notificationsIndex()}
                            className="justify-center text-sm"
                        >
                            View all notifications
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </>
    );
}
