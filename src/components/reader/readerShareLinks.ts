import {
    getEpubCfiFromLocator,
    getEpubHrefFromLocator,
    getPdfPageFromLocator,
} from './locatorUtils';
import type { ReaderContentEntry } from './readerNavigationTypes';

export const epubReference = (href: unknown) => {
    if (typeof href !== 'string' || !href.trim()) return null;
    try {
        const url = new URL(href, 'https://reader.invalid/');
        if (url.origin !== 'https://reader.invalid') return null;
        return {
            document: decodeURIComponent(url.pathname),
            fragment: decodeURIComponent(url.hash),
        };
    } catch {
        return null;
    }
};

/** Prefer the known section title without guessing among headings in one EPUB file. */
export const readerShareLocationLabel = (
    locator: unknown,
    contents: readonly ReaderContentEntry[],
    fallback: string,
): string => {
    const current = epubReference(getEpubHrefFromLocator(locator));
    if (!current) return fallback;
    const candidates: Array<{ label: string; fragment: string }> = [];
    const visit = (entries: readonly ReaderContentEntry[]) => {
        for (const entry of entries) {
            const reference = epubReference(getEpubHrefFromLocator(entry.locator));
            if (reference?.document === current.document && entry.label.trim()) {
                candidates.push({ label: entry.label, fragment: reference.fragment });
            }
            visit(entry.children);
        }
    };
    visit(contents);
    const exact = candidates.filter((entry) => entry.fragment === current.fragment);
    const [exactMatch] = exact;
    if (exact.length === 1 && exactMatch) return exactMatch.label;
    const [candidate] = candidates;
    return candidates.length === 1 && candidate ? candidate.label : fallback;
};

export const isReaderTocId = (value: string) =>
    /^(?:toc_[a-f0-9]{24}|(?:epub-toc|pdf-outline)(?:-\d+)+)$/.test(value) && value.length <= 256;

const validCfi = (value: unknown): value is string =>
    typeof value === 'string' &&
    value.length <= 2048 &&
    value.startsWith('epubcfi(/') &&
    value.endsWith(')') &&
    Array.from(value).every(
        (character) => character.charCodeAt(0) >= 32 && character.charCodeAt(0) !== 127,
    );

/** A package-local EPUB target; it never authorizes a URL outside the book. */
const validReaderEpubHref = (value: unknown): value is string => {
    if (typeof value !== 'string' || !value || value.length > 2048) return false;
    try {
        const [path = ''] = value.split(/[?#]/, 1);
        const decoded = decodeURIComponent(path);
        return (
            Boolean(decoded) &&
            !/^[a-z][a-z\d+.-]*:/i.test(decoded) &&
            !decoded.startsWith('/') &&
            !/[\\\x00-\x1f\x7f]/.test(decoded) &&
            !/[\x00-\x1f\x7f]/.test(value)
        );
    } catch {
        return false;
    }
};

/** Only a document location travels here. WordPress reserves `page`, so use `reader_page`. */
export const readerSharePath = (versionId: number, locator: unknown, tocId = '') => {
    const params = new URLSearchParams();
    const page = getPdfPageFromLocator(locator);
    const cfi = getEpubCfiFromLocator(locator);
    const href = getEpubHrefFromLocator(locator);
    if (isReaderTocId(tocId)) params.set('toc', tocId);
    else if (Number.isSafeInteger(page) && page > 0) params.set('reader_page', String(page));
    else if (validCfi(cfi)) params.set('cfi', cfi);
    else if (validReaderEpubHref(href)) params.set('reader_href', href);
    return `reader/${versionId}${params.size ? `?${params}` : ''}`;
};

export const readerStartLocator = (params: URLSearchParams, format: 'pdf' | 'epub') => {
    const page = params.get('reader_page') || '';
    const cfi = params.get('cfi');
    const href = params.get('reader_href');
    if (format === 'pdf' && /^[1-9]\d{0,6}$/.test(page)) return { format, page: Number(page) };
    if (format === 'epub' && validCfi(cfi)) return { format, cfi };
    if (format === 'epub' && validReaderEpubHref(href)) return { format, href };
    return null;
};

/**
 * The place in the address a reader opens at, or null. On Continue from a
 * saved note (`resume=1`) the reader's own saved place wins once it is read,
 * and the note's place is used when there is none. A PDF waits for that read
 * as an ordinary open does (its scroll mode counts a move the reader makes
 * by itself as the reader's own, which would stop the saved place from
 * taking over). An EPUB opens at the note's place at once (it applies only a
 * CFI that arrives later, and a note may carry only a chapter), then moves.
 */
export const readerAddressStart = (
    params: URLSearchParams,
    format: 'pdf' | 'epub',
    saved: { loading: boolean; progress: unknown },
) => {
    const start = readerStartLocator(params, format);
    if (!start || params.get('resume') !== '1') return start;
    if (saved.loading) return format === 'epub' ? start : null;
    return saved.progress !== null ? null : start;
};

/** A deliberate share preview, not a serialized private annotation record. */
export interface ReaderShareTarget {
    path: string;
    label: string;
    format?: 'pdf' | 'epub';
    page?: number;
    pageCount?: number;
    excerpt?: string;
    note?: string;
    citation?: string;
}

interface ReaderShareDetails {
    format: 'pdf' | 'epub';
    pageCount?: number | undefined;
    tocId?: string;
    excerpt?: string | undefined;
    note?: string | undefined;
    citation?: string | undefined;
}

export const makeReaderShareTarget = (
    versionId: number,
    locator: unknown,
    label: string,
    details: ReaderShareDetails,
): ReaderShareTarget => {
    const page = getPdfPageFromLocator(locator);
    const pageCount = details.pageCount;
    return {
        path: readerSharePath(versionId, locator, details.tocId),
        label,
        format: details.format,
        ...(details.format === 'pdf' && Number.isSafeInteger(page) && page > 0 ? { page } : {}),
        ...(typeof pageCount === 'number' && Number.isSafeInteger(pageCount) && pageCount > 0
            ? { pageCount }
            : {}),
        excerpt: details.excerpt?.trim() || '',
        note: details.note?.trim() || '',
        citation: details.citation?.trim() || '',
    };
};

/** Rebuild only a stable reader location; never forward arbitrary query data. */
export const readerSharePagePath = (target: ReaderShareTarget, input: string): string | null => {
    const version = target.path.match(/^\/?reader\/([1-9]\d*)(?:\?|$)/)?.[1];
    if (!version || !/^[1-9]\d{0,6}$/.test(input)) return null;
    const page = Number(input);
    if (target.pageCount && page > target.pageCount) return null;
    // The initial page picker must retain a section link. A deliberate page
    // change chooses a fixed page instead; neither path forwards private fields.
    const tocId =
        page === target.page
            ? new URLSearchParams(target.path.split('?', 2)[1] || '').get('toc') || ''
            : '';
    return readerSharePath(Number(version), { page }, tocId);
};

/** Excerpts/notes travel only in the user-reviewed message, never in the URL. */
export const readerShareMessage = (
    title: string,
    location: string,
    link: string,
    parts: {
        excerpt?: string | undefined;
        note?: string | undefined;
        citation?: string | undefined;
    } = {},
): string =>
    [
        [title.trim(), location.trim()].filter(Boolean).join(': '),
        parts.excerpt?.trim() ? `“${parts.excerpt.trim()}”` : '',
        parts.note?.trim(),
        parts.citation?.trim(),
        link,
    ]
        .filter(Boolean)
        .join('\n\n');
