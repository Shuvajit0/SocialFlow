import {
    Bookmark,
    Film,
    Heart,
    ImageIcon,
    MessageCircle,
    MoreHorizontal,
    Repeat2,
    Send,
    Share,
    ThumbsUp,
} from 'lucide-react';
import { ChannelAvatar } from '@/components/posts/channel-avatar';
import { xDisplayUrl, xUrlSegments } from '@/lib/x-urls';
import { textLength } from '@/lib/post-validation';
import { cn } from '@/lib/utils';
import type { ComposerChannel, ComposerMedia } from '@/types/posts';

type PreviewProps = {
    channel: ComposerChannel;
    text: string;
    media: ComposerMedia[];
};

function MediaGrid({
    media,
    square = false,
}: {
    media: ComposerMedia[];
    square?: boolean;
}) {
    if (media.length === 0) {
        return null;
    }

    const shown = media.slice(0, 4);

    return (
        <div
            className={cn(
                'grid gap-0.5 overflow-hidden bg-muted',
                shown.length > 1 ? 'grid-cols-2' : 'grid-cols-1',
            )}
        >
            {shown.map((m, i) => (
                <div
                    key={m.id}
                    className={cn(
                        'relative flex items-center justify-center bg-muted',
                        square || shown.length > 1
                            ? 'aspect-square'
                            : 'aspect-video',
                        shown.length === 3 &&
                            i === 0 &&
                            'row-span-2 aspect-auto',
                    )}
                >
                    {m.thumb_url ? (
                        <img
                            src={m.thumb_url}
                            alt=""
                            className="size-full object-cover"
                        />
                    ) : m.type === 'video' ? (
                        <Film className="size-8 text-muted-foreground" />
                    ) : (
                        <ImageIcon className="size-8 text-muted-foreground" />
                    )}
                    {i === 3 && media.length > 4 && (
                        <span className="absolute inset-0 flex items-center justify-center bg-black/50 text-xl font-semibold text-white">
                            +{media.length - 4}
                        </span>
                    )}
                </div>
            ))}
        </div>
    );
}

function Body({ text, clamp }: { text: string; clamp?: number }) {
    if (text.trim() === '') {
        return (
            <p className="text-sm text-muted-foreground italic">
                Your post text appears here.
            </p>
        );
    }

    const shown =
        clamp !== undefined && text.length > clamp
            ? `${text.slice(0, clamp)}… `
            : text;

    return (
        <p className="text-sm break-words whitespace-pre-wrap">
            {shown}
            {shown !== text && (
                <span className="text-muted-foreground">See more</span>
            )}
        </p>
    );
}

/**
 * X shows links shortened (no scheme or "www.", at most 23 characters plus
 * an ellipsis) and in the link colour; the counter already weighs every URL
 * as 23 characters.
 */
function XBody({ text }: { text: string }) {
    if (text.trim() === '') {
        return <Body text={text} />;
    }

    return (
        <p className="text-sm break-words whitespace-pre-wrap">
            {xUrlSegments(text).map((part, i) =>
                part.url ? (
                    <span
                        key={i}
                        className="text-sky-500"
                        title={part.text}
                        data-x-url
                    >
                        {xDisplayUrl(part.text)}
                    </span>
                ) : (
                    <span key={i}>{part.text}</span>
                ),
            )}
        </p>
    );
}

function FacebookPreview({ channel, text, media }: PreviewProps) {
    return (
        <div className="overflow-hidden rounded-lg border bg-card">
            <div className="flex items-center gap-2 p-3">
                <ChannelAvatar
                    name={channel.name}
                    src={channel.avatar_url}
                    provider="facebook"
                />
                <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-semibold">
                        {channel.name}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        Just now · 🌐
                    </p>
                </div>
                <MoreHorizontal className="size-4 text-muted-foreground" />
            </div>
            <div className="px-3 pb-3">
                <Body text={text} clamp={300} />
            </div>
            <MediaGrid media={media} />
            <div className="flex justify-around border-t py-2 text-xs text-muted-foreground">
                <span className="flex items-center gap-1">
                    <ThumbsUp className="size-4" /> Like
                </span>
                <span className="flex items-center gap-1">
                    <MessageCircle className="size-4" /> Comment
                </span>
                <span className="flex items-center gap-1">
                    <Share className="size-4" /> Share
                </span>
            </div>
        </div>
    );
}

