import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    CalendarClock,
    Check,
    ListPlus,
    Lock,
    Save,
    Send,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import MediaController from '@/actions/App/Http/Controllers/MediaController';
import PostController from '@/actions/App/Http/Controllers/PostController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { ChannelAvatar } from '@/components/posts/channel-avatar';
import { AiAssist } from '@/components/posts/ai-assist';
import type { Variant } from '@/components/posts/ai-assist';
import { CommentThread } from '@/components/posts/comment-thread';
import { MediaPicker } from '@/components/posts/media-picker';
import { PostPreview } from '@/components/posts/post-previews';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    channelIssues,
    effectiveContent,
    textLength,
} from '@/lib/post-validation';
import { debouncedCjkCheck } from '@/lib/cjk-fonts';
import { statusLabel } from '@/lib/post-status';
import { cn } from '@/lib/utils';
import { create, index } from '@/routes/posts';
import type {
    ComposerAi,
    ComposerChannel,
    ComposerMedia,
    ComposerPost,
    ThreadEntry,
} from '@/types/posts';

type Action = 'draft' | 'schedule' | 'publish_now' | 'queue';

type FormData = {
    action: Action;
    content: string;
    channel_ids: number[];
    overrides: Record<string, string>;
    media_ids: number[];
    scheduled_at: string;
    timezone: string;
};

const timezones: string[] = (() => {
    try {
        return Intl.supportedValuesOf('timeZone');
    } catch {
        return ['UTC'];
    }
})();

