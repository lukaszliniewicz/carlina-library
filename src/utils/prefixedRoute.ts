/** Bare application base and memory-router entry for prefixed requests. */

export const normalizeBasename = (value?: string) => {
    const basename = value && value.startsWith('/') ? value : '/';
    return basename !== '/' && basename.endsWith('/') ? basename.slice(0, -1) : basename;
};

/** The configured bare application base, never including a language prefix. */
export const bareRouterBase = (): string => {
    const settings = window.freeLibrarySettings;
    const configured = String(settings?.app_base_path || '').trim();
    if (configured) return normalizeBasename(configured);
    const pageUrl = String(settings?.library_page_url || '').trim();
    if (!pageUrl) return '/';
    try {
        return normalizeBasename(new URL(pageUrl, window.location.origin).pathname);
    } catch {
        return '/';
    }
};

/**
 * The memory entry for a prefixed request: the browser pathname without the
 * `/<language>` prefix, plus its search and hash. It still includes the bare
 * app base because MemoryRouter applies the same basename as BrowserRouter.
 */
export const prefixedInitialEntry = (language: string): string => {
    let path = window.location.pathname || '/';
    const prefix = `/${language}`;
    if (path === prefix) {
        path = '/';
    } else if (path.startsWith(`${prefix}/`)) {
        path = path.slice(prefix.length);
    }
    if (!path.startsWith('/')) path = `/${path}`;
    // A prefixed page ignores share tokens, so memory never holds one that a
    // later address-bar write could put back after it was scrubbed. The
    // fragment is parsed, so an encoded key is dropped like a literal one.
    let search = window.location.search;
    const params = new URLSearchParams(search);
    if (params.has('share_token')) {
        params.delete('share_token');
        const query = params.toString();
        search = query ? `?${query}` : '';
    }
    let hash = window.location.hash;
    const rawHash = hash.startsWith('#') ? hash.slice(1) : '';
    if (rawHash.includes('=')) {
        const hashParams = new URLSearchParams(rawHash);
        if (hashParams.has('share_token')) {
            hashParams.delete('share_token');
            const fragment = hashParams.toString();
            hash = fragment ? `#${fragment}` : '';
        }
    }
    return `${path}${search}${hash}`;
};

/** Remove the router basename so a memory pathname can be compared. */
export const relativeToBasename = (path: string, basename: string): string => {
    if (basename === '/') return path;
    if (path === basename) return '/';
    if (path.startsWith(`${basename}/`)) return path.slice(basename.length);
    return path;
};

/** A query string without `lang`: under a prefix the path carries the language. */
export const searchWithoutLanguage = (search: string): string => {
    const params = new URLSearchParams(search);
    params.delete('lang');
    const query = params.toString();
    return query ? `?${query}` : '';
};

/**
 * The prefix language when this document is a language-prefixed catalogue
 * listing (`/<language>/library/`), else ''. The server sets
 * `content_language` only on a request it accepted under a launched prefix;
 * the address tells the listing from a prefixed item page.
 */
export const prefixedListingLanguage = (): string => {
    const language = String(window.freeLibrarySettings?.content_language || '').trim();
    const base = bareRouterBase();
    if (!/^[a-z]{2,3}$/.test(language) || base === '/') return '';
    return window.location.pathname.replace(/\/+$/, '') === `/${language}${base}` ? language : '';
};

/**
 * The address of a prefixed listing for a catalogue query: the prefixed
 * path, the query without `lang`, and the hash. Callers check that the
 * catalogue has a path of its own (a root catalogue has no prefixed listing).
 */
export const prefixedListingHref = (language: string, search = '', hash = ''): string =>
    `/${language}${bareRouterBase()}/${searchWithoutLanguage(search)}${hash === '#' ? '' : hash}`;

/** Routed paths that every launched prefix serves as a document of its own, beside the listing. */
const PREFIXED_PAGE = /^\/(?:item\/[^/]+|reader\/[0-9]+|my-library)\/?$/;

/**
 * The address under a language prefix of a routed path, or '' when the
 * prefix serves no page there (the caller then opens the bare page). The
 * listing, item, reader and My Library pages exist under every launched
 * prefix; an item with no page of its own there redirects to its bare page.
 * A root catalogue has no prefixed pages.
 */
export const prefixedPageHref = (
    language: string,
    path: string,
    search = '',
    hash = '',
): string => {
    const base = bareRouterBase();
    if (!language || base === '/') return '';
    const route = path.startsWith('/') ? path : `/${path}`;
    if (route === '/') return prefixedListingHref(language, search, hash);
    if (!PREFIXED_PAGE.test(route)) return '';
    const slash = window.freeLibrarySettings?.permalink_trailing_slash === true ? '/' : '';
    return `/${language}${base}${route.replace(/\/+$/, '')}${slash}${searchWithoutLanguage(search)}${hash === '#' ? '' : hash}`;
};

/**
 * Whether an item from a list read can have a page under a prefix: public,
 * listed and in a determined language, as the server requires. The server
 * still decides; this only spares a visitor a redirect to the bare page.
 */
export const servedUnderPrefix = (item: unknown): boolean => {
    if (!item || typeof item !== 'object') return false;
    const row = item as Record<string, unknown>;
    const source =
        typeof row.source_language === 'string'
            ? (row.source_language.trim().toLowerCase().split('-')[0] ?? '')
            : '';
    return (
        row.visibility === 'public' &&
        row.is_unlisted !== true &&
        !['', 'und', 'mul', 'zxx'].includes(source)
    );
};

/** The item's equivalent page in a language, as a list or item read reports it, or ''. */
export const itemEquivalentUrl = (item: unknown, language: string): string => {
    if (!language || !item || typeof item !== 'object') return '';
    const equivalents = (item as Record<string, unknown>).equivalents;
    if (!equivalents || typeof equivalents !== 'object' || Array.isArray(equivalents)) return '';
    const url = (equivalents as Record<string, unknown>)[language];
    return typeof url === 'string' ? url : '';
};

/**
 * Where choosing a catalogue language on a prefixed listing goes: that
 * language's prefixed listing when it is launched, otherwise the bare
 * listing reading that language (`?lang`), keeping the rest of the query.
 */
export const listingLanguageTarget = (language: string, search: string): string => {
    const launched = window.freeLibrarySettings?.public_content_languages;
    if (Array.isArray(launched) && launched.includes(language)) {
        return prefixedListingHref(language, search);
    }
    const params = new URLSearchParams(search);
    params.set('lang', language);
    const base = bareRouterBase();
    return `${base === '/' ? '' : base}/?${params.toString()}`;
};
