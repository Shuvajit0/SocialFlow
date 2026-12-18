import { Link } from '@inertiajs/react';
import { Hash, Languages, Scissors, Sparkles, Wand2, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ChannelAvatar } from '@/components/posts/channel-avatar';
import { Button } from '@/components/ui/button';
import { postJson } from '@/lib/json-request';
import { cn } from '@/lib/utils';
import { compose } from '@/routes/ai';
import type { AiCredits, ComposerAi, ComposerChannel } from '@/types/posts';

type Action =
    | 'caption'
    | 'rewrite'
    | 'shorten'
    | 'hashtags'
    | 'translate'
    | 'variants';

type Tone = 'professional' | 'casual' | 'friendly' | 'witty';

export type Variant = { channel_id: number; text: string };

type Answer = {
    suggestions?: string[];
    variants?: Variant[];
    credits?: AiCredits;
    message?: string;
    upgrade_url?: string | null;
};

const TONES: Tone[] = ['professional', 'casual', 'friendly', 'witty'];

/** Shown instead of an upgrade link to everyone but the billing owner. */
const ASK_OWNER = 'Ask the workspace owner to upgrade the plan.';

/** Suggestions for the language field; any language name can be typed. */
const LANGUAGES = [
    'English',
    'Bangla',
    'Hindi',
    'Urdu',
    'Arabic',
    'Spanish',
    'French',
    'German',
    'Portuguese',
    'Indonesian',
    'Turkish',
    'Japanese',
    'Korean',
    'Chinese (Simplified)',
];

const ACTIONS: {
    id: Action;
    label: string;
    icon: typeof Sparkles;
}[] = [
    { id: 'caption', label: 'Caption', icon: Sparkles },
    { id: 'rewrite', label: 'Rewrite', icon: Wand2 },
    { id: 'shorten', label: 'Shorten', icon: Scissors },
    { id: 'hashtags', label: 'Hashtags', icon: Hash },
    { id: 'translate', label: 'Translate', icon: Languages },
    { id: 'variants', label: 'Per channel', icon: Sparkles },
];

function creditsLabel(n: number): string {
    return `${Math.max(0, n).toLocaleString()} AI ${n === 1 ? 'credit' : 'credits'} left this month`;
}

/**
 * The composer's AI helper. Everything it returns is a suggestion: the post
 * text only changes when the user clicks Use / Insert.
 */
