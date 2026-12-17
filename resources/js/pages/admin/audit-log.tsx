import { Head, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import { AuditTable, Pager } from '@/components/admin/ui';
import { auditLog } from '@/routes/admin';
import type { AdminAuditEntry, Paginated } from '@/types/admin';

type Filters = {
    admin: string;
    action: string;
    subject_type: string;
    subject_id: number | null;
};

const inputClass =
    'h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs';

export default function AdminAuditLog({
    logs,
    filters,
    actions,
}: {
    logs: Paginated<AdminAuditEntry>;
    filters: Filters;
    actions: string[];
}) {
    return (
        <>
            <Head title="Audit log · Admin" />
            <div className="space-y-4">
                <Heading
                    title="Audit log"
                    description="Every super-admin action. Append-only: nothing here can be changed or deleted."
                />
                <form
                    className="flex flex-wrap gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        const data = Object.fromEntries(
                            [...new FormData(e.currentTarget).entries()].filter(
                                ([, v]) => v !== '',
                            ),
                        );
                        router.get(auditLog.url(), data, {
                            preserveState: true,
                        });
                    }}
                >
                    <input
                        name="admin"
                        defaultValue={filters.admin}
                        placeholder="Admin email"
                        aria-label="Admin email"
                        className={inputClass}
                    />
                    <select
                        name="action"
                        defaultValue={filters.action}
                        aria-label="Action"
                        className={inputClass}
                    >
                        <option value="">All actions</option>
                        {actions.map((a) => (
                            <option key={a} value={a}>
                                {a}
                            </option>
                        ))}
                    </select>
                    <select
                        name="subject_type"
                        defaultValue={filters.subject_type}
                        aria-label="Subject type"
                        className={inputClass}
                    >
                        <option value="">Any subject</option>
                        <option value="user">User</option>
                        <option value="workspace">Workspace</option>
                        <option value="post">Post</option>
                    </select>
                    <input
                        name="subject_id"
                        type="number"
                        defaultValue={filters.subject_id ?? ''}
                        placeholder="Subject ID"
                        aria-label="Subject ID"
                        className={`${inputClass} w-32`}
                    />
                    <button
                        type="submit"
                        className="h-9 rounded-md border px-4 text-sm font-medium"
                    >
                        Filter
                    </button>
                </form>
                <div className="rounded-lg border p-3">
                    <AuditTable entries={logs.data} />
                </div>
                <Pager page={logs} />
            </div>
        </>
    );
}
