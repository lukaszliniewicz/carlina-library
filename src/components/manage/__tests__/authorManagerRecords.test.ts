import { expect, test } from '@jest/globals';
import { readManagedAuthors } from '../authorManagerRecords';

const row = (changes: Record<string, unknown> = {}) => ({
    id: '11',
    name: '  Stored name  ',
    slug: 'native-%e6%b1%89',
    author_type: 'legacy-v9',
    entity_type: 'corporate',
    is_structured: false,
    photo_url: null,
    ...changes,
});

test('management rows preserve consumed native text and omit unconsumed profile cells', () => {
    expect(readManagedAuthors([row({ bio: 'unconsumed', aliases: false })])).toEqual([
        {
            id: 11,
            name: '  Stored name  ',
            slug: 'native-%e6%b1%89',
            author_type: 'legacy-v9',
            entity_type: 'corporate',
            is_structured: false,
            photo_url: '',
            certainty: 'printed',
        },
    ]);
});

test.each([undefined, null])(
    'missing or null entity type retains the formatter default (%s)',
    (entityType) => {
        expect(
            readManagedAuthors([
                row({
                    id: 12,
                    name: '',
                    entity_type: entityType,
                    author_type: '',
                    photo_url: false,
                    is_structured: true,
                }),
            ])[0],
        ).toEqual({
            id: 12,
            name: '',
            slug: 'native-%e6%b1%89',
            author_type: '',
            entity_type: 'person',
            photo_url: '',
            is_structured: true,
            certainty: 'printed',
        });
    },
);

test.each([
    { id: '01' },
    { id: ' 11' },
    { id: 0 },
    { id: -1 },
    { id: 1.2 },
    { id: true },
    { id: Number.MAX_SAFE_INTEGER + 1 },
    { name: null },
    { name: 0 },
    { slug: '' },
    { slug: null },
    { slug: 0 },
    { author_type: null },
    { author_type: {} },
    { is_structured: '0' },
    { is_structured: 0 },
    { is_structured: null },
    { entity_type: false },
    { entity_type: 0 },
    { photo_url: true },
    { photo_url: {} },
    { photo_url: 'javascript:bad' },
    { photo_url: 'https://user:pass@example.invalid/avatar' },
])('malformed consumed fields reject the complete management page: %j', (patch) => {
    expect(() => readManagedAuthors([row({ id: 12 }), row(patch)])).toThrow();
});

test('editor-only fields and the always-emitted photo cell must be observed', () => {
    for (const key of ['name', 'slug', 'author_type', 'is_structured', 'photo_url']) {
        const record: Record<string, unknown> = row();
        delete record[key];
        expect(() => readManagedAuthors([record])).toThrow();
    }
});

test('pages are bounded, dense and unique after canonical ID admission', () => {
    expect(readManagedAuthors([])).toEqual([]);
    expect(
        readManagedAuthors(Array.from({ length: 100 }, (_, id) => row({ id: id + 1 }))),
    ).toHaveLength(100);
    for (const value of [
        null,
        {},
        new Array<unknown>(1),
        [row(), row({ id: 11 })],
        Array.from({ length: 101 }, (_, id) => row({ id: id + 1 })),
    ])
        expect(() => readManagedAuthors(value)).toThrow();
});