export function AiAssist({
    ai,
    text,
    currentChannel,
    selected,
    disabled,
    onUse,
    onInsert,
    onUseVariants,
    focusBrief = false,
}: {
    /** Opened from the onboarding checklist (?ai=1): scroll to the brief and focus it. */
    focusBrief?: boolean;
    ai: ComposerAi;
    /** The text of the tab being edited. */
    text: string;
    /** The open channel tab (null = "All channels"). */
    currentChannel: ComposerChannel | null;
    selected: ComposerChannel[];
    disabled: boolean;
    onUse: (text: string) => void;
    onInsert: (text: string) => void;
    onUseVariants: (variants: Variant[]) => void;
}) {
    const [action, setAction] = useState<Action>('caption');
    const [brief, setBrief] = useState('');
    const briefRef = useRef<HTMLTextAreaElement>(null);

    useEffect(() => {
        if (focusBrief && briefRef.current) {
            briefRef.current.scrollIntoView({ block: 'center' });
            briefRef.current.focus();
        }
    }, [focusBrief]);
    const [tone, setTone] = useState<Tone>('friendly');
    const [language, setLanguage] = useState('English');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [upgradeUrl, setUpgradeUrl] = useState<string | null>(null);
    const [outOfCreditsError, setOutOfCreditsError] = useState(false);
    const [credits, setCredits] = useState<AiCredits>(ai.credits);
    const [suggestions, setSuggestions] = useState<string[]>([]);
    const [suggestionAction, setSuggestionAction] = useState<Action | null>(
        null,
    );
    const [variants, setVariants] = useState<Variant[]>([]);

    const outOfCredits = credits.remaining <= 0;

    // Shorten needs a platform: the open tab, or the only selected channel.
    const shortenChannel =
        currentChannel ?? (selected.length === 1 ? selected[0] : null);

    const blocked: string | null = (() => {
        if (action === 'caption') {
            return brief.trim() === '' ? 'Describe the post first.' : null;
        }

        if (text.trim() === '') {
            return 'Write some text first.';
        }

        if (action === 'shorten' && shortenChannel === null) {
            return 'Open a channel tab to shorten the text for it.';
        }

        if (action === 'variants' && selected.length === 0) {
            return 'Pick at least one channel.';
        }

        if (action === 'translate' && language.trim() === '') {
            return 'Choose a language.';
        }

        return null;
    })();

    const run = async () => {
        setBusy(true);
        setError(null);
        setUpgradeUrl(null);
        setOutOfCreditsError(false);

        const channelId =
            action === 'shorten'
                ? shortenChannel?.id
                : (currentChannel?.id ?? undefined);

        const res = await postJson(compose.url(), {
            action,
            brief: action === 'caption' ? brief : undefined,
            text: action === 'caption' ? undefined : text,
            tone: action === 'rewrite' ? tone : undefined,
            language: action === 'translate' ? language : undefined,
            channel_id: action === 'variants' ? undefined : channelId,
            channel_ids:
                action === 'variants' ? selected.map((c) => c.id) : undefined,
        }).finally(() => setBusy(false));

        const body = (res.body ?? {}) as Answer;

        if (body.credits) {
            setCredits(body.credits);
        }

        if (res.status !== 200) {
            setError(
                Object.values(res.errors)[0] ??
                    res.message ??
                    'Something went wrong. Please try again.',
            );
            setOutOfCreditsError(res.status === 402);
            setUpgradeUrl(
                res.status === 402
                    ? (body.upgrade_url ?? ai.upgrade_url ?? null)
                    : null,
            );

            return;
        }

        setSuggestions(body.suggestions ?? []);
        setSuggestionAction(action);
        setVariants(body.variants ?? []);
    };

    const dismiss = (i: number) =>
        setSuggestions(suggestions.filter((_, j) => j !== i));

    const channelName = (id: number) =>
        selected.find((c) => c.id === id)?.name ?? 'Channel';

    return (
        <section
            className="space-y-3 rounded-lg border bg-muted/30 p-3"
            aria-label="AI assistant"
            data-testid="ai-assist"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="flex items-center gap-1.5 text-sm font-medium">
                    <Sparkles className="size-4 text-primary" />
                    AI assistant
                </p>
                <span
                    data-testid="ai-credits"
                    className={cn(
                        'rounded-full border px-2 py-0.5 text-xs tabular-nums',
                        outOfCredits
                            ? 'border-destructive text-destructive'
                            : 'text-muted-foreground',
                    )}
                >
                    {creditsLabel(credits.remaining)}
                </span>
            </div>

            {outOfCredits ? (
                <p
                    className="rounded-md border border-amber-300 bg-amber-50 p-2 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
                    role="status"
                >
                    {ai.message ??
                        "You've used all of this month's AI credits. Scheduled posts keep publishing as usual."}{' '}
                    {ai.upgrade_url ? (
                        <Link
                            href={ai.upgrade_url}
                            className="font-medium underline"
                        >
                            Upgrade for more credits
                        </Link>
                    ) : (
                        <span>{ASK_OWNER}</span>
                    )}
                </p>
            ) : (
                <>
                    <div
                        className="flex flex-wrap gap-1"
                        role="group"
                        aria-label="AI action"
                    >
                        {ACTIONS.filter(
                            (a) =>
                                a.id !== 'variants' || currentChannel === null,
                        ).map((a) => (
                            <button
                                key={a.id}
                                type="button"
                                aria-pressed={action === a.id}
                                onClick={() => setAction(a.id)}
                                className={cn(
                                    'flex items-center gap-1 rounded-md border px-2 py-1 text-xs',
                                    action === a.id
                                        ? 'border-primary bg-primary/10 font-medium'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <a.icon className="size-3.5" />
                                {a.label}
                            </button>
                        ))}
                    </div>

                    {action === 'caption' && (
                        <textarea
                            ref={briefRef}
                            data-testid="ai-brief"
                            value={brief}
                            onChange={(e) => setBrief(e.target.value)}
                            rows={2}
                            maxLength={2000}
                            placeholder="What is the post about? e.g. New winter menu, 20% off this weekend"
                            aria-label="AI brief"
                            className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                        />
                    )}

                    {action === 'rewrite' && (
                        <select
                            value={tone}
                            onChange={(e) => setTone(e.target.value as Tone)}
                            aria-label="Tone"
                            className="h-8 rounded-md border border-input bg-background px-2 text-sm capitalize"
                        >
                            {TONES.map((t) => (
                                <option key={t} value={t}>
                                    {t}
                                </option>
                            ))}
                        </select>
                    )}

                    {action === 'translate' && (
                        <>
                            <input
                                value={language}
                                onChange={(e) => setLanguage(e.target.value)}
                                list="ai-languages"
                                maxLength={50}
                                aria-label="Language"
                                placeholder="Any language"
                                className="h-8 rounded-md border border-input bg-background px-2 text-sm"
                            />
                            <datalist id="ai-languages">
                                {LANGUAGES.map((l) => (
                                    <option key={l} value={l} />
                                ))}
                            </datalist>
                        </>
                    )}

                    {action === 'shorten' && shortenChannel && (
                        <p className="text-xs text-muted-foreground">
                            Fits {shortenChannel.platform}:{' '}
                            {shortenChannel.limits.max_characters.toLocaleString()}{' '}
                            characters.
                        </p>
                    )}

                    {action === 'variants' && (
                        <p className="text-xs text-muted-foreground">
                            One version per selected channel, each within its
                            limit. Using one customizes that channel's text.
                        </p>
                    )}

                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            size="sm"
                            onClick={run}
                            disabled={disabled || busy || blocked !== null}
                        >
                            <Sparkles className="size-3.5" />
                            {busy ? 'Generating…' : 'Generate'}
                        </Button>
                        {blocked && !disabled && (
                            <span className="text-xs text-muted-foreground">
                                {blocked}
                            </span>
                        )}
                    </div>
                </>
            )}

            {error && (
                <p className="text-sm text-destructive" role="alert">
                    {error}{' '}
                    {upgradeUrl && (
                        <Link
                            href={upgradeUrl}
                            className="font-medium underline"
                        >
                            Upgrade
                        </Link>
                    )}
                    {outOfCreditsError && !upgradeUrl && (
                        <span>{ASK_OWNER}</span>
                    )}
                </p>
            )}

            {suggestionAction === 'hashtags' && suggestions.length > 0 && (
                <div className="space-y-2" data-testid="ai-hashtags">
                    <div className="flex flex-wrap gap-1">
                        {suggestions.map((tag) => (
                            <button
                                key={tag}
                                type="button"
                                disabled={disabled}
                                onClick={() => onInsert(tag)}
                                className="rounded-full border px-2 py-0.5 text-xs hover:bg-primary/10"
                            >
                                {tag}
                            </button>
                        ))}
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={disabled}
                        onClick={() => {
                            onInsert(suggestions.join(' '));
                            setSuggestions([]);
                        }}
                    >
                        Insert all
                    </Button>
                </div>
            )}

            {suggestionAction !== 'hashtags' && suggestions.length > 0 && (
                <ul className="space-y-2" data-testid="ai-suggestions">
                    {suggestions.map((s, i) => (
                        <li
                            key={`${i}-${s}`}
                            className="space-y-2 rounded-md border bg-background p-2"
                        >
                            <p className="text-sm whitespace-pre-wrap">{s}</p>
                            <div className="flex gap-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    disabled={disabled}
                                    onClick={() => {
                                        onUse(s);
                                        setSuggestions([]);
                                    }}
                                >
                                    Use
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => dismiss(i)}
                                    aria-label="Dismiss suggestion"
                                >
                                    <X className="size-3.5" />
                                </Button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}

            {variants.length > 0 && (
                <div className="space-y-2" data-testid="ai-variants">
                    {variants.map((v) => {
                        const channel = selected.find(
                            (c) => c.id === v.channel_id,
                        );

                        return (
                            <div
                                key={v.channel_id}
                                className="space-y-2 rounded-md border bg-background p-2"
                            >
                                <p className="flex items-center gap-1.5 text-xs font-medium">
                                    {channel && (
                                        <ChannelAvatar
                                            name={channel.name}
                                            src={channel.avatar_url}
                                            provider={channel.provider}
                                            size="sm"
                                            className="size-5 text-[8px]"
                                        />
                                    )}
                                    {channelName(v.channel_id)}
                                </p>
                                <p className="text-sm whitespace-pre-wrap">
                                    {v.text}
                                </p>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={disabled || !channel}
                                    onClick={() => {
                                        onUseVariants([v]);
                                        setVariants(
                                            variants.filter(
                                                (x) =>
                                                    x.channel_id !==
                                                    v.channel_id,
                                            ),
                                        );
                                    }}
                                >
                                    Use for {channelName(v.channel_id)}
                                </Button>
                            </div>
                        );
                    })}
                    <Button
                        type="button"
                        size="sm"
                        disabled={disabled}
                        onClick={() => {
                            onUseVariants(
                                variants.filter((v) =>
                                    selected.some((c) => c.id === v.channel_id),
                                ),
                            );
                            setVariants([]);
                        }}
                    >
                        Use all
                    </Button>
                </div>
            )}
        </section>
    );
}
