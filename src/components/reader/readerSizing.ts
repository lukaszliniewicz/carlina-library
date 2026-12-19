export type ReaderPageMode = 'single' | 'spread';
export type ReaderPdfFitMode = 'height' | 'page' | 'width';

const PDF_SPREAD_GAP = 16;
export const DEFAULT_PDF_PAGE_ASPECT_RATIO = 0.72;

export interface PdfPageSize {
    width: number;
    height: number;
}

export const DEFAULT_PDF_PAGE_SIZE: PdfPageSize = {
    width: 612,
    height: Math.round(612 / DEFAULT_PDF_PAGE_ASPECT_RATIO),
};

interface PdfPageLike {
    getViewport?: (options: { scale: number }) => {
        height?: unknown;
        width?: unknown;
    };
}

const isValidPageSize = (size: PdfPageSize): boolean =>
    Number.isFinite(size.width) &&
    Number.isFinite(size.height) &&
    size.width > 0 &&
    size.height > 0;

const sanitizeViewportExtent = (value: number, fallback: number) =>
    Number.isFinite(value) && value > 0 ? value : fallback;

// Real PDF.js page dimensions at scale 1. Only call for visible/preloaded pages;
// never load or rasterize the whole document to discover geometry.
export const getPdfPageSize = (page?: PdfPageLike | null): PdfPageSize => {
    try {
        const viewport = page?.getViewport?.({ scale: 1 });
        const width = Number(viewport?.width);
        const height = Number(viewport?.height);
        if (Number.isFinite(width) && Number.isFinite(height) && width > 0 && height > 0) {
            return { width, height };
        }
    } catch {
        // The default size keeps the initial placeholder bounded until PDF.js supplies geometry.
    }

    return { ...DEFAULT_PDF_PAGE_SIZE };
};

export const getPdfPageAspectRatio = (page?: PdfPageLike | null) => {
    const size = getPdfPageSize(page);
    if (isValidPageSize(size)) {
        return size.width / size.height;
    }

    return DEFAULT_PDF_PAGE_ASPECT_RATIO;
};

export const getPdfAspectRatioFromSize = (size?: PdfPageSize | null) => {
    if (size && isValidPageSize(size)) {
        return size.width / size.height;
    }

    return DEFAULT_PDF_PAGE_ASPECT_RATIO;
};

interface PdfSpreadScaleOptions {
    sizes: PdfPageSize[];
    fitHeight: number;
    fitWidth: number;
    fitMode: ReaderPdfFitMode;
    pageMode: ReaderPageMode;
}

// Common scale for one visible paged spread. The tallest visible page fills the
// available height in height mode, and relative physical page sizes are preserved
// because every page in the spread shares the same scale. The spread gap is
// excluded from the usable width. Pass only visible pages; lazy metadata for
// visible/preloaded pages is adequate.
export const getPdfSpreadScale = ({
    sizes,
    fitHeight,
    fitWidth,
    fitMode,
    pageMode,
}: PdfSpreadScaleOptions) => {
    const safeFitHeight = sanitizeViewportExtent(fitHeight, 720);
    const safeFitWidth = sanitizeViewportExtent(fitWidth, 960);
    const validSizes = sizes.filter(isValidPageSize);
    const effectiveSizes = validSizes.length > 0 ? validSizes : [{ ...DEFAULT_PDF_PAGE_SIZE }];
    const isSpread = pageMode === 'spread' && effectiveSizes.length > 1;
    const gap = isSpread ? PDF_SPREAD_GAP : 0;
    const maxHeight = Math.max(...effectiveSizes.map((size) => size.height));
    const totalWidth = effectiveSizes.reduce((sum, size) => sum + size.width, 0);
    const heightScale = safeFitHeight / Math.max(1, maxHeight);
    const widthScale = Math.max(1, safeFitWidth - gap) / Math.max(1, totalWidth);

    if (fitMode === 'height') return heightScale;
    if (fitMode === 'width') return widthScale;
    return Math.min(heightScale, widthScale);
};

// Below this width a reading area opens at Fit width; elsewhere a reader who
// has not chosen a fit sees the whole page.
const PDF_NARROW_MAX_WIDTH = 768;

export const getDefaultPdfFitMode = (fitWidth: number): ReaderPdfFitMode =>
    fitWidth < PDF_NARROW_MAX_WIDTH ? 'width' : 'page';

