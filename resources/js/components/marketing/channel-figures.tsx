import { useTranslation } from '@/lib/i18n';

type Figure = {
    name: string;
    note: string;
    ratio: string;
    grow: number;
    basis: string;
    bg: string;
    table: string;
};

/** One post, four shapes: a potted plant drawn in SVG (no image files). */
function Plant({ fig, label }: { fig: Figure; label: string }) {
    return (
        <svg
            role="img"
            aria-label={label}
            viewBox="0 0 400 400"
            preserveAspectRatio="xMidYMid slice"
            className="block w-full rounded-figure max-sm:max-h-[220px]"
            style={{ aspectRatio: fig.ratio, background: fig.bg }}
        >
            <path d="M-400 300h1200v500H-400z" fill={fig.table} />
            <path
                d="M200 262C198 200 200 150 204 96"
                stroke="#0E1B3D"
                strokeWidth="6"
                fill="none"
            />
            <path
                d="M204 100c-34-12-46-44-34-74 34 10 46 42 34 74zM202 158c-46 8-82-14-92-54 44-8 82 14 92 54zM204 146c10-42 46-66 90-56-8 42-46 66-90 56zM200 220c-40 18-84 6-104-30 40-18 84-6 104 30zM202 208c20-36 64-48 104-28-20 36-64 48-104 28z"
                fill="#1C7A5A"
            />
            <path d="M134 250h132l-16 96H150z" fill="#FF7F61" />
            <path d="M126 238h148v26H126z" fill="#E2593A" />
        </svg>
    );
}

/**
 * What each channel's version of a post gets in the composer: its own
 * text, the network's length check, a preview and its own time slots.
 */
export function ChannelFigures() {
    const { t } = useTranslation();

    const figures: Figure[] = [
        {
            name: t('Its own words'),
            note: t(
                'Change the text for one channel without touching the others.',
            ),
            ratio: '4 / 5',
            grow: 4,
            basis: '200px',
            bg: '#FFD64A',
            table: '#F2BC1C',
        },
        {
            name: t('Inside the limit'),
            note: t(
                'The character count follows each network’s rules as you type.',
            ),
            ratio: '9 / 16',
            grow: 3,
            basis: '170px',
            bg: '#FFC3B4',
            table: '#F79C86',
        },
        {
            name: t('Seen before it posts'),
            note: t(
                'A preview shows the post the way each channel will display it.',
            ),
            ratio: '16 / 9',
            grow: 7,
            basis: '300px',
            bg: '#DDEAF6',
            table: '#A9C6E4',
        },
        {
            name: t('On its own schedule'),
            note: t('Each channel keeps its own weekly queue of time slots.'),
            ratio: '1 / 1',
            grow: 4,
            basis: '200px',
            bg: '#C9D4FA',
            table: '#93A8F2',
        },
    ];

    return (
        // Below 640px: two columns, each figure at most 220px tall, so the
        // four shapes stay side by side instead of one tall stack.
        <div className="mt-[52px] flex flex-wrap items-end gap-7 max-sm:grid max-sm:grid-cols-2 max-sm:gap-x-4 max-sm:gap-y-7">
            {figures.map((fig) => (
                <figure
                    key={fig.ratio}
                    className="flex flex-col gap-3.5"
                    style={{ flex: `${fig.grow} 1 ${fig.basis}` }}
                >
                    <Plant
                        fig={fig}
                        label={t('A potted plant, shaped for one channel')}
                    />
                    <figcaption className="min-h-[100px]">
                        <strong className="block text-body">{fig.name}</strong>
                        <span className="text-small text-muted-foreground">
                            {fig.note}
                        </span>
                    </figcaption>
                </figure>
            ))}
        </div>
    );
}
