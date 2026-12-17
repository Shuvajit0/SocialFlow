import { Head, useForm } from '@inertiajs/react';
import WorkspaceSettingsController from '@/actions/App/Http/Controllers/WorkspaceSettingsController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { ChannelAvatar } from '@/components/posts/channel-avatar';
import { Button } from '@/components/ui/button';
import { AgentSettings } from '@/components/workspace-settings/agent-settings';
import type {
    AgentSettingsProps,
    BrandExampleRow,
} from '@/components/workspace-settings/agent-settings';
import { AiSettings } from '@/components/workspace-settings/ai-settings';
import type {
    BrandProfile,
    PlanSummary,
} from '@/components/workspace-settings/ai-settings';
import { DangerZone } from '@/components/workspace-settings/danger-zone';
import type { DangerZoneProps } from '@/components/workspace-settings/danger-zone';
import { ReportSettings } from '@/components/workspace-settings/report-settings';
import type { ReportSettingsProps } from '@/components/workspace-settings/report-settings';
import { edit } from '@/routes/workspace-settings';

type ApprovalSettings = {
    required: boolean;
    channel_ids: number[];
    admins_bypass: boolean;
    allow_self_approval: boolean;
};

function Toggle({
    id,
    label,
    hint,
    checked,
    onChange,
    disabled,
}: {
    id: string;
    label: string;
    hint: string;
    checked: boolean;
    onChange: (v: boolean) => void;
    disabled?: boolean;
}) {
    return (
        <label
            htmlFor={id}
            className="flex items-start gap-3 rounded-lg border p-3 has-disabled:opacity-60"
        >
            <input
                id={id}
                type="checkbox"
                className="mt-1"
                checked={checked}
                disabled={disabled}
                onChange={(e) => onChange(e.target.checked)}
            />
            <span>
                <span className="block text-sm font-medium">{label}</span>
                <span className="block text-sm text-muted-foreground">
                    {hint}
                </span>
            </span>
        </label>
    );
}

/**
 * Workspace settings (owners and admins): the approval workflow and reports.
 */
export default function WorkspaceSettings({
    approval,
    channels,
    reports,
    brand,
    ai,
    plan,
    agent,
    brandExamples,
    brandExampleLimits,
    danger,
}: {
    danger: DangerZoneProps | null;
    approval: ApprovalSettings;
    channels: { id: number; provider: string; name: string }[];
    reports: ReportSettingsProps;
    brand: BrandProfile;
    ai: { enabled: boolean };
    plan: PlanSummary;
    agent: AgentSettingsProps;
    brandExamples: BrandExampleRow[];
    brandExampleLimits: { per_channel: number; manual: number };
}) {
    const form = useForm<ApprovalSettings>(approval);
    const { data, setData, errors, processing } = form;
    const allErrors = errors as Record<string, string>;

    const toggleChannel = (id: number) =>
        setData(
            'channel_ids',
            data.channel_ids.includes(id)
                ? data.channel_ids.filter((c) => c !== id)
                : [...data.channel_ids, id],
        );

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.put(WorkspaceSettingsController.update.url(), {
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title="Workspace settings" />
            <form
                onSubmit={submit}
                className="flex max-w-2xl flex-1 flex-col gap-6 p-4"
            >
                <Heading
                    title="Workspace settings"
                    description="Decide who has to sign off before posts go out."
                />

                <section className="space-y-3">
                    <h2 className="text-sm font-medium">Approval workflow</h2>
                    <Toggle
                        id="approval-required"
                        label="Require approval"
                        hint="Scheduled, queued and publish-now posts wait for an approver, admin, owner or client to approve them."
                        checked={data.required}
                        onChange={(v) => setData('required', v)}
                    />

                    <fieldset
                        disabled={!data.required}
                        className="space-y-3 disabled:opacity-60"
                    >
                        <div className="space-y-2 rounded-lg border p-3">
                            <p className="text-sm font-medium">
                                Only on these channels
                            </p>
                            <p className="text-sm text-muted-foreground">
                                None selected = every channel needs approval.
                            </p>
                            {channels.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No channels connected yet.
                                </p>
                            ) : (
                                <div className="flex flex-wrap gap-2">
                                    {channels.map((c) => (
                                        <label
                                            key={c.id}
                                            className="flex items-center gap-2 rounded-full border py-1 pr-3 pl-1 text-sm"
                                        >
                                            <input
                                                type="checkbox"
                                                className="ml-2"
                                                checked={data.channel_ids.includes(
                                                    c.id,
                                                )}
                                                onChange={() =>
                                                    toggleChannel(c.id)
                                                }
                                            />
                                            <ChannelAvatar
                                                name={c.name}
                                                provider={c.provider}
                                                size="sm"
                                            />
                                            {c.name}
                                        </label>
                                    ))}
                                </div>
                            )}
                            <InputError
                                message={
                                    allErrors.channel_ids ??
                                    Object.entries(allErrors).find(([k]) =>
                                        k.startsWith('channel_ids.'),
                                    )?.[1]
                                }
                            />
                        </div>

                        <Toggle
                            id="approval-bypass"
                            label="Owners/admins bypass approval"
                            hint="Posts by owners and admins are scheduled straight away."
                            checked={data.admins_bypass}
                            onChange={(v) => setData('admins_bypass', v)}
                        />
                        <Toggle
                            id="approval-self"
                            label="Allow self-approval"
                            hint="The person who submitted a post may also approve it. Off: someone else has to review it."
                            checked={data.allow_self_approval}
                            onChange={(v) => setData('allow_self_approval', v)}
                        />
                    </fieldset>
                </section>

                <div>
                    <Button type="submit" disabled={processing}>
                        Save settings
                    </Button>
                </div>
            </form>
            <div className="max-w-2xl p-4 pt-0">
                <AiSettings brand={brand} ai={ai} plan={plan} />
            </div>
            <div className="max-w-2xl p-4 pt-0">
                <AgentSettings
                    agent={agent}
                    channels={channels}
                    examples={brandExamples}
                    limits={brandExampleLimits}
                />
            </div>
            <div className="max-w-2xl p-4 pt-0">
                <ReportSettings reports={reports} />
            </div>
            {danger && (
                <div className="max-w-2xl p-4 pt-0">
                    <DangerZone danger={danger} />
                </div>
            )}
        </>
    );
}

WorkspaceSettings.layout = {
    breadcrumbs: [{ title: 'Workspace settings', href: edit() }],
};
