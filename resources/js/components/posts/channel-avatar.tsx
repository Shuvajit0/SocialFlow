import {
    Facebook,
    Instagram,
    Linkedin,
    Share2,
    Twitter,
    Youtube,
} from 'lucide-react';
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
 * Fake avatar: the channel's initials on the platform colour, with a small
 * platform badge.
 */
export function ChannelAvatar({
    name,
    provider,
    size = 'md',
    className,
}: {
    name: string;
    provider: string;
    size?: 'sm' | 'md';
    className?: string;
}) {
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
            {initials(name)}
            <span className="absolute -right-1 -bottom-1 flex size-4 items-center justify-center rounded-full bg-background text-foreground ring-1 ring-border">
                <PlatformIcon provider={provider} className="size-2.5" />
            </span>
        </span>
    );
}
