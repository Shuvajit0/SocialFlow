import { Link } from '@inertiajs/react';
import { AppLogoMark } from '@/components/app-logo-icon';
import { home } from '@/routes';

/** The SF mark and the wordmark: 26px from 768px, 22px on a phone. */
export function SiteLogo({ name }: { name: string }) {
    return (
        <Link
            href={home()}
            className="flex min-h-11 min-w-0 items-center gap-2 font-display text-[22px] font-extrabold tracking-[-0.02em] no-underline md:gap-2.5 md:text-[26px]"
        >
            <AppLogoMark className="size-7 shrink-0 md:size-[30px]" />
            <span className="truncate">{name}</span>
        </Link>
    );
}
