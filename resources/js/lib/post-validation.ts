import parseTweet from 'twitter-text/dist/esm/parseTweet';
import type {
    ComposerChannel,
    ComposerMedia,
    ProviderLimits,
} from '@/types/posts';

/**
 * Mirrors App\Services\Posts\PostValidator, for live counters and warnings
 * while writing. The server runs the same rules when the post is scheduled.
 */
export function textLength(text: string, limits: ProviderLimits): number {
    if (limits.length_counter === 'x_weighted') {
        return parseTweet(text).weightedLength;
    }

    // Code points, like PHP's mb_strlen.
    return Array.from(text).length;
}

export function effectiveContent(
    content: string,
    override: string | undefined,
): string {
    return override !== undefined && override.trim() !== ''
        ? override
        : content;
}

function megabytes(bytes: number): string {
    const mb = bytes / 1024 / 1024;

    return `${mb >= 10 ? mb.toFixed(0) : mb.toFixed(1)} MB`;
}

export type ChannelIssues = { content: string[]; media: string[] };

export function channelIssues(
    channel: ComposerChannel,
    text: string,
    media: ComposerMedia[],
): ChannelIssues {
    const { limits, platform } = channel;
    const content: string[] = [];
    const mediaIssues: string[] = [];
    const live = media.filter((m) => !m.removed);
    const images = live.filter((m) => m.type === 'image');
    const videos = live.filter((m) => m.type === 'video');
    const length = textLength(text, limits);

    if (length > limits.max_characters) {
        content.push(
            `${platform} allows ${limits.max_characters} characters; this post has ${length}.`,
        );
    }

    if (text.trim() === '' && live.length === 0) {
        content.push(`Write something or attach media for ${platform}.`);
    }

    if (limits.requires_media && live.length === 0) {
        mediaIssues.push(`${platform} needs at least one image or video.`);
    }

    if (live.length > limits.max_media) {
        mediaIssues.push(
            `${platform} allows at most ${limits.max_media} media items.`,
        );
    }

    if (!limits.allows_mixed_media && images.length > 0 && videos.length > 0) {
        mediaIssues.push(
            `${platform} does not allow images and videos in one post.`,
        );
    }

    if (videos.length > limits.max_videos) {
        mediaIssues.push(
            `${platform} allows at most ${limits.max_videos} video(s) per post.`,
        );
    }

    for (const video of videos) {
        const maxDuration = limits.max_video_duration_seconds;
        const maxSize = limits.max_video_size_bytes;

        if (
            maxDuration !== null &&
            video.duration !== null &&
            video.duration > maxDuration
        ) {
            mediaIssues.push(
                `${platform}: ${video.name} is ${Math.ceil(video.duration)}s long; ${platform} allows ${maxDuration}s.`,
            );
        }

        if (maxSize !== null && video.size > maxSize) {
            mediaIssues.push(
                `${platform}: ${video.name} is ${megabytes(video.size)}; ${platform} allows ${megabytes(maxSize)}.`,
            );
        }
    }

    return { content, media: mediaIssues };
}
