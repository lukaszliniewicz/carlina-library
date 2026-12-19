import { readCatalogueFacets, type CatalogueFacets } from '../services/catalogueFacets';
import { isCatalogueSeed, isCatalogueSeedFresh } from './catalogueNavigation';
import { readHighlightsResponse, type HighlightsResponse } from './highlightRecords';
import { readItemCardPresentation } from './itemCardPresentation';
import { isRecord } from './records';

export interface CataloguePageModel {
    readonly items: readonly { readonly id: number; readonly value: unknown }[];
    readonly pages: number;
    readonly total: number | null;
}
const invalid = (): never => {
    throw new Error('Invalid catalogue page.');
};
const rows = (value: unknown): CataloguePageModel['items'] => {
    if (!Array.isArray(value) || value.length > 10) return invalid();
    const seen = new Set<number>();
    const items: readonly unknown[] = value;
    return items.map((item) => {
        const { id } = readItemCardPresentation(item, true);
        if (seen.has(id)) return invalid();
        seen.add(id);
        return { id, value: item };
    });
};
const count = (value: string | null, minimum: number): number => {
    if (value === null || !/^(0|[1-9]\d*)$/.test(value)) return invalid();
    const result = Number(value);
    return Number.isSafeInteger(result) && result >= minimum ? result : invalid();
};

/** Current ten-item page and native count headers; malformed replies never become empty results. */
export function readCataloguePage(
    value: unknown,
    headers: Readonly<Pick<Headers, 'get'>>,
): CataloguePageModel {
    return {
        items: rows(value),
        ...readCataloguePageCounts(headers),
    };
}

/** Native catalogue pagination, including its zero-page empty result. */
export function readCataloguePageCounts(headers: Readonly<Pick<Headers, 'get'>>): {
    pages: number;
    total: number;
} {
    return {
        pages: Math.max(1, count(headers.get('X-WP-TotalPages'), 0)),
        total: count(headers.get('X-WP-Total'), 0),
    };
}

/**
 * The server's preloads describe the page as it was served. A mount long after the
 * page loaded (back from an item, say) reads again, so a change made meanwhile shows.
 */
const SEED_PAGE_AGE_MS = 120_000;
const seedIsRecent = (): boolean =>
    typeof performance === 'undefined' || performance.now() < SEED_PAGE_AGE_MS;

/** Version-two anonymous presentation only; bad/stale cached HTML falls back to a new GET. */
export function readCataloguePageSeed(value: unknown, now: number): CataloguePageModel | null {
    if (!seedIsRecent() || !isCatalogueSeed(value) || !isCatalogueSeedFresh(value, now))
        return null;
    try {
        return {
            items: rows(value.items),
            pages: value.pages,
            total: typeof value.total === 'number' ? value.total : null,
        };
    } catch {
        return null;
    }
}

/** The facets the server preloaded with the first page, under that page's freshness. */
export function readCatalogueFacetsSeed(value: unknown, now: number): CatalogueFacets | null {
    if (!seedIsRecent() || !isCatalogueSeed(value) || !isCatalogueSeedFresh(value, now))
        return null;
    try {
        return readCatalogueFacets((value as { facets?: unknown }).facets);
    } catch {
        return null;
    }
}

/** The highlights the server preloaded, each under its own freshness (their covers carry expiring links). */
export function readHighlightsSeed(value: unknown, now: number): HighlightsResponse | null {
    const preloaded = isRecord(value) ? value.highlights : null;
    if (
        !seedIsRecent() ||
        !isRecord(preloaded) ||
        !Number.isSafeInteger(preloaded.fresh_until) ||
        !isCatalogueSeedFresh({ fresh_until: preloaded.fresh_until as number }, now)
    )
        return null;
    try {
        return readHighlightsResponse(preloaded.data);
    } catch {
        return null;
    }
}
