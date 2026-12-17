import LegalLayout from '@/layouts/legal-layout';

type Props = {
    code: string;
    request: {
        status: 'pending' | 'completed';
        requested_at: string | null;
        completed_at: string | null;
    } | null;
};

function formatDate(iso: string | null): string {
    return iso
        ? new Date(iso).toLocaleString(undefined, {
              dateStyle: 'medium',
              timeStyle: 'short',
          })
        : '—';
}

/**
 * Public status of a platform data deletion request (Meta's callback).
 */
export default function DeletionStatus({ code, request }: Props) {
    return (
        <LegalLayout title="Data deletion request" updated="—">
            <p>
                Confirmation code:{' '}
                <code data-testid="deletion-code">{code}</code>
            </p>
            {request === null ? (
                <p data-testid="deletion-status">
                    We could not find a request with this code.
                </p>
            ) : (
                <dl className="grid grid-cols-[max-content_1fr] gap-x-4 gap-y-1">
                    <dt className="font-medium">Status</dt>
                    <dd data-testid="deletion-status">
                        {request.status === 'completed'
                            ? 'Completed: the connected channels and their data were deleted.'
                            : 'In progress.'}
                    </dd>
                    <dt className="font-medium">Requested</dt>
                    <dd>{formatDate(request.requested_at)}</dd>
                    <dt className="font-medium">Completed</dt>
                    <dd>{formatDate(request.completed_at)}</dd>
                </dl>
            )}
        </LegalLayout>
    );
}
