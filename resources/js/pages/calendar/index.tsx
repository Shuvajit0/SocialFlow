import {
    DndContext,
    DragOverlay,
    KeyboardSensor,
    PointerSensor,
    TouchSensor,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type { DragEndEvent, DragStartEvent } from '@dnd-kit/core';
import { Head, Link, router } from '@inertiajs/react';
import { CalendarDays, ChevronLeft, ChevronRight, Plus } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import PostController from '@/actions/App/Http/Controllers/PostController';
import { MonthGrid, WeekGrid } from '@/components/calendar/grids';
import type { DropId } from '@/components/calendar/grids';
import { PostChipBody } from '@/components/calendar/post-chip';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import {
    addDays,
    addMonths,
    daysBetween,
    monthOf,
    monthTitle,
    shortDate,
} from '@/lib/calendar-dates';
import { useTranslation } from '@/lib/i18n';
import { calendar } from '@/routes';
import { index as channelsIndex } from '@/routes/channels';
import type { CalendarPost } from '@/types/posts';

type View = 'month' | 'week';

export default function Calendar({
    view,
    date,
    today,
    range,
    timezone,
    posts,
    hasScheduled,
    hasChannels,
    canEdit,
    status,
}: {
    view: View;
    date: string;
    today: string;
    range: { start: string; end: string };
    timezone: string;
    posts: CalendarPost[];
    /** Any scheduled post at all (not only in this range). */
    hasScheduled: boolean;
    hasChannels: boolean;
    canEdit: boolean;
    status?: string;
}) {
    const { t } = useTranslation();
    const [active, setActive] = useState<CalendarPost | null>(null);
    // Optimistic moves: the chip shows in the drop cell right away, until the
    // server's posts arrive (or the move fails and is rolled back).
    const [moved, setMoved] = useState<
        Record<number, { local_date: string; local_time: string }>
    >({});

    useEffect(() => setMoved({}), [posts]);

    const shown = useMemo(
        () => posts.map((p) => (moved[p.id] ? { ...p, ...moved[p.id] } : p)),
        [posts, moved],
    );

    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 5 } }),
        useSensor(TouchSensor, {
            activationConstraint: { delay: 200, tolerance: 8 },
        }),
        useSensor(KeyboardSensor),
    );

    const days = daysBetween(range.start, range.end);
    const step = (n: number) =>
        view === 'month' ? addMonths(date, n) : addDays(date, 7 * n);
    const href = (v: View, d: string) =>
        calendar.url({ query: { view: v, date: d } });

    const create = (localDateTime: string) =>
        router.visit(
            PostController.create.url({
                query: { scheduled_at: localDateTime, timezone },
            }),
        );

    const onDragStart = (event: DragStartEvent) =>
        setActive((event.active.data.current?.post as CalendarPost) ?? null);

    const onDragEnd = (event: DragEndEvent) => {
        setActive(null);

        const post = event.active.data.current?.post as
            | CalendarPost
            | undefined;
        const over = event.over?.id as DropId | undefined;

        if (!post || !over) {
            return;
        }

        const target = over.startsWith('day:')
            ? `${over.slice(4)}T${post.local_time}` // month: keep the time of day
            : over.slice(5); // week: the half-hour slot

        if (target === `${post.local_date}T${post.local_time}`) {
            return;
        }

        const [localDate, localTime] = target.split('T');
        setMoved((m) => ({
            ...m,
            [post.id]: { local_date: localDate, local_time: localTime },
        }));
        const rollback = () =>
            setMoved((m) => {
                const next = { ...m };
                delete next[post.id];

                return next;
            });

        router.patch(
            PostController.reschedule.url(post.id),
            { scheduled_at: target, timezone },
            {
                preserveScroll: true,
                preserveState: true,
                onError: (errors) => {
                    rollback();
                    toast.error(
                        Object.values(errors)[0] ?? 'Could not move the post.',
                    );
                },
                onHttpException: () => {
                    rollback();
                },
            },
        );
    };

    const title =
        view === 'month'
            ? monthTitle(date)
            : `${shortDate(range.start)} – ${shortDate(range.end)}, ${range.end.slice(0, 4)}`;

    return (
        <>
            <Head title="Calendar" />
            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Calendar"
                        description={`Drag a post to move it; click an empty slot to write one. Times in ${timezone}.`}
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
                    <p
                        className="text-sm font-medium text-green-600"
                        role="status"
                    >
                        {status}
                    </p>
                )}

                {!hasScheduled && (
                    <EmptyState
                        icon={CalendarDays}
                        testId="calendar-empty"
                        className="py-8"
                        title={t('Nothing scheduled yet')}
                        description={
                            !canEdit
                                ? t(
                                      'Scheduled posts appear on this calendar as soon as your team plans them.',
                                  )
                                : hasChannels
                                  ? t(
                                        'Write a post and pick a date, or click any day below to start one there. Drag posts later to move them.',
                                    )
                                  : t(
                                        'Connect a social channel first; then write a post and pick a date, or click any day below.',
                                    )
                        }
                        action={
                            !canEdit
                                ? null
                                : hasChannels
                                  ? {
                                        label: t('Schedule a post'),
                                        href: PostController.create.url(),
                                    }
                                  : {
                                        label: t('Connect a channel'),
                                        href: channelsIndex.url(),
                                    }
                        }
                    />
                )}

                <div className="flex flex-wrap items-center gap-2">
                    <Button variant="outline" size="icon" asChild>
                        <Link href={href(view, step(-1))} aria-label="Previous">
                            <ChevronLeft />
                        </Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={href(view, today)}>Today</Link>
                    </Button>
                    <Button variant="outline" size="icon" asChild>
                        <Link href={href(view, step(1))} aria-label="Next">
                            <ChevronRight />
                        </Link>
                    </Button>
                    <h2
                        className="ml-2 text-lg font-semibold"
                        data-testid="calendar-title"
                    >
                        {title}
                    </h2>
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        className="ml-auto"
                        value={view}
                        onValueChange={(v) =>
                            v && router.visit(href(v as View, date))
                        }
                    >
                        <ToggleGroupItem value="month" className="px-3">
                            Month
                        </ToggleGroupItem>
                        <ToggleGroupItem value="week" className="px-3">
                            Week
                        </ToggleGroupItem>
                    </ToggleGroup>
                </div>

                <DndContext
                    sensors={sensors}
                    onDragStart={onDragStart}
                    onDragEnd={onDragEnd}
                    onDragCancel={() => setActive(null)}
                >
                    {view === 'month' ? (
                        <MonthGrid
                            days={days}
                            posts={shown}
                            today={today}
                            canEdit={canEdit}
                            onCreate={create}
                            month={monthOf(date)}
                            onShowDay={(day) => router.visit(href('week', day))}
                        />
                    ) : (
                        <WeekGrid
                            days={days}
                            posts={shown}
                            today={today}
                            canEdit={canEdit}
                            onCreate={create}
                        />
                    )}
                    <DragOverlay dropAnimation={null}>
                        {active && (
                            <PostChipBody
                                post={active}
                                className="w-48 cursor-grabbing shadow-lg"
                            />
                        )}
                    </DragOverlay>
                </DndContext>
            </div>
        </>
    );
}

Calendar.layout = {
    breadcrumbs: [{ title: 'Calendar', href: calendar() }],
};
