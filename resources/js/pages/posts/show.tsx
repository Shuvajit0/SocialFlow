import { Head, Link } from '@inertiajs/react';
import { CalendarClock, PenSquare, User } from 'lucide-react';
import { toast } from 'sonner';
import PostController from '@/actions/App/Http/Controllers/PostController';
import Heading from '@/components/heading';
import { CommentThread } from '@/components/posts/comment-thread';
import { ReviewActions, ReviewPreviews } from '@/components/posts/review-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { statusLabel, statusStyle } from '@/lib/post-status';
import { cn } from '@/lib/utils';
import { index } from '@/routes/posts';
import type { ReviewPost, ThreadEntry } from '@/types/posts';

/**
 * Read-only post page: previews, schedule, approve / reject for reviewers,
 * and the comment thread. Every member can open it (clients: not drafts).
 */
export default function ShowPost({
    post,
    thread,
    canEdit,
    canComment,
    canMarkInternal,
}: {
    post: ReviewPost & { editable: boolean };
    thread: ThreadEntry[];
    canEdit: boolean;
    canComment: boolean;
    canMarkInternal: boolean;
}) {
    return (
        <>
            <Head title="Post" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Post"
                        description="Preview, review and discuss this post."
                    />
                    <div className="flex items-center gap-2">
                        <Badge
                            className={cn(
                                'border-transparent',
                                statusStyle[post.status],
                            )}
                            data-testid="post-status"
                        >
                            {statusLabel[post.status]}
                        </Badge>
                        {canEdit && post.editable && (
                            <Button asChild variant="outline" size="sm">
                                <Link href={PostController.edit.url(post.id)}>
                                    <PenSquare /> Edit
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <div className="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground">
                    <span className="flex items-center gap-1">
                        <User className="size-4" />
                        {post.author ?? 'Unknown author'}
                    </span>
                    <span className="flex items-center gap-1">
                        <CalendarClock className="size-4" />
                        {post.scheduled_local
                            ? `${post.scheduled_local} (${post.timezone})`
                            : 'No time set'}
                    </span>
                </div>

                <ReviewActions post={post} onDone={(m) => toast.success(m)} />

                <ReviewPreviews post={post} />

                <div className="max-w-3xl">
                    <CommentThread
                        postId={post.id}
                        entries={thread}
                        canComment={canComment}
                        canMarkInternal={canMarkInternal}
                    />
                </div>
            </div>
        </>
    );
}

ShowPost.layout = {
    breadcrumbs: [{ title: 'Posts', href: index() }],
};
