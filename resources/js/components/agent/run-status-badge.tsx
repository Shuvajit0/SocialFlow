import { Badge } from '@/components/ui/badge';
import type { AgentRunSummary } from '@/types/agent';

const STYLES: Record<AgentRunSummary['status'], string> = {
    queued: 'bg-muted text-muted-foreground',
    running: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-200',
    completed:
        'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
    failed: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200',
    paused: 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200',
    cancelled: 'bg-muted text-muted-foreground',
};

export function RunStatusBadge({ run }: { run: AgentRunSummary }) {
    return (
        <Badge
            variant="outline"
            className={`border-transparent ${STYLES[run.status]}`}
            data-testid="agent-run-status"
        >
            {run.status_label}
        </Badge>
    );
}
