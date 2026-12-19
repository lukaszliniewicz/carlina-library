/**
 * In-app addresses built from stored slugs.
 *
 * WordPress stores a non-ASCII slug percent-encoded (`%e8%87%aa...`). Encoding
 * the stored value as it stands gives `%25e8...`, an address no page answers,
 * so an escape already in a slug is kept and only the rest is encoded. An
 * item's path is then its permalink path: lower-case escapes, and a trailing
 * slash where the site's permalinks end in one, so a link is the canonical
 * address and not a redirect to it.
 */

/**
 * One path segment for a slug, in the form WordPress stores and serves it.
 *
 * As in WordPress, a `%` followed by two hexadecimal digits is an escape and
 * is kept; everything else is encoded. So the stored `%e8%87%aa` and the
 * decoded text a router hands back both give `%e8%87%aa`, and a slug such as
 * `100%design`, whose escape is not valid UTF-8, stays as it is stored.
 */
export const slugSegment = (slug: string): string =>
    slug
        .split(/(%[0-9A-Fa-f]{2})/)
        .map((part, index) => (index % 2 ? part : encodeURIComponent(part)))
        .join('')
        .replace(/%[0-9A-F]{2}/g, (escape) => escape.toLowerCase());

const trailingSlash = (): string =>
    typeof window !== 'undefined' && window.freeLibrarySettings?.permalink_trailing_slash === true
        ? '/'
        : '';

const sameLanguage = (first: string, second: string): boolean =>
    first.trim().toLowerCase() === second.trim().toLowerCase();

/** The router path of an item page, or '' without a slug. */
export const itemPath = (slug: string | null | undefined, language = ''): string => {
    const value = typeof slug === 'string' ? slug.trim() : '';
    if (!value) return '';
    const query = language ? `?lang=${encodeURIComponent(language)}` : '';
    return `/item/${slugSegment(value)}${trailingSlash()}${query}`;
};

/** Whether a router pathname is this item's page, whatever its escaping or trailing slash. */
export const isItemPath = (pathname: string, slug: string | null | undefined): boolean => {
    const target = itemPath(slug);
    if (!target) return false;
    // Each segment in the one stored form, so nothing is decoded into a `/`.
    const comparable = (path: string) =>
        path.replace(/\/+$/, '').split('/').map(slugSegment).join('/');
    return comparable(pathname) === comparable(target);
};

/**
 * The `lang` an item link needs, or '' when the bare address already answers
 * in that language.
 *
 * A signed-out bare visit reads the item's source text, and the server
 * redirects `?lang=<source>` to the bare address, so naming the source
 * language only adds a redirect and a second address for one page. Two cases
 * keep the language: a signed-in reader's bare visit follows their own
 * preference, and a signed-out visitor who has stored a choice of another
 * language is forwarded from a bare address to that language's page.
 */
export const itemLinkLanguage = (
    language: string | null | undefined,
    sourceLanguage: string | null | undefined,
    signedIn: boolean,
    storedChoice: string | null | undefined = '',
): string => {
    if (!language) return '';
    if (signedIn || !sourceLanguage || !sameLanguage(language, sourceLanguage)) return language;
    return storedChoice && !sameLanguage(storedChoice, language) ? language : '';
};

/** The source language a list or item read reports for an item, or ''. */
export const itemSourceLanguage = (item: unknown): string => {
    if (!item || typeof item !== 'object') return '';
    const language = (item as Record<string, unknown>).source_language;
    return typeof language === 'string' ? language : '';
};
