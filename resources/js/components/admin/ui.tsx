import { Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import type { AdminAuditEntry, Paginated } from '@/types/admin';

export function formatDate(iso: string | null | undefined): string {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleString('en-US', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

export function Section({
    title,
    actions,
    children,
}: {
    title: string;
    actions?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className="space-y-3 rounded-lg border p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-base font-semibold">{title}</h2>
                {actions && (
                    <div className="flex flex-wrap gap-2">{actions}</div>
                )}
            </div>
            {children}
        </section>
    );
}

export function Pill({
    children,
    tone = 'neutral',
}: {
    children: ReactNode;
    tone?: 'neutral' | 'green' | 'red' | 'amber' | 'blue';
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded px-1.5 py-0.5 text-xs font-medium',
                tone === 'neutral' && 'bg-muted text-muted-foreground',
                tone === 'green' &&
                    'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200',
                tone === 'red' &&
                    'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200',
                tone === 'amber' &&
                    'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
                tone === 'blue' &&
                    'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-200',
            )}
        >
            {children}
        </span>
    );
}

export function Pager<T>({ page }: { page: Paginated<T> }) {
    if (page.last_page <= 1) {
        return null;
    }

    return (
        <div className="flex items-center justify-between text-sm">
            <span className="text-muted-foreground">
                Page {page.current_page} of {page.last_page} · {page.total}{' '}
                total
            </span>
            <span className="flex gap-2">
                {page.prev_page_url && (
                    <Link
                        href={page.prev_page_url}
                        className="rounded border px-3 py-1"
                    >
                        Previous
                    </Link>
                )}
                {page.next_page_url && (
                    <Link
                        href={page.next_page_url}
                        className="rounded border px-3 py-1"
                    >
                        Next
                    </Link>
                )}
            </span>
        </div>
    );
}

export function AuditTable({ entries }: { entries: AdminAuditEntry[] }) {
    if (entries.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                No admin actions yet.
            </p>
        );
    }

    return (
        <div className="overflow-x-auto">
            <table
                className="w-full text-left text-sm"
                data-testid="audit-table"
            >
                <thead className="text-xs text-muted-foreground uppercase">
                    <tr>
                        <th className="py-2 pr-3">When</th>
                        <th className="py-2 pr-3">Admin</th>
                        <th className="py-2 pr-3">Action</th>
                        <th className="py-2 pr-3">Subject</th>
                        <th className="py-2 pr-3">Reason</th>
                        <th className="py-2 pr-3">Details</th>
                        <th className="py-2">IP</th>
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {entries.map((e) => (
                        <tr key={e.id} data-testid="audit-row">
                            <td className="py-2 pr-3 whitespace-nowrap">
                                {formatDate(e.created_at)}
                            </td>
                            <td className="py-2 pr-3">{e.admin_email}</td>
                            <td className="py-2 pr-3 font-mono text-xs">
                                {e.action}
                            </td>
                            <td className="py-2 pr-3">
                                {e.subject_label ??
                                    (e.subject_type
                                        ? `${e.subject_type} #${e.subject_id}`
                                        : '—')}
                            </td>
                            <td className="max-w-xs py-2 pr-3 break-words">
                                {e.reason}
                            </td>
                            <td className="max-w-xs py-2 pr-3 font-mono text-xs break-all text-muted-foreground">
                                {e.metadata ? JSON.stringify(e.metadata) : ''}
                            </td>
                            <td className="py-2 font-mono text-xs">{e.ip}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export function SearchBox({
    action,
    q,
    placeholder,
}: {
    action: string;
    q: string;
    placeholder: string;
}) {
    return (
        <form
            className="flex gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                const value = new FormData(e.currentTarget).get('q');
                router.get(
                    action,
                    { q: typeof value === 'string' ? value : '' },
                    { preserveState: true },
                );
            }}
        >
            <input
                type="search"
                name="q"
                defaultValue={q}
                placeholder={placeholder}
                aria-label="Search"
                data-testid="admin-search"
                className="h-9 w-full max-w-md rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
            />
            <button
                type="submit"
                className="h-9 rounded-md border px-4 text-sm font-medium"
            >
                Search
            </button>
        </form>
    );
}
