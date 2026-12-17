import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { ActionDialog } from '@/components/admin/action-dialog';
import { AuditTable, Pill, Section, formatDate } from '@/components/admin/ui';
import AdminUserController from '@/actions/App/Http/Controllers/Admin/AdminUserController';
import { show as workspaceShow } from '@/routes/admin/workspaces';
import type { AdminAuditEntry, AdminUserSummary } from '@/types/admin';

type UserDetail = AdminUserSummary & {
    last_login_ip: string | null;
    suspended_reason: string | null;
    timezone: string;
    is_super_admin: boolean;
};

type Membership = {
    id: number;
    name: string;
    plan: string;
    role: string;
    billing_owner: boolean;
    suspended: boolean;
};

export default function AdminUserShow({
    user,
    workspaces,
    audit,
    impersonationMinutes,
}: {
    user: UserDetail;
    workspaces: Membership[];
    audit: AdminAuditEntry[];
    impersonationMinutes: number;
}) {
    const owns = workspaces.filter((w) => w.billing_owner);

    return (
        <>
            <Head title={`${user.email} · Admin`} />
            <div className="space-y-6">
                <Heading title={user.name} description={user.email} />

                <Section
                    title="Account"
                    actions={
                        <>
                            {!user.email_verified && (
                                <ActionDialog
                                    form={AdminUserController.resendVerification.form(
                                        user.id,
                                    )}
                                    trigger="Resend verification email"
                                    title="Send the verification email again?"
                                />
                            )}
                            {!user.is_super_admin && !user.suspended_at && (
                                <ActionDialog
                                    form={AdminUserController.impersonate.form(
                                        user.id,
                                    )}
                                    trigger="View as user"
                                    title={`View the app as ${user.email}?`}
                                    description={`Read-only at first; it ends on its own after ${impersonationMinutes} minutes. Billing, password and deletion stay blocked.`}
                                    testId="admin-impersonate"
                                />
                            )}
                            {!user.is_super_admin &&
                                (user.suspended_at ? (
                                    <ActionDialog
                                        form={AdminUserController.unsuspend.form(
                                            user.id,
                                        )}
                                        trigger="Unsuspend"
                                        title="Let this user log in again?"
                                    />
                                ) : (
                                    <ActionDialog
                                        form={AdminUserController.suspend.form(
                                            user.id,
                                        )}
                                        trigger="Suspend"
                                        title="Suspend this user?"
                                        description="They are logged out everywhere and cannot log in until unsuspended. Their data stays."
                                        destructive
                                    />
                                ))}
                            {!user.is_super_admin && (
                                <ActionDialog
                                    form={AdminUserController.destroy.form(
                                        user.id,
                                    )}
                                    trigger="Delete account"
                                    title="Delete this account now?"
                                    description={
                                        owns.length > 0
                                            ? `They are the billing owner of ${owns.map((w) => w.name).join(', ')}: transfer or delete those workspaces first.`
                                            : 'Same as the user deleting their own account: it cannot be undone.'
                                    }
                                    destructive
                                    disabled={owns.length > 0}
                                />
                            )}
                        </>
                    }
                >
                    <dl className="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-muted-foreground">Status</dt>
                            <dd className="space-x-1">
                                {user.suspended_at ? (
                                    <Pill tone="red">
                                        Suspended{' '}
                                        {formatDate(user.suspended_at)}
                                    </Pill>
                                ) : (
                                    <Pill tone="green">Active</Pill>
                                )}
                                {user.is_super_admin && (
                                    <Pill tone="blue">Super admin</Pill>
                                )}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Email</dt>
                            <dd>
                                {user.email_verified
                                    ? 'Verified'
                                    : 'Not verified'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                Two-factor authentication
                            </dt>
                            <dd data-testid="admin-user-2fa">
                                {user.two_factor ? 'On' : 'Off'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                Last login
                            </dt>
                            <dd>
                                {formatDate(user.last_login_at)}
                                {user.last_login_ip &&
                                    ` from ${user.last_login_ip}`}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Signed up</dt>
                            <dd>{formatDate(user.created_at)}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Timezone</dt>
                            <dd>{user.timezone}</dd>
                        </div>
                        {user.suspended_reason && (
                            <div className="sm:col-span-2">
                                <dt className="text-muted-foreground">
                                    Suspension reason
                                </dt>
                                <dd>{user.suspended_reason}</dd>
                            </div>
                        )}
                    </dl>
                </Section>

                <Section title="Workspaces">
                    {workspaces.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Not a member of any workspace.
                        </p>
                    ) : (
                        <ul className="divide-y text-sm">
                            {workspaces.map((w) => (
                                <li
                                    key={w.id}
                                    className="flex flex-wrap items-center gap-2 py-2"
                                >
                                    <Link
                                        href={workspaceShow.url(w.id)}
                                        className="font-medium hover:underline"
                                    >
                                        {w.name}
                                    </Link>
                                    <Pill>{w.role}</Pill>
                                    <Pill tone="blue">{w.plan}</Pill>
                                    {w.billing_owner && (
                                        <Pill tone="amber">Billing owner</Pill>
                                    )}
                                    {w.suspended && (
                                        <Pill tone="red">Suspended</Pill>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </Section>

                <Section title="Admin actions on this user">
                    <AuditTable entries={audit} />
                </Section>
            </div>
        </>
    );
}
