import {
    Facebook,
    Instagram,
    Linkedin,
    Share2,
    Twitter,
    Youtube,
} from 'lucide-react';
import { useState } from 'react';
import type { ComponentType } from 'react';
import { cn } from '@/lib/utils';

export const platformColor: Record<string, string> = {
    facebook: 'bg-[#1877F2]',
    instagram: 'bg-gradient-to-tr from-[#F58529] via-[#DD2A7B] to-[#8134AF]',
    x: 'bg-black',
    linkedin: 'bg-[#0A66C2]',
    youtube: 'bg-[#FF0000]',
    pinterest: 'bg-[#E60023]',
    tiktok: 'bg-neutral-900',
};

const icons: Record<string, ComponentType<{ className?: string }>> = {
    facebook: Facebook,
    instagram: Instagram,
    x: Twitter,
    linkedin: Linkedin,
    youtube: Youtube,
};

export function PlatformIcon({
    provider,
    className,
}: {
    provider: string;
    className?: string;
}) {
    const Icon = icons[provider] ?? Share2;

    return <Icon className={className} />;
}

export function initials(name: string): string {
    return name
        .replace(/\(.*\)/, '')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]?.toUpperCase())
        .join('');
}

/**
 * The channel's avatar (our stored copy, same origin) with a small platform
 * badge; the channel's initials on the platform colour when there is none or
 * it fails to load.
 */
export function ChannelAvatar({
    name,
    provider,
    src,
    size = 'md',
    className,
}: {
    name: string;
    provider: string;
    src?: string | null;
    size?: 'sm' | 'md';
    className?: string;
}) {
    const [failed, setFailed] = useState(false);
    const showImage = !!src && !failed;

    return (
        <span
            className={cn(
                'relative inline-flex shrink-0 items-center justify-center rounded-full font-semibold text-white',
                platformColor[provider] ?? 'bg-neutral-500',
                size === 'sm' ? 'size-7 text-[10px]' : 'size-10 text-sm',
                className,
            )}
            title={name}
        >
            {showImage ? (
                <img
                    src={src}
                    alt=""
                    className="size-full rounded-full object-cover"
                    loading="lazy"
                    onError={() => setFailed(true)}
                />
            ) : (
                initials(name)
            )}
            <span className="absolute -right-1 -bottom-1 flex size-4 items-center justify-center rounded-full bg-background text-foreground ring-1 ring-border">
                <PlatformIcon provider={provider} className="size-2.5" />
            </span>
        </span>
    );
}
