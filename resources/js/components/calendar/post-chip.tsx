import { useDraggable } from '@dnd-kit/core';
import { Link } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import type { HTMLAttributes, Ref } from 'react';
import PostController from '@/actions/App/Http/Controllers/PostController';
import { ChannelAvatar } from '@/components/posts/channel-avatar';
import { formatTime } from '@/lib/calendar-dates';
import { statusLabel, statusStyle } from '@/lib/post-status';
import { cn } from '@/lib/utils';
import type { CalendarPost } from '@/types/posts';

type ChipBodyProps = {
    post: CalendarPost;
    compact?: boolean;
    className?: string;
    innerRef?: Ref<HTMLDivElement>;
} & HTMLAttributes<HTMLDivElement>;

/**
 * What a post looks like on the calendar: channel avatars, local time,
 * excerpt, coloured by status.
 */
export function PostChipBody({
    post,
    compact = false,
    className,
    innerRef,
    ...rest
}: ChipBodyProps) {
    return (
        <div
            ref={innerRef}
            className={cn(
                'flex min-w-0 items-start gap-1.5 rounded-md border border-black/5 px-1.5 py-1 text-left text-xs shadow-xs',
                statusStyle[post.status],
                // Waiting for an approver: dashed outline on top of the status colour.
                post.status === 'pending_approval' &&
                    'border-dashed border-violet-500/70',
                className,
            )}
            title={`${statusLabel[post.status]} · ${formatTime(post.local_time)}\n${post.excerpt}`}
            data-status={post.status}
            {...rest}
        >
            <span className="flex shrink-0 -space-x-2 pt-0.5">
                {post.channels.slice(0, 3).map((c) => (
                    <ChannelAvatar
                        key={c.id}
                        name={c.name}
                        src={c.avatar_url}
                        provider={c.provider}
                        size="sm"
                        className="size-5 text-[8px] ring-2 ring-background [&>span]:hidden"
                    />
                ))}
            </span>
            <span className="min-w-0 flex-1">
                <span className="flex items-center gap-1 font-semibold">
                    {formatTime(post.local_time)}
                    {post.status === 'pending_approval' && (
                        <span className="rounded-sm bg-violet-200/80 px-1 text-[10px] font-medium uppercase dark:bg-violet-900">
                            Pending
                        </span>
                    )}
                    {!post.draggable && (
                        <Lock
                            className="size-3 opacity-60"
                            aria-label="Cannot be moved"
                        />
                    )}
                </span>
                <span
                    className={cn(
                        'break-words',
                        compact ? 'line-clamp-1' : 'line-clamp-2',
                    )}
                >
                    {post.excerpt || '(no text)'}
                </span>
            </span>
        </div>
    );
}

/**
 * A post on the calendar. Editable posts can be dragged (pointer, touch or
 * keyboard) and opened in the composer; the rest open the post page.
 */
export function PostChip({
    post,
    canEdit,
    compact,
}: {
    post: CalendarPost;
    canEdit: boolean;
    compact?: boolean;
}) {
    const { attributes, listeners, setNodeRef, isDragging } = useDraggable({
        id: `post:${post.id}`,
        data: { post },
        disabled: !post.draggable,
    });

    const body = (
        <PostChipBody
            post={post}
            compact={compact}
            innerRef={setNodeRef}
            data-post-id={post.id}
            data-draggable={post.draggable ? 'true' : 'false'}
            className={cn(
                post.draggable
                    ? 'cursor-grab touch-none active:cursor-grabbing'
                    : 'cursor-pointer opacity-90',
                isDragging && 'opacity-40',
            )}
            {...(post.draggable ? { ...attributes, ...listeners } : {})}
            onClick={(e) => e.stopPropagation()}
        />
    );

    if (canEdit && post.draggable) {
        return (
            <Link
                href={PostController.edit.url(post.id)}
                className="block rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                tabIndex={-1}
                onClick={(e) => e.stopPropagation()}
                draggable={false}
            >
                {body}
            </Link>
        );
    }

    // Read-only: open the post page (preview, comments, approve / reject).
    return (
        <Link
            href={PostController.show.url(post.id)}
            className="block rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            onClick={(e) => e.stopPropagation()}
            draggable={false}
        >
            {body}
        </Link>
    );
}