// A reader's own choice always wins; null means they have not chosen.
export const resolvePdfFitMode = (
    choice: ReaderPdfFitMode | null,
    fitWidth: number,
): ReaderPdfFitMode => choice ?? getDefaultPdfFitMode(fitWidth);

// How much smaller than its full-height size a spread may be drawn at Fit page.
// Below this, the two pages no longer fit side by side and one page is shown.
const PDF_SPREAD_MIN_SCALE_RATIO = 0.85;

// Whether two pages fit side by side at the current size. Pass the sizes of
// the pair; a page shown alone (the cover, an even last page) stands in for
// both. Only the width can shrink a fitted spread, so compare Fit page with
// the full-height spread.
export const canFitPdfSpread = ({
    sizes,
    fitWidth,
    fitHeight,
    fitMode,
}: {
    sizes: PdfPageSize[];
    fitWidth: number;
    fitHeight: number;
    fitMode?: ReaderPdfFitMode;
}) => {
    // At Fit height the pair may overflow the width and pan like a single
    // tall page does, so a spread is allowed even when it would not fit.
    if (fitMode === 'height') return true;
    const first = sizes[0] || DEFAULT_PDF_PAGE_SIZE;
    const pair = [first, sizes[1] || first];
    const scale = (mode: ReaderPdfFitMode) =>
        getPdfSpreadScale({ sizes: pair, fitWidth, fitHeight, fitMode: mode, pageMode: 'spread' });
    return scale('page') >= scale('height') * PDF_SPREAD_MIN_SCALE_RATIO;
};

// Continuous scroll needs no shared document scale: each row calls
// getPdfSpreadScale with sizes: [itsOwnSize] and pageMode: 'single', so every
// row independently fits height (or width/page) and a later taller page still
// fits. Because a row's scale depends only on its own geometry, passive
// active-page changes never rescale other rows, which avoids scroll jumps.
// Common-scale size preservation applies only within a paired paged spread.

export const getPdfSpreadRenderWidths = ({
    sizes,
    fitHeight,
    fitWidth,
    fitMode,
    pageMode,
    zoom,
}: PdfSpreadScaleOptions & { zoom: number }) => {
    const safeZoom = Number.isFinite(zoom) && zoom > 0 ? zoom : 1;
    const validSizes = sizes.filter(isValidPageSize);
    const effectiveSizes = validSizes.length > 0 ? validSizes : [{ ...DEFAULT_PDF_PAGE_SIZE }];
    const scale = getPdfSpreadScale({
        sizes: effectiveSizes,
        fitHeight,
        fitWidth,
        fitMode,
        pageMode,
    });
    return effectiveSizes.map((size) => Math.max(1, Math.floor(size.width * scale * safeZoom)));
};

// Backward-compatible single-aspect helper. Paged spreads with unequal physical
// page sizes should use getPdfSpreadScale/getPdfSpreadRenderWidths instead, which
// share one scale across the visible pages and preserve relative sizes.
export const getPdfPageRenderWidth = ({
    aspectRatio,
    fitHeight,
    fitWidth,
    fitMode,
    pageMode,
    zoom,
}: {
    aspectRatio: number;
    fitHeight: number;
    fitWidth: number;
    fitMode: ReaderPdfFitMode;
    pageMode: ReaderPageMode;
    zoom: number;
}) => {
    const safeAspectRatio =
        Number.isFinite(aspectRatio) && aspectRatio > 0
            ? aspectRatio
            : DEFAULT_PDF_PAGE_ASPECT_RATIO;
    const safeFitHeight = sanitizeViewportExtent(fitHeight, 720);
    const safeFitWidth = sanitizeViewportExtent(fitWidth, 960);
    const safeZoom = Number.isFinite(zoom) && zoom > 0 ? zoom : 1;
    const widthLimit =
        pageMode === 'spread'
            ? Math.max(1, Math.floor((safeFitWidth - PDF_SPREAD_GAP) / 2))
            : Math.max(1, Math.floor(safeFitWidth));
    const pageFitWidth = Math.min(
        widthLimit,
        Math.max(1, Math.floor(safeFitHeight * safeAspectRatio)),
    );
    const heightFitWidth = Math.max(1, Math.floor(safeFitHeight * safeAspectRatio));
    const baseWidth =
        fitMode === 'width' ? widthLimit : fitMode === 'height' ? heightFitWidth : pageFitWidth;

    return Math.max(1, Math.floor(baseWidth * safeZoom));
};
export const clampNumber = (value: number, min: number, max: number) =>
    Math.min(max, Math.max(min, value));
