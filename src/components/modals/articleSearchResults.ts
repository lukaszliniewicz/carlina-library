export interface ArticleMetadata {
    openalex_id: string;
    title: string;
    author_names: string[];
    author: string;
    journal: string;
    volume: string;
    issue: string;
    pages: string;
    year: number | '';
    doi: string;
}

export interface ArticleSearchResults {
    articles: ArticleMetadata[];
    pagination: { total_pages: number; current_page: number };
}

const invalidResponse = (): never => {
    throw new Error('Invalid article lookup response.');
};

const objectValue = (value: unknown): Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value)
        ? (value as Record<string, unknown>)
        : invalidResponse();

const textValue = (value: unknown): string =>
    typeof value === 'string' ? value : invalidResponse();

const integerValue = (value: unknown, minimum: number, maximum: number): number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value >= minimum && value <= maximum
        ? value
        : invalidResponse();

export const readArticleSearchResults = (
    value: unknown,
    requestedPage: number,
): ArticleSearchResults => {
    const reply = objectValue(value);
    const pagination = objectValue(reply.pagination);
    const currentPage = integerValue(pagination.current_page, 1, 1000);
    if (
        currentPage !== requestedPage ||
        !Array.isArray(reply.articles) ||
        reply.articles.length > 10
    )
        return invalidResponse();

    const articles: ArticleMetadata[] = [];
    const identifiers = new Set<string>();
    for (const item of reply.articles) {
        const row = objectValue(item);
        const identifier = textValue(row.openalex_id);
        if (
            !/^https:\/\/openalex\.org\/W[0-9]+$/.test(identifier) ||
            identifier.trim() !== identifier ||
            identifiers.has(identifier)
        )
            return invalidResponse();
        identifiers.add(identifier);
        if (!Array.isArray(row.author_names)) return invalidResponse();
        const names: string[] = [];
        for (const name of row.author_names) {
            const text = textValue(name);
            if (!text.trim()) return invalidResponse();
            names.push(text);
        }
        articles.push({
            openalex_id: identifier,
            title: textValue(row.title),
            author_names: names,
            author: textValue(row.author),
            journal: textValue(row.journal),
            volume: textValue(row.volume),
            issue: textValue(row.issue),
            pages: textValue(row.pages),
            year: row.year === '' ? '' : integerValue(row.year, 0, 9999),
            doi: textValue(row.doi),
        });
    }
    return {
        articles,
        pagination: {
            total_pages: integerValue(pagination.total_pages, 0, 1000),
            current_page: currentPage,
        },
    };
};

// Provider fields are plain text. Preserve existing entities as literal text too.
const escapeText = (text: string): string =>
    text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

export const articleCitationHtml = (article: ArticleMetadata): string =>
    `${escapeText(article.author_names.join(', '))} (${article.year}). ${escapeText(article.title)}. <em>${escapeText(article.journal)}</em>.`;
