import { Form, usePage } from '@inertiajs/react';
import { ActionDialog } from '@/components/admin/action-dialog';
import { Button } from '@/components/ui/button';
import {
    destroy as exitImpersonation,
    writeMode,
} from '@/actions/App/Http/Controllers/Admin/ImpersonationController';

function timeOf(iso: string | null): string {
    if (!iso) {
        return '';
    }

    return new Date(iso).toLocaleTimeString([], {
        hour: '2-digit',
        minute: '2-digit',
    });
}

/**
 * Red bar on every page while a super admin is viewing as a customer.
 */
export function ImpersonationBanner() {
    const { impersonation } = usePage().props;

    if (!impersonation) {
        return null;
    }

    return (
        <div
            className="sticky top-0 z-50 flex flex-wrap items-center justify-between gap-2 bg-red-600 px-4 py-2 text-sm text-white"
            role="alert"
            data-testid="impersonation-banner"
        >
            <span>
                <strong>Viewing as {impersonation.name}</strong> (
                {impersonation.email}) ·{' '}
                {impersonation.writeMode ? 'Write mode' : 'Read-only'}
                {impersonation.endsAt &&
                    ` · ends at ${timeOf(impersonation.endsAt)}`}
            </span>
            <span className="flex items-center gap-2">
                {!impersonation.writeMode && (
                    <ActionDialog
                        form={writeMode.form()}
                        trigger="Enable write mode"
                        title="Make changes as this user?"
                        description="Until the session ends, you can change things as this user. Billing, password, deletion and ownership transfer stay blocked. Every change is recorded in the audit log."
                        triggerVariant="secondary"
                        testId="impersonation-write-mode"
                    />
                )}
                <Form {...exitImpersonation.form()}>
                    {({ processing }) => (
                        <Button
                            type="submit"
                            size="sm"
                            variant="secondary"
                            disabled={processing}
                            data-testid="impersonation-exit"
                        >
                            Exit
                        </Button>
                    )}
                </Form>
            </span>
        </div>
    );
}

/**
 * The current workspace is suspended by SocialFlow: nothing publishes.
 */
export function WorkspaceSuspendedBanner() {
    const { workspaceSuspended } = usePage().props;

    if (!workspaceSuspended) {
        return null;
    }

    return (
        <div
            className="border-b border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
            role="status"
            data-testid="workspace-suspended-banner"
        >
            This workspace is suspended: posts are not published and the AI
            agent is off. Your data is safe. Contact support to restore it.
        </div>
    );
}
