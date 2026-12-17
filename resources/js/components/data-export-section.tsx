import { Form } from '@inertiajs/react';
import DataExportController from '@/actions/App/Http/Controllers/Settings/DataExportController';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';

export type DataExportState = {
    status: 'pending' | 'ready' | 'failed';
    created_at: string | null;
    download_url: string | null;
    expires_at: string | null;
};

function formatDate(iso: string | null): string {
    return iso
        ? new Date(iso).toLocaleDateString(undefined, { dateStyle: 'medium' })
        : '';
}

/**
 * "Download your data" (GDPR): a JSON zip built in the background; the link
 * arrives by email and in the bell, and shows here while it is valid.
 */
export default function DataExportSection({
    dataExport,
}: {
    dataExport: DataExportState | null;
}) {
    return (
        <div className="space-y-4" data-testid="data-export">
            <Heading
                variant="small"
                title="Download your data"
                description="A zip of your profile, workspace memberships, and the posts, comments, approvals, media list and AI usage that are yours, as JSON."
            />

            {dataExport?.status === 'pending' && (
                <p className="text-sm text-muted-foreground">
                    Preparing your export… we’ll email you when it’s ready.
                </p>
            )}
            {dataExport?.status === 'failed' && (
                <p className="text-sm text-red-600">
                    The last export failed. Please try again.
                </p>
            )}
            {dataExport?.download_url && (
                <p className="text-sm">
                    <a
                        href={dataExport.download_url}
                        className="font-medium underline"
                        data-testid="data-export-download"
                    >
                        Download your export
                    </a>{' '}
                    <span className="text-muted-foreground">
                        (available until {formatDate(dataExport.expires_at)})
                    </span>
                </p>
            )}

            <Form
                {...DataExportController.store.form()}
                options={{ preserveScroll: true }}
            >
                {({ processing }) => (
                    <Button
                        variant="outline"
                        disabled={
                            processing || dataExport?.status === 'pending'
                        }
                        data-testid="data-export-request"
                    >
                        Request a data export
                    </Button>
                )}
            </Form>
        </div>
    );
}
