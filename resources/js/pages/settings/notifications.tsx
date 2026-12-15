import { Head, useForm } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { edit, update } from '@/routes/notifications/settings';

type TypeRow = { key: string; label: string; email: boolean };

export default function NotificationSettings({ types }: { types: TypeRow[] }) {
    const form = useForm<{ email: Record<string, boolean> }>({
        email: Object.fromEntries(types.map((t) => [t.key, t.email])),
    });

    return (
        <>
            <Head title="Notification settings" />

            <h1 className="sr-only">Notification settings</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Email notifications"
                    description="In-app notifications (the bell) are always on. Choose which ones also come by email."
                />

                <form
                    className="space-y-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.submit(update(), { preserveScroll: true });
                    }}
                >
                    {types.map((t) => (
                        <div key={t.key} className="flex items-center gap-3">
                            <Checkbox
                                id={`email-${t.key}`}
                                checked={form.data.email[t.key]}
                                onCheckedChange={(checked) =>
                                    form.setData('email', {
                                        ...form.data.email,
                                        [t.key]: checked === true,
                                    })
                                }
                            />
                            <Label htmlFor={`email-${t.key}`}>{t.label}</Label>
                        </div>
                    ))}

                    <Button type="submit" disabled={form.processing}>
                        Save
                    </Button>
                </form>
            </div>
        </>
    );
}

NotificationSettings.layout = {
    breadcrumbs: [{ title: 'Notification settings', href: edit() }],
};
