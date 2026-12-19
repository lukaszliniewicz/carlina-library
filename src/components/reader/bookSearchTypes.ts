interface PdfSearchTextRange {
    index: number;
    start: number;
    end: number;
}

// Search results are transient native-engine output, separate from persisted
// reader locators and their historical compatibility inputs.
export type BookSearchLocator =
    | { format: 'pdf'; page: number; search_ranges: PdfSearchTextRange[] }
    | { format: 'epub'; cfi: string };

export interface BookSearchResult {
    label: string;
    excerpt: string;
    locator: BookSearchLocator;
}
export type BookSearchHighlights = { results: BookSearchResult[]; activeIndex: number };
export type SearchBook = (
    query: string,
    signal: AbortSignal,
    // textless counts the searched PDF pages with no text to search, such as
    // scans without a text layer. EPUB search never reports it.
    update: (
        results: BookSearchResult[],
        scanned: number,
        total: number,
        textless?: number,
    ) => void,
) => Promise<void>;
