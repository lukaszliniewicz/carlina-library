import { describe, expect, it } from '@jest/globals';
import { parseCollectionPreview, selectCollectionPreview } from '../collectionPreview';

describe('collection preview parsing', () => {
    it.each([
        [undefined, undefined],
        [null, null],
        [' \t\r\n\v\f ', ' \t\r\n\v\f '],
        [null, ' \t\r\n\v\f '],
    ])('treats omitted and ASCII blank values as unrestricted', (limit, itemIds) => {
        expect(parseCollectionPreview(limit, itemIds)).toEqual({ limit: null, itemIds: null });
    });

    it('accepts bounded limits and canonicalizes item IDs', () => {
        expect(parseCollectionPreview(' 1 ', ' 9007199254740991, 2, 9007199254740991 ')).toEqual({
            limit: 1,
            itemIds: [9007199254740991, 2],
        });
        expect(parseCollectionPreview(100, Number.MAX_SAFE_INTEGER)).toEqual({
            limit: 100,
            itemIds: [Number.MAX_SAFE_INTEGER],
        });
    });

    it.each(['0', '-1', '101', '1.5', '1e2', '01', '+1', 'Infinity', 'NaN', true, [], {}, NaN, Infinity, -Infinity, 1.5])(
        'rejects invalid limit values: %p',
        value => expect(parseCollectionPreview(value)).toBeNull(),
    );

    it.each([
        '0', '-1', '1.5', '1e3', '01', '+1', '1,,2', ',1', '1,', '\u00a01',
        '9007199254740992',
        true, [], {}, NaN, Infinity, -Infinity, 0, -1, 1.5, Number.MAX_SAFE_INTEGER + 1,
    ])('rejects malformed item ID values: %p', value => {
        expect(parseCollectionPreview(undefined, value)).toBeNull();
    });

    it('rejects an item ID input over the byte/character bound and over 100 unique IDs', () => {
        expect(parseCollectionPreview(undefined, '1'.repeat(2001))).toBeNull();
        expect(parseCollectionPreview(undefined, Array.from({ length: 101 }, (_, index) => String(index + 1)).join(','))).toBeNull();
    });

    it('rejects Unicode whitespace instead of broadening the ASCII grammar', () => {
        expect(parseCollectionPreview('\u00a01')).toBeNull();
        expect(parseCollectionPreview('1\u2028')).toBeNull();
        expect(parseCollectionPreview(undefined, '1\u2029')).toBeNull();
        expect(parseCollectionPreview(undefined, '1,\u00a02')).toBeNull();
    });
});

describe('collection preview selection', () => {
    it('preserves authorized membership order, deduplicates, intersects before limiting, and handles empty results', () => {
        expect(selectCollectionPreview(
            [5, 2, 5, 3, 1, 3],
            { limit: 2, itemIds: [3, 5, 99] },
        )).toEqual([5, 3]);
        expect(selectCollectionPreview(
            [5, 2, 5, 3, 1, 3],
            { limit: null, itemIds: [99] },
        )).toEqual([]);
    });

    it('returns every unique authorized member by default, including more than 100 members', () => {
        const ids = Array.from({ length: 101 }, (_, index) => index + 1);
        expect(selectCollectionPreview([...ids, 1], { limit: null, itemIds: null })).toEqual(ids);
    });
});
