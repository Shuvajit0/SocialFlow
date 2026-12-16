/**
 * JSON POST with Laravel's CSRF cookie, for endpoints that answer with status
 * codes Inertia visits can't show (409 Conflict).
 */
export type JsonResult = {
    status: number;
    message: string | null;
    errors: Record<string, string>;
    /** The whole parsed JSON body (null when empty or not JSON). */
    body: unknown;
};

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

export async function postJson(
    url: string,
    body: Record<string, unknown>,
): Promise<JsonResult> {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify(body),
    });

    let json: { message?: string; errors?: Record<string, string[]> } = {};
    let parsed: unknown = null;

    try {
        parsed = await response.json();
        json = (parsed ?? {}) as typeof json;
    } catch {
        // Empty or non-JSON body.
    }

    return {
        status: response.status,
        message: json.message ?? null,
        errors: Object.fromEntries(
            Object.entries(json.errors ?? {}).map(([k, v]) => [k, v[0]]),
        ),
        body: parsed,
    };
}
