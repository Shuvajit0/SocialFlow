import type { PostStatus } from '@/types/posts';

/** Badge / chip colours per post status (posts list and calendar). */
export const statusStyle: Record<PostStatus, string> = {
    draft: 'bg-muted text-muted-foreground',
    pending_approval:
        'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200',
    approved:
        'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200',
    scheduled: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200',
    publishing:
        'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
    published:
        'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200',
    partially_published:
        'bg-orange-100 text-orange-800 dark:bg-orange-950 dark:text-orange-200',
    failed: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200',
};

export const statusLabel: Record<PostStatus, string> = {
    draft: 'Draft',
    pending_approval: 'Pending approval',
    approved: 'Approved',
    scheduled: 'Scheduled',
    publishing: 'Publishing',
    published: 'Published',
    partially_published: 'Partially published',
    failed: 'Failed',
};
