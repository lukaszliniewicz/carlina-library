/** My Library's route inside the Library app. */
export const MY_LIBRARY_ROUTE = '/my-library';

// Longer than any list address My Library writes; anything longer is not one of its own.
const MAX_RETURN_LENGTH = 2048;

const pathOf = (url: URL) => url.pathname.replace(/\/+$/, '');

const sortedQuery = (url: URL) => {
    const params = new URLSearchParams(url.search);
    params.sort();
    return params.toString();
};

/** Carry the list's own address in a reader link, so the reader can return to exactly that list. */
export function withLibraryReturn(readerPath: string, listAddress: string): string {
    const queryStart = readerPath.indexOf('?');
    const pathname = queryStart < 0 ? readerPath : readerPath.slice(0, queryStart);
    if (!listAddress || !/^\/reader\/[1-9]\d*$/.test(pathname)) return readerPath;
    const params = new URLSearchParams(queryStart < 0 ? '' : readerPath.slice(queryStart + 1));
    params.set('return_to', listAddress);
    return `${pathname}?${params.toString()}`;
}

/**
 * The My Library route a reader link asks to return to, or null when `value` is not
 * a same-origin address of this app's My Library (`libraryHref`). Only the query
 * survives, so the parameter can never send a reader anywhere but My Library.
 */
export function readLibraryReturn(
    value: string | null,
    libraryHref: string,
    base: string,
): string | null {
    if (!value || value.length > MAX_RETURN_LENGTH) return null;
    try {
        const address = new URL(value, base);
        const library = new URL(libraryHref, base);
        if (address.origin !== library.origin || pathOf(address) !== pathOf(library)) return null;
        return `${MY_LIBRARY_ROUTE}${address.search}`;
    } catch {
        return null;
    }
}

/** The part of the Navigation API this needs; absent in browsers without it. */
export interface HistoryEntries {
    currentEntry: { index: number } | null;
    entries: () => ReadonlyArray<{ url: string | null }>;
}

/**
 * Whether the browser's previous history entry is exactly this list, so going back
 * returns to it without adding an entry that Back would turn into the book again.
 */
export function previousEntryIs(history: HistoryEntries | undefined, list: URL): boolean {
    const index = history?.currentEntry?.index ?? -1;
    if (!history || index < 1) return false;
    const previous = history.entries()[index - 1]?.url;
    if (!previous) return false;
    try {
        const entry = new URL(previous);
        return (
            entry.origin === list.origin &&
            pathOf(entry) === pathOf(list) &&
            sortedQuery(entry) === sortedQuery(list)
        );
    } catch {
        return false;
    }
}
