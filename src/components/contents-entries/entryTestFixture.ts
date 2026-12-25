/** One answer row of `GET tocs/entries`, as the server sends it. */
export const entryFixture = (number: number, changes: Record<string, unknown> = {}) => ({
    id: `toc_${String(number).padStart(24, '0')}`,
    version_id: 12,
    label: `Paper ${number}`,
    page: 60 + number,
    page_label: String(40 + number),
    contributors: [
        {
            name: 'A. Example',
            role: 'author',
            author_id: 5,
            author_slug: 'ann-example',
            author_name: 'Ann Example',
            author_url: 'https://library.example/author/ann-example/',
        },
    ],
    reader_path: `/reader/12?toc=toc_${String(number).padStart(24, '0')}`,
    item: {
        id: 9,
        title: 'Proceedings',
        slug: 'proceedings',
        url: 'https://library.example/item/proceedings/',
        date_display: '1910',
        parent: null,
    },
    ...changes,
});

export const pageFixture = (
    entries: unknown[],
    changes: { total?: number; pages?: number; complete?: boolean } = {},
) => ({ entries, total: entries.length, page: 1, pages: 1, complete: true, ...changes });
