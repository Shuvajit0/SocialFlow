import { useState } from 'react';
import { useTranslation } from '@/lib/i18n';
import type { Platform } from '@/types/marketing';

/** Fill and ink per channel slot, in order. Fixed: they read in dark mode too. */
const COLOURS: Array<[string, string]> = [
    ['#FF7F61', '#0E1B3D'],
    ['#2348D6', '#FFFFFF'],
    ['#0E1B3D', '#FFFFFF'],
    ['#FFD64A', '#0E1B3D'],
];

/**
 * Example accounts for the demo while no network is live. Never a
 * network's name: those come only from LivePlatforms.
 */
const NEUTRAL = ['Shop', 'Team', 'Studio', 'Video'];

/**
 * Three rows of a week: [channel slot, time, title, drafted by the Agent].
 * A plant shop's posts, as an example.
 */
const WEEK: Array<[number, string, string, boolean]> = [
    [0, '9:00', 'New in: trailing pothos', false],
    [1, '8:30', 'Why we stopped using peat', true],
    [2, '9:15', 'Repot with me', true],
    [1, '8:30', 'Meet Ana, head grower', false],
    [0, '9:00', 'Friday shelf tour', true],
    [3, '10:00', 'Low-light plants, ranked', false],
    [0, '10:30', 'Sunday watering reminder', true],
    [1, '12:00', 'Hiring: weekend team', true],
    [0, '12:30', 'Workshop: root rot rescue', false],
    [3, '12:00', 'Short: the finger test', true],
    [0, '12:30', 'Yellow leaves, explained', false],
    [1, '12:00', 'Office plants that survive', false],
    [2, '13:00', 'Unboxing the delivery', true],
    [3, '12:00', 'Ask a grower', true],
    [2, '18:00', 'Monstera, week one', true],
    [3, '19:00', 'Propagating in water', false],
    [0, '18:30', 'Customer corner: Priya', false],
    [2, '18:00', 'Three pots, one plant', true],
    [2, '17:30', 'Closing time sounds', false],
    [0, '18:00', 'Saturday’s best sellers', true],
    [2, '18:00', 'Next week’s teaser', false],
];

const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

/**
 * The hero's week: filter by channel, and let the Agent draft the empty
 * slots (drafts wait for approval, as in the app). Static data, no
 * requests.
 */
export function HeroWeekDemo({ platforms }: { platforms: Platform[] }) {
    const { t } = useTranslation();
    const [filled, setFilled] = useState(false);
    const [picked, setPicked] = useState<number | null>(null);

    const names =
        platforms.length > 0
            ? platforms.slice(0, 4).map((p) => p.label)
            : NEUTRAL.map((n) => t(n));
    const channelOf = (slot: number) => slot % names.length;

    let k = 0;
    const slots = WEEK.map(([slot, time, title, draft]) => {
        const channel = channelOf(slot);
        const on = !draft || filled;

        return {
            channel,
            time,
            title: t(title),
            draft,
            on,
            colours: COLOURS[channel],
            delay: draft ? `${k++ * 60}ms` : '0ms',
            dim: picked === null || picked === channel ? 1 : 0.14,
        };
    });

    const shown = slots.filter(
        (s) => s.on && (picked === null || s.channel === picked),
    ).length;
    const drafts = filled
        ? slots.filter(
              (s) => s.draft && (picked === null || s.channel === picked),
          ).length
        : 0;
    const gaps = slots.filter((s) => !s.on).length;

    const scheduled =
        picked === null
            ? t(':count posts on the calendar', { count: shown })
            : t(':count :channel posts on the calendar', {
                  count: shown,
                  channel: names[picked],
              });
    const status = filled
        ? `${scheduled}. ${t(':count drafts from the Agent wait for your approval.', { count: drafts })}`
        : `${scheduled}. ${t(':count slots still empty.', { count: gaps })}`;

    const chips: Array<{ label: string; value: number | null }> = [
        { label: t('All'), value: null },
        ...names.map((label, i) => ({ label, value: i })),
    ];

    return (
        <div className="mt-[clamp(36px,5vw,60px)] overflow-hidden rounded-xl bg-card">
            <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3.5 px-5 py-[18px]">
                <div
                    role="group"
                    aria-label={t('Show channel')}
                    className="flex flex-wrap gap-2"
                    data-testid="demo-channels"
                >
                    {chips.map((chip) => {
                        const pressed = picked === chip.value;

                        return (
                            <button
                                key={chip.label}
                                type="button"
                                aria-pressed={pressed}
                                onClick={() => setPicked(chip.value)}
                                className={`min-h-11 rounded-lg border-[1.5px] border-foreground px-4 text-small font-semibold ${pressed ? 'bg-foreground text-card' : 'bg-card text-foreground'}`}
                            >
                                {chip.label}
                            </button>
                        );
                    })}
                </div>
                <button
                    type="button"
                    onClick={() => setFilled(!filled)}
                    data-testid="demo-fill"
                    className="min-h-11 rounded-lg bg-yellow px-5 text-ui font-bold text-navy"
                >
                    {filled
                        ? t('Clear the drafts')
                        : t('Let the Agent draft the gaps')}
                </button>
            </div>
            <div className="overflow-x-auto px-5 pb-5">
                <div className="min-w-[1040px]">
                    <div className="grid grid-cols-7 gap-2 border-t-2 border-foreground py-2.5 font-display text-body-lg font-bold">
                        {DAYS.map((day) => (
                            <span key={day}>{t(day)}</span>
                        ))}
                    </div>
                    <div className="grid grid-cols-7 gap-2">
                        {slots.map((s, i) => (
                            <div key={i} className="h-[108px]">
                                {s.on ? (
                                    <div
                                        className={`flex h-full flex-col justify-between rounded-lg px-3 py-2.5 [transition:opacity_.2s] ${s.draft ? 'motion-safe:animate-land' : ''} ${s.channel === 2 ? 'dark:shadow-[inset_0_0_0_1.5px_var(--color-mist)]' : ''}`}
                                        style={{
                                            background: s.colours[0],
                                            color: s.colours[1],
                                            opacity: s.dim,
                                            animationDelay: s.delay,
                                        }}
                                    >
                                        <span className="text-small leading-[1.25] font-semibold">
                                            {s.title}
                                        </span>
                                        <span className="flex justify-between gap-1.5 text-tiny font-medium">
                                            <span>{names[s.channel]}</span>
                                            <span>
                                                {s.draft
                                                    ? t('Draft, :time', {
                                                          time: s.time,
                                                      })
                                                    : s.time}
                                            </span>
                                        </span>
                                    </div>
                                ) : (
                                    <div className="h-full rounded-lg border-[1.5px] border-dashed border-dash px-3 py-2.5 text-tiny text-ink-soft">
                                        {t('Empty, :time', { time: s.time })}
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                </div>
            </div>
            <p
                aria-live="polite"
                className="bg-navy px-5 py-3.5 text-small text-white"
            >
                {status}
            </p>
        </div>
    );
}
