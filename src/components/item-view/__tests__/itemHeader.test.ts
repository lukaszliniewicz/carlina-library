import { describe, expect, test } from '@jest/globals';
import { readItemHeader } from '../itemHeader';

const credit = {
    id: '7',
    name: 'Canonical name',
    display_name: 'Printed credit',
    role: 'editor',
    slug: 'one/name',
    permalink: '',
    bio: '<p>Server-sanitized biography.</p>',
    photo_url: '/current-photo?reference=synthetic%2Bvalue',
};
const sibling = {
    id: 12,
    title: 'Current sibling edition',
    slug: 'one/edition',
    language_label: 'French',
    language_code: 'fr',
    permalink: '',
};
const item = (fields: Record<string, unknown> = {}) => ({
    id: 9,
    title: 'Current item',
    is_recommendation: false,
    is_unlisted: false,
    authors_full: [],
    sibling_translations: [],
    ...fields,
});

describe('current item header projection', () => {
    test('preserves ordered relationship credits, repeated roles, biography and encoded local targets', () => {
        const result = readItemHeader(
            item({
                authors_full: [credit, { ...credit, id: 7, role: 'author', display_name: '' }],
                item_author: { unused_compatibility_value: true },
                sibling_translations: [sibling],
            }),
        );
        expect(result.credits).toEqual([
            {
                id: 7,
                name: 'Printed credit',
                role: 'editor',
                target: '/author/one%2fname',
                bio: credit.bio,
                photoUrl: credit.photo_url,
            },
            {
                id: 7,
                name: 'Canonical name',
                role: 'author',
                target: '/author/one%2fname',
                bio: credit.bio,
                photoUrl: credit.photo_url,
            },
        ]);
        expect(result.editions).toEqual([
            {
                id: 12,
                title: sibling.title,
                label: 'French',
                language: 'fr',
                target: '/item/one%2fedition',
            },
        ]);
        expect(result.fallbackCredit).toBe('');
        // A slug WordPress stored percent-encoded is linked as its permalink, not encoded again.
        const stored = readItemHeader(
            item({
                authors_full: [{ ...credit, slug: '%e5%90%8d' }],
                sibling_translations: [{ ...sibling, slug: '%e8%87%aa%e7%94%b1' }],
            }),
        );
        expect(stored.credits[0]?.target).toBe('/author/%e5%90%8d');
        expect(stored.editions[0]?.target).toBe('/item/%e8%87%aa%e7%94%b1');
    });

    test('keeps exact emitted URLs and accepts nullable public fields and native provider absence', () => {
        const permalink = 'https://example.test/books/author/name?value=synthetic%2Bvalue';
        const result = readItemHeader(
            item({
                authors_full: [
                    {
                        ...credit,
                        permalink,
                        slug: { unconsumed: true },
                        bio: null,
                        photo_url: false,
                    },
                ],
                sibling_translations: [{ ...sibling, permalink: '/books/item/current?lang=fr' }],
            }),
        );
        expect(result.credits[0]).toMatchObject({ target: permalink, bio: '', photoUrl: null });
        expect(result.editions[0]?.target).toBe('/books/item/current?lang=fr');
        expect(readItemHeader(item({ item_author: null })).fallbackCredit).toBe('');
        expect(readItemHeader(item({ item_author: 'Stored display credit' })).fallbackCredit).toBe(
            'Stored display credit',
        );
    });

    test('omits unsafe links/images without guessing an alternative target from their slug', () => {
        const result = readItemHeader(
            item({
                authors_full: [
                    {
                        ...credit,
                        permalink: 'javascript:invalid()',
                        photo_url: 'data:text/html,invalid',
                    },
                ],
                sibling_translations: [
                    { ...sibling, permalink: 'https://name:password@example.test/invalid' },
                ],
            }),
        );
        expect(result.credits[0]).toMatchObject({
            name: 'Printed credit',
            target: null,
            photoUrl: null,
        });
        expect(result.editions[0]?.target).toBeNull();
    });

    test('copies consumed data and does not keep raw provider, ownership or compatibility aliases', () => {
        const row = { ...credit, network_user_id: 99, author_role: 'translator' };
        const edition = { ...sibling };
        const result = readItemHeader(
            item({ authors_full: [row], sibling_translations: [edition] }),
        );
        row.display_name = 'Later mutation';
        edition.title = 'Later sibling';
        expect(result.credits[0]?.name).toBe('Printed credit');
        expect(result.editions[0]?.title).toBe('Current sibling edition');
        expect(result.credits[0]).not.toHaveProperty('network_user_id');
        expect(result.credits[0]).not.toHaveProperty('author_role');
    });

    test('retains all current siblings without inventing a descriptor limit or a sort order', () => {
        const rows = Array.from({ length: 70 }, (_, index) => ({ ...sibling, id: 80 - index }));
        expect(
            readItemHeader(item({ sibling_translations: rows })).editions.map((row) => row.id),
        ).toEqual(rows.map((row) => row.id));
    });

    test.each([0, '1', 'false', null, {}])('rejects a nonnative presentation flag %p', (value) => {
        expect(() => readItemHeader(item({ is_recommendation: value }))).toThrow();
        expect(() => readItemHeader(item({ is_unlisted: value }))).toThrow();
    });

    test.each([
        { authors_full: {} },
        { authors_full: null },
        { authors_full: [{ ...credit, id: '07' }] },
        { authors_full: [{ ...credit, id: 0 }] },
        { authors_full: [{ ...credit, name: {} }] },
        { authors_full: [{ ...credit, role: [] }] },
        { authors_full: [{ ...credit, bio: {} }] },
        { authors_full: [{ ...credit, photo_url: {} }] },
        { sibling_translations: {} },
        { sibling_translations: [{ ...sibling, id: '12' }] },
        { sibling_translations: [{ ...sibling, id: 9 }] },
        { sibling_translations: [sibling, sibling] },
        { sibling_translations: [{ ...sibling, language_label: {} }] },
        { title: {} },
        { item_author: [] },
    ])('rejects malformed consumed fields without a partial model: %p', (fields) => {
        expect(() => readItemHeader(item(fields))).toThrow();
    });
});

