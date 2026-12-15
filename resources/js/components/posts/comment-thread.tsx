import { useForm } from '@inertiajs/react';
import { CheckCircle2, Lock, MessageSquare, Send, XCircle } from 'lucide-react';
import PostCommentController from '@/actions/App/Http/Controllers/PostCommentController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { ThreadEntry } from '@/types/posts';

const actionText: Record<NonNullable<ThreadEntry['action']>, string> = {
    submitted: 'sent this post for approval',
    approved: 'approved this post',
    rejected: 'rejected this post',
};

function when(iso: string | null): string {
    return iso
        ? new Date(iso).toLocaleString('en-US', {
              month: 'short',
              day: 'numeric',
              hour: 'numeric',
              minute: '2-digit',
          })
        : '';
}

/**
 * The post's comments and approval history in one timeline, plus a comment
 * box. Clients never receive internal comments (the server filters them).
 */
export function CommentThread({
    postId,
    entries,
    canComment,
    canMarkInternal,
}: {
    postId: number;
    entries: ThreadEntry[];
    canComment: boolean;
    canMarkInternal: boolean;
}) {
    const form = useForm({ body: '', internal: false });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(PostCommentController.store.url(postId), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <section
            className="space-y-3"
            aria-label="Comments"
            data-testid="comment-thread"
        >
            <h2 className="flex items-center gap-2 text-sm font-medium">
                <MessageSquare className="size-4" /> Comments and history
            </h2>

            {entries.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    No comments yet.
                </p>
            ) : (
                <ol className="space-y-2">
                    {entries.map((e) =>
                        e.type === 'approval' ? (
                            <li
                                key={e.key}
                                data-testid="thread-approval"
                                className={cn(
                                    'rounded-lg border p-3 text-sm',
                                    e.action === 'rejected' &&
                                        'border-red-300 bg-red-50 dark:bg-red-950/30',
                                    e.action === 'approved' &&
                                        'border-green-300 bg-green-50 dark:bg-green-950/30',
                                )}
                            >
                                <p className="flex items-center gap-1.5 text-muted-foreground">
                                    {e.action === 'approved' && (
                                        <CheckCircle2 className="size-4 text-green-600" />
                                    )}
                                    {e.action === 'rejected' && (
                                        <XCircle className="size-4 text-red-600" />
                                    )}
                                    <span className="font-medium text-foreground">
                                        {e.user}
                                    </span>
                                    {e.action && actionText[e.action]}
                                    <span className="ml-auto text-xs">
                                        {when(e.at)}
                                    </span>
                                </p>
                                {e.body && (
                                    <p className="mt-1 whitespace-pre-wrap">
                                        {e.body}
                                    </p>
                                )}
                            </li>
                        ) : (
                            <li
                                key={e.key}
                                data-testid="thread-comment"
                                className={cn(
                                    'rounded-lg border p-3 text-sm',
                                    e.internal &&
                                        'border-amber-300 bg-amber-50 dark:bg-amber-950/30',
                                )}
                            >
                                <p className="flex items-center gap-1.5 text-muted-foreground">
                                    <span className="font-medium text-foreground">
                                        {e.user}
                                    </span>
                                    {e.internal && (
                                        <span className="flex items-center gap-1 text-xs text-amber-700 dark:text-amber-300">
                                            <Lock className="size-3" /> Internal
                                        </span>
                                    )}
                                    <span className="ml-auto text-xs">
                                        {when(e.at)}
                                    </span>
                                </p>
                                <p className="mt-1 whitespace-pre-wrap">
                                    {e.body}
                                </p>
                            </li>
                        ),
                    )}
                </ol>
            )}

            {canComment && (
                <form onSubmit={submit} className="space-y-2">
                    <textarea
                        aria-label="Comment"
                        value={form.data.body}
                        onChange={(e) => form.setData('body', e.target.value)}
                        rows={3}
                        maxLength={5000}
                        placeholder="Leave a note for the team…"
                        className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs"
                    />
                    <InputError message={form.errors.body} />
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        {canMarkInternal ? (
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={form.data.internal}
                                    onChange={(e) =>
                                        form.setData(
                                            'internal',
                                            e.target.checked,
                                        )
                                    }
                                />
                                Internal (hidden from client)
                            </label>
                        ) : (
                            <span />
                        )}
                        <Button
                            type="submit"
                            size="sm"
                            disabled={
                                form.processing || form.data.body.trim() === ''
                            }
                        >
                            <Send /> Comment
                        </Button>
                    </div>
                </form>
            )}
        </section>
    );
}
