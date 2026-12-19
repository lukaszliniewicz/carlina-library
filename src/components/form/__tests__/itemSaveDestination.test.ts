import { describe, expect, it } from '@jest/globals';
import { readCollectionSaveDestination } from '../itemSaveDestination';

const origin = 'https://example.test';
const local = '/site/books/collection/circle/';

describe('saved collection destination', () => {
    it.each([4, '4'])('uses the authorized group URL for collection identity %s', (id) => {
        expect(
            readCollectionSaveDestination(
                { id, permalink: local, group_library_url: `${origin}/site/community/circle/` },
                4,
                origin,
            ),
        ).toEqual({ href: `${origin}/site/community/circle/`, kind: 'group' });
    });
    it.each([
        undefined,
        null,
        false,
        {},
        '',
        'https://other.test/groups/circle/',
        '//other.test/groups/circle/',
        'javascript:history.back()',
        'https://user:password@example.test/groups/',
        'https://example.test:444/groups/',
        ' https://example.test/groups/',
        'https://example.test/\u0001groups/',
        'https://example.test/\\groups/',
        'https://example.test/' + 'a'.repeat(2048),
    ])('falls back to the canonical collection on unavailable host navigation: %s', (url) => {
        expect(
            readCollectionSaveDestination(
                { id: 4, permalink: local, group_library_url: url },
                4,
                origin,
            ),
        ).toEqual({ href: origin + local, kind: 'collection' });
    });
    it.each([
        null,
        [],
        {},
        { id: 5 },
        { id: '4x' },
        { id: '04' },
        { id: 4, permalink: 'https://other.test/' },
    ])('rejects mismatched or unusable collection metadata: %s', (value) =>
        expect(readCollectionSaveDestination(value, 4, origin)).toBeNull(),
    );
    it.each([0, -1, Number.NaN, Number.MAX_SAFE_INTEGER + 1])(
        'rejects invalid targets: %s',
        (id) => {
            expect(readCollectionSaveDestination({ id, permalink: local }, id, origin)).toBeNull();
        },
    );
});
