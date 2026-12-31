/** A passage of a PDF or DjVu file: the areas painted on its pages, as shares of each page, and what is saved of it. */
import { __, sprintf } from '@wordpress/i18n';
import { getLocatorKey } from './locatorUtils';
import type { ReaderLocationState } from './readerNavigationTypes';
import { getPdfPageProgress } from './readerPdfWindow';
import { getSelectionKey, type ReaderTextSelectionState } from './readerSelection';
import { clampNumber, type ReaderPageMode } from './readerSizing';

export interface ReaderPdfHighlightRect {
    page: number;
    x: number;
    y: number;
    width: number;
    height: number;
}

type Edges = Pick<DOMRect, 'left' | 'right' | 'top' | 'bottom'>;

const MOST_RECTS = 80;

const shared = (some: Edges, other: Edges) =>
    Math.max(0, Math.min(some.right, other.right) - Math.max(some.left, other.left)) *
    Math.max(0, Math.min(some.bottom, other.bottom) - Math.max(some.top, other.top));

const toShare = (value: number, most = 1) => Number(clampNumber(value, 0, most).toFixed(4));

/** Areas in the window as shares of the pages they lie on. */
export const toPdfHighlightRects = (
    areas: readonly Edges[],
    pages: readonly HTMLElement[],
    /**
     * Lines that were lit under a box, and no answer of the browser that may need correcting. All of them are kept: what
     * is too much for the server it refuses, and the reader says so.
     */
    areLit = false,
): ReaderPdfHighlightRect[] => {
    const sheets = pages.map((page) => ({
        page: Number(page.getAttribute('data-page-number')),
        edges: page.getBoundingClientRect(),
    }));
    return areas
        .flatMap((area) => {
            let most = 0;
            let on: (typeof sheets)[number] | undefined;
            for (const sheet of sheets) {
                const inside = shared(area, sheet.edges);
                if (inside > most) {
                    most = inside;
                    on = sheet;
                }
            }
            if (!on?.page) return [];
            const { edges, page } = on;
            const left = Math.max(area.left, edges.left);
            const top = Math.max(area.top, edges.top);
            const width = Math.min(area.right, edges.right) - left;
            const height = Math.min(area.bottom, edges.bottom) - top;
            // Mobile WebKit occasionally reports the PDF page wrapper as a selection rect.
            // A text line can be wide, but it should never cover most of both page axes.
            if (!areLit && width >= edges.width * 0.9 && height >= edges.height * 0.3) return [];
            const x = toShare((left - edges.left) / edges.width);
            const y = toShare((top - edges.top) / edges.height);
            const rect = {
                page,
                x,
                y,
                width: toShare(width / edges.width, 1 - x),
                height: toShare(height / edges.height, 1 - y),
            };
            return rect.width > 0 && rect.height > 0 ? [rect] : [];
        })
        .slice(0, areLit ? undefined : MOST_RECTS);
};

export const getPdfHighlightRectsFromLocator = (locator: unknown): ReaderPdfHighlightRect[] => {
    const field = (value: unknown, key: string): unknown =>
        value !== null && typeof value === 'object' ? Reflect.get(value, key) : undefined;
    const rects = field(locator, 'highlight_rects');
    if (!Array.isArray(rects)) return [];

    return rects
        .map((rect: unknown) => {
            const page = Number(field(rect, 'page'));
            const x = Number(field(rect, 'x'));
            const y = Number(field(rect, 'y'));
            const width = Number(field(rect, 'width'));
            const height = Number(field(rect, 'height'));

            if (
                !Number.isFinite(page) ||
                !Number.isFinite(x) ||
                !Number.isFinite(y) ||
                !Number.isFinite(width) ||
                !Number.isFinite(height)
            ) {
                return null;
            }

            const clippedX = clampNumber(x, 0, 1);
            const clippedY = clampNumber(y, 0, 1);

            return {
                page,
                x: clippedX,
                y: clippedY,
                width: clampNumber(width, 0, 1 - clippedX),
                height: clampNumber(height, 0, 1 - clippedY),
            };
        })
        .filter(
            (rect): rect is ReaderPdfHighlightRect =>
                rect !== null && rect.page > 0 && rect.width > 0 && rect.height > 0,
        );
};

export const getPdfHighlightRectStyle = (rect: ReaderPdfHighlightRect) => {
    const x = clampNumber(rect.x, 0, 1);
    const y = clampNumber(rect.y, 0, 1);
    const width = clampNumber(rect.width, 0, 1 - x);
    const height = clampNumber(rect.height, 0, 1 - y);

    return {
        left: `${x * 100}%`,
        top: `${y * 100}%`,
        width: `${width * 100}%`,
        height: `${height * 100}%`,
    };
};

/** A page as a place of its own, for a note on it. */
export const pdfPagePlace = (
    page: number,
    pageCount: number,
    pageMode: ReaderPageMode,
): ReaderLocationState => {
    const locator = {
        format: 'pdf',
        page,
        page_count: pageCount,
        page_mode: pageMode,
        visible_pages: [page],
    };
    return {
        format: 'pdf',
        locator,
        progress_percent: getPdfPageProgress(pageCount, page),
        /* translators: %s: page number. */
        label: sprintf(__('Page %s', 'free-library'), String(page)),
        key: getLocatorKey(locator),
        observed_at: Date.now(),
    };
};

/** Words and the areas they lie on, as the reader keeps a selection. */
export const pdfPassage = (
    text: string,
    rects: ReaderPdfHighlightRect[],
    {
        page: fallback,
        pageCount,
        pageMode,
        progress,
    }: {
        /** The page to name where no area is known. */
        page: number;
        pageCount: number;
        pageMode: ReaderPageMode;
        progress: number;
    },
): ReaderTextSelectionState => {
    const page = rects[0]?.page || fallback;
    const pages = rects.length
        ? Array.from(new Set(rects.map((rect) => rect.page))).sort((a, b) => a - b)
        : [page];
    const locator = {
        format: 'pdf',
        page,
        page_count: pageCount,
        page_mode: pageMode,
        visible_pages: pages,
        highlight_rects: rects,
    };
    return {
        format: 'pdf',
        selected_text: text,
        locator,
        progress_percent: pageCount > 0 ? getPdfPageProgress(pageCount, page) : progress,
        label:
            pages.length > 1
                ? sprintf(
                      /* translators: 1: first selected page number, 2: last selected page number. */
                      __('Pages %1$s-%2$s', 'free-library'),
                      String(pages[0]),
                      String(pages[pages.length - 1]),
                  )
                : /* translators: %s: selected page number. */
                  sprintf(__('Page %s', 'free-library'), String(page)),
        key: getSelectionKey(text, locator),
    };
};
