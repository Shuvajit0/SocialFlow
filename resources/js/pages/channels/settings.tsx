import { Form, Head, router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import ChannelSettingsController from '@/actions/App/Http/Controllers/ChannelSettingsController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { ChannelAvatar } from '@/components/posts/channel-avatar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatTime } from '@/lib/calendar-dates';
import { index } from '@/routes/channels';

type Slot = { id: number; day_of_week: number; time: string; timezone: string };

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
}: {
    channel: { id: number; provider: string; name: string };
    slots: Slot[];
    days: string[];
    timezone: string;
    canManage: boolean;
    status?: string;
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

ChannelSettings.layout = {
    breadcrumbs: [{ title: 'Channels', href: index() }],
};