describe('community and editorial attribution', () => {
    test('keeps a community submitter distinct from bibliographic credits and tolerates absent reason/avatar', () => {
        const result = readItemHeader(
            item({
                is_recommendation: true,
                submission_reason: null,
                submitter: {
                    id: 33,
                    name: 'Community recommender',
                    avatar_url: false,
                    profile_url: '/members/33/',
                },
                authors_full: [credit],
            }),
        );
        expect(result.reason).toBe('');
        expect(result.submitter).toEqual({
            name: 'Community recommender',
            avatarUrl: null,
            profileUrl: '/members/33/',
        });
        expect(result.credits[0]?.name).toBe('Printed credit');
    });

    test('does not inspect or retain unused personal attribution on editorial and ordinary items', () => {
        const personal = { submission_reason: {}, submitter: { name: {}, avatar_url: {} } };
        const ordinary = readItemHeader(item(personal));
        const editorial = readItemHeader(
            item({
                ...personal,
                is_recommendation: true,
                recommendation_kind: 'editorial',
                recommendation: { kind: 'editorial', provider_name: 'Public institute' },
            }),
        );
        for (const result of [ordinary, editorial]) {
            expect(result.reason).toBe('');
            expect(result.submitter).toBeNull();
        }
        expect(editorial.editorial?.provider_name).toBe('Public institute');
    });

    test.each([
        { submitter: [] },
        { submitter: { name: {} } },
        { submitter: { name: 'Recommender', avatar_url: {} } },
        { submission_reason: [] },
        { recommendation_kind: 'editorial' },
        {
            recommendation_kind: 'editorial',
            recommendation: { kind: 'editorial', provider_name: {} },
        },
    ])(
        'refuses malformed consumed attribution rather than entering a different attribution branch',
        (fields) => {
            expect(() => readItemHeader(item({ is_recommendation: true, ...fields }))).toThrow();
        },
    );
});
