import { bareRouterBase, prefixedPageHref } from './prefixedRoute';

/** A full date in the page's language, such as "6 December 2026". */
export const fullDate = (date: Date): string => {
    const options = { day: 'numeric', month: 'long', year: 'numeric' } as const;
    const language = (typeof document !== 'undefined' && document.documentElement.lang) || '';
    try {
        return date.toLocaleDateString(language || 'en-GB', options);
    } catch {
        // An unrecognised lang attribute must not stop an export or a label.
        return date.toLocaleDateString('en-GB', options);
    }
};

/** An absolute address for a routed path, under the language prefix the page is served in. */
export const absoluteLibraryUrl = (path: string, search = ''): string => {
    const settings = window.freeLibrarySettings;
    const origin = window.location.origin;
    const language = String(settings?.content_language || '').trim();
    if (language && window.location.pathname.startsWith(`/${language}/`)) {
        const prefixed = prefixedPageHref(language, path, search);
        if (prefixed) return `${origin}${prefixed}`;
    }
    const configured = String(settings?.library_page_url || '').trim();
    const base = configured
        ? new URL(configured, `${origin}/`).href.replace(/\/?$/, '/')
        : `${origin}${bareRouterBase().replace(/\/?$/, '/')}`;
    return `${base}${path.replace(/^\//, '')}${search}`;
};
