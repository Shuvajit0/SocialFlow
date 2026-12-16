import { router, useForm } from '@inertiajs/react';
import { useRef } from 'react';
import WorkspaceSettingsController from '@/actions/App/Http/Controllers/WorkspaceSettingsController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';

export type ReportSettingsProps = {
    schedule: {
        frequency: 'off' | 'weekly' | 'monthly';
        week_starts_on: 'saturday' | 'sunday' | 'monday';
        recipient_ids: number[];
    };
    allowed: boolean;
    upgrade_message: string | null;
    owner_timezone: string;
    send_hour: number;
    members: {
        id: number;
        name: string;
        email: string;
        role: string;
        client: boolean;
    }[];
    logo_url: string | null;
};

type WeekStart = ReportSettingsProps['schedule']['week_starts_on'];

const WEEK_STARTS: [WeekStart, string][] = [
    ['saturday', 'Saturday'],
    ['sunday', 'Sunday'],
    ['monday', 'Monday'],
];

const FREQUENCIES: [ReportSettingsProps['schedule']['frequency'], string][] = [
    ['off', 'Off'],
    ['weekly', 'Weekly'],
    ['monthly', 'Monthly'],
];

const hourLabel = (h: number) =>
    `${h % 12 === 0 ? 12 : h % 12} ${h < 12 ? 'AM' : 'PM'}`;

/**
 * Reports card of the workspace settings: the PDF logo (every plan) and the
 * scheduled report email (Pro / Agency; recipients are members only).
 */
export function ReportSettings({ reports }: { reports: ReportSettingsProps }) {
    const form = useForm(reports.schedule);
    const { data, setData, errors, processing } = form;
    const allErrors = errors as Record<string, string>;
    const fileInput = useRef<HTMLInputElement>(null);
    const logoForm = useForm<{ logo: File | null }>({ logo: null });

    const toggleRecipient = (id: number) =>
        setData(
            'recipient_ids',
            data.recipient_ids.includes(id)
                ? data.recipient_ids.filter((r) => r !== id)
                : [...data.recipient_ids, id],
        );

    const save = (e: React.FormEvent) => {
        e.preventDefault();
        form.put(WorkspaceSettingsController.updateReports.url(), {
            preserveScroll: true,
        });
    };

    const uploadLogo = (file: File | undefined) => {
        if (!file) {
            return;
        }

        logoForm.transform(() => ({ logo: file }));
        logoForm.post(WorkspaceSettingsController.storeLogo.url(), {
            preserveScroll: true,
            forceFormData: true,
            onFinish: () => {
                if (fileInput.current) {
                    fileInput.current.value = '';
                }
            },
        });
    };

    const weekStartLabel =
        WEEK_STARTS.find(([v]) => v === data.week_starts_on)?.[1] ?? '';
    const when =
        data.frequency === 'weekly'
            ? `every ${weekStartLabel} at ${hourLabel(reports.send_hour)}, covering the previous 7 days`
            : `on the 1st of every month at ${hourLabel(reports.send_hour)}, covering the previous month`;

    return (
        <section className="space-y-3" data-testid="report-settings">
            <h2 className="text-sm font-medium">Reports</h2>

            <div className="flex items-center gap-4 rounded-lg border p-3">
                {reports.logo_url ? (
                    <img
                        src={reports.logo_url}
                        alt="Workspace logo"
                        className="size-12 rounded-md border object-contain"
                    />
                ) : (
                    <div className="flex size-12 items-center justify-center rounded-md border text-xs text-muted-foreground">
                        No logo
                    </div>
                )}
                <div className="flex-1">
                    <p className="text-sm font-medium">PDF report logo</p>
                    <p className="text-sm text-muted-foreground">
                        PNG or JPEG, up to 1 MB. Without one, the PDF shows the
                        workspace initials.
                    </p>
                    <InputError message={logoForm.errors.logo} />
                </div>
                <input
                    ref={fileInput}
                    type="file"
                    accept="image/png,image/jpeg"
                    className="hidden"
                    aria-label="Upload logo"
                    onChange={(e) => uploadLogo(e.target.files?.[0])}
                />
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={logoForm.processing}
                    onClick={() => fileInput.current?.click()}
                >
                    {reports.logo_url ? 'Replace' : 'Upload'}
                </Button>
                {reports.logo_url && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() =>
                            router.delete(
                                WorkspaceSettingsController.destroyLogo.url(),
                                { preserveScroll: true },
                            )
                        }
                    >
                        Remove
                    </Button>
                )}
            </div>

            <form onSubmit={save} className="space-y-3 rounded-lg border p-3">
                <div>
                    <p className="text-sm font-medium">
                        Scheduled report email
                    </p>
                    <p className="text-sm text-muted-foreground">
                        A PDF report link emailed to the members you choose.
                        Times are in the workspace owner&apos;s timezone (
                        {reports.owner_timezone}).
                    </p>
                </div>

                {reports.upgrade_message && (
                    <p
                        className="rounded-md bg-amber-50 p-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100"
                        data-testid="report-upgrade"
                    >
                        {reports.upgrade_message}
                    </p>
                )}

                <fieldset
                    disabled={!reports.allowed}
                    className="space-y-3 disabled:opacity-60"
                >
                    <div
                        className="flex flex-wrap gap-4"
                        role="radiogroup"
                        aria-label="Frequency"
                    >
                        {FREQUENCIES.map(([value, label]) => (
                            <label
                                key={value}
                                className="flex items-center gap-2 text-sm"
                            >
                                <input
                                    type="radio"
                                    name="frequency"
                                    value={value}
                                    checked={data.frequency === value}
                                    onChange={() => setData('frequency', value)}
                                />
                                {label}
                            </label>
                        ))}
                    </div>
                    <InputError message={allErrors.frequency} />

                    {data.frequency === 'weekly' && (
                        <label className="flex items-center gap-2 text-sm">
                            Week starts on
                            <select
                                className="rounded-md border bg-transparent px-2 py-1"
                                value={data.week_starts_on}
                                onChange={(e) =>
                                    setData(
                                        'week_starts_on',
                                        e.target.value as WeekStart,
                                    )
                                }
                                aria-label="Week starts on"
                            >
                                {WEEK_STARTS.map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}

                    {data.frequency !== 'off' && (
                        <p className="text-sm text-muted-foreground">
                            Sent {when}.
                        </p>
                    )}

                    <div className="space-y-2">
                        <p className="text-sm font-medium">Recipients</p>
                        <p className="text-sm text-muted-foreground">
                            Workspace members only (clients included). People
                            removed from the workspace stop getting it.
                        </p>
                        <div className="grid gap-1 sm:grid-cols-2">
                            {reports.members.map((m) => (
                                <label
                                    key={m.id}
                                    className="flex items-center gap-2 text-sm"
                                >
                                    <input
                                        type="checkbox"
                                        checked={data.recipient_ids.includes(
                                            m.id,
                                        )}
                                        onChange={() => toggleRecipient(m.id)}
                                    />
                                    <span dir="auto">{m.name}</span>
                                    {m.client && (
                                        <span className="rounded bg-muted px-1.5 text-xs">
                                            Client
                                        </span>
                                    )}
                                </label>
                            ))}
                        </div>
                        <InputError
                            message={
                                allErrors.recipient_ids ??
                                Object.entries(allErrors).find(([k]) =>
                                    k.startsWith('recipient_ids.'),
                                )?.[1]
                            }
                        />
                    </div>

                    <Button type="submit" disabled={processing}>
                        Save report settings
                    </Button>
                </fieldset>
            </form>
        </section>
    );
}
