import { router } from '@inertiajs/react';
import { CheckCircle2, RefreshCw, Send, XCircle } from 'lucide-react';
import { useState } from 'react';
import PostApprovalController from '@/actions/App/Http/Controllers/PostApprovalController';
import InputError from '@/components/input-error';
import { PostPreview } from '@/components/posts/post-previews';
import { Button } from '@/components/ui/button';
import { postJson } from '@/lib/json-request';
import type { ReviewPost } from '@/types/posts';

/** Every channel's preview of the post, side by side. */
export function ReviewPreviews({ post }: { post: ReviewPost }) {
    return (
        <div className="grid gap-3 md:grid-cols-2">
            {post.targets.map((t) => (
                <div key={t.channel.id} className="space-y-1">
                    <p className="text-xs text-muted-foreground">
                        {t.channel.platform} · {t.channel.name}
                    </p>
                    <PostPreview
                        channel={t.channel}
                        text={t.text}
                        media={post.media}
                    />
                </div>
            ))}
        </div>
    );
}

/**
 * Approve / Approve & publish now / Reject for a pending post. Calls the
 * JSON endpoints: 422 errors show inline, 409 (post changed since the page
 * loaded) offers a reload.
 */
export function ReviewActions({
    post,
    onDone,
}: {
    post: ReviewPost;
    onDone?: (message: string) => void;
}) {
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [conflict, setConflict] = useState<string | null>(null);
    const [rejecting, setRejecting] = useState(false);
    const [comment, setComment] = useState('');
    const [newTime, setNewTime] = useState(
        post.is_past ? '' : (post.scheduled_input ?? ''),
    );
    const [picking, setPicking] = useState(false);

    if (post.status !== 'pending_approval') {
        return null;
    }

    if (!post.can_decide) {
        return post.decide_blocked_reason ? (
            <div className="space-y-2" data-testid="review-blocked">
                <div className="flex flex-wrap gap-2">
                    <Button type="button" disabled>
                        <CheckCircle2 /> Approve
                    </Button>
                    <Button type="button" variant="outline" disabled>
                        <XCircle /> Reject
                    </Button>
                </div>
                <p className="text-sm text-muted-foreground">
                    {post.decide_blocked_reason}
                </p>
            </div>
        ) : null;
    }

    const send = async (
        url: string,
        body: Record<string, unknown>,
    ): Promise<void> => {
        setBusy(true);
        setErrors({});
        setConflict(null);

        try {
            const res = await postJson(url, {
                post_version: post.version,
                ...body,
            });

            if (res.status >= 200 && res.status < 300) {
                onDone?.(res.message ?? 'Done.');
                router.reload();
            } else if (res.status === 409) {
                setConflict(
                    res.errors.post ??
                        res.message ??
                        'This post changed since you opened it.',
                );
            } else if (res.status === 422) {
                setErrors(res.errors);

                if (res.errors.scheduled_at) {
                    setPicking(true);
                }
            } else {
                setErrors({
                    post:
                        res.message ?? `Something went wrong (${res.status}).`,
                });
            }
        } catch {
            setErrors({ post: 'Network error. Try again.' });
        } finally {
            setBusy(false);
        }
    };

    const approve = (extra: Record<string, unknown> = {}) =>
        send(PostApprovalController.approve.url(post.id), extra);

    const reject = () =>
        send(PostApprovalController.reject.url(post.id), { comment });

    if (conflict) {
        return (
            <div
                role="alert"
                data-testid="review-conflict"
                className="flex flex-wrap items-center gap-3 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
            >
                <span className="flex-1">{conflict}</span>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => router.reload()}
                >
                    <RefreshCw /> Reload
                </Button>
            </div>
        );
    }

    return (
        <div className="space-y-3" data-testid="review-actions">
            {(post.is_past || picking) && (
                <div className="space-y-1">
                    <p className="text-sm text-amber-700 dark:text-amber-400">
                        {post.is_past
                            ? 'The scheduled time has passed. Pick a new time or approve & publish now.'
                            : 'Pick a new time.'}
                    </p>
                    <div className="flex flex-wrap items-center gap-2">
                        <input
                            type="datetime-local"
                            aria-label="New time"
                            value={newTime}
                            onChange={(e) => setNewTime(e.target.value)}
                            className="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                        />
                        <span className="text-xs text-muted-foreground">
                            {post.timezone}
                        </span>
                    </div>
                    <InputError message={errors.scheduled_at} />
                </div>
            )}
            {!(post.is_past || picking) && (
                <InputError message={errors.scheduled_at} />
            )}

            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    disabled={busy || ((post.is_past || picking) && !newTime)}
                    onClick={() =>
                        approve(
                            post.is_past || picking
                                ? {
                                      scheduled_at: newTime,
                                      timezone: post.timezone,
                                  }
                                : {},
                        )
                    }
                >
                    <CheckCircle2 /> Approve
                </Button>
                <Button
                    type="button"
                    variant="secondary"
                    disabled={busy}
                    onClick={() => approve({ publish_now: true })}
                >
                    <Send /> Approve &amp; publish now
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    disabled={busy}
                    onClick={() => setRejecting((r) => !r)}
                    aria-expanded={rejecting}
                >
                    <XCircle /> Reject
                </Button>
            </div>

            {rejecting && (
                <div className="space-y-2 rounded-lg border p-3">
                    <label
                        className="text-sm font-medium"
                        htmlFor={`reject-${post.id}`}
                    >
                        What needs to change? (required)
                    </label>
                    <textarea
                        id={`reject-${post.id}`}
                        value={comment}
                        onChange={(e) => setComment(e.target.value)}
                        rows={3}
                        maxLength={5000}
                        className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs"
                    />
                    <InputError message={errors.comment} />
                    <Button
                        type="button"
                        variant="destructive"
                        disabled={busy}
                        onClick={reject}
                    >
                        Reject and send back to draft
                    </Button>
                </div>
            )}

            <InputError message={errors.post ?? errors.post_version} />
        </div>
    );
}
