import { expect, test } from '@jest/globals';
import { readDirectoryAuthors, readDirectoryTotal } from '../records';

const author = { id: '7', name: 'Printed 李 name', slug: '%E6%9D%8E-author' };

test('admits the minimal public row without changing its stored slug or requiring private fields', () => {
    expect(readDirectoryAuthors([{ ...author, public_item_count: '12' }])).toEqual([
        {
            id: 7,
            name: author.name,
            slug: author.slug,
            photo_url: '',
            network_user_avatar: '',
            bio: '',
            entity_type: '',
            works: null,
        },
    ]);
});

test.each([undefined, null, false])(
    'preserves an absent native full avatar (%s) and the thumbnail fallback',
    (photo) => {
        const [row] = readDirectoryAuthors([
            {
                ...author,
                photo_url: photo,
                network_user_avatar: 'https://example.invalid/avatar.jpg',
                bio: '<p>A formatted <em>biography</em>.</p>',
                entity_type: 'organization',
                internal_metadata: 'unconsumed',
            },
        ]);
        expect(row).toEqual({
            id: 7,
            name: author.name,
            slug: author.slug,
            photo_url: '',
            network_user_avatar: 'https://example.invalid/avatar.jpg',
            bio: '<p>A formatted <em>biography</em>.</p>',
            entity_type: 'organization',
            works: null,
        });
    },
);

test.each([
    [12, 12],
    [0, 0],
    [-1, null],
    ['12', null],
    [undefined, null],
])('reads a number of works (%s) as %s', (works, read) => {
    expect(readDirectoryAuthors([{ ...author, works }])[0]?.works).toBe(read);
});

test.each([
    { label: 'non-text bio', fields: { bio: {} } },
    { label: 'non-text entity type', fields: { entity_type: false } },
    { label: 'unsafe thumbnail protocol', fields: { network_user_avatar: 'javascript:invalid' } },
    { label: 'non-text thumbnail', fields: { network_user_avatar: {} } },
    { label: 'invalid full photo', fields: { photo_url: 'not a URL' } },
])('rejects $label with a fixed error', ({ fields }) => {
    expect(() => readDirectoryAuthors([{ ...author, ...fields }])).toThrow(
        'Invalid author directory response.',
    );
});

test('requires one unique bounded directory page', () => {
    const page = Array.from({ length: 24 }, (_, index) => ({ ...author, id: index + 1 }));
    expect(readDirectoryAuthors(page)).toHaveLength(24);
    for (const invalid of [null, {}, new Array(1), [author, { ...author, id: 7 }]]) {
        expect(() => readDirectoryAuthors(invalid)).toThrow('Invalid author directory response.');
    }
    expect(() => readDirectoryAuthors([...page, { ...author, id: 25 }])).toThrow(
        'Invalid author directory response.',
    );
    expect(readDirectoryAuthors([])).toEqual([]);
});

test('does not turn an oversized SEO seed into a complete directory page', () => {
    const seed = Array.from({ length: 100 }, (_, index) => ({ ...author, id: index + 1 }));
    expect(() => readDirectoryAuthors(seed)).toThrow('Invalid author directory response.');
});

test('preserves optional text without inventing an entity-type enum', () => {
    expect(
        readDirectoryAuthors([{ ...author, bio: null, entity_type: 'other stored type' }])[0],
    ).toMatchObject({
        bio: '',
        entity_type: 'other stored type',
    });
});

test('requires canonical totals large enough for the admitted rows', () => {
    expect(readDirectoryTotal('0', 0)).toBe(0);
    expect(readDirectoryTotal('50', 2)).toBe(50);
    expect(readDirectoryTotal(String(Number.MAX_SAFE_INTEGER), 2)).toBe(Number.MAX_SAFE_INTEGER);
    expect(() => readDirectoryTotal('1', 2)).toThrow('Invalid author directory response.');
});

test.each([
    undefined,
    null,
    1,
    '',
    '-1',
    '01',
    '1.5',
    '1e3',
    ' 2',
    'NaN',
    String(Number.MAX_SAFE_INTEGER + 1),
])('rejects a malformed or unsafe pagination header %#', (value) =>
    expect(() => readDirectoryTotal(value, 2)).toThrow('Invalid author directory response.'),
);