function defaultScheduleTime(): string {
    // Tomorrow, 10:00 local.
    const d = new Date(Date.now() + 86_400_000);
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T10:00`;
}

export default function Composer({
    post,
    channels,
    library,
    timezone,
    uploadedMediaId,
    accept,
    prefill,
    status,
    thread,
    approval,
    ai,
}: {
    post: ComposerPost | null;
    channels: ComposerChannel[];
    library: ComposerMedia[];
    timezone: string;
    uploadedMediaId: number | null;
    accept: string;
    /** From a calendar click on an empty slot (new posts only). */
    prefill?: { scheduled_at: string; timezone: string | null } | null;
    status?: string;
    thread: ThreadEntry[];
    /** Approval applies to this user on these channels (empty = all). */
    approval: { applies: boolean; channel_ids: number[] };
    /** AI helper state; hidden when disabled for the workspace or role. */
    ai: ComposerAi;
}) {
    const editable = post?.editable ?? true;
    const isDraft = post === null || post.status === 'draft';

    // Load the CJK font chunk if the user types CJK (300 ms debounce).
    const [cjkCheck] = useState(() => debouncedCjkCheck());
    const form = useForm<FormData>({
        action: 'draft',
        content: post?.content ?? '',
        channel_ids: post?.channel_ids ?? [],
        overrides: post?.overrides ?? {},
        media_ids: (post?.media ?? [])
            .filter((m) => !m.removed)
            .map((m) => m.id),
        scheduled_at:
            post?.scheduled_local ??
            prefill?.scheduled_at ??
            defaultScheduleTime(),
        timezone:
            post?.timezone ??
            prefill?.timezone ??
            (timezone !== 'UTC'
                ? timezone
                : Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'),
    });
    const { data, setData, errors, processing } = form;
    const allErrors = errors as Record<string, string>;

    // Tab: 'all' or a channel id.
    const [tab, setTab] = useState<'all' | number>('all');
    const [uploading, setUploading] = useState(false);

    // Every media object we know about, for looking up attached ids.
    const mediaById = useMemo(() => {
        const map = new Map<number, ComposerMedia>();
        [...(post?.media ?? []), ...library].forEach((m) => map.set(m.id, m));

        return map;
    }, [post, library]);

    const attached = data.media_ids
        .map((id) => mediaById.get(id))
        .filter((m): m is ComposerMedia => m !== undefined);
    const removed = (post?.media ?? []).filter((m) => m.removed);

    const selected = channels.filter((c) => data.channel_ids.includes(c.id));

    // Mirrors PostWorkflow::requiresApproval for the channels picked.
    const needsApproval =
        approval.applies &&
        (approval.channel_ids.length === 0 ||
            data.channel_ids.some((id) => approval.channel_ids.includes(id)));

    // Attach a fresh upload once the page reloads with its id.
    const handledUpload = useRef<number | null>(null);
    useEffect(() => {
        if (
            uploadedMediaId &&
            handledUpload.current !== uploadedMediaId &&
            !data.media_ids.includes(uploadedMediaId)
        ) {
            handledUpload.current = uploadedMediaId;
            setData('media_ids', [...data.media_ids, uploadedMediaId]);
        }
    }, [uploadedMediaId]); // eslint-disable-line react-hooks/exhaustive-deps

    const toggleChannel = (id: number) => {
        if (data.channel_ids.includes(id)) {
            setData(
                'channel_ids',
                data.channel_ids.filter((c) => c !== id),
            );

            if (tab === id) {
                setTab('all');
            }
        } else {
            setData('channel_ids', [...data.channel_ids, id]);
        }
    };

    const textFor = (channel: ComposerChannel) =>
        effectiveContent(data.content, data.overrides[String(channel.id)]);

    const isCustomized = (id: number) => String(id) in data.overrides;

    const setCustomized = (id: number, on: boolean) => {
        const next = { ...data.overrides };

        if (on) {
            next[String(id)] = data.content;
        } else {
            delete next[String(id)];
        }

        setData('overrides', next);
    };

    const upload = (file: File) => {
        setUploading(true);
        router.post(
            MediaController.store.url(),
            { file },
            {
                forceFormData: true,
                preserveState: true,
                preserveScroll: true,
                onFinish: () => setUploading(false),
            },
        );
    };

    const submit = (action: Action) => {
        form.transform((d) => ({
            ...d,
            action,
            // Only overrides of selected channels.
            overrides: Object.fromEntries(
                Object.entries(d.overrides).filter(([id]) =>
                    d.channel_ids.includes(Number(id)),
                ),
            ),
        }));

        const options = { preserveScroll: true };

        if (post) {
            form.put(PostController.update.url(post.id), options);
        } else {
            form.post(PostController.store.url(), options);
        }
    };

    const issues = Object.fromEntries(
        selected.map((c) => [c.id, channelIssues(c, textFor(c), attached)]),
    );
    const warningCount = selected.reduce(
        (n, c) => n + issues[c.id].content.length + issues[c.id].media.length,
        0,
    );

    const editorTabs: {
        id: 'all' | number;
        label: string;
        channel: ComposerChannel | null;
    }[] = [
        { id: 'all', label: 'All channels', channel: null },
        ...selected.map((c) => ({ id: c.id, label: c.name, channel: c })),
    ];

    const currentChannel =
        tab === 'all' ? null : (selected.find((c) => c.id === tab) ?? null);

    const editorValue = currentChannel
        ? (data.overrides[String(currentChannel.id)] ?? data.content)
        : data.content;

    const editorDisabled =
        !editable ||
        (currentChannel !== null && !isCustomized(currentChannel.id));

    // AI suggestions change the text only when the user accepts one.
    const acceptAiText = (text: string) => {
        cjkCheck(text);

        if (currentChannel) {
            setData('overrides', {
                ...data.overrides,
                [String(currentChannel.id)]: text,
            });
        } else {
            setData('content', text);
        }
    };

    const insertAiText = (snippet: string) => {
        const current = currentChannel
            ? (data.overrides[String(currentChannel.id)] ?? data.content)
            : data.content;
        // A hashtag after a hashtag joins with a space, else a new paragraph.
        const separator =
            current === '' || /\s$/.test(current)
                ? ''
                : /#[\p{L}\p{M}\p{N}_]+$/u.test(current)
                  ? ' '
                  : '\n\n';

        acceptAiText(current + separator + snippet);
    };

    const acceptAiVariants = (variants: Variant[]) => {
        const next = { ...data.overrides };
        variants.forEach((v) => (next[String(v.channel_id)] = v.text));
        setData('overrides', next);
    };

    const channelError = (id: number) =>
        [allErrors[`targets.${id}.content`], allErrors[`targets.${id}.media`]]
            .filter(Boolean)
            .join(' ');

    return (
        <>
            <Head title={post ? 'Edit post' : 'New post'} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={post ? 'Edit post' : 'Create post'}
                        description="Write once, adjust per channel, preview and schedule."
                    />
                    {post && (
                        <Badge variant="secondary">
                            {statusLabel[post.status]}
                        </Badge>
                    )}
                </div>

                {status && (
                    <p className="text-sm font-medium text-green-600">
                        {status}
                    </p>
                )}

                {!editable && (
                    <div className="flex items-center gap-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                        <Lock className="size-4" />
                        Publishing has started; this post can't be edited any
                        more.
                    </div>
                )}
                <InputError message={allErrors.post} />

                <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_380px]">
                    <fieldset
                        disabled={!editable || processing}
                        className="min-w-0 space-y-6"
                    >
                        {/* Channels */}
                        <section className="space-y-2">
                            <Label>Channels</Label>
                            {channels.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No channels yet.{' '}
                                    <Link
                                        href="/channels"
                                        className="underline"
                                    >
                                        Connect one
                                    </Link>{' '}
                                    first.
                                </p>
                            ) : (
                                <div className="flex flex-wrap gap-2">
                                    {channels.map((c) => {
                                        const on = data.channel_ids.includes(
                                            c.id,
                                        );

                                        return (
                                            <button
                                                key={c.id}
                                                type="button"
                                                onClick={() =>
                                                    toggleChannel(c.id)
                                                }
                                                // Locked: can be removed, not added.
                                                disabled={c.locked && !on}
                                                title={
                                                    c.locked
                                                        ? 'Locked by your plan'
                                                        : undefined
                                                }
                                                aria-pressed={on}
                                                className={cn(
                                                    'flex items-center gap-2 rounded-full border py-1 pr-3 pl-1 text-sm transition',
                                                    on
                                                        ? 'border-primary bg-primary/5'
                                                        : 'opacity-60 hover:opacity-100',
                                                )}
                                            >
                                                <ChannelAvatar
                                                    name={c.name}
                                                    src={c.avatar_url}
                                                    provider={c.provider}
                                                    size="sm"
                                                />
                                                <span className="max-w-40 truncate">
                                                    {c.name}
                                                </span>
                                                {c.locked && (
                                                    <Lock
                                                        className="size-3.5 text-muted-foreground"
                                                        aria-label="Locked by plan"
                                                    />
                                                )}
                                                {c.status !== 'active' && (
                                                    <AlertTriangle
                                                        className="size-3.5 text-amber-500"
                                                        aria-label="Needs reconnect"
                                                    />
                                                )}
                                                {on && (
                                                    <Check className="size-3.5 text-primary" />
                                                )}
                                            </button>
                                        );
                                    })}
                                </div>
                            )}
                            <InputError message={allErrors.channel_ids} />
                            {Object.entries(allErrors)
                                .filter(([k]) => k.startsWith('channel_ids.'))
                                .map(([k, v]) => (
                                    <InputError key={k} message={v} />
                                ))}
                        </section>

                        {/* Content, per channel tabs */}
                        <section className="space-y-2">
                            <div
                                className="flex flex-wrap gap-1 border-b"
                                role="tablist"
                            >
                                {editorTabs.map((t) => {
                                    const channel = t.channel;
                                    const hasError =
                                        channel !== null &&
                                        channelError(channel.id) !== '';

                                    return (
                                        <button
                                            key={String(t.id)}
                                            type="button"
                                            role="tab"
                                            aria-selected={tab === t.id}
                                            onClick={() => setTab(t.id)}
                                            className={cn(
                                                '-mb-px flex items-center gap-1.5 border-b-2 px-3 py-2 text-sm',
                                                tab === t.id
                                                    ? 'border-primary font-medium'
                                                    : 'border-transparent text-muted-foreground hover:text-foreground',
                                            )}
                                        >
                                            {channel && (
                                                <ChannelAvatar
                                                    name={channel.name}
                                                    src={channel.avatar_url}
                                                    provider={channel.provider}
                                                    size="sm"
                                                    className="size-5 text-[8px]"
                                                />
                                            )}
                                            <span className="max-w-32 truncate">
                                                {t.label}
                                            </span>
                                            {channel &&
                                                isCustomized(channel.id) && (
                                                    <span className="size-1.5 rounded-full bg-primary" />
                                                )}
                                            {hasError && (
                                                <AlertTriangle className="size-3.5 text-destructive" />
                                            )}
                                        </button>
                                    );
                                })}
                            </div>

                            {currentChannel && (
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={isCustomized(
                                            currentChannel.id,
                                        )}
                                        onChange={(e) =>
                                            setCustomized(
                                                currentChannel.id,
                                                e.target.checked,
                                            )
                                        }
                                    />
                                    Customize text for {currentChannel.name}
                                </label>
                            )}

                            <textarea
                                value={editorValue}
                                disabled={editorDisabled}
                                onChange={(e) => {
                                    cjkCheck(e.target.value);

                                    if (currentChannel) {
                                        setData('overrides', {
                                            ...data.overrides,
                                            [String(currentChannel.id)]:
                                                e.target.value,
                                        });
                                    } else {
                                        setData('content', e.target.value);
                                    }
                                }}
                                rows={8}
                                placeholder="What do you want to share?"
                                aria-label="Post text"
                                className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-60"
                            />
                            <InputError message={allErrors.content} />

                            {/* Live counters */}
                            <div className="flex flex-wrap gap-2">
                                {(currentChannel
                                    ? [currentChannel]
                                    : selected
                                ).map((c) => {
                                    const n = textLength(textFor(c), c.limits);
                                    const over = n > c.limits.max_characters;

                                    return (
                                        <span
                                            key={c.id}
                                            data-testid={`counter-${c.provider}`}
                                            className={cn(
                                                'rounded-md border px-2 py-0.5 text-xs tabular-nums',
                                                over
                                                    ? 'border-destructive text-destructive'
                                                    : 'text-muted-foreground',
                                            )}
                                        >
                                            {c.platform} {n.toLocaleString()} /{' '}
                                            {c.limits.max_characters.toLocaleString()}
                                            {isCustomized(c.id) && ' · custom'}
                                        </span>
                                    );
                                })}
                            </div>

                            {ai.enabled && (
                                <AiAssist
                                    ai={ai}
                                    text={editorValue}
                                    currentChannel={currentChannel}
                                    selected={selected}
                                    disabled={!editable || processing}
                                    onUse={acceptAiText}
                                    onInsert={insertAiText}
                                    onUseVariants={acceptAiVariants}
                                    focusBrief={
                                        typeof window !== 'undefined' &&
                                        new URLSearchParams(
                                            window.location.search,
                                        ).get('ai') === '1'
                                    }
                                />
                            )}

                            {selected.map((c) =>
                                channelError(c.id) ? (
                                    <InputError
                                        key={c.id}
                                        message={`${c.name}: ${channelError(c.id)}`}
                                    />
                                ) : null,
                            )}
                        </section>

                        {/* Media */}
                        <section className="space-y-2">
                            <Label>Media</Label>
                            <MediaPicker
                                attached={attached}
                                removed={removed}
                                library={library}
                                onChange={(ids) => setData('media_ids', ids)}
                                onUpload={upload}
                                uploading={uploading}
                                accept={accept}
                                showExpiry={isDraft}
                                disabled={!editable}
                            />
                            <InputError message={allErrors.media_ids} />
                            {Object.entries(allErrors)
                                .filter(([k]) => k.startsWith('media_ids.'))
                                .map(([k, v]) => (
                                    <InputError key={k} message={v} />
                                ))}
                        </section>

                        {/* Warnings (live; enforced on schedule) */}
                        {warningCount > 0 && (
                            <section className="space-y-1 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                                <p className="flex items-center gap-1.5 font-medium">
                                    <AlertTriangle className="size-4" />
                                    Fix before scheduling (drafts can still be
                                    saved)
                                </p>
                                <ul className="list-disc pl-6">
                                    {selected.flatMap((c) =>
                                        [
                                            ...issues[c.id].content,
                                            ...issues[c.id].media,
                                        ].map((msg) => (
                                            <li key={`${c.id}-${msg}`}>
                                                {msg}
                                            </li>
                                        )),
                                    )}
                                </ul>
                            </section>
                        )}

                        {/* Schedule */}
                        <section className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="scheduled_at">
                                    Date and time
                                </Label>
                                <input
                                    id="scheduled_at"
                                    type="datetime-local"
                                    value={data.scheduled_at}
                                    onChange={(e) =>
                                        setData('scheduled_at', e.target.value)
                                    }
                                    className="h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                                />
                                <InputError message={allErrors.scheduled_at} />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="timezone">Timezone</Label>
                                <select
                                    id="timezone"
                                    value={data.timezone}
                                    onChange={(e) =>
                                        setData('timezone', e.target.value)
                                    }
                                    className="h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                                >
                                    {(timezones.includes(data.timezone)
                                        ? timezones
                                        : [data.timezone, ...timezones]
                                    ).map((tz) => (
                                        <option key={tz} value={tz}>
                                            {tz.replaceAll('_', ' ')}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={allErrors.timezone} />
                            </div>
                        </section>

                        {editable && needsApproval && (
                            <p
                                className="rounded-lg border border-violet-300 bg-violet-50 p-3 text-sm text-violet-900 dark:bg-violet-950/40 dark:text-violet-200"
                                data-testid="approval-notice"
                            >
                                {post?.status === 'scheduled'
                                    ? 'This post was approved. Saving changes sends it back for approval.'
                                    : 'Posts on these channels need approval: Schedule, Add to queue and Publish now send this post to an approver first.'}
                            </p>
                        )}

                        {/* Actions */}
                        {editable && (
                            <div className="flex flex-wrap gap-2 border-t pt-4">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => submit('draft')}
                                    disabled={processing}
                                >
                                    <Save /> Save draft
                                </Button>
                                <Button
                                    type="button"
                                    onClick={() => submit('schedule')}
                                    disabled={processing}
                                >
                                    <CalendarClock /> Schedule
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => submit('queue')}
                                    disabled={processing}
                                    title="Each channel gets its next free time slot"
                                >
                                    <ListPlus /> Add to queue
                                </Button>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={() => submit('publish_now')}
                                    disabled={processing}
                                >
                                    <Send /> Publish now
                                </Button>
                            </div>
                        )}
                    </fieldset>

                    {/* Previews */}
                    <aside className="space-y-3" aria-label="Previews">
                        <h2 className="text-sm font-medium">Preview</h2>
                        {selected.length === 0 ? (
                            <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                                Pick a channel to see how the post will look.
                            </p>
                        ) : (
                            (currentChannel ? [currentChannel] : selected).map(
                                (c) => (
                                    <div key={c.id} className="space-y-1">
                                        <p className="text-xs text-muted-foreground">
                                            {c.platform} · {c.name}
                                        </p>
                                        <PostPreview
                                            channel={c}
                                            text={textFor(c)}
                                            media={attached}
                                        />
                                    </div>
                                ),
                            )
                        )}
                    </aside>
                </div>

                {post && (
                    <div className="max-w-3xl">
                        <CommentThread
                            postId={post.id}
                            entries={thread}
                            canComment
                            canMarkInternal
                        />
                    </div>
                )}
            </div>
        </>
    );
}

Composer.layout = {
    breadcrumbs: [
        { title: 'Posts', href: index() },
        { title: 'Compose', href: create() },
    ],
};
