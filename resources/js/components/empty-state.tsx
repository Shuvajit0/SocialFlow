import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type Action =
    | { label: string; href: string; onClick?: never }
    | { label: string; onClick: () => void; href?: never };

function ActionButton({
    action,
    variant,
}: {
    action: Action;
    variant: 'default' | 'outline';
}) {
    if (action.href !== undefined) {
        return (
            <Button asChild variant={variant}>
                <Link href={action.href}>{action.label}</Link>
            </Button>
        );
    }

    return (
        <Button type="button" variant={variant} onClick={action.onClick}>
            {action.label}
        </Button>
    );
}

/**
 * What a page shows instead of an empty table: what goes here, how to get
 * it, and a button for the first step (none for roles that can't act).
 * Pass translated text (useTranslation).
 */
export function EmptyState({
    icon: Icon,
    title,
    description,
    action,
    secondary,
    children,
    className,
    testId,
}: {
    icon: LucideIcon;
    title: string;
    description: string;
    action?: Action | null;
    secondary?: Action | null;
    children?: ReactNode;
    className?: string;
    testId?: string;
}) {
    return (
        <div
            data-testid={testId ?? 'empty-state'}
            className={cn(
                'flex flex-col items-center rounded-xl border border-dashed px-6 py-12 text-center',
                className,
            )}
        >
            <span className="mb-4 flex size-12 items-center justify-center rounded-full bg-muted">
                <Icon
                    className="size-6 text-muted-foreground"
                    aria-hidden="true"
                />
            </span>
            <h2 className="text-base font-semibold">{title}</h2>
            <p className="mt-2 max-w-md text-sm text-muted-foreground">
                {description}
            </p>
            {children}
            {(action || secondary) && (
                <div className="mt-6 flex flex-wrap justify-center gap-3">
                    {action && (
                        <ActionButton action={action} variant="default" />
                    )}
                    {secondary && (
                        <ActionButton action={secondary} variant="outline" />
                    )}
                </div>
            )}
        </div>
    );
}
