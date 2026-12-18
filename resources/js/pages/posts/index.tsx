import { Head, Link, router } from '@inertiajs/react';
import {
    ExternalLink,
    Film,
    ImageIcon,
    PenSquare,
    Plus,
    SearchX,
} from 'lucide-react';
import PostController from '@/actions/App/Http/Controllers/PostController';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { ChannelAvatar } from '@/components/posts/channel-avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { statusLabel, statusStyle } from '@/lib/post-status';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { index as channelsIndex } from '@/routes/channels';
import { create, index } from '@/routes/posts';
import type { PostStatus, TargetStatus } from '@/types/posts';

type PostRow = {
    id: number;
    excerpt: string;
    status: PostStatus;
    group_uuid: string | null;
    scheduled_at: string | null;
    scheduled_local: string | null;
    timezone: string;
    editable: boolean;
    media_count: number;
    thumb_url: string | null;
    targets: {
        channel_id: number;
        provider: string;
        name: string;
        avatar_url: string | null;
        status: TargetStatus;
        error: string | null;
        url: string | null;
    }[];
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
};

const tabLabel: Record<string, string> = {
    all: 'All',
    draft: 'Drafts',
    pending_approval: 'Needs approval',
    scheduled: 'Scheduled',
    published: 'Published',
    failed: 'Failed',
    partially_published: 'Partially published',
};

const targetDot: Record<TargetStatus, string> = {
    pending: 'bg-muted-foreground/40',
    queued: 'bg-amber-400',
    publishing: 'bg-amber-500',
    published: 'bg-green-500',
    failed: 'bg-red-500',
    unknown: 'bg-orange-500',
};

