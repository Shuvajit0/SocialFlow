import { Form, Head, router } from '@inertiajs/react';
import { Plus, Sparkles, Trash2 } from 'lucide-react';
import { useState } from 'react';
import ChannelSettingsController from '@/actions/App/Http/Controllers/ChannelSettingsController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { ChannelAvatar } from '@/components/posts/channel-avatar';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatRate } from '@/lib/analytics-format';
import { formatTime } from '@/lib/calendar-dates';
import { index } from '@/routes/channels';

type Slot = { id: number; day_of_week: number; time: string; timezone: string };

type SuggestedSlot = {
    day_of_week: number;
    time: string;
    label: string;
    posts: number;
    engagement_rate: number | null;
    /** The channel already has a slot at this day and time. */
    exists: boolean;
};

type Suggestions = {
    source: 'channel' | 'platform' | 'workspace' | null;
    source_label: string | null;
    slots: SuggestedSlot[];
};

const timezones: string[] = (() => {
    try {
        return Intl.supportedValuesOf('timeZone');
    } catch {
        return ['UTC'];
    }
})();

// Monday first, like the calendar.
const DAY_ORDER = [1, 2, 3, 4, 5, 6, 0];

const selectClass =
    'h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs';

export default function ChannelSettings({
    channel,
    slots,
    days,
    timezone,
    canManage,
    status,
    suggestions,
}: {
    channel: {
        id: number;
        provider: string;
        name: string;
        avatar_url: string | null;
    };
    slots: Slot[];
    days: string[];
    timezone: string;
    canManage: boolean;
    status?: string;
    suggestions: Suggestions;
}) {
    const remove = (slot: Slot) =>
        router.delete(
            ChannelSettingsController.destroySlot.url({
                channel: channel.id,
                timeSlot: slot.id,
            }),
            { preserveScroll: true },
        );

    return (
        <>
            <Head title={`${channel.name} · Queue slots`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div className="flex items-center gap-3">
                    <ChannelAvatar
                        name={channel.name}
                        src={channel.avatar_url}
                        provider={channel.provider}
                    />
                    <Heading
                        title={channel.name}
                        description="Queue time slots: “Add to queue” puts each post in this channel's next free slot, one post per slot."
                    />
                </div>

                {status && (
                    <p
                        className="text-sm font-medium text-green-600"
                        role="status"
                    >
                        {status}
                    </p>
                )}

                <section className="space-y-3">
                    <h2 className="text-sm font-medium">Weekly slots</h2>
                    <ul
                        className="divide-y rounded-xl border"
                        data-testid="slot-list"
                    >
                        {DAY_ORDER.map((day) => {
                            const daySlots = slots.filter(
                                (s) => s.day_of_week === day,
                            );

                            return (
                                <li
                                    key={day}
                                    className="flex flex-wrap items-center gap-2 p-3"
                                >
                                    <span className="w-28 text-sm font-medium">
                                        {days[day]}
                                    </span>
                                    {daySlots.length === 0 && (
                                        <span className="text-xs text-muted-foreground">
                                            No slots
                                        </span>
                                    )}
                                    {daySlots.map((slot) => (
                                        <span
                                            key={slot.id}
                                            className="inline-flex items-center gap-1 rounded-full border bg-muted/40 py-0.5 pr-1 pl-2.5 text-xs"
                                        >
                                            {formatTime(slot.time)}
                                            {slot.timezone !== timezone && (
                                                <span className="text-muted-foreground">
                                                    {slot.timezone.replaceAll(
                                                        '_',
                                                        ' ',
                                                    )}
                                                </span>
                                            )}
                                            {canManage && (
                                                <button
                                                    type="button"
                                                    className="rounded-full p-0.5 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                                    aria-label={`Remove ${days[day]} ${slot.time}`}
                                                    onClick={() => remove(slot)}
                                                >
                                                    <Trash2 className="size-3" />
                                                </button>
                                            )}
                                        </span>
                                    ))}
                                </li>
                            );
                        })}
                    </ul>
                </section>

                {canManage && (
                    <SuggestSlots
                        channelId={channel.id}
                        suggestions={suggestions}
                        timezone={timezone}
                    />
                )}

                {canManage && (
                    <section className="space-y-3">
                        <h2 className="text-sm font-medium">Add a slot</h2>
                        <Form
                            {...ChannelSettingsController.storeSlot.form(
                                channel.id,
                            )}
                            options={{ preserveScroll: true }}
                            resetOnSuccess={['time']}
                            className="flex flex-wrap items-end gap-3"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-1">
                                        <Label htmlFor="day_of_week">Day</Label>
                                        <select
                                            id="day_of_week"
                                            name="day_of_week"
                                            defaultValue="1"
                                            className={selectClass}
                                        >
                                            {DAY_ORDER.map((d) => (
                                                <option key={d} value={d}>
                                                    {days[d]}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError
                                            message={errors.day_of_week}
                                        />
                                    </div>
                                    <div className="grid gap-1">
                                        <Label htmlFor="time">Time</Label>
                                        <Input
                                            id="time"
                                            name="time"
                                            type="time"
                                            defaultValue="09:00"
                                            required
                                            className="w-32"
                                        />
                                        <InputError message={errors.time} />
                                    </div>
                                    <div className="grid gap-1">
                                        <Label htmlFor="timezone">
                                            Timezone
                                        </Label>
                                        <select
                                            id="timezone"
                                            name="timezone"
                                            defaultValue={timezone}
                                            className={selectClass}
                                        >
                                            {(timezones.includes(timezone)
                                                ? timezones
                                                : [timezone, ...timezones]
                                            ).map((tz) => (
                                                <option key={tz} value={tz}>
                                                    {tz}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={errors.timezone} />
                                    </div>
                                    <Button type="submit" disabled={processing}>
                                        <Plus /> Add slot
                                    </Button>
                                </>
                            )}
                        </Form>
                    </section>
                )}
            </div>
        </>
    );
}

/**
 * "Suggest slots from best times": the analytics best times (this channel's,
 * else all channels on its platform, else the whole workspace), confirmed
 * in a dialog. Exactly the slots shown are sent; the server adds only the
 * ones that are still best times and not already slots.
 */
function SuggestSlots({
    channelId,
    suggestions,
    timezone,
}: {
    channelId: number;
    suggestions: Suggestions;
    timezone: string;
}) {
    const [open, setOpen] = useState(false);
    const [processing, setProcessing] = useState(false);
    const available = suggestions.slots.length > 0;
    const toAdd = suggestions.slots.filter((s) => !s.exists);

    const confirm = () =>
        router.post(
            ChannelSettingsController.storeSuggestedSlots.url(channelId),
            {
                slots: suggestions.slots.map((s) => ({
                    day_of_week: s.day_of_week,
                    time: s.time,
                })),
            },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => {
                    setProcessing(false);
                    setOpen(false);
                },
            },
        );

    return (
        <section className="space-y-2">
            <div className="flex flex-wrap items-center gap-3">
                <Button
                    type="button"
                    variant="outline"
                    disabled={!available}
                    onClick={() => setOpen(true)}
                    data-testid="suggest-slots"
                >
                    <Sparkles /> Suggest slots from best times
                </Button>
                {!available && (
                    <span
                        className="text-xs text-muted-foreground"
                        data-testid="suggest-slots-empty"
                    >
                        Not enough analytics yet: best times need a few weeks of
                        published posts.
                    </span>
                )}
            </div>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Suggested slots</DialogTitle>
                        <DialogDescription
                            data-testid="suggest-source"
                            data-source={suggestions.source ?? ''}
                        >
                            {suggestions.source_label}: the best times of the
                            last 90 days, in {timezone.replaceAll('_', ' ')}.
                        </DialogDescription>
                    </DialogHeader>
                    <ul
                        className="divide-y rounded-lg border"
                        data-testid="suggested-slot-list"
                    >
                        {suggestions.slots.map((s) => (
                            <li
                                key={`${s.day_of_week}-${s.time}`}
                                className="flex items-center justify-between gap-3 p-3 text-sm"
                                data-testid="suggested-slot"
                                data-day={s.day_of_week}
                                data-time={s.time}
                                data-exists={s.exists ? 'true' : 'false'}
                            >
                                <span className="font-medium">{s.label}</span>
                                <span className="text-xs text-muted-foreground tabular-nums">
                                    {s.exists
                                        ? 'Already a slot'
                                        : `${formatRate(s.engagement_rate)} · ${s.posts} posts`}
                                </span>
                            </li>
                        ))}
                    </ul>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="ghost">
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button
                            type="button"
                            onClick={confirm}
                            disabled={processing || toAdd.length === 0}
                            data-testid="confirm-suggested-slots"
                        >
                            {toAdd.length === 0
                                ? 'All already added'
                                : `Add ${toAdd.length} ${toAdd.length === 1 ? 'slot' : 'slots'}`}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
}

ChannelSettings.layout = {
    breadcrumbs: [{ title: 'Channels', href: index() }],
};
