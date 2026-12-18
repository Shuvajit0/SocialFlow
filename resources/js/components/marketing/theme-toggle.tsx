import { Monitor, Moon, Sun } from 'lucide-react';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';

const NEXT: Record<Appearance, Appearance> = {
    light: 'dark',
    dark: 'system',
    system: 'light',
};

/** Cycles light → dark → system. A 44px outlined square, like the chips. */
export function ThemeToggle({ className }: { className?: string }) {
    const { t } = useTranslation();
    const { appearance, updateAppearance } = useAppearance();
    const labels: Record<Appearance, string> = {
        light: t('Light'),
        dark: t('Dark'),
        system: t('System'),
    };
    const Icon =
        appearance === 'light' ? Sun : appearance === 'dark' ? Moon : Monitor;

    return (
        <button
            type="button"
            data-testid="theme-toggle"
            data-appearance={appearance}
            onClick={() => updateAppearance(NEXT[appearance])}
            className={cn(
                'inline-flex size-11 shrink-0 items-center justify-center rounded-lg bg-card text-foreground shadow-[inset_0_0_0_1.5px_var(--foreground)] hover:bg-accent hover:text-accent-foreground',
                className,
            )}
            aria-label={t('Theme: :mode. Switch to :next.', {
                mode: labels[appearance],
                next: labels[NEXT[appearance]],
            })}
            title={labels[appearance]}
        >
            <Icon className="size-[18px]" aria-hidden="true" />
        </button>
    );
}
