import extractUrlsWithIndices from 'twitter-text/dist/esm/extractUrlsWithIndices';

/** X shows at most this many characters of a link before the ellipsis. */
export const X_DISPLAY_URL_LENGTH = 23;

/**
 * A link as X displays it: no scheme, no "www.", cut to 23 characters + "…".
 */
export function xDisplayUrl(url: string): string {
    const bare = url.replace(/^https?:\/\//i, '').replace(/^www\./i, '');

    return bare.length > X_DISPLAY_URL_LENGTH
        ? `${bare.slice(0, X_DISPLAY_URL_LENGTH)}…`
        : bare;
}

export type TextSegment = { text: string; url: boolean };

/**
 * Splits text into plain and URL parts, using X's own URL detection.
 * twitter-text indices count UTF-16 code units, like String#slice.
 */
export function xUrlSegments(text: string): TextSegment[] {
    const segments: TextSegment[] = [];
    let cursor = 0;

    for (const { url, indices } of extractUrlsWithIndices(text)) {
        const [start, end] = indices;

        if (start > cursor) {
            segments.push({ text: text.slice(cursor, start), url: false });
        }

        segments.push({ text: url, url: true });
        cursor = end;
    }

    if (cursor < text.length) {
        segments.push({ text: text.slice(cursor), url: false });
    }

    return segments;
}
