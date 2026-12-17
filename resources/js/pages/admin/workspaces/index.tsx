import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Pager, Pill, SearchBox, formatDate } from '@/components/admin/ui';
import { index, show } from '@/routes/admin/workspaces';
import type { Paginated } from '@/types/admin';

type Row = {
    id: number;
    name: string;
    owner_email: string | null;
    plan: string;
    plan_override: string | null;
    trial_ends_at: string | null;
    suspended: boolean;
    members: number;
    created_at: string | null;
};

export default function AdminWorkspaces({
    workspaces,
    q,
}: {
    workspaces: Paginated<Row>;
    q: string;
}) {
    return (
        <>
            <Head title="Workspaces · Admin" />
            <div className="space-y-4">
                <Heading title="Workspaces" />
                <SearchBox
                    action={index.url()}
                    q={q}
                    placeholder="Search by name, slug or owner email"
                />
                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-muted/50 text-xs text-muted-foreground uppercase">
                            <tr>
                                <th className="px-3 py-2">Workspace</th>
                                <th className="px-3 py-2">Plan</th>
                                <th className="px-3 py-2">Members</th>
                                <th className="px-3 py-2">Created</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {workspaces.data.map((w) => (
                                <tr
                                    key={w.id}
                                    data-testid="admin-workspace-row"
                                >
                                    <td className="px-3 py-2">
                                        <Link
                                            href={show.url(w.id)}
                                            className="font-medium hover:underline"
                                        >
                                            {w.name}
                                        </Link>
                                        <div className="text-xs text-muted-foreground">
                                            {w.owner_email}
                                        </div>
                                    </td>
                                    <td className="space-x-1 px-3 py-2">
                                        <Pill tone="blue">{w.plan}</Pill>
                                        {w.plan_override && (
                                            <Pill tone="amber">Override</Pill>
                                        )}
                                        {w.trial_ends_at && <Pill>Trial</Pill>}
                                        {w.suspended && (
                                            <Pill tone="red">Suspended</Pill>
                                        )}
                                    </td>
                                    <td className="px-3 py-2 tabular-nums">
                                        {w.members}
                                    </td>
                                    <td className="px-3 py-2">
                                        {formatDate(w.created_at)}
                                    </td>
                                </tr>
                            ))}
                            {workspaces.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={4}
                                        className="px-3 py-6 text-center text-muted-foreground"
                                    >
                                        No workspaces found.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
                <Pager page={workspaces} />
            </div>
        </>
    );
}
