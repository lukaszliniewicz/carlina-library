export const searchBook = {
    title: 'A selected edition',
    author_names: new Array<string>(),
    author: '',
    publication_date: '1984',
    year: '1984',
    isbn10: '0913552747',
    isbn13: '9780913552742',
    thumbnail_url: 'https://covers.example.invalid/1.jpg',
    infoLink: 'https://openlibrary.org/isbn/9780913552742',
    source: 'Google Books',
    provider: 'google',
};
export const searchReply = (page = 1, changes: Record<string, unknown> = {}) => ({
    books: [{ ...searchBook, ...changes }],
    provider: changes.provider ?? 'google',
    pagination: { total_pages: 2, current_page: page },
});
export const importReply = (changes: Record<string, unknown> = {}) => ({
    data: {
        title: 'Enriched edition',
        author_names: [],
        author: '',
        publication_date: '1984-05',
        isbn: '0913552747',
        provider: 'google',
        publisher: 'A publisher',
        description: '<p>A sanitized <em>description</em>.</p>',
        page_count: 0,
        language: '',
        thumbnail_id: 44,
        thumbnail_url: 'https://library.example.invalid/cover.jpg',
        infoLink: 'https://openlibrary.org/books/OL1M',
        ...changes,
    },
});
export const authorRow = (name = 'Doe, 李', id: number | string = '11') => ({
    id,
    name,
    slug: `author-${id}`,
    author_type: 'custom',
    photo_url: '',
});
export const authorReply = (
    authors: unknown[] = [],
    total = String(authors.length),
    pages = authors.length > 0 ? '1' : '0',
) => ({
    ok: true,
    status: 200,
    headers: {
        get: (name: string) =>
            name === 'X-WP-Total' ? total : name === 'X-WP-TotalPages' ? pages : null,
    },
    json: async (): Promise<unknown> => authors,
});
