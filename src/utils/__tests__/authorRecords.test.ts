import { describe, expect, it } from '@jest/globals';
import { readAuthorSearchResult, readAuthorSearchResults } from '../authorRecords';
import { readImportedAuthor } from '../importedAuthor';
import { authorReply, authorRow } from '../../components/modals/test-fixtures/bookLookupFixtures';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing authorRecords fixture value.');
    return value;
}

describe('author result admission', () => {
    it.each([undefined, null, ''])(
        'admits canonical IDs and a public projection without a known profile type %#',
        async (authorType) => {
            const row = {
                ...authorRow('Doe, 李 & Co.'),
                author_type: authorType,
                photo_url: false,
            };
            const author = readAuthorSearchResult(row);
            expect(author).toEqual({
                id: 11,
                name: 'Doe, 李 & Co.',
                slug: 'author-11',
                photo_url: '',
                network_user_name: '',
            });
            expect(author).not.toHaveProperty('author_type');
            const bookAuthor = await readImportedAuthor(authorReply([row]), row.name);
            expect(bookAuthor).toMatchObject({
                id: 11,
                name: row.name,
                role: 'Author',
                photo_url: '',
            });
            expect(bookAuthor).not.toHaveProperty('type');
        },
    );

    it('copies admitted fields, retaining literal names and supported optional presentation', () => {
        const row = {
            ...authorRow('<Literal> Author', 17),
            author_type: 'network',
            photo_url: 'https://example.invalid/avatar.jpg',
            network_user_name: 'A network account',
            private_field: 'Never projected',
        };
        const author = required(readAuthorSearchResults([row], 10)[0]);
        expect(author).not.toBe(row);
        expect(author).toMatchObject({
            id: 17,
            author_type: 'network',
            network_user_name: row.network_user_name,
        });
        expect(author).not.toHaveProperty('private_field');
        expect(author.name).toBe('<Literal> Author');
    });

    it.each([
        null,
        [],
        {},
        { ...authorRow(), id: 0 },
        { ...authorRow(), id: -1 },
        { ...authorRow(), id: '011' },
        { ...authorRow(), id: '11x' },
        { ...authorRow(), id: ' 11' },
        { ...authorRow(), id: '11\n' },
        { ...authorRow(), id: Number.MAX_SAFE_INTEGER + 1 },
        { ...authorRow(), name: '' },
        { ...authorRow(), name: null },
        { ...authorRow(), name: ' ' },
        { ...authorRow(), slug: null },
        { ...authorRow(), author_type: 'unknown' },
        { ...authorRow(), network_user_name: {} },
        { ...authorRow(), photo_url: {} },
        { ...authorRow(), photo_url: 'javascript:bad()' },
        { ...authorRow(), photo_url: 'https://user:password@example.invalid/photo' },
    ])('refuses malformed required identity or unsafe presentation %#', (value) => {
        expect(() => readAuthorSearchResult(value)).toThrow();
    });

    it.each([null, {}, new Array(1), [authorRow(), authorRow()], new Array(11).fill(authorRow())])(
        'refuses malformed, duplicate or oversized pages without partial admission %#',
        (value) => expect(() => readAuthorSearchResults(value, 10)).toThrow(),
    );
    it('accepts an empty page without treating it as an identity proof', () => {
        expect(readAuthorSearchResults([], 10)).toEqual([]);
    });
});
