import { execFileSync } from 'node:child_process';
import { describe, expect, it } from '@jest/globals';
import { readBookImport, readBookSearchResults } from '../bookSearchResults';
import { readImportedAuthor } from '../../../utils/importedAuthor';
import {
    authorReply,
    authorRow,
    importReply,
    searchBook,
    searchReply,
} from '../test-fixtures/bookLookupFixtures';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing bookSearchResults fixture value.');
    return value;
}

describe('book metadata admission', () => {
    it('consumes real PHP producer DTOs without losing names, date precision, unknown language or zero pages', () => {
        const emitted: unknown = JSON.parse(
            execFileSync(
                'php',
                ['tests/book-provider-reliability-regression.php', '--emit-book-dto'],
                { encoding: 'utf8' },
            ),
        );
        if (
            !emitted ||
            typeof emitted !== 'object' ||
            !('search' in emitted) ||
            !('import' in emitted)
        )
            throw new Error('Missing producer DTOs.');
        const result = readBookSearchResults(emitted.search, 1);
        const metadata = readBookImport(emitted.import, required(result.books[0]));
        expect(metadata.author_names.length).toBeGreaterThan(1);
        expect(metadata.author_names.some((name) => name.includes(','))).toBe(true);
        expect(metadata.author_names.some((name) => /[^\x00-\x7F]/.test(name))).toBe(true);
        expect(metadata.author).toBe(metadata.author_names.join(', '));
        expect(metadata.publication_date).toBe('1984-05');
        expect(metadata.language).toBe('');
        expect(metadata.page_count).toBe(0);
    });

    it('copies names, uses valid edition identity and retains literal supplied fields', () => {
        const names = ['Doe, 李', 'É & Co.', '0'];
        const result = readBookSearchResults(
            searchReply(1, { author_names: names, author: 'Do not split this string', year: 0 }),
            1,
        );
        const selected = required(result.books[0]);
        expect(selected.author_names).toEqual(names);
        expect(selected.author_names).not.toBe(names);
        expect(selected.author).toBe(names.join(', '));
        const metadata = readBookImport(
            importReply({ author_names: [], description: '<p>&amp; <em>literal</em></p>' }),
            selected,
        );
        expect(metadata.author_names).toEqual(names);
        expect(metadata.description).toBe('<p>&amp; <em>literal</em></p>');
        expect(metadata).toMatchObject({
            publication_date: '1984-05',
            page_count: 0,
            language: '',
            isbn: '0913552747',
            thumbnail_id: 44,
        });
        expect(
            readBookImport(
                importReply({ provider: 'openlibrary', publication_date: 'April 1, 2020' }),
                selected,
            ),
        ).toMatchObject({ provider: 'openlibrary', publication_date: 'April 1, 2020' });
        expect(
            required(readBookSearchResults(searchReply(1, { isbn13: '9780913552743' }), 1).books[0])
                .isbn,
        ).toBe('0913552747');
        expect(
            required(readBookSearchResults(searchReply(1, { year: -100 }), 1).books[0]).year,
        ).toBe(-100);
    });

    it.each([
        null,
        {},
        [],
        { ...searchReply(), books: {} },
        { ...searchReply(), books: new Array(1) },
        { ...searchReply(), books: new Array(11).fill(searchBook) },
        { ...searchReply(), pagination: { total_pages: '2', current_page: 1 } },
        { ...searchReply(), pagination: { total_pages: -1, current_page: 1 } },
        { ...searchReply(), pagination: { total_pages: 2, current_page: 2 } },
        searchReply(1001),
        searchReply(1, { title: null }),
        searchReply(1, { title: '   ' }),
        searchReply(1, { author_names: 'Do not split me' }),
        searchReply(1, { author_names: [1] }),
        searchReply(1, { author_names: new Array(1) }),
        searchReply(1, { author_names: [' '] }),
        searchReply(1, { author: [] }),
        searchReply(1, { publication_date: {} }),
        searchReply(1, { year: 1.2 }),
        searchReply(1, { thumbnail_url: 'javascript:bad()' }),
        searchReply(1, { infoLink: 'https://user:password@example.invalid/' }),
        searchReply(1, { provider: 'other' }),
    ])('refuses malformed or mismatched search results %#', (reply) => {
        expect(() => readBookSearchResults(reply, 1)).toThrow();
    });
    it('drops a row whose only ISBNs fail their checksum instead of the page', () => {
        const invalidRow = { ...searchBook, isbn10: '', isbn13: '9780913552743' };
        const result = readBookSearchResults(
            { ...searchReply(1), books: [invalidRow, searchBook] },
            1,
        );
        expect(result.books).toHaveLength(1);
        expect(result.books[0]?.isbn).toBe('9780913552742');
    });

    it('pins an explicit search provider and accepts genuine empty pages', () => {
        expect(() => readBookSearchResults(searchReply(), 1, 'openlibrary')).toThrow();
        expect(
            readBookSearchResults(
                { books: [], provider: 'google', pagination: { total_pages: 0, current_page: 8 } },
                8,
            ).books,
        ).toEqual([]);
    });

    it.each([
        null,
        {},
        { data: null },
        importReply({ isbn: '9780306406157' }),
        importReply({ author_names: {} }),
        importReply({ publication_date: false }),
        importReply({ page_count: '0' }),
        importReply({ page_count: -1 }),
        importReply({ thumbnail_id: '44' }),
        importReply({ language: 'English Language' }),
        importReply({ description: ['wrong'] }),
        importReply({ thumbnail_url: 'file:///private/file' }),
        importReply({ provider: 'other' }),
    ])('refuses malformed enrichment and another ISBN edition %#', (reply) => {
        const selected = required(readBookSearchResults(searchReply(), 1).books[0]);
        expect(() => readBookImport(reply, selected)).toThrow();
    });
});

