export const cataloguePage = (value: string | null) => {
    const page = Number(value);
    return value && /^[1-9]\d*$/.test(value) && Number.isSafeInteger(page) && page <= 999999999
        ? page
        : 1;
};

/** The same links and gap markers without visiting every page in a large catalogue. */
export const cataloguePageNumbers = (total: number, current: number): number[] =>
    [...new Set([1, total, ...[-3, -2, -1, 0, 1, 2, 3].map((offset) => current + offset)])]
        .filter((page) => Number.isSafeInteger(page) && page >= 1 && page <= total)
        .sort((first, second) => first - second);

/**
 * Normalize one content language tag against known catalogue codes.
 *
 * Mirrors free_library_normalize_content_language(): an exact
 * case-insensitive match wins, otherwise the primary language subtag wins,
 * otherwise the raw input is returned so callers can detect the miss.
 * Normalizing before the first catalogue request avoids a duplicate
 * aborted fetch when the browser tag (e.g. en-US) differs in form from the
 * catalogue code (e.g. en).
 */
export const normalizeContentLanguage = (raw: unknown, knownCodes: unknown): string => {
    const value = typeof raw === 'string' ? raw.trim().replace(/_/g, '-') : '';
    const codes = Array.isArray(knownCodes)
        ? knownCodes.filter((code): code is string => typeof code === 'string' && code !== '')
        : [];
    if (value === '' || codes.length === 0) return value;
    const exact = codes.find((code) => code.toLowerCase() === value.toLowerCase());
    if (exact) return exact;
    const [primary = ''] = value.split('-');
    const base = primary.toLowerCase();
    if (base !== '') {
        const baseMatch = codes.find((code) => code.toLowerCase() === base);
        if (baseMatch) return baseMatch;
    }
    return value;
};

interface CatalogueSeed {
    seed_version?: unknown;
    items?: unknown;
    total?: unknown;
    pages?: unknown;
    page?: unknown;
    lang?: unknown;
    fresh_until?: unknown;
}

/**
 * Validate an anonymous catalogue seed envelope before consumption.
 *
 * The bootstrap payload is server-rendered HTML-adjacent data, so the client
 * treats it as untrusted: exact seed version, an items array within the
 * server page-size clamp, bounded integer page/pages/total, a short language
 * tag, and an integer freshness bound. Freshness itself is checked at
 * consumption against the client clock; anything else keeps the established
 * fetch path. This is a consumption fingerprint, not an authorization
 * decision.
 */
export const isCatalogueSeed = (
    value: unknown,
): value is CatalogueSeed & {
    items: unknown[];
    page: number;
    pages: number;
    fresh_until: number;
} => {
    if (!value || typeof value !== 'object' || Array.isArray(value)) return false;
    const seed = value as CatalogueSeed;
    if (seed.seed_version !== 2) return false;
    if (!Array.isArray(seed.items) || seed.items.length > 10) return false;
    if (
        !seed.items.every(
            (item) =>
                item &&
                typeof item === 'object' &&
                !Array.isArray(item) &&
                Number.isSafeInteger(item.id) &&
                item.id > 0 &&
                typeof item.title === 'string',
        )
    )
        return false;
    if (
        !Number.isSafeInteger(seed.page) ||
        (seed.page as number) < 1 ||
        (seed.page as number) > 999999999
    )
        return false;
    if (
        !Number.isSafeInteger(seed.pages) ||
        (seed.pages as number) < 1 ||
        (seed.pages as number) > 1000000
    )
        return false;
    if (
        seed.total !== undefined &&
        (!Number.isSafeInteger(seed.total) || (seed.total as number) < 0)
    )
        return false;
    if (
        seed.lang !== undefined &&
        (typeof seed.lang !== 'string' || (seed.lang as string).length > 35)
    )
        return false;
    if (!Number.isSafeInteger(seed.fresh_until)) return false;
    return true;
};

/**
 * Whether a validated seed may still be consumed.
 *
 * Page caches may serve the envelope long after its capability URLs
 * expired; an expired seed falls back to the existing browser fetch without
 * disabling page caching.
 */
export const isCatalogueSeedFresh = (seed: { fresh_until: number }, nowSeconds: number): boolean =>
    Number.isFinite(nowSeconds) &&
    Number.isSafeInteger(seed.fresh_until) &&
    nowSeconds < seed.fresh_until &&
    seed.fresh_until <= nowSeconds + 3660;

export const catalogueReturnPath = (value: unknown): string => {
    if (typeof value !== 'string') return '/';
    // Router-relative destinations only, never arbitrary redirects or share URLs.
    return /^\/(?:recommendations\/?|)?(?:\?[^#]*)?$/.test(value) ? value : '/';
};
