import type { Author } from '../form/AuthorRepeater';

export type BookProvider = 'google' | 'openlibrary';

export interface BookMetadata {
    title: string;
    author_names: string[];
    author: string;
    publication_date: string;
    year: string | number;
    isbn: string;
    isbn10: string;
    isbn13: string;
    thumbnail_url: string;
    thumbnail_id: number;
    infoLink: string;
    provider: BookProvider;
    publisher: string;
    // The owning REST endpoint supplies wp_kses_post HTML, unlike article citations.
    description: string;
    page_count: number | '';
    language: string;
}

export interface BookSearchResults {
    books: BookMetadata[];
    provider: BookProvider;
    pagination: { total_pages: number; current_page: number };
}

export interface BookPrefill {
    metadata: BookMetadata;
    authors: Author[] | null;
    detailsUnavailable: boolean;
}

const invalidResponse = (): never => {
    throw new Error('Invalid book lookup response.');
};
const objectValue = (value: unknown): Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value)
        ? (value as Record<string, unknown>)
        : invalidResponse();
const textValue = (value: unknown): string =>
    typeof value === 'string' ? value : invalidResponse();
const integerValue = (value: unknown, minimum = 0): number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value >= minimum
        ? value
        : invalidResponse();
const providerValue = (value: unknown): BookProvider =>
    value === 'google' || value === 'openlibrary' ? value : invalidResponse();
const namesValue = (value: unknown): string[] => {
    if (!Array.isArray(value)) return invalidResponse();
    return Array.from(value, (name: unknown) => {
        const text = textValue(name);
        return text.trim() ? text : invalidResponse();
    });
};
const urlValue = (value: unknown): string => {
    const text = textValue(value);
    if (text === '') return text;
    const url = new URL(text);
    return text.trim() === text &&
        (url.protocol === 'https:' || url.protocol === 'http:') &&
        !url.username &&
        !url.password
        ? text
        : invalidResponse();
};

// Compare editions using checksum-valid ISBNs, including the equivalent 10/13 forms.
const isbnValue = (value: string): string => {
    const isbn = value.replace(/[\s-]/g, '').toUpperCase();
    if (/^[0-9]{9}[0-9X]$/.test(isbn)) {
        const sum = Array.from(isbn).reduce(
            (total, digit, index) => total + (10 - index) * (digit === 'X' ? 10 : Number(digit)),
            0,
        );
        if (sum % 11 === 0) return isbn;
    }
    if (/^97[89][0-9]{10}$/.test(isbn)) {
        const sum = Array.from(isbn).reduce(
            (total, digit, index) => total + Number(digit) * (index % 2 === 0 ? 1 : 3),
            0,
        );
        if (sum % 10 === 0) return isbn;
    }
    return '';
};
const editionValue = (isbn: string): string => {
    if (isbn.length === 13) return isbn;
    const base = `978${isbn.slice(0, 9)}`;
    const sum = Array.from(base).reduce(
        (total, digit, index) => total + Number(digit) * (index % 2 === 0 ? 1 : 3),
        0,
    );
    return `${base}${(10 - (sum % 10)) % 10}`;
};

export const readBookSearchResults = (
    value: unknown,
    requestedPage: number,
    expectedProvider?: BookProvider,
): BookSearchResults => {
    const reply = objectValue(value);
    const provider = providerValue(reply.provider);
    const pagination = objectValue(reply.pagination);
    const currentPage = integerValue(pagination.current_page, 1);
    if (
        currentPage > 1000 ||
        currentPage !== requestedPage ||
        (expectedProvider && provider !== expectedProvider) ||
        !Array.isArray(reply.books) ||
        reply.books.length > 10
    )
        return invalidResponse();
    const books = Array.from(reply.books, (item: unknown): BookMetadata | null => {
        const row = objectValue(item);
        const names = namesValue(row.author_names);
        textValue(row.author);
        const firstIsbn = isbnValue(textValue(row.isbn10));
        const secondIsbn = isbnValue(textValue(row.isbn13));
        const isbn10 = firstIsbn.length === 10 ? firstIsbn : '';
        const isbn13 = secondIsbn.length === 13 ? secondIsbn : '';
        const isbn = isbn13 || isbn10;
        const title = textValue(row.title);
        // A provider row whose only ISBNs fail their checksum cannot be opened
        // or imported; drop it rather than rejecting the whole page.
        if (!isbn) return null;
        if (!title.trim() || providerValue(row.provider) !== provider) return invalidResponse();
        return {
            title,
            author_names: names,
            author: names.join(', '),
            publication_date: textValue(row.publication_date),
            year:
                typeof row.year === 'string'
                    ? row.year
                    : integerValue(row.year, Number.MIN_SAFE_INTEGER),
            isbn,
            isbn10,
            isbn13,
            thumbnail_url: urlValue(row.thumbnail_url),
            thumbnail_id: 0,
            infoLink: urlValue(row.infoLink),
            provider,
            publisher: '',
            description: '',
            page_count: '',
            language: '',
        };
    }).filter((book): book is BookMetadata => book !== null);
    return {
        books,
        provider,
        pagination: {
            current_page: currentPage,
            total_pages: integerValue(pagination.total_pages),
        },
    };
};

export const readBookImport = (value: unknown, selected: BookMetadata): BookMetadata => {
    const row = objectValue(objectValue(value).data);
    const isbn = isbnValue(textValue(row.isbn));
    if (!isbn || editionValue(isbn) !== editionValue(selected.isbn)) return invalidResponse();
    const names = namesValue(row.author_names);
    textValue(row.author);
    const language = textValue(row.language);
    if (language && (language.length > 35 || !/^[a-z]{2,8}(?:-[a-z0-9]{1,8})*$/i.test(language)))
        return invalidResponse();
    const authorNames = names.length > 0 ? names : [...selected.author_names];
    return {
        ...selected,
        title: textValue(row.title) || selected.title,
        author_names: authorNames,
        author: authorNames.join(', '),
        publication_date: textValue(row.publication_date) || selected.publication_date,
        isbn,
        provider: providerValue(row.provider),
        publisher: textValue(row.publisher),
        description: textValue(row.description),
        page_count: row.page_count === '' ? '' : integerValue(row.page_count),
        language,
        thumbnail_url: urlValue(row.thumbnail_url) || selected.thumbnail_url,
        thumbnail_id: integerValue(row.thumbnail_id),
        infoLink: urlValue(row.infoLink) || selected.infoLink,
    };
};
