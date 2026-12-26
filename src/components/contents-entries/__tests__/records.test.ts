import { expect, it } from '@jest/globals';
import { readContentsEntries } from '../records';
import { entryFixture, pageFixture } from '../entryTestFixture';

const first = (changes: Record<string, unknown>) =>
    readContentsEntries(pageFixture([entryFixture(1, changes)])).entries[0];

it('keeps what the lists show and prefers the printed page label', () => {
    expect(first({})).toEqual({
        key: '12:toc_000000000000000000000001',
        versionId: 12,
        entryId: 'toc_000000000000000000000001',
        genre: '',
        label: 'Paper 1',
        page: '41',
        readerPath: '/reader/12?toc=toc_000000000000000000000001',
        credits: [
            {
                name: 'A. Example',
                role: 'author',
                personId: 5,
                personSlug: 'ann-example',
                personName: 'Ann Example',
            },
        ],
        item: { id: 9, title: 'Proceedings', slug: 'proceedings', date: '1910', language: '' },
        alsoIn: [],
    });
    expect(first({ page_label: '' })?.page).toBe('61');
    expect(first({ page: 0, page_label: '' })?.page).toBe('');
});

it('names the periodical of an issue, and the person where nothing is printed', () => {
    const issue = {
        id: 10,
        title: 'Vol. 3, no. 2',
        slug: 'vol-3-2',
        date_display: '1911',
        parent: { id: 3, title: 'The Review', slug: 'the-review', url: '' },
    };
    expect(first({ item: issue })?.item.title).toBe('The Review: Vol. 3, no. 2');
    expect(
        first({ contributors: [{ name: '', role: 'author', author_name: 'Ann Example' }] })
            ?.credits[0]?.name,
    ).toBe('Ann Example');
    expect(first({ contributors: [{ name: ' ', role: 'author' }] })?.credits).toEqual([]);
});

it('keeps what an entry is and where else it stands, and passes over a kind it does not know', () => {
    const { contributors, ...place } = entryFixture(7, { version_id: 14 });
    expect(contributors).toHaveLength(1);
    const read = first({ genre: 'address', also_in: [place] });
    expect(read?.genre).toBe('address');
    expect(read?.alsoIn.map(({ key, page, item }) => [key, page, item.slug])).toEqual([
        ['14:toc_000000000000000000000007', '47', 'proceedings'],
    ]);
    expect(first({ genre: 'opera' })?.genre).toBe('');
    expect(() => first({ also_in: 'elsewhere' })).toThrow();
    expect(() => first({ also_in: [{ ...place, reader_path: '//elsewhere.example' }] })).toThrow();
});

it('goes without a reader link, and refuses one that leads elsewhere', () => {
    expect(first({ reader_path: undefined })?.readerPath).toBe('');
    for (const path of ['https://elsewhere.example/reader/12', '//elsewhere.example', '/item/9'])
        expect(() => first({ reader_path: path })).toThrow();
});

it.each([
    null,
    [],
    { entries: null, total: 0, pages: 0 },
    pageFixture([entryFixture(1)], { total: -1 }),
    pageFixture([entryFixture(1, { id: '' })]),
    pageFixture([entryFixture(1, { item: null })]),
    pageFixture([entryFixture(1, { contributors: 'A. Example' })]),
])('refuses a malformed answer %#', (value) => {
    expect(() => readContentsEntries(value)).toThrow();
});
