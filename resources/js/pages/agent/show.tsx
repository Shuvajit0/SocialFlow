import { Head, Link } from '@inertiajs/react';
import { CheckCircle2, ExternalLink, XCircle } from 'lucide-react';
import { useEffect, useState } from 'react';
import AgentController from '@/actions/App/Http/Controllers/Agent/AgentController';
import { RunStatusBadge } from '@/components/agent/run-status-badge';
import Heading from '@/components/heading';
import { Spinner } from '@/components/ui/spinner';
import { index } from '@/routes/agent';
import { index as approvalsIndex } from '@/routes/approvals';
import type { AgentRunDetail, AgentStep } from '@/types/agent';

async function fetchRun(id: number): Promise<AgentRunDetail | null> {
    try {
        const response = await fetch(AgentController.status.url(id), {
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        return response.ok ? ((await response.json()) as AgentRunDetail) : null;
    } catch {
        return null;
    }
}

function short(value: Record<string, unknown> | null): string {
    if (value === null) {
        return '';
    }

    const text = JSON.stringify(value, null, 2);

    return text.length > 1200 ? `${text.slice(0, 1200)}…` : text;
}

function StepRow({ step }: { step: AgentStep }) {
    const refused = step.status !== 'ok';

    return (
        <li
            className="space-y-2 p-3"
            data-testid="agent-step"
            data-tool={step.tool}
            data-status={step.status}
        >
            <div className="flex items-center gap-2 text-sm">
                {refused ? (
                    <XCircle className="size-4 text-red-600" />
                ) : (
                    <CheckCircle2 className="size-4 text-emerald-600" />
                )}
                <span className="font-medium">
                    {step.sequence}. {step.label}
                </span>
                <code className="text-xs text-muted-foreground">
                    {step.tool}
                </code>
                <span className="ml-auto text-xs text-muted-foreground">
                    {step.duration_ms} ms
                </span>
            </div>
            {step.pruned ? (
                <p className="text-xs text-muted-foreground">
                    Details removed after 90 days.
                </p>
            ) : (
                <details className="text-xs">
                    <summary className="cursor-pointer text-muted-foreground">
                        Input and result
                    </summary>
                    <div className="mt-2 grid gap-2 md:grid-cols-2">
                        <pre className="overflow-x-auto rounded bg-muted p-2 whitespace-pre-wrap">
                            {short(step.input)}
                        </pre>
                        <pre
                            className={`overflow-x-auto rounded p-2 whitespace-pre-wrap ${refused ? 'bg-red-50 text-red-900 dark:bg-red-950 dark:text-red-100' : 'bg-muted'}`}
                        >
                            {short(step.output)}
                        </pre>
                    </div>
                </details>
            )}
        </li>
    );
}

/**
 * One agent run: progress (polled while it runs), the step log and the
 * drafts it created, all waiting for approval.
 */
export default function AgentRunShow({
    run: initial,
    pollSeconds,
}: {
    run: AgentRunDetail;
    pollSeconds: number;
}) {
    const [run, setRun] = useState(initial);

    useEffect(() => setRun(initial), [initial]);

    useEffect(() => {
        if (!run.active) {
            return;
        }

        const timer = window.setInterval(async () => {
            const next = await fetchRun(run.id);

            if (next) {
                setRun(next);
            }
        }, pollSeconds * 1000);

        return () => window.clearInterval(timer);
    }, [run.active, run.id, pollSeconds]);

    return (
        <>
            <Head title={`Agent run #${run.id}`} />
            <div className="flex h-full max-w-4xl flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start gap-3">
                    <Heading
                        title={`Agent run #${run.id}`}
                        description={run.goal}
                    />
                    <div className="ml-auto flex items-center gap-2">
                        {run.active && <Spinner />}
                        <RunStatusBadge run={run} />
                    </div>
                </div>

                <dl className="grid grid-cols-2 gap-3 text-sm md:grid-cols-4">
                    <div className="rounded-lg border p-3">
                        <dt className="text-muted-foreground">Drafts</dt>
                        <dd
                            className="text-lg font-medium"
                            data-testid="agent-drafts-count"
                        >
                            {run.drafts_count} / {run.requested_posts}
                        </dd>
                    </div>
                    <div className="rounded-lg border p-3">
                        <dt className="text-muted-foreground">Steps</dt>
                        <dd className="text-lg font-medium">
                            {run.steps_count}
                        </dd>
                    </div>
                    <div className="rounded-lg border p-3">
                        <dt className="text-muted-foreground">AI credits</dt>
                        <dd className="text-lg font-medium">
                            {run.active
                                ? `≤ ${run.reserved_credits}`
                                : run.credits_used}
                        </dd>
                    </div>
                    <div className="rounded-lg border p-3">
                        <dt className="text-muted-foreground">Started by</dt>
                        <dd className="truncate text-lg font-medium">
                            {run.user ?? '—'}
                        </dd>
                    </div>
                </dl>

                {run.stop_message && (
                    <p
                        className={`rounded-xl border p-3 text-sm ${run.status === 'paused' ? 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100' : 'text-muted-foreground'}`}
                        data-testid="agent-stop-message"
                    >
                        {run.stop_message}
                    </p>
                )}

                <section className="space-y-3">
                    <div className="flex items-center">
                        <h2 className="text-sm font-medium">Drafts</h2>
                        {run.drafts.length > 0 && (
                            <Link
                                href={approvalsIndex()}
                                className="ml-auto text-sm underline"
                            >
                                Review in Needs approval
                            </Link>
                        )}
                    </div>
                    {run.drafts.length === 0 ? (
                        <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                            {run.active ? 'Working on it…' : 'No drafts.'}
                        </p>
                    ) : (
                        <ul
                            className="divide-y rounded-xl border"
                            data-testid="agent-drafts"
                        >
                            {run.drafts.map((draft) => (
                                <li
                                    key={draft.id}
                                    className="flex items-start gap-3 p-3"
                                >
                                    <div className="flex-1 space-y-1">
                                        <p className="text-sm">
                                            {draft.excerpt}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {draft.channels
                                                .map((c) => c.name)
                                                .join(', ')}
                                            {draft.scheduled_at &&
                                                ` · suggested ${new Date(draft.scheduled_at).toLocaleString()}`}
                                            {' · '}
                                            {draft.status.replace('_', ' ')}
                                        </p>
                                    </div>
                                    <Link
                                        href={draft.url}
                                        className="flex items-center gap-1 text-sm underline"
                                        data-testid="agent-draft-link"
                                    >
                                        Open <ExternalLink className="size-3" />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="space-y-3">
                    <h2 className="text-sm font-medium">What the agent did</h2>
                    {run.steps.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No steps yet.
                        </p>
                    ) : (
                        <ol
                            className="divide-y rounded-xl border"
                            data-testid="agent-steps"
                        >
                            {run.steps.map((step) => (
                                <StepRow key={step.id} step={step} />
                            ))}
                        </ol>
                    )}
                </section>
            </div>
        </>
    );
}

AgentRunShow.layout = {
    breadcrumbs: [{ title: 'Agent', href: index() }],
};
