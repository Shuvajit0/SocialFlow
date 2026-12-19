import type { ReactNode } from 'react';

/**
 * A legal-page table. Cells wrap between words only; the short columns
 * carry a min-width (set on their <th>), so on a phone the table is wider
 * than the screen and scrolls inside this box instead of the page. The box
 * is a labelled, focusable region so keyboard users can scroll it too.
 */
export function LegalTable({
    label,
    children,
}: {
    label: string;
    children: ReactNode;
}) {
    return (
        <div
            role="region"
            aria-label={label}
            tabIndex={0}
            data-testid="legal-table"
            className="overflow-x-auto"
        >
            <table>{children}</table>
        </div>
    );
}
