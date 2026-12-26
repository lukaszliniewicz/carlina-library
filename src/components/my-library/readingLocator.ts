import { __, sprintf } from '@wordpress/i18n';
import { savedSeconds } from '../listen/listeningPlace';
import { clockTime } from '../listen/listeningTime';
import type { ReadingAnnotation, ReadingProgress } from './workspaceRecords';

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

const finiteScalar = (value: unknown): number | undefined => {
    if (typeof value !== 'number' && typeof value !== 'string') return undefined;
    if (typeof value === 'string' && !value.trim()) return undefined;
    const number = Number(value);
    return Number.isFinite(number) ? number : undefined;
};

/** Locators are opaque JSON. Only known scalar fields become presentation hints. */
const readLocator = (value: unknown) => {
    if (!isRecord(value)) return {};
    const location = value;
    // Preserve the existing precedence of these active API keys.
    const page = finiteScalar(location.page || location.page_number || location.pageNumber);
    const progress = finiteScalar(
        location.progress_percent || location.percentage || location.progress,
    );
    const cfi = location.cfi || location.epub_cfi || location.epubCfi;
    return { page, progress, cfi: typeof cfi === 'string' ? cfi : '' };
};

const CHAPTER_MAX_LENGTH = 200;

export interface ReaderLocatorPlace {
    /** The chapter title the reader saved with the entry, or ''. Older rows have none. */
    chapter: string;
    /** A PDF page, or 0. */
    page: number;
    /** The page the EPUB reader showed, with the book's page total, where it saved both. */
    displayed: { page: number; total: number } | null;
}

const positiveInteger = (value: unknown): number => {
    const number = finiteScalar(value);
    return number !== undefined && number >= 1 ? Math.round(number) : 0;
};

/** A human place in the book, read from the opaque locator; never a percentage. */
export function getReaderLocatorPlace(locator: unknown): ReaderLocatorPlace {
    if (!isRecord(locator)) return { chapter: '', page: 0, displayed: null };
    const chapter =
        typeof locator.chapter === 'string'
            ? locator.chapter.replace(/\s+/g, ' ').trim().slice(0, CHAPTER_MAX_LENGTH).trim()
            : '';
    const { page } = readLocator(locator);
    const shown = isRecord(locator.displayed) ? locator.displayed : null;
    const shownPage = positiveInteger(shown?.page);
    const shownTotal = positiveInteger(shown?.total);
    return {
        chapter,
        page: page !== undefined && page > 0 ? Math.round(page) : 0,
        displayed: shownPage && shownTotal ? { page: shownPage, total: shownTotal } : null,
    };
}

/** What a saved place is in, as its row names it: PDF, EPUB, or a recording. */
export const readingFormatLabel = (format: string): string =>
    format === 'audio' ? __('Audio', 'free-library') : format.toUpperCase();

/** Names the book on a button that says only "Continue". */
export const continueLabel = (isRecording: boolean, title: string): string =>
    isRecording
        ? /* translators: %s: book title. */
          sprintf(__('Continue listening to %s', 'free-library'), title)
        : /* translators: %s: book title. */
          sprintf(__('Continue reading %s', 'free-library'), title);

export function getReaderLocatorLocationLabel(locator: unknown, fallbackFormat?: string): string {
    const seconds = fallbackFormat === 'audio' ? savedSeconds(locator) : null;
    if (seconds !== null) return clockTime(seconds);
    const location = readLocator(locator);
    if (location.page !== undefined && location.page > 0)
        return `${__('Page', 'free-library')} ${location.page}`;
    if (location.progress !== undefined && location.progress > 0)
        return `${Math.round(location.progress)}%`;
    return fallbackFormat
        ? readingFormatLabel(fallbackFormat)
        : __('Saved location', 'free-library');
}

/** How far into the book a saved location lies, where its locator says; otherwise 0. */
export function getReaderLocatorPercent(locator: unknown): number {
    const location = readLocator(locator);
    const pages = isRecord(locator) ? finiteScalar(locator.page_count || locator.pageCount) : 0;
    const percent =
        location.progress ??
        (location.page !== undefined && pages ? (location.page / pages) * 100 : 0);
    return Math.min(100, Math.max(0, percent));
}

/** Progress is displayed separately; its secondary label adds location information only. */
export function getReadingProgressLocationLabel(
    progress: Pick<ReadingProgress, 'locator' | 'format' | 'progress_percent'>,
): string {
    const label = getReaderLocatorLocationLabel(progress.locator, progress.format);
    const percent = `${Math.round(progress.progress_percent)}%`;
    // The generic fallback says nothing the percentage does not: callers show
    // the stored percentage when this is empty.
    if (label === percent || label === __('Saved location', 'free-library')) return '';
    return label;
}

export function getReadingAnnotationLocationSortKey(
    annotation: Pick<ReadingAnnotation, 'id' | 'sort_key' | 'locator'>,
): string {
    if (annotation.sort_key) return annotation.sort_key;
    const location = readLocator(annotation.locator);
    if (location.page !== undefined && location.page > 0)
        return `pdf:${String(Math.round(location.page)).padStart(8, '0')}`;
    if (location.progress !== undefined)
        return `progress:${String(Math.round(location.progress * 100)).padStart(8, '0')}`;
    if (location.cfi) return `epub:${location.cfi}`;
    return `z:${annotation.id}`;
}