export default function Posts({
    posts,
    tab,
    tabs,
    channels,
    channel,
    hasAnyPosts,
    canEdit,
    status,
}: {
    posts: Paginated<PostRow>;
    tab: string;
    tabs: { key: string; count: number }[];
    channels: { id: number; provider: string; name: string }[];
    channel: number | null;
    /** Any post the user can see, ignoring the tab and channel filter. */
    hasAnyPosts: boolean;
    canEdit: boolean;
    status?: string;
}) {
    const { t } = useTranslation();
    const visit = (params: { tab?: string; channel?: number | null }) => {
        const query: Record<string, string | number> = {};
        const nextTab = params.tab ?? tab;
        const nextChannel =
            params.channel === undefined ? channel : params.channel;

        if (nextTab !== 'all') {
            query.tab = nextTab;
        }

        if (nextChannel) {
            query.channel = nextChannel;
        }

        router.get(index.url(), query, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Posts" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Posts"
                        description="Drafts, scheduled and published posts across your channels"
                    />
                    {canEdit && (
                        <Button asChild>
                            <Link href={PostController.create.url()}>
                                <Plus /> New post
                            </Link>
                        </Button>
                    )}
                </div>

                {status && (
                    <p className="text-sm font-medium text-green-600">
                        {status}
                    </p>
                )}

                <div className="flex flex-wrap items-center justify-between gap-3 border-b">
                    <nav className="flex flex-wrap gap-1" aria-label="Status">
                        {tabs.map((t) => (
                            <button
                                key={t.key}
                                type="button"
                                onClick={() => visit({ tab: t.key })}
                                aria-current={
                                    tab === t.key ? 'page' : undefined
                                }
                                className={cn(
                                    '-mb-px flex items-center gap-1.5 border-b-2 px-3 py-2 text-sm',
                                    tab === t.key
                                        ? 'border-primary font-medium'
                                        : 'border-transparent text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {tabLabel[t.key] ?? t.key}
                                <span className="rounded-full bg-muted px-1.5 text-xs tabular-nums">
                                    {t.count}
                                </span>
                            </button>
                        ))}
                    </nav>
                    <select
                        aria-label="Filter by channel"
                        value={channel ?? ''}
                        onChange={(e) =>
                            visit({
                                channel: e.target.value
                                    ? Number(e.target.value)
                                    : null,
                            })
                        }
                        className="mb-2 h-8 rounded-md border border-input bg-transparent px-2 text-sm"
                    >
                        <option value="">All channels</option>
                        {channels.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.name}
                            </option>
                        ))}
                    </select>
                </div>

                {posts.data.length === 0 && !hasAnyPosts ? (
                    <EmptyState
                        icon={PenSquare}
                        testId="posts-empty"
                        title={t('Write your first post')}
                        description={
                            canEdit
                                ? channels.length === 0
                                    ? t(
                                          'Connect a channel first, then write a post once and tailor it for each channel. The AI assistant can draft it from a one-line brief.',
                                      )
                                    : t(
                                          'Write a post once and tailor it for each channel, or give the AI assistant a one-line brief and edit its draft.',
                                      )
                                : t(
                                      'Posts your team writes show up here. Nothing has been written yet.',
                                  )
                        }
                        action={
                            !canEdit
                                ? null
                                : channels.length === 0
                                  ? {
                                        label: t('Connect a channel'),
                                        href: channelsIndex.url(),
                                    }
                                  : {
                                        label: t('Write a post'),
                                        href: create.url(),
                                    }
                        }
                        secondary={
                            canEdit && channels.length > 0
                                ? {
                                      label: t('Draft with AI'),
                                      href: create.url({ query: { ai: 1 } }),
                                  }
                                : null
                        }
                    />
                ) : posts.data.length === 0 ? (
                    <EmptyState
                        icon={SearchX}
                        testId="posts-empty-filter"
                        title={t('No posts match')}
                        description={t(
                            'Nothing in this tab for the selected channel. Try another tab or show every channel.',
                        )}
                        action={{
                            label: t('Show all posts'),
                            href: index.url(),
                        }}
                    />
                ) : (
                    <ul
                        className="divide-y rounded-xl border"
                        data-testid="post-list"
                    >
                        {posts.data.map((post) => (
                            <li key={post.id} className="flex gap-4 p-4">
                                <div className="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-md bg-muted">
                                    {post.thumb_url ? (
                                        <img
                                            src={post.thumb_url}
                                            alt=""
                                            className="size-full object-cover"
                                        />
                                    ) : post.media_count > 0 ? (
                                        <Film className="size-6 text-muted-foreground" />
                                    ) : (
                                        <ImageIcon className="size-6 text-muted-foreground/40" />
                                    )}
                                </div>
                                <div className="min-w-0 flex-1 space-y-2">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Badge
                                            className={cn(
                                                'border-transparent capitalize',
                                                statusStyle[post.status],
                                            )}
                                        >
                                            {statusLabel[post.status]}
                                        </Badge>
                                        {post.group_uuid && (
                                            <Badge
                                                variant="outline"
                                                title={`Queued together (group ${post.group_uuid.slice(0, 8)})`}
                                                className="font-mono text-[10px]"
                                            >
                                                Queue group{' '}
                                                {post.group_uuid.slice(0, 4)}
                                            </Badge>
                                        )}
                                        <span className="text-xs text-muted-foreground">
                                            {post.scheduled_local
                                                ? `${post.scheduled_local} · ${post.timezone.replaceAll('_', ' ')}`
                                                : 'Not scheduled'}
                                        </span>
                                        {post.media_count > 0 && (
                                            <span className="text-xs text-muted-foreground">
                                                · {post.media_count} media
                                            </span>
                                        )}
                                    </div>
                                    <p className="line-clamp-2 text-sm">
                                        {post.excerpt || (
                                            <span className="text-muted-foreground italic">
                                                (no text)
                                            </span>
                                        )}
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        {post.targets.map((t) => (
                                            <span
                                                key={t.channel_id}
                                                className="flex items-center gap-1.5 rounded-full border py-0.5 pr-2 pl-0.5 text-xs"
                                                title={t.error ?? t.status}
                                            >
                                                <ChannelAvatar
                                                    name={t.name}
                                                    src={t.avatar_url}
                                                    provider={t.provider}
                                                    size="sm"
                                                    className="size-5 text-[8px]"
                                                />
                                                <span className="max-w-32 truncate">
                                                    {t.name}
                                                </span>
                                                <span
                                                    className={cn(
                                                        'size-1.5 rounded-full',
                                                        targetDot[t.status],
                                                    )}
                                                />
                                                {t.url && (
                                                    <a
                                                        href={t.url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        aria-label="Open on platform"
                                                    >
                                                        <ExternalLink className="size-3" />
                                                    </a>
                                                )}
                                            </span>
                                        ))}
                                    </div>
                                </div>
                                <div className="shrink-0">
                                    {canEdit && post.editable ? (
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                        >
                                            <Link
                                                href={PostController.edit.url(
                                                    post.id,
                                                )}
                                            >
                                                <PenSquare /> Edit
                                            </Link>
                                        </Button>
                                    ) : (
                                        <Button
                                            asChild
                                            variant="ghost"
                                            size="sm"
                                        >
                                            <Link
                                                href={PostController.show.url(
                                                    post.id,
                                                )}
                                            >
                                                View
                                            </Link>
                                        </Button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}

                {posts.last_page > 1 && (
                    <div className="flex items-center justify-between text-sm">
                        <Button
                            variant="outline"
                            disabled={!posts.prev_page_url}
                            onClick={() =>
                                posts.prev_page_url &&
                                router.visit(posts.prev_page_url)
                            }
                        >
                            Previous
                        </Button>
                        <span className="text-muted-foreground">
                            Page {posts.current_page} of {posts.last_page}
                        </span>
                        <Button
                            variant="outline"
                            disabled={!posts.next_page_url}
                            onClick={() =>
                                posts.next_page_url &&
                                router.visit(posts.next_page_url)
                            }
                        >
                            Next
                        </Button>
                    </div>
                )}
            </div>
        </>
    );
}

Posts.layout = {
    breadcrumbs: [{ title: 'Posts', href: index() }],
};