describe('complete visible author candidate admission', () => {
    it('uses the sole exact visible match and preserves comma-containing names and native string IDs', async () => {
        await expect(
            readImportedAuthor(authorReply([authorRow('Another Doe', 12), authorRow()]), 'Doe, 李'),
        ).resolves.toEqual({
            id: 11,
            name: 'Doe, 李',
            role: 'Author',
            type: 'custom',
            slug: 'author-11',
            photo_url: '',
            network_user_name: '',
        });
        await expect(readImportedAuthor(authorReply([]), '0')).resolves.toEqual({
            name: '0',
            role: 'Author',
            type: 'custom',
        });
        await expect(
            readImportedAuthor(authorReply([authorRow('Another Doe')]), 'Doe, 李'),
        ).resolves.toEqual({ name: 'Doe, 李', role: 'Author', type: 'custom' });
    });
    it.each([
        null,
        {},
        { ...authorReply(), ok: false, status: 500 },
        { ...authorReply(), json: null },
        authorReply([], '01'),
        authorReply([], '0\n'),
        authorReply([], '101', '2'),
        authorReply([], '1'),
        authorReply([], '0', '1'),
        authorReply([authorRow(), authorRow('DOE, 李', 12)]),
        authorReply([authorRow(), authorRow('Different', 11)]),
        authorReply([authorRow('Doe, 李', '01')]),
        authorReply([authorRow('Doe, 李', Number.MAX_SAFE_INTEGER + 1)]),
        authorReply([null]),
        authorReply(new Array(1)),
        authorReply([{ ...authorRow(), name: {} }]),
        authorReply([{ ...authorRow(), author_type: 'unsupported' }]),
    ])(
        'does not infer identity from failed, incomplete, inconsistent or ambiguous candidates %#',
        async (reply) => {
            await expect(readImportedAuthor(reply, 'Doe, 李')).rejects.toThrow();
        },
    );
});
