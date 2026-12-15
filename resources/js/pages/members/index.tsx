import { Form, Head, router } from '@inertiajs/react';
import { Check, Copy, Trash2, UserPlus } from 'lucide-react';
import { useState } from 'react';
import InvitationController from '@/actions/App/Http/Controllers/Team/InvitationController';
import MemberController from '@/actions/App/Http/Controllers/Team/MemberController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useClipboard } from '@/hooks/use-clipboard';
import { index } from '@/routes/members';
import type { WorkspaceRole } from '@/types';

type Member = {
    id: number;
    name: string;
    email: string;
    role: WorkspaceRole;
    joined_at: string | null;
    is_billing_owner: boolean;
    is_you: boolean;
    can_change_role: boolean;
    can_remove: boolean;
};

type Invitation = {
    id: number;
    email: string;
    role: WorkspaceRole;
    expires_at: string;
};

type Seats = {
    used: number;
    max: number | null;
    canInvite: boolean;
    message: string | null;
};

const ROLE_LABELS: Record<WorkspaceRole, string> = {
    owner: 'Owner',
    admin: 'Admin',
    editor: 'Editor',
    approver: 'Approver',
    client: 'Client',
};

const selectClass =
    'h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs disabled:cursor-not-allowed disabled:opacity-60';

const date = (iso: string | null) =>
    iso
        ? new Date(iso).toLocaleDateString('en-US', {
              month: 'short',
              day: 'numeric',
              year: 'numeric',
          })
        : '';

