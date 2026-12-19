/** Keep an emitted URL intact; never reconstruct one from a provider locator. */
export function readMediaDeliveryUrl(value: unknown): string | null {
    if (value === null || value === undefined || value === false) return null;
    if (typeof value !== 'string') throw new Error('Invalid media delivery URL.');
    if (['', '0', 'null', 'undefined', 'false'].includes(value.trim().toLowerCase())) return null;
    try {
        const url = new URL(value, window.location.origin);
        return ['http:', 'https:'].includes(url.protocol) && !url.username && !url.password
            ? value
            : null;
    } catch {
        return null;
    }
}