function InstagramPreview({ channel, text, media }: PreviewProps) {
    const handle = channel.name
        .replace(/\(.*\)/, '')
        .trim()
        .toLowerCase()
        .replace(/\s+/g, '_');

    return (
        <div className="overflow-hidden rounded-lg border bg-card">
            <div className="flex items-center gap-2 p-3">
                <ChannelAvatar
                    name={channel.name}
                    src={channel.avatar_url}
                    provider="instagram"
                    size="sm"
                />
                <p className="flex-1 truncate text-sm font-semibold">
                    {handle}
                </p>
                <MoreHorizontal className="size-4 text-muted-foreground" />
            </div>
            {media.length > 0 ? (
                <MediaGrid media={media.slice(0, 1)} square />
            ) : (
                <div className="flex aspect-square flex-col items-center justify-center gap-2 bg-muted text-xs text-muted-foreground">
                    <ImageIcon className="size-8" />
                    Instagram needs an image or video
                </div>
            )}
            <div className="flex items-center gap-3 px-3 pt-3">
                <Heart className="size-5" />
                <MessageCircle className="size-5" />
                <Send className="size-5" />
                {media.length > 1 && (
                    <span className="mx-auto flex gap-1">
                        {media.slice(0, 10).map((m, i) => (
                            <span
                                key={m.id}
                                className={cn(
                                    'size-1.5 rounded-full',
                                    i === 0
                                        ? 'bg-sky-500'
                                        : 'bg-muted-foreground/40',
                                )}
                            />
                        ))}
                    </span>
                )}
                <Bookmark className="ml-auto size-5" />
            </div>
            <div className="p-3 text-sm">
                <span className="mr-1 font-semibold">{handle}</span>
                <span className="break-words whitespace-pre-wrap">
                    {text.length > 125 ? `${text.slice(0, 125)}… more` : text}
                </span>
            </div>
        </div>
    );
}

function XPreview({ channel, text, media }: PreviewProps) {
    const over =
        textLength(text, channel.limits) > channel.limits.max_characters;
    const handle = channel.name
        .replace(/\(.*\)/, '')
        .replace(/\s+/g, '')
        .toLowerCase();

    return (
        <div className="flex gap-3 rounded-lg border bg-card p-3">
            <ChannelAvatar
                name={channel.name}
                src={channel.avatar_url}
                provider="x"
            />
            <div className="min-w-0 flex-1 space-y-2">
                <p className="truncate text-sm">
                    <span className="font-semibold">{channel.name}</span>{' '}
                    <span className="text-muted-foreground">
                        @{handle} · now
                    </span>
                </p>
                <XBody text={text} />
                {over && (
                    <p className="text-xs text-destructive">
                        Over X's limit: this would not be accepted.
                    </p>
                )}
                {media.length > 0 && (
                    <div className="overflow-hidden rounded-xl border">
                        <MediaGrid media={media} />
                    </div>
                )}
                <div className="flex justify-between pr-6 text-muted-foreground">
                    <MessageCircle className="size-4" />
                    <Repeat2 className="size-4" />
                    <Heart className="size-4" />
                    <Share className="size-4" />
                </div>
            </div>
        </div>
    );
}

function LinkedInPreview({ channel, text, media }: PreviewProps) {
    return (
        <div className="overflow-hidden rounded-lg border bg-card">
            <div className="flex items-center gap-2 p-3">
                <ChannelAvatar
                    name={channel.name}
                    src={channel.avatar_url}
                    provider="linkedin"
                />
                <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-semibold">
                        {channel.name}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        1,024 followers · Now · 🌐
                    </p>
                </div>
            </div>
            <div className="px-3 pb-3">
                <Body text={text} clamp={210} />
            </div>
            <MediaGrid media={media} />
            <div className="flex justify-around border-t py-2 text-xs text-muted-foreground">
                <span className="flex items-center gap-1">
                    <ThumbsUp className="size-4" /> Like
                </span>
                <span className="flex items-center gap-1">
                    <MessageCircle className="size-4" /> Comment
                </span>
                <span className="flex items-center gap-1">
                    <Repeat2 className="size-4" /> Repost
                </span>
                <span className="flex items-center gap-1">
                    <Send className="size-4" /> Send
                </span>
            </div>
        </div>
    );
}

export function PostPreview(props: PreviewProps) {
    const media = props.media.filter((m) => !m.removed);
    const p = { ...props, media };

    switch (props.channel.provider) {
        case 'instagram':
            return <InstagramPreview {...p} />;
        case 'x':
            return <XPreview {...p} />;
        case 'linkedin':
            return <LinkedInPreview {...p} />;
        default:
            return <FacebookPreview {...p} />;
    }
}
