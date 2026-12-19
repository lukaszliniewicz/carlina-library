/**
 * The Translations tab's views as search parameters on Manage's own address
 * (anatomy 7.2): `&language=pl` the start, `&filter=&kind=&q=&page=` the queue,
 * `&ref=item.12` an item, `&view=history` its earlier versions (with `&version=`
 * for one of them) and `&view=people` who holds a role. Pure: no imports but types and the
 * ref pattern, which reviewCalls.ts owns so that Node can load it without a bundler.
 */
import { REF } from './reviewCalls';
import type { ReviewFilter } from './reviewTypes';

const FILTERS: readonly ReviewFilter[] = [
    'all',
    'to_review',
    'source_changed',
    'has_draft',
    'submitted',
    'suggestions',
    'reviewed',
    'missing',
];

/** Where an item was opened from, so its back link and its `next` keep that queue. */
export interface QueuePlace {
    kind: string | null;
    filter: ReviewFilter | null;
    q: string;
    page: number;
}

export type ReviewView =
    | { name: 'start'; language: string | null }
    | ({ name: 'queue'; language: string | null } & QueuePlace)
    | ({ name: 'item'; language: string | null; ref: string } & QueuePlace)
    | ({
          name: 'history';
          language: string | null;
          ref: string;
          version: number | null;
      } & QueuePlace)
    | { name: 'people'; language: string | null; page: number };

/** Every key this tab owns on Manage's address. */
export const REVIEW_KEYS = ['language', 'kind', 'filter', 'q', 'page', 'ref', 'view', 'version'];

const KIND = /^[a-z][a-z0-9_]{0,31}$/;
const LANGUAGE = /^[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$/;

const positive = (value: string | null): number | null => {
    if (!value || !/^[1-9][0-9]{0,8}$/.test(value)) return null;
    return Number(value);
};

/** The view the address names; anything malformed is left out, never guessed. */
export function readView(params: URLSearchParams): ReviewView {
    const languageValue = params.get('language');
    const language = languageValue && LANGUAGE.test(languageValue) ? languageValue : null;
    const kindValue = params.get('kind');
    const filterValue = params.get('filter');
    const place: QueuePlace = {
        kind: kindValue && KIND.test(kindValue) ? kindValue : null,
        filter: FILTERS.includes(filterValue as ReviewFilter)
            ? (filterValue as ReviewFilter)
            : null,
        q: (params.get('q') || '').slice(0, 100),
        page: positive(params.get('page')) ?? 1,
    };
    const refValue = params.get('ref');
    const ref = refValue && REF.test(refValue) ? refValue : null;
    const view = params.get('view');
    if (view === 'people') return { name: 'people', language, page: place.page };
    if (ref && view === 'history')
        return {
            name: 'history',
            language,
            ref,
            version: positive(params.get('version')),
            ...place,
        };
    if (ref) return { name: 'item', language, ref, ...place };
    const queue =
        place.kind !== null || place.filter !== null || place.q !== '' || params.has('page');
    return queue ? { name: 'queue', language, ...place } : { name: 'start', language };
}

/**
 * The address for a view: Manage's other parameters kept (the tab among them), this
 * tab's own replaced. Empty and default values are left out.
 */
export function viewParams(view: ReviewView, current: URLSearchParams): URLSearchParams {
    const next = new URLSearchParams(current);
    for (const key of REVIEW_KEYS) next.delete(key);
    next.set('tab', 'translations');
    const set = (key: string, value: string | number | null | undefined) => {
        if (value !== null && value !== undefined && value !== '') next.set(key, String(value));
    };
    set('language', view.language);
    if (view.name === 'people') {
        set('view', 'people');
        if (view.page > 1) set('page', view.page);
        return next;
    }
    if (view.name === 'start') return next;
    set('kind', view.kind);
    set('filter', view.filter);
    set('q', view.q);
    if (view.name === 'queue') {
        // The queue keeps its page, and a bare queue says so with its filter.
        if (view.page > 1) set('page', view.page);
        if (view.kind === null && view.filter === null && view.q === '') set('filter', 'all');
        return next;
    }
    if (view.page > 1) set('page', view.page);
    set('ref', view.ref);
    if (view.name === 'history') {
        set('view', 'history');
        set('version', view.version);
    }
    return next;
}

/** The queue an item or its versions were opened from. */
export function placeOf(view: ReviewView): QueuePlace {
    if (view.name === 'queue' || view.name === 'item' || view.name === 'history')
        return { kind: view.kind, filter: view.filter, q: view.q, page: view.page };
    return { kind: null, filter: null, q: '', page: 1 };
}

/** Whether an item was opened from a queue (else from nowhere in particular). */
export function fromQueue(place: QueuePlace): boolean {
    return place.kind !== null || place.filter !== null || place.q !== '';
}
