/**
 * The review list as search parameters on Manage's own address: `&review=<source>` opens
 * it, with `&filter=&q=&page=` for what it shows. Pure, so Manage can clear the keys.
 */
export const REVIEW_FILTERS = [
    'to_review',
    'other_format',
    'in_library',
    'copies',
    'check',
    'by_agent',
    'skipped',
    'drafts',
    'added',
] as const;
export type ReviewFilter = (typeof REVIEW_FILTERS)[number];

/** In place of a source: the items whose file came from one that was removed. */
export const REMOVED = 'removed';

export interface ReviewPlace {
    /** The source whose works are shown, or `removed`, which has the list of files only. */
    source: string;
    /** `files` is a list of its own: works in the Library whose file is gone or changed. */
    filter: ReviewFilter | 'files';
    q: string;
    page: number;
}

/** What this tab adds to the keys that the Translations tab has too. */
export const SOURCES_KEYS = ['review'];

const SOURCE = /^[0-9a-f-]{36}$/;

/** The list the address names, or null for the sources themselves. */
export function readPlace(params: URLSearchParams): ReviewPlace | null {
    const source = params.get('review') ?? '';
    if (source !== REMOVED && !SOURCE.test(source)) return null;
    const filter = source === REMOVED ? 'files' : (params.get('filter') as ReviewFilter | 'files');
    const page = params.get('page') ?? '';
    return {
        source,
        filter: filter === 'files' || REVIEW_FILTERS.includes(filter) ? filter : 'to_review',
        q: (params.get('q') ?? '').slice(0, 100),
        page: /^[1-9][0-9]{0,6}$/.test(page) ? Number(page) : 1,
    };
}

/** An address with that list, or without one. */
export function placeParams(before: URLSearchParams, place: ReviewPlace | null): URLSearchParams {
    const next = new URLSearchParams(before);
    for (const key of ['review', 'filter', 'q', 'page']) next.delete(key);
    if (!place) return next;
    next.set('review', place.source);
    if (place.filter !== 'to_review') next.set('filter', place.filter);
    if (place.q) next.set('q', place.q);
    if (place.page > 1) next.set('page', String(place.page));
    return next;
}
