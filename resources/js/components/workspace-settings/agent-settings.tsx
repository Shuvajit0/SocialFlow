import { router, useForm } from '@inertiajs/react';
import { Pin, PinOff, RefreshCw, Trash2, Undo2 } from 'lucide-react';
import AgentSettingsController from '@/actions/App/Http/Controllers/Agent/AgentSettingsController';
import BrandExampleController from '@/actions/App/Http/Controllers/Agent/BrandExampleController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export type AgentSettingsProps = {
    enabled: boolean;
    paused: boolean;
    globally_disabled: boolean;
    daily_cap: number | null;
    max_daily_cap: number;
};

export type BrandExampleRow = {
    id: number;
    channel_id: number;
    text: string;
    engagement_rate: number | null;
    source: 'auto' | 'pinned' | 'manual';
    excluded: boolean;
};

type Channel = { id: number; provider: string; name: string };

/**
 * Agent mode (owners and admins): the kill switch, the daily cap (only
 * lower than the hard limit) and each channel's brand examples.
 */
export function AgentSettings({
    agent,
    channels,
    examples,
    limits,
}: {
    agent: AgentSettingsProps;
    channels: Channel[];
    examples: BrandExampleRow[];
    limits: { per_channel: number; manual: number };
}) {
    const capForm = useForm<{ daily_cap: number | '' }>({
        daily_cap: agent.daily_cap ?? '',
    });
    const exampleForm = useForm<{ channel_id: number | ''; text: string }>({
        channel_id: channels[0]?.id ?? '',
        text: '',
    });

    const act = (id: number, action: string) =>
        router.patch(
            BrandExampleController.update.url(id),
            { action },
            { preserveScroll: true },
        );

    return (
        <div className="space-y-6" data-testid="agent-settings">
            <section className="space-y-3">
                <h2 className="text-sm font-medium">AI agent</h2>
                {!agent.enabled && (
                    <p className="text-sm text-muted-foreground">
                        Agent mode is not part of this workspace's plan.
                    </p>
                )}
                <label
                    htmlFor="agent-paused"
                    className="flex items-start gap-3 rounded-lg border p-3"
                >
                    <input
                        id="agent-paused"
                        type="checkbox"
                        className="mt-1"
                        checked={agent.paused}
                        onChange={(e) =>
                            router.put(
                                AgentSettingsController.update.url(),
                                { paused: e.target.checked },
                                { preserveScroll: true },
                            )
                        }
                    />
                    <span>
                        <span className="block text-sm font-medium">
                            Pause the agent
                        </span>
                        <span className="block text-sm text-muted-foreground">
                            Stops running runs at once, sends approved agent
                            posts back to approval and holds them there until
                            you resume.
                            {agent.globally_disabled &&
                                ' Agent mode is also turned off for everyone right now.'}
                        </span>
                    </span>
                </label>
                <form
                    className="flex flex-wrap items-end gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        capForm.put(AgentSettingsController.update.url(), {
                            preserveScroll: true,
                        });
                    }}
                >
                    <div className="space-y-1">
                        <label
                            htmlFor="agent-cap"
                            className="text-sm font-medium"
                        >
                            Agent posts per day
                        </label>
                        <Input
                            id="agent-cap"
                            type="number"
                            min={0}
                            max={agent.max_daily_cap}
                            className="w-28"
                            placeholder={String(agent.max_daily_cap)}
                            value={capForm.data.daily_cap}
                            onChange={(e) =>
                                capForm.setData(
                                    'daily_cap',
                                    e.target.value === ''
                                        ? ''
                                        : Number(e.target.value),
                                )
                            }
                        />
                    </div>
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={capForm.processing}
                    >
                        Save limit
                    </Button>
                    <p className="w-full text-sm text-muted-foreground">
                        At most {agent.max_daily_cap} a day; you can only set a
                        lower number. Empty = {agent.max_daily_cap}.
                    </p>
                    <InputError message={capForm.errors.daily_cap} />
                </form>
            </section>

            <section className="space-y-3">
                <div className="flex items-center gap-2">
                    <div className="flex-1">
                        <h2 className="text-sm font-medium">Brand examples</h2>
                        <p className="text-sm text-muted-foreground">
                            Each channel's best posts by engagement rate (up to{' '}
                            {limits.per_channel}), refreshed weekly. The AI
                            follows their style without copying them. Pin a post
                            to keep it; remove one to never use it.
                        </p>
                    </div>
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            router.post(
                                BrandExampleController.refresh.url(),
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        <RefreshCw className="size-4" /> Refresh now
                    </Button>
                </div>

                {channels.map((channel) => {
                    const rows = examples.filter(
                        (e) => e.channel_id === channel.id,
                    );

                    return (
                        <div
                            key={channel.id}
                            className="space-y-2 rounded-lg border p-3"
                        >
                            <p className="text-sm font-medium">
                                {channel.name}
                            </p>
                            {rows.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No examples yet. Paste a few posts you like
                                    below.
                                </p>
                            ) : (
                                <ul className="space-y-2">
                                    {rows.map((row) => (
                                        <li
                                            key={row.id}
                                            className={`flex items-start gap-2 text-sm ${row.excluded ? 'opacity-50' : ''}`}
                                        >
                                            <span className="flex-1 whitespace-pre-line">
                                                {row.text}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {row.source === 'manual'
                                                    ? 'pasted'
                                                    : row.engagement_rate !==
                                                        null
                                                      ? `${(row.engagement_rate * 100).toFixed(1)}%`
                                                      : ''}
                                                {row.source === 'pinned' &&
                                                    ' · pinned'}
                                            </span>
                                            {row.excluded ? (
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    title="Use again"
                                                    onClick={() =>
                                                        act(row.id, 'include')
                                                    }
                                                >
                                                    <Undo2 className="size-4" />
                                                </Button>
                                            ) : (
                                                <>
                                                    {row.source === 'auto' && (
                                                        <Button
                                                            size="icon"
                                                            variant="ghost"
                                                            title="Pin"
                                                            onClick={() =>
                                                                act(
                                                                    row.id,
                                                                    'pin',
                                                                )
                                                            }
                                                        >
                                                            <Pin className="size-4" />
                                                        </Button>
                                                    )}
                                                    {row.source ===
                                                        'pinned' && (
                                                        <Button
                                                            size="icon"
                                                            variant="ghost"
                                                            title="Unpin"
                                                            onClick={() =>
                                                                act(
                                                                    row.id,
                                                                    'unpin',
                                                                )
                                                            }
                                                        >
                                                            <PinOff className="size-4" />
                                                        </Button>
                                                    )}
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        title="Don't use"
                                                        onClick={() =>
                                                            act(
                                                                row.id,
                                                                'exclude',
                                                            )
                                                        }
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </Button>
                                                </>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    );
                })}

                {channels.length > 0 && (
                    <form
                        className="space-y-2 rounded-lg border p-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            exampleForm.post(
                                BrandExampleController.store.url(),
                                {
                                    preserveScroll: true,
                                    onSuccess: () =>
                                        exampleForm.setData('text', ''),
                                },
                            );
                        }}
                    >
                        <p className="text-sm font-medium">Paste an example</p>
                        <select
                            aria-label="Channel"
                            className="rounded-md border bg-transparent px-2 py-1 text-sm"
                            value={exampleForm.data.channel_id}
                            onChange={(e) =>
                                exampleForm.setData(
                                    'channel_id',
                                    Number(e.target.value),
                                )
                            }
                        >
                            {channels.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                        </select>
                        <textarea
                            aria-label="Example post"
                            className="min-h-20 w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                            value={exampleForm.data.text}
                            onChange={(e) =>
                                exampleForm.setData('text', e.target.value)
                            }
                        />
                        <InputError
                            message={
                                exampleForm.errors.text ??
                                exampleForm.errors.channel_id
                            }
                        />
                        <p className="text-xs text-muted-foreground">
                            Up to {limits.manual} pasted examples per channel.
                        </p>
                        <Button
                            type="submit"
                            size="sm"
                            disabled={
                                exampleForm.processing ||
                                !exampleForm.data.text.trim()
                            }
                        >
                            Add example
                        </Button>
                    </form>
                )}
            </section>
        </div>
    );
}
