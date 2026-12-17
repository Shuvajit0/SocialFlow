import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import WorkspaceSettingsController from '@/actions/App/Http/Controllers/WorkspaceSettingsController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import type { AiCredits } from '@/types/posts';

export type BrandProfile = { voice: string; audience: string; do_dont: string };

export type PlanSummary = {
    name: string;
    credits: AiCredits;
    /** Null unless the user is the billing owner. */
    upgrade_url: string | null;
};

const FIELDS: { key: keyof BrandProfile; label: string; hint: string }[] = [
    {
        key: 'voice',
        label: 'Voice',
        hint: 'How the brand sounds, e.g. warm, playful, no jargon.',
    },
    {
        key: 'audience',
        label: 'Audience',
        hint: 'Who the posts are for, e.g. young families in Dhaka.',
    },
    {
        key: 'do_dont',
        label: "Do / don't",
        hint: 'Rules for the AI, e.g. always mention free delivery; never use slang.',
    },
];

/**
 * AI cards of the workspace settings: AI features on / off, the brand profile
 * the AI prompts use, and the plan's monthly AI credits.
 */
export function AiSettings({
    brand,
    ai,
    plan,
}: {
    brand: BrandProfile;
    ai: { enabled: boolean };
    plan: PlanSummary;
}) {
    const brandForm = useForm<BrandProfile>(brand);
    const [aiEnabled, setAiEnabled] = useState(ai.enabled);
    const [aiSaving, setAiSaving] = useState(false);
    const brandErrors = brandForm.errors as Record<string, string>;
    const { credits } = plan;
    const resets = new Date(credits.resets_at).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
    });

    return (
        <div className="space-y-6">
            <section className="space-y-3">
                <h2 className="text-sm font-medium">AI features</h2>
                <label
                    htmlFor="ai-enabled"
                    className="flex items-start gap-3 rounded-lg border p-3"
                >
                    <input
                        id="ai-enabled"
                        type="checkbox"
                        className="mt-1"
                        checked={aiEnabled}
                        disabled={aiSaving}
                        onChange={(e) => {
                            const enabled = e.target.checked;
                            setAiEnabled(enabled);
                            setAiSaving(true);
                            router.put(
                                WorkspaceSettingsController.updateAi.url(),
                                { enabled },
                                {
                                    preserveScroll: true,
                                    onError: () => setAiEnabled(!enabled),
                                    onFinish: () => setAiSaving(false),
                                },
                            );
                        }}
                    />
                    <span>
                        <span className="block text-sm font-medium">
                            AI assistant in the composer
                        </span>
                        <span className="block text-sm text-muted-foreground">
                            Captions, rewrites, hashtags and translations. Post
                            text is sent to the AI provider only when someone
                            asks for a suggestion; prompts and answers are not
                            stored.
                        </span>
                    </span>
                </label>
            </section>

            <form
                className="space-y-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    brandForm.put(
                        WorkspaceSettingsController.updateBrand.url(),
                        { preserveScroll: true },
                    );
                }}
            >
                <div>
                    <h2 className="text-sm font-medium">Brand profile</h2>
                    <p className="text-sm text-muted-foreground">
                        The AI writes in this voice for everyone in the
                        workspace.
                    </p>
                </div>
                {FIELDS.map((f) => (
                    <div key={f.key} className="space-y-1">
                        <label
                            htmlFor={`brand-${f.key}`}
                            className="text-sm font-medium"
                        >
                            {f.label}
                        </label>
                        <textarea
                            id={`brand-${f.key}`}
                            value={brandForm.data[f.key]}
                            onChange={(e) =>
                                brandForm.setData(f.key, e.target.value)
                            }
                            rows={f.key === 'do_dont' ? 4 : 2}
                            maxLength={2000}
                            placeholder={f.hint}
                            className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs"
                        />
                        <InputError message={brandErrors[f.key]} />
                    </div>
                ))}
                <Button type="submit" disabled={brandForm.processing}>
                    Save brand profile
                </Button>
            </form>

            <section id="plan" className="space-y-2 rounded-lg border p-3">
                <h2 className="text-sm font-medium">Plan &amp; AI credits</h2>
                <p className="text-sm">
                    Plan:{' '}
                    <span className="font-medium capitalize">{plan.name}</span>
                </p>
                <p className="text-sm" data-testid="settings-ai-credits">
                    {Math.max(0, credits.remaining).toLocaleString()} of{' '}
                    {credits.limit.toLocaleString()} text credits left this
                    month (renews {resets}).
                </p>
                <p className="text-sm text-muted-foreground">
                    Unused credits don't carry over. Running out never stops
                    scheduled posts from publishing.
                </p>
                {plan.upgrade_url ? (
                    <a
                        href={plan.upgrade_url}
                        className="inline-block text-sm font-medium underline"
                        data-testid="settings-manage-billing"
                    >
                        Manage plan &amp; billing
                    </a>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Only the workspace owner can change the plan.
                    </p>
                )}
            </section>
        </div>
    );
}
