import { useTranslation } from '@/lib/i18n';

/** Mon–Sun as folded paper: alternating tilts, the brand colours. */
const DAYS = [
    ['Mon', 'bg-white text-navy', 'down'],
    ['Tue', 'bg-blue text-white', 'up'],
    ['Wed', 'bg-coral text-navy', 'down'],
    ['Thu', 'bg-yellow text-navy', 'up'],
    ['Fri', 'bg-sky text-navy', 'down'],
    ['Sat', 'bg-blue text-white', 'up'],
    ['Sun', 'bg-coral text-navy', 'down'],
] as const;

const CLIP = {
    down: 'polygon(0 0, 100% 20%, 100% 100%, 0 80%)',
    up: 'polygon(0 20%, 100% 0, 100% 80%, 0 100%)',
};

export function WeekStrip({ className = '' }: { className?: string }) {
    const { t } = useTranslation();

    return (
        <div
            aria-hidden="true"
            className={`grid h-[clamp(84px,12vw,160px)] grid-cols-7 font-display text-[clamp(15px,3vw,40px)] font-extrabold tracking-[-0.03em] ${className}`}
        >
            {DAYS.map(([day, colours, fold]) => (
                <span
                    key={day}
                    className={`flex items-center justify-center ${colours}`}
                    style={{ clipPath: CLIP[fold] }}
                >
                    {t(day)}
                </span>
            ))}
        </div>
    );
}
