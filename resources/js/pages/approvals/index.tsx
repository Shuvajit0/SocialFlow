import { Head, Link } from '@inertiajs/react';
import { Bot, CalendarClock, User } from 'lucide-react';
import { toast } from 'sonner';
import PostController from '@/actions/App/Http/Controllers/PostController';
import Heading from '@/components/heading';
import { ReviewActions, ReviewPreviews } from '@/components/posts/review-card';
import { index } from '@/routes/approvals';
import type { ReviewPost } from '@/types/posts';

/**
 * Needs approval: every post waiting for a reviewer, with its previews and
 * the approve / reject actions right on the card.
 */
export default function Approvals({ posts }: { posts: ReviewPost[] }) {
    return (
        <>
            <Head title="Needs approval" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Needs approval"
                    description="Posts waiting for a reviewer. Approve to schedule them, or reject with a note to send them back to draft."
                />

                {posts.length === 0 ? (
                    <p
                        className="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
                        data-testid="approvals-empty"
                    >
                        Nothing is waiting for approval.
                    </p>
                ) : (
                    <ul className="space-y-6">
                        {posts.map((post) => (
                            <li
                                key={post.id}
                                className="space-y-4 rounded-xl border p-4"
                                data-testid="approval-card"
                                data-post-id={post.id}
                            >
                                <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted-foreground">
                                    <span className="flex items-center gap-1">
                                        <User className="size-4" />
                                        {post.author ?? 'Unknown author'}
                                    </span>
                                    {post.by_agent && (
                                        <span
                                            className="flex items-center gap-1 rounded-full bg-violet-100 px-2 py-0.5 text-xs font-medium text-violet-800 dark:bg-violet-950 dark:text-violet-200"
                                            data-testid="agent-badge"
                                        >
                                            <Bot className="size-3" />
                                            AI agent
                                        </span>
                                    )}
                                    <span className="flex items-center gap-1">
                                        <CalendarClock className="size-4" />
                                        {post.scheduled_local
                                            ? `${post.scheduled_local} (${post.timezone})`
                                            : 'No time set'}
                                    </span>
                                    <Link
                                        href={PostController.show.url(post.id)}
                                        className="ml-auto underline"
                                    >
                                        Open post and comments
                                    </Link>
                                </div>
                                <ReviewPreviews post={post} />
                                <ReviewActions
                                    post={post}
                                    onDone={(m) => toast.success(m)}
                                />
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

Approvals.layout = {
    breadcrumbs: [{ title: 'Needs approval', href: index() }],
};
