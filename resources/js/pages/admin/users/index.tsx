import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Pager, Pill, SearchBox, formatDate } from '@/components/admin/ui';
import { index, show } from '@/routes/admin/users';
import type { AdminUserSummary, Paginated } from '@/types/admin';

export default function AdminUsers({
    users,
    q,
}: {
    users: Paginated<AdminUserSummary>;
    q: string;
}) {
    return (
        <>
            <Head title="Users · Admin" />
            <div className="space-y-4">
                <Heading title="Users" />
                <SearchBox
                    action={index.url()}
                    q={q}
                    placeholder="Search by email or name"
                />
                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-muted/50 text-xs text-muted-foreground uppercase">
                            <tr>
                                <th className="px-3 py-2">User</th>
                                <th className="px-3 py-2">Status</th>
                                <th className="px-3 py-2">Workspaces</th>
                                <th className="px-3 py-2">Last login</th>
                                <th className="px-3 py-2">Signed up</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {users.data.map((u) => (
                                <tr key={u.id} data-testid="admin-user-row">
                                    <td className="px-3 py-2">
                                        <Link
                                            href={show.url(u.id)}
                                            className="font-medium hover:underline"
                                        >
                                            {u.email}
                                        </Link>
                                        <div className="text-xs text-muted-foreground">
                                            {u.name}
                                        </div>
                                    </td>
                                    <td className="space-x-1 px-3 py-2">
                                        {u.suspended_at && (
                                            <Pill tone="red">Suspended</Pill>
                                        )}
                                        {!u.email_verified && (
                                            <Pill tone="amber">Unverified</Pill>
                                        )}
                                        {u.two_factor && (
                                            <Pill tone="green">2FA</Pill>
                                        )}
                                    </td>
                                    <td className="px-3 py-2 tabular-nums">
                                        {u.workspaces_count}
                                    </td>
                                    <td className="px-3 py-2">
                                        {formatDate(u.last_login_at)}
                                    </td>
                                    <td className="px-3 py-2">
                                        {formatDate(u.created_at)}
                                    </td>
                                </tr>
                            ))}
                            {users.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={5}
                                        className="px-3 py-6 text-center text-muted-foreground"
                                    >
                                        No users found.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
                <Pager page={users} />
            </div>
        </>
    );
}
