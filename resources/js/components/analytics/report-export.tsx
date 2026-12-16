import { router } from '@inertiajs/react';
import { Download, FileSpreadsheet, FileText, Loader2 } from 'lucide-react';
import { useState } from 'react';
import ReportController from '@/actions/App/Http/Controllers/Reports/ReportController';
import ReportExportController from '@/actions/App/Http/Controllers/Reports/ReportExportController';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

export type RecentReport = {
    id: number;
    kind: 'manual' | 'scheduled';
    status: 'pending' | 'ready' | 'failed';
    label: string;
    created_at: string | null;
    download_url: string | null;
};

type Filters = { range: number; channel: number | null };

const query = (filters: Filters) => ({
    range: filters.range,
    ...(filters.channel ? { channel: filters.channel } : {}),
});

/**
 * "Export": the dashboard's posts as CSV (a plain download of the current
 * filters), or a PDF report generated on the queue (notified when ready).
 */
export function ReportExportMenu({ filters }: { filters: Filters }) {
    const [generating, setGenerating] = useState(false);

    const generatePdf = () => {
        router.post(ReportController.store.url(), query(filters), {
            preserveScroll: true,
            onStart: () => setGenerating(true),
            onFinish: () => setGenerating(false),
        });
    };

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" data-testid="export-menu">
                    {generating ? (
                        <Loader2 className="size-4 animate-spin" />
                    ) : (
                        <Download className="size-4" />
                    )}
                    Export
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuItem asChild>
                    <a
                        href={ReportExportController.csv.url({
                            query: query(filters),
                        })}
                        download
                        data-testid="export-csv"
                    >
                        <FileSpreadsheet className="size-4" />
                        Download CSV (posts)
                    </a>
                </DropdownMenuItem>
                <DropdownMenuItem
                    onSelect={generatePdf}
                    disabled={generating}
                    data-testid="export-pdf"
                >
                    <FileText className="size-4" />
                    Generate PDF report
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

const STATUS: Record<RecentReport['status'], string> = {
    pending: 'Generating…',
    ready: 'Ready',
    failed: 'Failed',
};

export function RecentReports({ reports }: { reports: RecentReport[] }) {
    if (reports.length === 0) {
        return null;
    }

    return (
        <Card data-testid="recent-reports">
            <CardHeader>
                <CardTitle className="text-base">PDF reports</CardTitle>
                <CardDescription>
                    Download links work for 7 days.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <ul className="divide-y">
                    {reports.map((r) => (
                        <li
                            key={r.id}
                            className="flex items-center justify-between gap-3 py-2 first:pt-0 last:pb-0"
                        >
                            <div className="min-w-0">
                                <div className="text-sm">{r.label}</div>
                                <div className="text-xs text-muted-foreground">
                                    {r.kind === 'scheduled'
                                        ? 'Scheduled'
                                        : 'Requested by you'}{' '}
                                    · {STATUS[r.status]}
                                </div>
                            </div>
                            {r.download_url && (
                                <Button asChild size="sm" variant="outline">
                                    <a
                                        href={r.download_url}
                                        data-testid="report-download"
                                    >
                                        <Download className="size-4" />
                                        PDF
                                    </a>
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            </CardContent>
        </Card>
    );
}
