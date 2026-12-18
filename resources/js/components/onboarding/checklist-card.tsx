import { Link, router, useForm } from '@inertiajs/react';
import { CheckCircle2, Circle, X } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/i18n';
import { index as channelsIndex } from '@/routes/channels';
import { index as membersIndex } from '@/routes/members';
import { dismiss, skip, workspace as saveWorkspace } from '@/routes/onboarding';
import { create as createPost } from '@/routes/posts';
import { edit as workspaceSettings } from '@/routes/workspace-settings';

export type OnboardingStep = {
    key: 'workspace' | 'channel' | 'brand' | 'post' | 'invite';
    optional: boolean;
    done: boolean;
    skipped: boolean;
};

/** App\Services\Onboarding\Onboarding::forDashboard(). */
export type OnboardingState = {
    steps: OnboardingStep[];
    done: number;
    total: number;
    workspace_name: string;
    timezone: string;
};

const timezones: string[] = (() => {
    try {
        return Intl.supportedValuesOf('timeZone');
    } catch {
        return ['UTC'];
    }
})();

function browserTimezone(fallback: string): string {
    try {
        return Intl.DateTimeFormat().resolvedOptions().timeZone || fallback;
    } catch {
        return fallback;
    }
}

function WorkspaceForm({ state }: { state: OnboardingState }) {
    const { t } = useTranslation();
    const { data, setData, put, processing, errors } = useForm({
        name: state.workspace_name,
        // A fresh account is "UTC": suggest the browser's zone instead.
        timezone:
            state.timezone === 'UTC'
                ? browserTimezone(state.timezone)
                : state.timezone,
    });
    const options = timezones.includes(data.timezone)
        ? timezones
        : [data.timezone, ...timezones];

    return (
        <form
            className="mt-3 grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
            onSubmit={(e) => {
                e.preventDefault();
                put(saveWorkspace.url(), { preserveScroll: true });
            }}
        >
            <div className="space-y-1.5">
                <Label htmlFor="onboarding-name">{t('Workspace name')}</Label>
                <Input
                    id="onboarding-name"
                    value={data.name}
                    maxLength={80}
                    required
                    onChange={(e) => setData('name', e.target.value)}
                />
                <InputError message={errors.name} />
            </div>
            <div className="space-y-1.5">
                <Label htmlFor="onboarding-timezone">
                    {t('Your timezone')}
                </Label>
                <select
                    id="onboarding-timezone"
                    value={data.timezone}
                    onChange={(e) => setData('timezone', e.target.value)}
                    className="h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs dark:bg-input/30"
                >
                    {options.map((tz) => (
                        <option key={tz} value={tz}>
                            {tz.replaceAll('_', ' ')}
                        </option>
                    ))}
                </select>
                <InputError message={errors.timezone} />
            </div>
            <Button type="submit" disabled={processing}>
                {t('Save')}
            </Button>
        </form>
    );
}

/**
 * The getting-started checklist at the top of the dashboard. Steps tick
 * themselves as their data appears; the card goes away once every step is
 * done (or skipped) or the user dismisses it.
 */
