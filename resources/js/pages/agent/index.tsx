import { Head, Link, router, useForm } from '@inertiajs/react';
import { Bot, PauseCircle } from 'lucide-react';
import { useState } from 'react';
import AgentController from '@/actions/App/Http/Controllers/Agent/AgentController';
import AgentSettingsController from '@/actions/App/Http/Controllers/Agent/AgentSettingsController';
import { RunStatusBadge } from '@/components/agent/run-status-badge';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { suggestPostCount } from '@/lib/agent';
import { useTranslation } from '@/lib/i18n';
import { timeAgo } from '@/lib/notifications';
import { index } from '@/routes/agent';
import type { AgentPageState, AgentRunSummary } from '@/types/agent';
import type { AiCredits } from '@/types/posts';

/**
 * Agent mode (Assistant): give a goal and a number of posts; the agent
 * drafts them on the queue and every draft waits for approval.
 */
export default function AgentIndex({
    agent,
    credits,
    runs,
}: {
    agent: AgentPageState;
    credits: AiCredits;
    runs: AgentRunSummary[];
}) {
    const { t } = useTranslation();
    const form = useForm({
        goal: '',
        requested_posts: agent.default_posts,
    });
    const [countTouched, setCountTouched] = useState(false);
    const left = Math.max(0, agent.daily_cap - agent.posts_today);
    const blocked = !agent.enabled || agent.disabled_message !== null;

    const onGoal = (goal: string) => {
        form.setData((data) => {
            const suggested = countTouched ? null : suggestPostCount(goal);

            return {
                goal,
                requested_posts:
                    suggested !== null
                        ? Math.min(Math.max(1, suggested), agent.daily_cap)
                        : data.requested_posts,
            };
        });
    };

    return (
        <>
            <Head title="Agent" />
            <div className="flex h-full max-w-3xl flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Agent"
                    description="Tell the agent what you need. It reads your brand, analytics and calendar, then drafts posts. Nothing is scheduled until someone approves it."
                />

                {!agent.enabled && (
                    <div
                        className="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100"
                        data-testid="agent-upgrade"
                    >
                        <p>{agent.upgrade_message}</p>
                        {agent.upgrade_url ? (
                            <a
                                href={agent.upgrade_url}
                                className="mt-2 inline-block font-medium underline"
                            >
                                See plans
                            </a>
                        ) : (
                            <p className="mt-2">
                                Ask the workspace owner to upgrade the plan.
                            </p>
                        )}
                    </div>
                )}

                {agent.enabled && agent.disabled_message && (
                    <div
                        className="flex flex-wrap items-center gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100"
                        data-testid="agent-paused"
                    >
                        <PauseCircle className="size-5" />
                        <span className="flex-1">
                            {agent.disabled_message} Its drafts can't be
                            approved until it is resumed.
                        </span>
                        {agent.paused &&
                            !agent.globally_disabled &&
                            agent.can_manage && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        router.put(
                                            AgentSettingsController.update.url(),
                                            { paused: false },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Resume agent
                                </Button>
                            )}
                    </div>
                )}

                <form
                    className="space-y-4 rounded-xl border p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(AgentController.store.url());
                    }}
                >
                    <div className="space-y-1">
                        <Label htmlFor="agent-goal">Goal</Label>
                        <textarea
                            id="agent-goal"
                            className="min-h-24 w-full rounded-md border bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            placeholder="Next week 3 posts about our winter menu"
                            maxLength={agent.goal_max}
                            value={form.data.goal}
                            disabled={blocked}
                            onChange={(e) => onGoal(e.target.value)}
                        />
                        <InputError message={form.errors.goal} />
                    </div>

                    <div className="flex flex-wrap items-end gap-4">
                        <div className="space-y-1">
                            <Label htmlFor="agent-count">How many posts?</Label>
                            <Input
                                id="agent-count"
                                type="number"
                                className="w-28"
                                min={1}
                                max={agent.daily_cap}
                                value={form.data.requested_posts}
                                disabled={blocked}
                                onChange={(e) => {
                                    setCountTouched(true);
                                    form.setData(
                                        'requested_posts',
                                        Number(e.target.value),
                                    );
                                }}
                            />
                        </div>
                        <p className="pb-2 text-sm text-muted-foreground">
                            Up to {agent.daily_cap} agent posts a day ({left}{' '}
                            left today). {credits.remaining.toLocaleString()} AI
                            credits left this month.
                        </p>
                    </div>
                    <InputError message={form.errors.requested_posts} />

                    <Button
                        type="submit"
                        disabled={
                            blocked || form.processing || !form.data.goal.trim()
                        }
                    >
                        <Bot className="size-4" />
                        {form.processing ? 'Starting…' : 'Start'}
                    </Button>
                </form>

                <section className="space-y-3">
                    <h2 className="text-sm font-medium">Recent runs</h2>
                    {runs.length === 0 ? (
                        <EmptyState
                            icon={Bot}
                            testId="agent-empty"
                            title={t('No agent runs yet')}
                            description={t(
                                'Describe a goal, like “3 posts next week about our winter menu”. The agent reads your brand profile and past results, writes the drafts, and sends every one for approval: nothing is published without a person.',
                            )}
                            action={
                                blocked
                                    ? null
                                    : {
                                          label: t('Write a goal'),
                                          onClick: () =>
                                              document
                                                  .getElementById('agent-goal')
                                                  ?.focus(),
                                      }
                            }
                        />
                    ) : (
                        <ul
                            className="divide-y rounded-xl border"
                            data-testid="agent-runs"
                        >
                            {runs.map((run) => (
                                <li key={run.id}>
                                    <Link
                                        href={run.url}
                                        className="flex items-center gap-3 p-3 hover:bg-muted/50"
                                    >
                                        <RunStatusBadge run={run} />
                                        <span className="flex-1 truncate text-sm">
                                            {run.goal}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            {run.drafts_count}/
                                            {run.requested_posts} drafts ·{' '}
                                            {timeAgo(run.created_at)}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

AgentIndex.layout = {
    breadcrumbs: [{ title: 'Agent', href: index() }],
};