export default function Members({
    members,
    invitations,
    canManage,
    assignableRoles,
    seats,
    clients,
    inviteUrl,
}: {
    members: Member[];
    invitations: Invitation[];
    canManage: boolean;
    assignableRoles: WorkspaceRole[];
    seats: Seats;
    clients: Seats;
    inviteUrl: string | null;
}) {
    const [copied, copy] = useClipboard();
    const [inviteRole, setInviteRole] = useState<WorkspaceRole>('editor');
    // Clients have their own limit (max_clients) and never use a seat.
    const limit = inviteRole === 'client' ? clients : seats;

    const changeRole = (member: Member, role: string) =>
        router.patch(
            MemberController.update.url(member.id),
            { role },
            { preserveScroll: true },
        );

    const remove = (member: Member) => {
        if (confirm(`Remove ${member.name} from this workspace?`)) {
            router.delete(MemberController.destroy.url(member.id), {
                preserveScroll: true,
            });
        }
    };

    const revoke = (invitation: Invitation) =>
        router.delete(InvitationController.destroy.url(invitation.id), {
            preserveScroll: true,
        });

    return (
        <>
            <Head title="Team" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Team"
                        description="People in this workspace and what they can do."
                    />
                    <div className="text-right text-sm text-muted-foreground">
                        <p data-testid="seats">
                            {seats.max === null
                                ? `${seats.used} seats used · Unlimited`
                                : `${seats.used} / ${seats.max} seats used`}
                        </p>
                        <p data-testid="clients">
                            {clients.max === null
                                ? `${clients.used} clients · Unlimited`
                                : `${clients.used} / ${clients.max} clients`}
                        </p>
                    </div>
                </div>

                {inviteUrl && (
                    <div
                        className="flex flex-wrap items-center gap-2 rounded-lg border border-green-600/30 bg-green-50 p-3 text-sm dark:bg-green-950/30"
                        data-testid="invite-link"
                    >
                        <span className="font-medium">
                            Invitation sent. You can also share this link (shown
                            only once):
                        </span>
                        <code className="min-w-0 flex-1 truncate rounded bg-background px-2 py-1 text-xs">
                            {inviteUrl}
                        </code>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => copy(inviteUrl)}
                        >
                            {copied ? <Check /> : <Copy />}
                            {copied ? 'Copied' : 'Copy link'}
                        </Button>
                    </div>
                )}

                <section className="space-y-3">
                    <h2 className="text-sm font-medium">Members</h2>
                    <ul
                        className="divide-y rounded-xl border"
                        data-testid="member-list"
                    >
                        {members.map((member) => (
                            <li
                                key={member.id}
                                className="flex flex-wrap items-center gap-3 p-3"
                                data-member-email={member.email}
                            >
                                <div className="min-w-0 flex-1">
                                    <p className="flex flex-wrap items-center gap-2 text-sm font-medium">
                                        {member.name}
                                        {member.is_you && (
                                            <span className="text-xs text-muted-foreground">
                                                (you)
                                            </span>
                                        )}
                                        {member.is_billing_owner && (
                                            <Badge variant="secondary">
                                                Workspace owner
                                            </Badge>
                                        )}
                                    </p>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {member.email}
                                        {member.joined_at &&
                                            ` · joined ${date(member.joined_at)}`}
                                    </p>
                                </div>
                                {canManage ? (
                                    <select
                                        aria-label={`Role of ${member.name}`}
                                        className={selectClass}
                                        value={member.role}
                                        disabled={!member.can_change_role}
                                        onChange={(e) =>
                                            changeRole(member, e.target.value)
                                        }
                                    >
                                        {(member.can_change_role
                                            ? Array.from(
                                                  new Set([
                                                      member.role,
                                                      ...assignableRoles,
                                                  ]),
                                              )
                                            : [member.role]
                                        ).map((role) => (
                                            <option key={role} value={role}>
                                                {ROLE_LABELS[role]}
                                            </option>
                                        ))}
                                    </select>
                                ) : (
                                    <span className="text-sm" data-role>
                                        {ROLE_LABELS[member.role]}
                                    </span>
                                )}
                                {canManage && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Remove ${member.name}`}
                                        disabled={!member.can_remove}
                                        onClick={() => remove(member)}
                                    >
                                        <Trash2 />
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>

                {canManage && (
                    <section className="space-y-3">
                        <h2 className="text-sm font-medium">Invite someone</h2>
                        {!limit.canInvite && (
                            <p
                                className="text-sm text-amber-700 dark:text-amber-400"
                                role="alert"
                            >
                                {limit.message}
                            </p>
                        )}
                        <Form
                            {...InvitationController.store.form()}
                            options={{ preserveScroll: true }}
                            resetOnSuccess={['email']}
                            className="flex flex-wrap items-end gap-3"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <fieldset className="contents">
                                        <div className="grid gap-1">
                                            <Label htmlFor="invite-email">
                                                Email
                                            </Label>
                                            <Input
                                                id="invite-email"
                                                name="email"
                                                type="email"
                                                required
                                                disabled={!limit.canInvite}
                                                className="w-72"
                                                placeholder="teammate@example.com"
                                            />
                                        </div>
                                        <div className="grid gap-1">
                                            <Label htmlFor="invite-role">
                                                Role
                                            </Label>
                                            <select
                                                id="invite-role"
                                                name="role"
                                                value={inviteRole}
                                                onChange={(e) =>
                                                    setInviteRole(
                                                        e.target
                                                            .value as WorkspaceRole,
                                                    )
                                                }
                                                className={selectClass}
                                            >
                                                {assignableRoles.map((role) => (
                                                    <option
                                                        key={role}
                                                        value={role}
                                                    >
                                                        {ROLE_LABELS[role]}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                        <Button
                                            type="submit"
                                            disabled={
                                                processing || !limit.canInvite
                                            }
                                        >
                                            <UserPlus /> Send invite
                                        </Button>
                                    </fieldset>
                                    <InputError
                                        className="basis-full"
                                        message={errors.email ?? errors.role}
                                    />
                                </>
                            )}
                        </Form>
                    </section>
                )}

                {canManage && invitations.length > 0 && (
                    <section className="space-y-3">
                        <h2 className="text-sm font-medium">
                            Pending invitations
                        </h2>
                        <ul
                            className="divide-y rounded-xl border"
                            data-testid="invitation-list"
                        >
                            {invitations.map((invitation) => (
                                <li
                                    key={invitation.id}
                                    className="flex flex-wrap items-center gap-3 p-3 text-sm"
                                >
                                    <span className="min-w-0 flex-1 truncate">
                                        {invitation.email}
                                    </span>
                                    <span>{ROLE_LABELS[invitation.role]}</span>
                                    <span className="text-xs text-muted-foreground">
                                        expires {date(invitation.expires_at)}
                                    </span>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => revoke(invitation)}
                                    >
                                        Revoke
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

Members.layout = {
    breadcrumbs: [{ title: 'Team', href: index() }],
};
