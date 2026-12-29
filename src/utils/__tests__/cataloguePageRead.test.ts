import { expect, it, jest } from '@jest/globals';
import {
    readCatalogueFacetsSeed,
    readCataloguePage,
    readCataloguePageSeed,
    readHighlightsSeed,
} from '../cataloguePageRead';

const headers = (total: string | null = '1', pages: string | null = '1') => ({
    get: (name: string) =>
        name === 'X-WP-Total' ? total : name === 'X-WP-TotalPages' ? pages : null,
});
const item = { id: 7, title: 'Current book', resource_languages: ['en'] };
const now = 1790000000;
const seed = {
    seed_version: 2,
    page: 1,
    pages: 1,
    total: 1,
    lang: 'en',
    items: [item],
    fresh_until: now + 60,
};

it('retains opaque action/media data without asserting a complete item DTO', () => {
    const row = { ...item, opaque_action_context: { version: 'retained' } };
    const result = readCataloguePage([row], headers());
    expect(result).toEqual({ items: [{ id: 7, value: row }], pages: 1, total: 1 });
});
it('accepts the native zero-page empty result and normalizes only its pagination display', () => {
    expect(readCataloguePage([], headers('0', '0'))).toEqual({ items: [], pages: 1, total: 0 });
    expect(readCataloguePage([], headers('10000000', '1000000')).pages).toBe(1000000);
});
it.each([
    null,
    {},
    { items: [] },
    [item, null],
    [item, item],
    [{ ...item, id: '7' }],
    [{ ...item, title: null }],
    [{ ...item, resource_languages: [{}] }],
    Array(11).fill(item),
])('refuses malformed pages rather than fabricating empty results: %p', (value) => {
    expect(() => readCataloguePage(value, headers())).toThrow();
});
it.each([null, '', '-1', '2rows', '1e3', '9007199254740992'])(
    'refuses invalid count headers: %p',
    (value) => {
        expect(() => readCataloguePage([], headers(value))).toThrow();
        expect(() => readCataloguePage([], headers('0', value))).toThrow();
    },
);
it('uses only the fresh bounded v2 envelope, with card admission and no legacy bare-array path', () => {
    expect(readCataloguePageSeed(seed, now)?.items[0]?.id).toBe(7);
    for (const value of [
        [item],
        { ...seed, seed_version: 1 },
        { ...seed, items: [{ ...item, description: {} }] },
        { ...seed, fresh_until: now },
        { ...seed, fresh_until: now + 7200 },
    ])
        expect(readCataloguePageSeed(value, now)).toBeNull();
});

const facets = {
    type: [{ value: 'book', count: 2 }],
    content_category: [],
    language: [{ value: 'en', count: 2 }],
    author: [{ value: '7', name: 'Ada', count: 1 }],
};
const highlights = {
    settings: { enabled: true, mode: 'carousel', limit: 8 },
    items: [],
};

it('reads the preloaded facets under the first page freshness', () => {
    expect(readCatalogueFacetsSeed({ ...seed, facets }, now)).toEqual(facets);
    expect(readCatalogueFacetsSeed({ ...seed, facets }, now + 61)).toBeNull();
    expect(readCatalogueFacetsSeed(seed, now)).toBeNull();
    expect(readCatalogueFacetsSeed({ ...seed, facets: { type: [] } }, now)).toBeNull();
    expect(readCatalogueFacetsSeed({ ...seed, facets: 'x' }, now)).toBeNull();
});

it('reads preloaded highlights under their own freshness', () => {
    const preloaded = { data: highlights, fresh_until: now + 60 };
    expect(readHighlightsSeed({ highlights: preloaded }, now)).toEqual(highlights);
    expect(
        readHighlightsSeed({ highlights: { ...preloaded, fresh_until: now - 1 } }, now),
    ).toBeNull();
    expect(
        readHighlightsSeed({ highlights: { ...preloaded, fresh_until: now + 999999 } }, now),
    ).toBeNull();
    expect(readHighlightsSeed({ highlights: { data: highlights } }, now)).toBeNull();
    expect(
        readHighlightsSeed({ highlights: { ...preloaded, data: { items: 'x' } } }, now),
    ).toBeNull();
    expect(readHighlightsSeed({}, now)).toBeNull();
    expect(readHighlightsSeed(null, now)).toBeNull();
});

it('stops using the preloads once the page is no longer new', () => {
    const preloaded = { data: highlights, fresh_until: now + 60 };
    const spy = jest.spyOn(performance, 'now');
    try {
        spy.mockReturnValue(5_000);
        expect(readCataloguePageSeed(seed, now)).not.toBeNull();
        expect(readCatalogueFacetsSeed({ ...seed, facets }, now)).toEqual(facets);
        expect(readHighlightsSeed({ highlights: preloaded }, now)).toEqual(highlights);
        spy.mockReturnValue(600_000);
        expect(readCataloguePageSeed(seed, now)).toBeNull();
        expect(readCatalogueFacetsSeed({ ...seed, facets }, now)).toBeNull();
        expect(readHighlightsSeed({ highlights: preloaded }, now)).toBeNull();
    } finally {
        spy.mockRestore();
    }
});