export function ChecklistCard({ state }: { state: OnboardingState }) {
    const { t } = useTranslation();
    const [editingWorkspace, setEditingWorkspace] = useState(false);

    const copy: Record<
        OnboardingStep['key'],
        { title: string; body: string; href?: string; cta: string }
    > = {
        workspace: {
            title: t('Name your workspace and set your timezone'),
            body: t('Scheduled times, the calendar and reports use it.'),
            cta: t('Set up'),
        },
        channel: {
            title: t('Connect your first channel'),
            body: t('Posts go out through the social accounts you connect.'),
            href: channelsIndex.url(),
            cta: t('Connect a channel'),
        },
        brand: {
            title: t('Describe your brand'),
            body: t(
                'Voice, audience, and do and don’t: the AI writes in your style.',
            ),
            href: `${workspaceSettings.url()}#brand`,
            cta: t('Add brand profile'),
        },
        post: {
            title: t('Write your first post'),
            body: t(
                'Give the AI assistant a one-line brief, then edit its draft.',
            ),
            href: createPost.url({ query: { ai: 1 } }),
            cta: t('Write with AI'),
        },
        invite: {
            title: t('Invite a teammate or a client'),
            body: t('Share the work, or let a client approve posts.'),
            href: membersIndex.url(),
            cta: t('Invite'),
        },
    };

    const percent = Math.round((state.done / state.total) * 100);

    return (
        <Card data-testid="onboarding-checklist">
            <CardHeader className="flex flex-row items-start justify-between gap-4 space-y-0">
                <div className="space-y-1.5">
                    <CardTitle>{t('Get started with SocialFlow')}</CardTitle>
                    <CardDescription data-testid="onboarding-progress">
                        {t(':done of :total done', {
                            done: state.done,
                            total: state.total,
                        })}
                    </CardDescription>
                </div>
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label={t('Hide the checklist')}
                    data-testid="onboarding-dismiss"
                    onClick={() =>
                        router.post(dismiss.url(), {}, { preserveScroll: true })
                    }
                >
                    <X className="size-4" />
                </Button>
            </CardHeader>
            <CardContent className="space-y-4">
                <div
                    className="h-2 overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    aria-label={t('Checklist progress')}
                    aria-valuemin={0}
                    aria-valuemax={state.total}
                    aria-valuenow={state.done}
                >
                    <div
                        className="h-full rounded-full bg-emerald-500 transition-all"
                        style={{ width: `${percent}%` }}
                    />
                </div>
                <ol className="divide-y rounded-lg border">
                    {state.steps.map((step) => {
                        const item = copy[step.key];
                        const finished = step.done || step.skipped;

                        return (
                            <li
                                key={step.key}
                                data-testid={`onboarding-step-${step.key}`}
                                data-done={step.done ? 'true' : 'false'}
                                className="p-3"
                            >
                                <div className="flex flex-wrap items-center gap-3">
                                    {step.done ? (
                                        <CheckCircle2
                                            className="size-5 shrink-0 text-emerald-600 dark:text-emerald-400"
                                            aria-label={t('Done')}
                                        />
                                    ) : (
                                        <Circle
                                            className="size-5 shrink-0 text-muted-foreground"
                                            aria-label={
                                                step.skipped
                                                    ? t('Skipped')
                                                    : t('To do')
                                            }
                                        />
                                    )}
                                    <div className="min-w-0 flex-1">
                                        <p
                                            className={
                                                finished
                                                    ? 'text-sm font-medium text-muted-foreground line-through'
                                                    : 'text-sm font-medium'
                                            }
                                        >
                                            {item.title}
                                            {step.optional && (
                                                <span className="ml-2 text-xs font-normal text-muted-foreground no-underline">
                                                    {t('Optional')}
                                                </span>
                                            )}
                                        </p>
                                        {!finished && (
                                            <p className="text-xs text-muted-foreground">
                                                {item.body}
                                            </p>
                                        )}
                                    </div>
                                    {!finished && (
                                        <div className="flex gap-2">
                                            {step.optional && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    data-testid={`onboarding-skip-${step.key}`}
                                                    onClick={() =>
                                                        router.post(
                                                            skip.url(step.key),
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    {t('Skip')}
                                                </Button>
                                            )}
                                            {item.href ? (
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Link href={item.href}>
                                                        {item.cta}
                                                    </Link>
                                                </Button>
                                            ) : (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    aria-expanded={
                                                        editingWorkspace
                                                    }
                                                    onClick={() =>
                                                        setEditingWorkspace(
                                                            (open) => !open,
                                                        )
                                                    }
                                                >
                                                    {item.cta}
                                                </Button>
                                            )}
                                        </div>
                                    )}
                                </div>
                                {step.key === 'workspace' &&
                                    !finished &&
                                    editingWorkspace && (
                                        <WorkspaceForm state={state} />
                                    )}
                            </li>
                        );
                    })}
                </ol>
            </CardContent>
        </Card>
    );
}
