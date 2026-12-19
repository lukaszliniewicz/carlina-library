import type { ReaderPageMode } from './readerSizing';

const ROW_GAP = 16;

interface PdfScrollWindowOptions {
    pageCount: number;
    currentPage: number;
    scrolling: boolean;
    viewportHeight: number;
    getPageHeight: (page: number) => number;
}

/** Own the existing window over PDF.js's native nonnegative page count. */
export function createPdfScrollWindow({
    pageCount,
    currentPage,
    scrolling,
    viewportHeight,
    getPageHeight,
}: PdfScrollWindowOptions) {
    const virtualScroll = scrolling && pageCount > 80;
    const offsets = [0];
    let totalHeight = 0;
    if (virtualScroll) {
        for (let page = 1; page <= pageCount; page++) {
            totalHeight = totalHeight + Math.max(1, Math.round(getPageHeight(page))) + ROW_GAP;
            offsets.push(totalHeight);
        }
    }

    const pageAtOffset = (offset: number) => {
        let low = 0;
        let high = pageCount;
        while (low < high) {
            const middle = Math.floor((low + high) / 2);
            const end = offsets[middle + 1];
            if (end !== undefined && end <= offset) low = middle + 1;
            else high = middle;
        }
        return Math.min(pageCount, low + 1);
    };

    const currentOffset = offsets[currentPage - 1];
    let windowStart = 1;
    let windowEnd = pageCount;
    if (virtualScroll) {
        // An unresolved page used to produce NaN searches, both resolving to page 1.
        windowEnd = 1;
        if (currentOffset !== undefined) {
            windowStart = pageAtOffset(Math.max(0, currentOffset - viewportHeight * 2));
            windowEnd = pageAtOffset(currentOffset + viewportHeight * 3);
        }
    }
    const startOffset = offsets[windowStart - 1] ?? 0;
    const endOffset = offsets[windowEnd] ?? totalHeight;

    return {
        virtualScroll,
        windowStart,
        windowEnd,
        beforeSpacerHeight:
            virtualScroll && windowStart > 1 ? Math.max(0, startOffset - ROW_GAP) : 0,
        afterSpacerHeight:
            virtualScroll && windowEnd < pageCount
                ? Math.max(0, totalHeight - endOffset - ROW_GAP)
                : 0,
        pageAtOffset,
    };
}

// Spreads pair pages as a printed book does: page 1 alone, then 2-3, 4-5 and
// so on. Any page of a pair maps to the same spread, so a jump to page 3
// shows 2-3 and the pairing never shifts.
export const getPdfVisiblePages = (
    page: number,
    pageCount: number,
    mode: ReaderPageMode,
): number[] => {
    if (mode !== 'spread' || page <= 1) return [page];
    const first = page - (page % 2);
    return first + 1 <= pageCount ? [first, first + 1] : [first];
};

export const getPdfPageProgress = (pageCount: number, lastVisiblePage: number) => {
    if (pageCount > 0) {
        return Math.round((Math.min(pageCount, lastVisiblePage) / pageCount) * 100);
    }
    return 0;
};
