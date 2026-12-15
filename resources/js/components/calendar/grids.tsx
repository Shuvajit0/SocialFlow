import { useDroppable } from '@dnd-kit/core';
import { Plus } from 'lucide-react';
import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { PostChip } from '@/components/calendar/post-chip';
import {
    HALF_HOURS,
    dayOfMonth,
    formatTime,
    halfHourOf,
    monthOf,
    shortDate,
    weekdayShort,
} from '@/lib/calendar-dates';
import { cn } from '@/lib/utils';
import type { CalendarPost } from '@/types/posts';

/** Drop target ids: "day:2027-03-10" (month) or "slot:2027-03-10T14:30" (week). */
export type DropId = `day:${string}` | `slot:${string}`;

type GridProps = {
    days: string[];
    posts: CalendarPost[];
    today: string;
    canEdit: boolean;
    onCreate: (localDateTime: string) => void;
};

function DropCell({
    id,
    canEdit,
    onCreate,
    createLabel,
    className,
    children,
}: {
    id: DropId;
    canEdit: boolean;
    onCreate: () => void;
    createLabel: string;
    className?: string;
    children: ReactNode;
}) {
    const { setNodeRef, isOver } = useDroppable({ id, disabled: !canEdit });

    return (
        <div
            ref={setNodeRef}
            data-drop-id={id}
            className={cn(
                'group relative',
                canEdit && 'cursor-pointer',
                isOver && 'bg-primary/10 ring-2 ring-primary/40 ring-inset',
                className,
            )}
            onClick={canEdit ? onCreate : undefined}
        >
            {children}
            {canEdit && (
                <button
                    type="button"
                    className="absolute right-1 bottom-1 hidden size-5 items-center justify-center rounded bg-background/80 text-muted-foreground ring-1 ring-border group-hover:flex hover:text-foreground focus-visible:flex"
                    aria-label={createLabel}
                    onClick={(e) => {
                        e.stopPropagation();
                        onCreate();
                    }}
                >
                    <Plus className="size-3" />
                </button>
            )}
        </div>
    );
}

function byDate(posts: CalendarPost[]): Map<string, CalendarPost[]> {
    const map = new Map<string, CalendarPost[]>();

    for (const post of posts) {
        map.set(post.local_date, [...(map.get(post.local_date) ?? []), post]);
    }

    return map;
}

const MONTH_VISIBLE = 3;

export function MonthGrid({
    days,
    posts,
    today,
    canEdit,
    onCreate,
    month,
    onShowDay,
}: GridProps & { month: string; onShowDay: (day: string) => void }) {
    const grouped = byDate(posts);

    return (
        <div
            className="overflow-hidden rounded-xl border"
            data-testid="month-grid"
        >
            <div className="grid grid-cols-7 border-b bg-muted/40 text-xs font-medium text-muted-foreground">
                {days.slice(0, 7).map((d) => (
                    <div key={d} className="px-2 py-1.5">
                        {weekdayShort(d)}
                    </div>
                ))}
            </div>
            <div className="grid grid-cols-7">
                {days.map((day) => {
                    const items = grouped.get(day) ?? [];
                    const outside = monthOf(day) !== month;

                    return (
                        <DropCell
                            key={day}
                            id={`day:${day}`}
                            canEdit={canEdit}
                            onCreate={() => onCreate(`${day}T10:00`)}
                            createLabel={`New post on ${shortDate(day)}`}
                            className={cn(
                                'min-h-28 space-y-1 border-r border-b p-1 [&:nth-child(7n)]:border-r-0',
                                outside && 'bg-muted/30',
                            )}
                        >
                            <span
                                className={cn(
                                    'inline-flex size-6 items-center justify-center rounded-full text-xs',
                                    outside && 'text-muted-foreground',
                                    day === today &&
                                        'bg-primary font-semibold text-primary-foreground',
                                )}
                            >
                                {dayOfMonth(day)}
                            </span>
                            {items.slice(0, MONTH_VISIBLE).map((post) => (
                                <PostChip
                                    key={post.id}
                                    post={post}
                                    canEdit={canEdit}
                                />
                            ))}
                            {items.length > MONTH_VISIBLE && (
                                <button
                                    type="button"
                                    className="text-xs text-muted-foreground hover:underline"
                                    onClick={(e) => {
                                        e.stopPropagation();
                                        onShowDay(day);
                                    }}
                                >
                                    +{items.length - MONTH_VISIBLE} more
                                </button>
                            )}
                        </DropCell>
                    );
                })}
            </div>
        </div>
    );
}

export function WeekGrid({ days, posts, today, canEdit, onCreate }: GridProps) {
    const scroller = useRef<HTMLDivElement>(null);
    const bySlot = new Map<string, CalendarPost[]>();

    for (const post of posts) {
        const key = `${post.local_date}T${halfHourOf(post.local_time)}`;
        bySlot.set(key, [...(bySlot.get(key) ?? []), post]);
    }

    // Start the view at 07:00 (14 half-hour rows of 3rem).
    useEffect(() => {
        scroller.current?.scrollTo({ top: 14 * 48 });
    }, []);

    return (
        <div
            className="overflow-hidden rounded-xl border"
            data-testid="week-grid"
        >
            <div className="grid grid-cols-[4rem_repeat(7,minmax(0,1fr))] border-b bg-muted/40 text-xs font-medium">
                <div />
                {days.map((d) => (
                    <div
                        key={d}
                        className={cn(
                            'border-l px-2 py-1.5',
                            d === today && 'text-primary',
                        )}
                    >
                        {weekdayShort(d)} {shortDate(d)}
                    </div>
                ))}
            </div>
            <div ref={scroller} className="max-h-[70vh] overflow-y-auto">
                <div className="grid grid-cols-[4rem_repeat(7,minmax(0,1fr))]">
                    {HALF_HOURS.map((time) => (
                        <WeekRow
                            key={time}
                            time={time}
                            days={days}
                            bySlot={bySlot}
                            canEdit={canEdit}
                            onCreate={onCreate}
                        />
                    ))}
                </div>
            </div>
        </div>
    );
}

function WeekRow({
    time,
    days,
    bySlot,
    canEdit,
    onCreate,
}: {
    time: string;
    days: string[];
    bySlot: Map<string, CalendarPost[]>;
    canEdit: boolean;
    onCreate: (localDateTime: string) => void;
}) {
    return (
        <>
            <div className="h-12 border-b pr-2 text-right text-[10px] text-muted-foreground">
                {time.endsWith(':00') && formatTime(time)}
            </div>
            {days.map((day) => {
                const key = `${day}T${time}`;

                return (
                    <DropCell
                        key={key}
                        id={`slot:${key}`}
                        canEdit={canEdit}
                        onCreate={() => onCreate(key)}
                        createLabel={`New post on ${shortDate(day)} at ${formatTime(time)}`}
                        className={cn(
                            'min-h-12 space-y-0.5 border-b border-l p-0.5',
                            time.endsWith(':30') && 'border-b-border/60',
                        )}
                    >
                        {(bySlot.get(key) ?? []).map((post) => (
                            <PostChip
                                key={post.id}
                                post={post}
                                canEdit={canEdit}
                                compact
                            />
                        ))}
                    </DropCell>
                );
            })}
        </>
    );
}
