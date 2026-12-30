import {
    createPortal,
    lazy,
    Suspense,
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { ReaderLoading } from './ReaderLoading';
import type { ComponentType } from 'react';
import type { DocumentProps } from 'react-pdf';
import type { PDFDocumentProxy } from 'pdfjs-dist';
import type { ReaderProgress } from './readerProgressRecords';
import type { StoredFormat } from './readerPayload';
import type { ReaderAnnotation } from './readerAnnotations';
import type {
    ReaderLocationState,
    ReaderContentEntry,
    ReaderJumpRequest,
} from './readerNavigationTypes';
import type { BookSearchHighlights, SearchBook } from './bookSearchTypes';
import { pdfSearch } from './bookSearchEngines';
import ReaderPdfPage from './ReaderPdfPage';
import { ReaderPlaceBar, ReaderTouchPager } from './ReaderEngineControls';
import { isAnchoredReaderAnnotation } from './readerAnnotationPresentation';
import { useAppearanceMode } from '../../contexts/AppearanceContext';
import { useReaderDisplaySlot, useReaderPager } from './ReaderDisplayPanel';
import { PdfDisplaySections } from './PdfDisplaySections';
import { pdfBackdropColour, type PdfBackdrop } from './readerDisplaySteps';
import { useDisplayPolicy, useDisplayVariant } from '../../display/useLibraryDisplay';
import {
    isReaderKeyboardEventEditable,
    isReaderKeyboardEventControl,
    useReaderActionKeys,
} from './readerKeyboard';
import {
    getSelectionBoundsFromRect,
    getSelectionBoundsFromValues,
    getSelectionKey,
    clearReaderTextSelection,
    type ReaderTextSelectionState,
} from './readerSelection';
import { getLocatorKey, getPdfPageFromLocator } from './locatorUtils';
import {
    canFitPdfSpread,
    clampNumber,
    DEFAULT_PDF_PAGE_SIZE,
    getPdfAspectRatioFromSize,
    getPdfPageSize,
    getPdfSpreadScale,
    resolvePdfFitMode,
    type PdfPageSize,
    type ReaderPageMode,
    type ReaderPdfFitMode,
} from './readerSizing';
import { createReaderPageNavigation } from './readerPageNavigation';
import { createPdfScrollWindow, getPdfPageProgress, getPdfVisiblePages } from './readerPdfWindow';
import {
    clearPdfFitChoices,
    readPdfBackdrop,
    readPdfFitChoice,
    savePdfBackdrop,
    savePdfFitChoice,
    type PdfFitScope,
} from './readerPreferences';
import { getPdfLoadingOptions } from './readerPdfLoading';
import { useReaderPdfFile } from './useReaderPdfFile';
import type { ReaderAssetSource } from './useReaderAssetSource';
import { useReaderZoomShortcuts } from './useReaderZoomShortcuts';
import { getReaderNotePlainText } from './readerNoteText';
import { resolvePdfOutlineEntries } from './readerPdfOutline';
import { readerWorkerUrl } from './readerAssetUrls';

const Document = lazy(() =>
    import('./pdfRuntime').then((module) => ({ default: module.Document })),
);
const DjvuDocument = lazy(() => import('./djvu/DjvuDocument'));

const readerWords = (djvu: boolean) =>
    djvu
        ? {
              loading: (downloadProgress: number) =>
                  downloadProgress
                      ? sprintf(
                            /* translators: %d: downloaded percentage. */
                            __('Loading DjVu… %d%%', 'free-library'),
                            downloadProgress,
                        )
                      : __('Loading DjVu…', 'free-library'),
              loadError: __('Unable to load this DjVu file.', 'free-library'),
              pageError: __('Unable to render this DjVu page.', 'free-library'),
              controls: __('DjVu reader controls', 'free-library'),
              document: __('DjVu document', 'free-library'),
          }
        : {
              loading: (downloadProgress: number) =>
                  downloadProgress
                      ? sprintf(
                            /* translators: %d: downloaded percentage. */
                            __('Loading PDF… %d%%', 'free-library'),
                            downloadProgress,
                        )
                      : __('Loading PDF…', 'free-library'),
              loadError: __('Unable to load this PDF.', 'free-library'),
              pageError: __('Unable to render this PDF page.', 'free-library'),
              controls: __('PDF reader controls', 'free-library'),
              document: __('PDF document', 'free-library'),
          };

interface ReaderPdfHighlightRect {
    page: number;
    x: number;
    y: number;
    width: number;
    height: number;
}

const getDefaultReaderPageMode = (): ReaderPageMode =>
    typeof window !== 'undefined' &&
    window.matchMedia('(min-width: 1280px) and (orientation: landscape)').matches
        ? 'spread'
        : 'single';

const getPdfSelectionClientRects = (selection: Selection, container: HTMLElement): DOMRect[] => {
    if (!selection.rangeCount) return [];

    const selectionRange = selection.getRangeAt(0);
    const preciseRects: DOMRect[] = [];
    const textSpans = Array.from(container.querySelectorAll('.textLayer span'));

    textSpans.slice(0, 4000).forEach((span) => {
        try {
            if (!selectionRange.intersectsNode(span)) return;

            const spanRange = span.ownerDocument.createRange();
            spanRange.selectNodeContents(span);
            if (span.contains(selectionRange.startContainer)) {
                spanRange.setStart(selectionRange.startContainer, selectionRange.startOffset);
            }
            if (span.contains(selectionRange.endContainer)) {
                spanRange.setEnd(selectionRange.endContainer, selectionRange.endOffset);
            }

            preciseRects.push(...Array.from(spanRange.getClientRects()));
        } catch {
            // A transient PDF text-layer update can detach nodes during selection.
        }
    });

    const sourceRects =
        preciseRects.length > 0 ? preciseRects : Array.from(selectionRange.getClientRects());
    const seen = new Set<string>();

    return sourceRects.filter((rect) => {
        if (rect.width <= 2 || rect.height <= 2) return false;
        const key = [rect.left, rect.top, rect.width, rect.height]
            .map((value) => Math.round(value * 2))
            .join(':');
        if (seen.has(key)) return false;
        seen.add(key);
        return true;
    });
};

const getPdfHighlightRectsFromLocator = (locator: unknown): ReaderPdfHighlightRect[] => {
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

const getPdfHighlightRectStyle = (rect: ReaderPdfHighlightRect) => {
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

const PdfReader = ({
    assetUrl,
    storedFormat,
    assetSource,
    initialProgress,
    jumpRequest,
    annotations,
    activeAnnotationId,
    chromeHidden = false,
    isFullscreen = false,
    manualControls = false,
    onLocationChange,
    onContentsChange,
    onTextSelection,
    onSearchReady,
    searchHighlights,
    onNavigate,
    onAssetError,
    onAnnotationSelect,
    onToggleControls,
    place,
    onReaderInteraction,
}: {
    assetUrl: string;
    storedFormat?: StoredFormat | undefined;
    assetSource?: ReaderAssetSource | null;
    initialProgress: ReaderProgress | null;
    jumpRequest: ReaderJumpRequest | null;
    annotations: ReaderAnnotation[];
    activeAnnotationId: number | null;
    chromeHidden?: boolean;
    isFullscreen?: boolean;
    /** Manual (E-ink) mode: the place bar docks, or leaves the layout when hidden. */
    manualControls?: boolean;
    onLocationChange: (location: ReaderLocationState) => void;
    onContentsChange: (contents: ReaderContentEntry[]) => void;
    onTextSelection: (selection: ReaderTextSelectionState) => void;
    onSearchReady: (search: SearchBook) => void;
    searchHighlights: BookSearchHighlights;
    onNavigate: (locator: unknown) => void;
    onAssetError: () => void;
    onAnnotationSelect: (annotation: ReaderAnnotation, anchor?: HTMLElement | null) => void;
    onToggleControls?: () => void;
    /** The outline entry and page the coordinator names. */
    place?: { chapter: string; detail: string };
    /** Keeps auto-hiding controls shown while the place bar is in use. */
    onReaderInteraction?: () => void;
}) => {
    const isDjvu = storedFormat === 'djvu';
    const DocumentComponent = (isDjvu ? DjvuDocument : Document) as ComponentType<DocumentProps>;
    const words = readerWords(isDjvu);
    const assetOwner = useMemo(() => ({ assetUrl }), [assetUrl]);
    const onContentsChangeRef = useRef(onContentsChange);
    onContentsChangeRef.current = onContentsChange;
    const [loadedDocument, setLoadedDocument] = useState<{
        owner: typeof assetOwner;
        document: PDFDocumentProxy;
    } | null>(null);
    const currentDocument = loadedDocument?.owner === assetOwner ? loadedDocument : null;
    // A failed document hands over to the reader's error view; the loading cover stops at once.
    const [failedOwner, setFailedOwner] = useState<typeof assetOwner | null>(null);
    const handleDocumentError = useCallback(() => {
        setFailedOwner(assetOwner);
        onAssetError();
    }, [assetOwner, onAssetError]);
    const outlineOwner = useMemo(
        () => ({ assetOwner, currentDocument }),
        [assetOwner, currentDocument],
    );
    const committedOwner = useRef<typeof outlineOwner | null>(null);
    useLayoutEffect(() => {
        committedOwner.current = outlineOwner;
        return () => {
            committedOwner.current = null;
        };
    }, [outlineOwner]);
    useEffect(() => {
        const { currentDocument: documentSnapshot } = outlineOwner;
        if (!documentSnapshot) return;
        let active = true;
        const isCurrent = () => active && committedOwner.current === outlineOwner;
        void Promise.resolve()
            .then(() => (isCurrent() ? documentSnapshot.document.getOutline() : []))
            .then((items) =>
                resolvePdfOutlineEntries(
                    documentSnapshot.document,
                    items,
                    documentSnapshot.document.numPages,
                    'pdf-outline',
                    isCurrent,
                ),
            )
            .then((entries) => {
                if (isCurrent()) onContentsChangeRef.current(entries);
            })
            .catch(() => {
                if (isCurrent()) onContentsChangeRef.current([]);
            });
        return () => {
            active = false;
        };
    }, [outlineOwner]);
    const [downloadProgress, setDownloadProgress] = useState(0);
    const viewportRef = useRef<HTMLDivElement | null>(null);
    const pdfRootRef = useRef<HTMLDivElement | null>(null);
    const restoredInitialProgressKeyRef = useRef('');
    const hasUserNavigatedRef = useRef(false);
    const userTurnRef = useRef(false);
    const [numPages, setNumPages] = useState(0);
    const [pageLabels, setPageLabels] = useState<readonly string[] | null>(null);
    const [pageNumber, setPageNumber] = useState(1);
    const [zoom, setZoom] = useState(1);
    const [highContrast, setHighContrast] = useState(false);
    const displayPolicy = useDisplayPolicy();
    const [standardViewMode, setStandardViewMode] = useState<ReaderPageMode | 'scroll'>(() => {
        try {
            const saved = window.localStorage.getItem('free-library-pdf-view');
            if (saved === 'single' || saved === 'spread' || saved === 'scroll') return saved;
        } catch {
            /* Browser storage is optional. */
        }
        return getDefaultReaderPageMode();
    });
    const [viewMode, setViewMode] = useDisplayVariant<ReaderPageMode | 'scroll'>(
        standardViewMode,
        setStandardViewMode,
        'single',
    );
    const isScrolling = viewMode === 'scroll';
    const pendingPositionRef = useRef<{ page: number; fraction: number; left?: number } | null>(
        null,
    );
    // One selection gesture fires mouseup, pointerup and keyup: publish it once.
    const publishedSelectionKeyRef = useRef('');
    const currentPageRef = useRef(pageNumber);
    currentPageRef.current = pageNumber;
    const measuredFitRef = useRef<{ height: number; width: number } | null>(null);
    const measureFrameRef = useRef(0);
    // Paged and continuous views keep their own fit and zoom. A null fit
    // follows the screen; only a reader's own choice is stored.
    const [initialSizing] = useState(() => {
        const stored = (scope: PdfFitScope) =>
            displayPolicy.profile === 'standard' ? readPdfFitChoice(scope) : null;
        return {
            paged: { fitChoice: stored('paged'), zoom: 1 },
            scroll: { fitChoice: stored('scroll'), zoom: 1 },
        };
    });
    const sizingRef = useRef(initialSizing);
    const [nearbyPages, setNearbyPages] = useState<Set<number>>(new Set());
    const [canPreload, setCanPreload] = useState(false);
    const readyPagesRef = useRef(new Set<number>());
    const [fitChoice, setFitChoice] = useState<ReaderPdfFitMode | null>(
        () => initialSizing[isScrolling ? 'scroll' : 'paged'].fitChoice,
    );
    const [backdrop, setBackdrop] = useState<PdfBackdrop>(readPdfBackdrop);
    const appearanceMode = useAppearanceMode();
    const [fitPageHeight, setFitPageHeight] = useState(720);
    const [fitPageWidth, setFitPageWidth] = useState(960);
    const fitMode = resolvePdfFitMode(fitChoice, fitPageWidth);
    const [pageSizes, setPageSizes] = useState<Record<number, PdfPageSize>>({});
    const [pageRenderFailures, setPageRenderFailures] = useState<Record<number, true>>({});
    // A page retry remounts that page with a new key, keeping other pages untouched.
    const [pageRetries, setPageRetries] = useState<Record<number, number>>({});
    // Stored bytes, pdf.js's own loader, or ranges that renew their link:
    // range-only on Save-Data or for a file over the size limit.
    const {
        file,
        rangeOnly,
        onLoadProgress: trackLoadSize,
        onDocumentLoaded,
    } = useReaderPdfFile({ assetUrl, source: assetSource, onAssetError });
    const pdfDocumentOptions = useMemo(() => {
        const loading = getPdfLoadingOptions(rangeOnly);
        const configuredWasmUrl =
            typeof window === 'undefined'
                ? ''
                : String(window.freeLibrarySettings?.pdfjs_wasm_url || '').trim();

        if (configuredWasmUrl) {
            return {
                ...loading,
                wasmUrl: configuredWasmUrl.endsWith('/')
                    ? configuredWasmUrl
                    : `${configuredWasmUrl}/`,
            };
        }

        try {
            return {
                ...loading,
                wasmUrl: new URL('pdfjs-wasm/', readerWorkerUrl).toString(),
            };
        } catch {
            return rangeOnly ? loading : undefined;
        }
    }, [rangeOnly]);

    // A spread is offered and used only while its two pages fit side by side;
    // otherwise the same pages show one at a time.
    const spreadPages = getPdfVisiblePages(pageNumber, numPages, 'spread');
    const spreadAvailable = canFitPdfSpread({
        sizes: spreadPages.map((number) => pageSizes[number] || DEFAULT_PDF_PAGE_SIZE),
        fitWidth: fitPageWidth,
        fitHeight: fitPageHeight,
        fitMode,
    });
    const pageMode: ReaderPageMode = viewMode === 'spread' && spreadAvailable ? 'spread' : 'single';
    const shownViewMode = isScrolling ? 'scroll' : pageMode;
    const visiblePages = useMemo(
        () => getPdfVisiblePages(pageNumber, numPages, pageMode),
        [numPages, pageMode, pageNumber],
    );
    const firstVisiblePage = visiblePages[0] ?? pageNumber;
    const lastVisiblePage = visiblePages[visiblePages.length - 1] ?? pageNumber;
    const pageLabel =
        visiblePages.length > 1 ? `${visiblePages[0]}-${visiblePages[1]}` : `${pageNumber}`;
    const visiblePageSizes = useMemo(
        () => visiblePages.map((number) => pageSizes[number] || { ...DEFAULT_PDF_PAGE_SIZE }),
        [pageSizes, visiblePages],
    );
    // Paged modes share one scale across the visible spread so the tallest page
    // fills the height and relative sizes survive. Continuous mode sizes each row
    // independently from its own geometry, so a later taller page still fits and
    // passive active-page changes never rescale other rows.
    const pagedSpreadScale = getPdfSpreadScale({
        sizes: visiblePageSizes,
        fitHeight: fitPageHeight,
        fitWidth: fitPageWidth,
        fitMode,
        pageMode,
    });
    const getPageRenderWidth = (pageNumberToSize: number) => {
        const size = pageSizes[pageNumberToSize] || DEFAULT_PDF_PAGE_SIZE;
        const safeZoom = Number.isFinite(zoom) && zoom > 0 ? zoom : 1;
        const scale = isScrolling
            ? getPdfSpreadScale({
                  sizes: [size],
                  fitHeight: fitPageHeight,
                  fitWidth: fitPageWidth,
                  fitMode,
                  pageMode: 'single',
              })
            : pagedSpreadScale;
        return Math.max(1, Math.floor(size.width * scale * safeZoom));
    };
    const {
        virtualScroll,
        windowStart,
        windowEnd,
        beforeSpacerHeight,
        afterSpacerHeight,
        pageAtOffset,
    } = createPdfScrollWindow({
        pageCount: numPages,
        currentPage: pageNumber,
        scrolling: isScrolling,
        viewportHeight: viewportRef.current?.clientHeight || fitPageHeight,
        getPageHeight: (number) => {
            const size = pageSizes[number] || DEFAULT_PDF_PAGE_SIZE;
            return getPageRenderWidth(number) / getPdfAspectRatioFromSize(size);
        },
    });
    // Paged views also mount the neighbouring page or spread on each side.
    const preloadStep = pageMode === 'spread' ? 2 : 1;
    const firstRenderedPage = Math.max(1, firstVisiblePage - preloadStep);
    const lastRenderedPage = Math.min(numPages, lastVisiblePage + preloadStep);
    const renderedPages = useMemo(
        () =>
            isScrolling
                ? Array.from(
                      { length: Math.max(0, windowEnd - windowStart + 1) },
                      (_, index) => windowStart + index,
                  )
                : Array.from(
                      { length: Math.max(0, lastRenderedPage - firstRenderedPage + 1) },
                      (_, index) => firstRenderedPage + index,
                  ),
        [isScrolling, firstRenderedPage, lastRenderedPage, windowStart, windowEnd],
    );
    const progress = getPdfPageProgress(numPages, lastVisiblePage);
    const pdfDevicePixelRatio =
        typeof window === 'undefined' ? 1 : Math.min(window.devicePixelRatio || 1, 1.5);
    const canGoPrevious = firstVisiblePage > 1;
    const canGoNext = lastVisiblePage < numPages;
    const eink = displayPolicy.profile === 'eink';
    const surfaceBackground = eink ? undefined : pdfBackdropColour(backdrop, appearanceMode);
    const highlightAnnotations = useMemo(
        () =>
            annotations.filter(
                (annotation) =>
                    isAnchoredReaderAnnotation(annotation) &&
                    getPdfHighlightRectsFromLocator(annotation.locator).length > 0,
            ),
        [annotations],
    );

    useEffect(() => {
        const viewport = viewportRef.current;
        if (!viewport) return;

        const updateFitSize = () => {
            const styles = window.getComputedStyle(viewport);
            const verticalPadding =
                (parseFloat(styles.paddingTop) || 0) + (parseFloat(styles.paddingBottom) || 0);
            const horizontalPadding =
                (parseFloat(styles.paddingLeft) || 0) + (parseFloat(styles.paddingRight) || 0);
            const nextHeight = Math.floor(viewport.clientHeight - verticalPadding);
            const nextWidth = Math.floor(viewport.clientWidth - horizontalPadding);
            // A hidden viewport reports no usable box; never commit or preserve from it.
            if (!Number.isFinite(nextHeight) || !Number.isFinite(nextWidth)) return;
            if (nextHeight <= 0 || nextWidth <= 0) return;
            const measured = measuredFitRef.current;
            // Unchanged dimensions commit nothing and preserve nothing: without a
            // state update no render clears a pending restore, so setting one here
            // would suppress passive scroll tracking indefinitely.
            if (
                measured &&
                Math.abs(measured.height - nextHeight) <= 2 &&
                Math.abs(measured.width - nextWidth) <= 2
            )
                return;
            measuredFitRef.current = { height: nextHeight, width: nextWidth };
            // Preserve the current page only when the size actually changes. The
            // restore layout effect applies this after the new scale renders, and
            // passive scroll tracking skips while a restore is pending.
            if (!pendingPositionRef.current) {
                const currentPage = currentPageRef.current;
                const page = viewport.querySelector<HTMLElement>(
                    `[data-reader-page-number="${currentPage}"]`,
                );
                if (page && page.offsetHeight > 0) {
                    pendingPositionRef.current = {
                        page: currentPage,
                        fraction: clampNumber(
                            (viewport.getBoundingClientRect().top -
                                page.getBoundingClientRect().top) /
                                page.offsetHeight,
                            0,
                            1,
                        ),
                    };
                }
            }
            setFitPageHeight((prev) => (Math.abs(prev - nextHeight) > 2 ? nextHeight : prev));
            setFitPageWidth((prev) => (Math.abs(prev - nextWidth) > 2 ? nextWidth : prev));
        };
        // Fullscreen enter/exit swaps the toolbar overlay and viewport padding;
        // measure on the next frame so layout has settled before reading the box.
        const scheduleFitSize = () => {
            cancelAnimationFrame(measureFrameRef.current);
            measureFrameRef.current = requestAnimationFrame(updateFitSize);
        };

        updateFitSize();

        const resizeObserver =
            typeof ResizeObserver !== 'undefined' ? new ResizeObserver(updateFitSize) : null;
        resizeObserver?.observe(viewport);
        window.addEventListener('resize', updateFitSize);
        document.addEventListener('fullscreenchange', scheduleFitSize);
        window.addEventListener('orientationchange', updateFitSize);

        return () => {
            resizeObserver?.disconnect();
            window.removeEventListener('resize', updateFitSize);
            document.removeEventListener('fullscreenchange', scheduleFitSize);
            window.removeEventListener('orientationchange', updateFitSize);
            cancelAnimationFrame(measureFrameRef.current);
        };
    }, []);

    useEffect(() => {
        restoredInitialProgressKeyRef.current = '';
        hasUserNavigatedRef.current = false;
        userTurnRef.current = false;
        readyPagesRef.current.clear();
        setCanPreload(false);
        setPageSizes({});
        onContentsChangeRef.current([]);
    }, [assetUrl]);

    const rememberPosition = () => {
        const viewport = viewportRef.current;
        const page = viewport?.querySelector<HTMLElement>(
            `[data-reader-page-number="${pageNumber}"]`,
        );
        pendingPositionRef.current = {
            page: pageNumber,
            fraction:
                viewport && page && page.offsetHeight > 0
                    ? clampNumber(
                          (viewport.getBoundingClientRect().top -
                              page.getBoundingClientRect().top) /
                              page.offsetHeight,
                          0,
                          1,
                      )
                    : 0,
        };
    };

    const selectViewMode = (next: ReaderPageMode | 'scroll') => {
        if (next === viewMode) return;
        rememberPosition();
        sizingRef.current[isScrolling ? 'scroll' : 'paged'] = { fitChoice, zoom };
        const sizing = sizingRef.current[next === 'scroll' ? 'scroll' : 'paged'];
        setFitChoice(sizing.fitChoice);
        setZoom(sizing.zoom);
        setViewMode(next);
        try {
            if (displayPolicy.profile === 'standard')
                window.localStorage.setItem('free-library-pdf-view', next);
        } catch {
            /* Optional preference. */
        }
    };

    // Restore before paint; passive scrolling must never trigger this path.
    useLayoutEffect(() => {
        const position = pendingPositionRef.current;
        const viewport = viewportRef.current;
        const page = viewport?.querySelector<HTMLElement>(
            `[data-reader-page-number="${position?.page}"]`,
        );
        if (!position || !viewport || !page) return;
        viewport.scrollTop +=
            page.getBoundingClientRect().top -
            viewport.getBoundingClientRect().top +
            position.fraction * page.offsetHeight;
        if (position.left !== undefined) viewport.scrollLeft = position.left;
        pendingPositionRef.current = null;
    });

    useEffect(() => {
        const viewport = viewportRef.current;
        if (!isScrolling || !viewport || !numPages) return;
        const nearby = new Set<number>();
        const observer = new IntersectionObserver(
            (entries) => {
                entries.forEach((entry) => {
                    const number = Number(entry.target.getAttribute('data-reader-page-number'));
                    if (entry.isIntersecting) nearby.add(number);
                    else nearby.delete(number);
                });
                setNearbyPages(new Set(nearby));
            },
            { root: viewport, rootMargin: '100% 0px' },
        );
        viewport
            .querySelectorAll('[data-reader-page-number]')
            .forEach((page) => observer.observe(page));
        return () => observer.disconnect();
    }, [isScrolling, numPages, windowStart, windowEnd]);

    // Passive scroll only updates the active page label/progress. Continuous scale
    // comes from the stable document reference above, so this setPageNumber path
    // must never rescale rows (that feedback loop caused scroll jumps).

    const scrollFrameRef = useRef(0);
    useEffect(() => () => cancelAnimationFrame(scrollFrameRef.current), []);
    const trackScrollPosition = () => {
        if (!isScrolling || pendingPositionRef.current) return;
        cancelAnimationFrame(scrollFrameRef.current);
        scrollFrameRef.current = requestAnimationFrame(() => {
            const viewport = viewportRef.current;
            if (!viewport) return;
            if (virtualScroll) {
                const documentElement = viewport.querySelector<HTMLElement>('.react-pdf__Document');
                const offset =
                    viewport.scrollTop -
                    (documentElement?.offsetTop || 0) +
                    Math.min(80, viewport.clientHeight * 0.15);
                const nextPage = pageAtOffset(Math.max(0, offset));
                // Passive tracking of the page already shown (the reader's own
                // opening scroll) is not the member turning a page.
                if (nextPage !== currentPageRef.current) {
                    hasUserNavigatedRef.current = true;
                    userTurnRef.current = true;
                }
                setPageNumber(nextPage);
                return;
            }
            const readingLine =
                viewport.getBoundingClientRect().top + Math.min(80, viewport.clientHeight * 0.15);
            const pages = Array.from(
                viewport.querySelectorAll<HTMLElement>('[data-reader-page-number]'),
            );
            const current = pages.find((page) => page.getBoundingClientRect().bottom > readingLine);
            if (current) {
                const nextPage = Number(current.dataset.readerPageNumber);
                if (nextPage !== currentPageRef.current) {
                    hasUserNavigatedRef.current = true;
                    userTurnRef.current = true;
                }
                setPageNumber(nextPage);
            }
        });
    };

    const selectFitMode = (nextFitMode: ReaderPdfFitMode) => {
        // Re-selecting the active fit at its own zoom changes nothing.
        if (nextFitMode === fitChoice && zoom === 1) return;
        rememberPosition();
        setFitChoice(nextFitMode);
        setZoom(1);
        if (displayPolicy.profile === 'standard')
            savePdfFitChoice(isScrolling ? 'scroll' : 'paged', nextFitMode);
    };

    const zoomPdfOut = () => {
        const next = Math.max(0.6, Number((zoom - 0.1).toFixed(2)));
        if (next === zoom) return;
        rememberPosition();
        setZoom(next);
    };
    const zoomPdfIn = () => {
        const next = Math.min(2, Number((zoom + 0.1).toFixed(2)));
        if (next === zoom) return;
        rememberPosition();
        setZoom(next);
    };
    const resetPdfZoom = () => {
        if (zoom === 1) return;
        rememberPosition();
        setZoom(1);
    };
    useReaderActionKeys((key) => {
        if (key === '+') zoomPdfIn();
        else if (key === '-') zoomPdfOut();
        else return false;
        return true;
    });
    useReaderZoomShortcuts(pdfRootRef, {
        onZoomIn: zoomPdfIn,
        onZoomOut: zoomPdfOut,
        onReset: resetPdfZoom,
    });

    const displaySlot = useReaderDisplaySlot();
    const resetDisplay = () => {
        const defaultMode = getDefaultReaderPageMode();
        // Only a change of layout needs the current place preserved.
        const layoutChanges = viewMode !== defaultMode || fitChoice !== null || zoom !== 1;
        // The view first: switching views restores that view's own fit, which the rest clears.
        if (viewMode !== defaultMode) selectViewMode(defaultMode);
        clearPdfFitChoices();
        sizingRef.current = {
            paged: { fitChoice: null, zoom: 1 },
            scroll: { fitChoice: null, zoom: 1 },
        };
        if (layoutChanges) rememberPosition();
        setFitChoice(null);
        setZoom(1);
        setHighContrast(false);
        setBackdrop('auto');
        savePdfBackdrop('auto');
    };
    const resetDisplayRef = useRef(resetDisplay);
    resetDisplayRef.current = resetDisplay;
    const { registerReset } = displaySlot;
    useEffect(() => {
        registerReset(() => resetDisplayRef.current());
        return () => registerReset(null);
    }, [registerReset]);

    // A turned page opens at its start, also when the last one was panned.
    const goPrevious = useCallback(() => {
        const next = Math.max(1, firstVisiblePage - 1);
        // Nothing changes at the first page: arming a restore would wait for a render that never comes.
        if (next === pageNumber) return;
        hasUserNavigatedRef.current = true;
        userTurnRef.current = true;
        pendingPositionRef.current = { page: next, fraction: 0, left: 0 };
        setPageNumber(next);
    }, [firstVisiblePage, pageNumber]);

    const goNext = useCallback(() => {
        const next = Math.min(numPages || lastVisiblePage, lastVisiblePage + 1);
        // Nothing changes at the last page: arming a restore would wait for a render that never comes.
        if (next === pageNumber) return;
        hasUserNavigatedRef.current = true;
        userTurnRef.current = true;
        pendingPositionRef.current = { page: next, fraction: 0, left: 0 };
        setPageNumber(next);
    }, [numPages, lastVisiblePage, pageNumber]);
    const goToPage = (page: number) => {
        if (!numPages) return;
        const next = clampNumber(Math.round(page), 1, numPages);
        if (next === pageNumber) return;
        hasUserNavigatedRef.current = true;
        userTurnRef.current = true;
        pendingPositionRef.current = { page: next, fraction: 0, left: 0 };
        setPageNumber(next);
    };
    useReaderPager({
        previous: goPrevious,
        next: goNext,
        canGoPrevious,
        canGoNext,
        rightToLeft: false,
        ...(numPages > 0 ? { page: { value: pageNumber, count: numPages, onGoTo: goToPage } } : {}),
    });

    const pageNavigationRef = useRef({
        goPrevious,
        goNext,
        isScrolling,
        numPages,
        onToggleControls,
    });
    pageNavigationRef.current = { goPrevious, goNext, isScrolling, numPages, onToggleControls };
    useEffect(() => {
        const viewport = viewportRef.current;
        if (!viewport) return;
        return createReaderPageNavigation({
            enabled: () =>
                !pageNavigationRef.current.isScrolling && pageNavigationRef.current.numPages > 0,
            bounds: () => viewport.getBoundingClientRect(),
            panScroller: () => viewport,
            toggleControls: () => pageNavigationRef.current.onToggleControls?.(),
            turn: (direction) => {
                const navigation = pageNavigationRef.current;
                if (direction === 'previous') navigation.goPrevious();
                else navigation.goNext();
            },
        })(viewport);
    }, []);

    useEffect(() => {
        const handleReaderKeyDown = (event: KeyboardEvent) => {
            if (
                event.defaultPrevented ||
                event.altKey ||
                event.ctrlKey ||
                event.metaKey ||
                event.shiftKey ||
                isReaderKeyboardEventEditable(event) ||
                isReaderKeyboardEventControl(event)
            )
                return;

            if (event.key === 'ArrowLeft') {
                event.preventDefault();
                if (canGoPrevious) goPrevious();
            } else if (event.key === 'ArrowRight') {
                event.preventDefault();
                if (canGoNext) goNext();
            }
        };

        window.addEventListener('keydown', handleReaderKeyDown);
        return () => window.removeEventListener('keydown', handleReaderKeyDown);
    }, [canGoNext, canGoPrevious, goNext, goPrevious]);

    const captureTextSelection = useCallback(() => {
        if (typeof window === 'undefined' || !viewportRef.current) return;

        const rootNode = viewportRef.current.getRootNode();
        const rootSelection: Selection | null =
            'getSelection' in rootNode && typeof rootNode.getSelection === 'function'
                ? rootNode.getSelection()
                : null;
        const ownerWindow = viewportRef.current.ownerDocument.defaultView;
        const browserSelection: Selection | null =
            rootSelection && !rootSelection.isCollapsed
                ? rootSelection
                : ownerWindow?.getSelection() || null;
        const selectedText = browserSelection?.toString().replace(/\s+/g, ' ').trim() || '';
        if (
            !browserSelection ||
            browserSelection.isCollapsed ||
            selectedText.length < 2 ||
            !viewportRef.current
        ) {
            publishedSelectionKeyRef.current = '';
            return;
        }

        const getSelectionElement = (node: Node | null): Element | null => {
            if (!node) return null;
            if (node.nodeType === Node.TEXT_NODE) return node.parentElement;
            return node instanceof Element ? node : null;
        };

        const rangeElement = getSelectionElement(
            browserSelection.rangeCount
                ? browserSelection.getRangeAt(0).commonAncestorContainer
                : null,
        );
        const anchorElement = getSelectionElement(browserSelection.anchorNode);
        const focusElement = getSelectionElement(browserSelection.focusNode);
        const selectionIsInViewport = Boolean(
            (rangeElement && viewportRef.current.contains(rangeElement)) ||
            (anchorElement && viewportRef.current.contains(anchorElement)) ||
            (focusElement && viewportRef.current.contains(focusElement)),
        );

        if (!selectionIsInViewport) return;

        const pageElement =
            rangeElement?.closest('[data-page-number]') ||
            anchorElement?.closest('[data-page-number]') ||
            focusElement?.closest('[data-page-number]');
        const selectionClientRects = getPdfSelectionClientRects(
            browserSelection,
            viewportRef.current,
        );
        const pageElements = Array.from(
            viewportRef.current.querySelectorAll('[data-page-number]'),
        ) as HTMLElement[];
        const getIntersectionArea = (a: DOMRect, b: DOMRect) => {
            const width = Math.max(0, Math.min(a.right, b.right) - Math.max(a.left, b.left));
            const height = Math.max(0, Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top));
            return width * height;
        };
        const normalizeRectValue = (value: number) => Number(value.toFixed(4));
        const highlightRects = selectionClientRects
            .map((rect) => {
                let matchedPage: HTMLElement | null = null;
                let matchedArea = 0;

                for (const candidate of pageElements) {
                    const pageRect = candidate.getBoundingClientRect();
                    const intersectionArea = getIntersectionArea(rect, pageRect);
                    if (intersectionArea > matchedArea) {
                        matchedPage = candidate;
                        matchedArea = intersectionArea;
                    }
                }

                if (!matchedPage || matchedArea <= 0) return null;

                const matchedPageRect = matchedPage.getBoundingClientRect();
                const clippedLeft = Math.max(rect.left, matchedPageRect.left);
                const clippedTop = Math.max(rect.top, matchedPageRect.top);
                const clippedRight = Math.min(rect.right, matchedPageRect.right);
                const clippedBottom = Math.min(rect.bottom, matchedPageRect.bottom);
                const clippedWidth = Math.max(0, clippedRight - clippedLeft);
                const clippedHeight = Math.max(0, clippedBottom - clippedTop);

                // Mobile WebKit occasionally reports the PDF page wrapper as a selection rect.
                // A text line can be wide, but it should never cover most of both page axes.
                if (
                    clippedWidth >= matchedPageRect.width * 0.9 &&
                    clippedHeight >= matchedPageRect.height * 0.3
                )
                    return null;

                const page = Number(matchedPage.getAttribute('data-page-number')) || pageNumber;
                const x = clampNumber(
                    (clippedLeft - matchedPageRect.left) / matchedPageRect.width,
                    0,
                    1,
                );
                const y = clampNumber(
                    (clippedTop - matchedPageRect.top) / matchedPageRect.height,
                    0,
                    1,
                );
                const width = clampNumber(clippedWidth / matchedPageRect.width, 0, 1 - x);
                const height = clampNumber(clippedHeight / matchedPageRect.height, 0, 1 - y);

                if (width <= 0 || height <= 0) return null;

                return {
                    page,
                    x: normalizeRectValue(x),
                    y: normalizeRectValue(y),
                    width: normalizeRectValue(width),
                    height: normalizeRectValue(height),
                };
            })
            .filter(Boolean)
            .slice(0, 80) as ReaderPdfHighlightRect[];
        const selectionBounds =
            selectionClientRects.length > 0
                ? getSelectionBoundsFromValues(
                      Math.min(...selectionClientRects.map((rect) => rect.top)),
                      Math.min(...selectionClientRects.map((rect) => rect.left)),
                      Math.max(...selectionClientRects.map((rect) => rect.right)) -
                          Math.min(...selectionClientRects.map((rect) => rect.left)),
                      Math.max(...selectionClientRects.map((rect) => rect.bottom)) -
                          Math.min(...selectionClientRects.map((rect) => rect.top)),
                  )
                : getSelectionBoundsFromRect(
                      browserSelection.rangeCount
                          ? browserSelection.getRangeAt(0).getBoundingClientRect()
                          : null,
                  );
        const selectedPage =
            highlightRects[0]?.page ||
            Number(pageElement?.getAttribute('data-page-number')) ||
            pageNumber;
        const selectedPages =
            highlightRects.length > 0
                ? Array.from(new Set(highlightRects.map((rect) => rect.page))).sort((a, b) => a - b)
                : [selectedPage];
        const locator = {
            format: 'pdf',
            page: selectedPage,
            page_count: numPages,
            page_mode: pageMode,
            visible_pages: selectedPages,
            highlight_rects: highlightRects,
        };
        const selectionProgress =
            numPages > 0
                ? Math.round((Math.min(numPages, selectedPage) / numPages) * 100)
                : progress;
        let selectionLabel: string;
        if (selectedPages.length > 1) {
            const firstSelectedPage = selectedPages[0];
            const lastSelectedPage = selectedPages[selectedPages.length - 1];
            selectionLabel = sprintf(
                /* translators: 1: first selected page number, 2: last selected page number. */
                __('Pages %1$s-%2$s', 'free-library'),
                String(firstSelectedPage),
                String(lastSelectedPage),
            );
        } else {
            /* translators: %s: selected page number. */
            selectionLabel = sprintf(__('Page %s', 'free-library'), String(selectedPage));
        }

        const key = getSelectionKey(selectedText, locator);
        if (key === publishedSelectionKeyRef.current) return;
        publishedSelectionKeyRef.current = key;
        onTextSelection({
            format: 'pdf',
            selected_text: selectedText,
            locator,
            progress_percent: selectionProgress,
            label: selectionLabel,
            key,
            bounds: selectionBounds,
            clearSelection: () => clearReaderTextSelection(viewportRef.current),
        });
    }, [numPages, onTextSelection, pageMode, pageNumber, progress]);

    useEffect(() => {
        if (typeof document === 'undefined') return;

        let captureTimer: ReturnType<typeof setTimeout> | null = null;
        const isSelectionControlEvent = (event: Event) => {
            const target = event.target instanceof Element ? event.target : null;
            return Boolean(
                target?.closest?.(
                    'button, a, input, textarea, select, [role="toolbar"], [role="dialog"]',
                ),
            );
        };

        const scheduleCapture = (event: Event) => {
            if (isSelectionControlEvent(event)) return;
            if (captureTimer) {
                clearTimeout(captureTimer);
            }
            // Native touch selection/handle changes need not produce pointerup.
            // Let the range settle, while ordinary release/key selection stays immediate.
            captureTimer = setTimeout(
                captureTextSelection,
                event.type === 'selectionchange' ? 120 : 0,
            );
        };
        const selectionTargets = new Set<EventTarget>([document]);
        const rootNode = viewportRef.current?.getRootNode();
        if (rootNode && 'addEventListener' in rootNode) {
            selectionTargets.add(rootNode as EventTarget);
        }

        selectionTargets.forEach((target) => {
            target.addEventListener('mouseup', scheduleCapture);
            target.addEventListener('pointerup', scheduleCapture);
            target.addEventListener('keyup', scheduleCapture);
            target.addEventListener('selectionchange', scheduleCapture);
        });

        return () => {
            if (captureTimer) {
                clearTimeout(captureTimer);
            }
            selectionTargets.forEach((target) => {
                target.removeEventListener('mouseup', scheduleCapture);
                target.removeEventListener('pointerup', scheduleCapture);
                target.removeEventListener('keyup', scheduleCapture);
                target.removeEventListener('selectionchange', scheduleCapture);
            });
        };
    }, [captureTextSelection]);

    useEffect(() => {
        if (!jumpRequest || !numPages) return;
        const jumpPage = getPdfPageFromLocator(jumpRequest.locator);
        if (jumpPage) {
            hasUserNavigatedRef.current = true;
            userTurnRef.current = true;
            pendingPositionRef.current = { page: clampNumber(jumpPage, 1, numPages), fraction: 0 };
            setPageNumber(clampNumber(jumpPage, 1, numPages));
        }
    }, [jumpRequest, numPages]);

    const handledJumpRef = useRef<ReaderJumpRequest | null>(null);
    useEffect(() => {
        if (handledJumpRef.current === jumpRequest) return;
        if (!jumpRequest || !numPages || typeof window === 'undefined') return;

        const targetPage = getPdfPageFromLocator(jumpRequest.locator);
        if (!targetPage || !visiblePages.includes(targetPage)) return;

        const scrollTimer = window.setTimeout(() => {
            const viewport = viewportRef.current;
            if (!viewport) return;

            const pageElement = viewport.querySelector(
                `[data-reader-page-number="${targetPage}"]`,
            ) as HTMLElement | null;
            if (!pageElement) return;

            handledJumpRef.current = jumpRequest;
            const highlightRects = getPdfHighlightRectsFromLocator(jumpRequest.locator);
            const targetRect =
                highlightRects.find((rect) => rect.page === targetPage) ||
                highlightRects[0] ||
                null;
            const targetTop =
                pageElement.offsetTop + (targetRect ? targetRect.y * pageElement.offsetHeight : 0);
            const targetLeft =
                pageElement.offsetLeft + (targetRect ? targetRect.x * pageElement.offsetWidth : 0);

            viewport.scrollTo({
                top: Math.max(0, targetTop - viewport.clientHeight * 0.25),
                left: Math.max(0, targetLeft - viewport.clientWidth * 0.2),
                behavior: displayPolicy.instantNavigation ? 'auto' : 'smooth',
            });
        }, 90);

        return () => window.clearTimeout(scrollTimer);
    }, [
        fitMode,
        fitPageHeight,
        fitPageWidth,
        jumpRequest,
        numPages,
        pageSizes,
        pageMode,
        visiblePages,
        zoom,
        displayPolicy.instantNavigation,
    ]);

    const initialStartPage = getPdfPageFromLocator(initialProgress?.locator);
    const invalidInitialStart =
        initialProgress?.id === 0 && numPages > 0 && initialStartPage > numPages;
    const [startNoticeDismissed, setStartNoticeDismissed] = useState(false);

    useEffect(() => {
        if (
            invalidInitialStart ||
            !numPages ||
            !initialProgress?.locator ||
            hasUserNavigatedRef.current
        )
            return;

        const progressKey = getLocatorKey(initialProgress.locator);
        if (!progressKey || restoredInitialProgressKeyRef.current === progressKey) return;

        const restoredPage = getPdfPageFromLocator(initialProgress.locator);
        if (restoredPage) {
            restoredInitialProgressKeyRef.current = progressKey;
            setPageNumber((prev) => {
                const nextPage = clampNumber(restoredPage, 1, numPages);
                if (prev !== nextPage) pendingPositionRef.current = { page: nextPage, fraction: 0 };
                return prev === nextPage ? prev : nextPage;
            });
        }
    }, [initialProgress?.id, initialProgress?.locator, numPages, invalidInitialStart]);

    const printedPageLabel =
        visiblePages.length === 1
            ? String(pageLabels?.[(visiblePages[0] ?? pageNumber) - 1] || '').trim()
            : '';

    useEffect(() => {
        // An address-supplied start beyond the document opens at its last page,
        // but records nothing until the member turns a page themselves: the
        // opening location must not overwrite their saved place.
        if (!numPages || (invalidInitialStart && !hasUserNavigatedRef.current)) return;
        const locator = {
            format: 'pdf',
            page: pageNumber,
            page_count: numPages,
            page_mode: pageMode,
            visible_pages: visiblePages,
            ...(printedPageLabel && printedPageLabel !== String(pageNumber)
                ? { page_label: printedPageLabel }
                : {}),
        };
        /* translators: %s: current page number or page range. */
        let locationLabel: string = sprintf(__('Page %s', 'free-library'), pageLabel);
        if (
            visiblePages.length === 1 &&
            printedPageLabel &&
            printedPageLabel !== String(pageNumber)
        ) {
            locationLabel = sprintf(
                /* translators: 1: physical page number, 2: the page's printed label. */
                __('Page %1$s (%2$s)', 'free-library'),
                String(pageNumber),
                printedPageLabel,
            );
        }
        const userInitiated = userTurnRef.current;
        userTurnRef.current = false;
        onLocationChange({
            format: 'pdf',
            locator,
            progress_percent: progress,
            label: locationLabel,
            key: getLocatorKey(locator),
            observed_at: Date.now(),
            ...(userInitiated ? { user_initiated: true } : {}),
        });
    }, [
        numPages,
        onLocationChange,
        pageLabel,
        pageMode,
        pageNumber,
        progress,
        visiblePages,
        invalidInitialStart,
        printedPageLabel,
    ]);

    const loadingStatus = words.loading(downloadProgress);

    return (
        <div ref={pdfRootRef} className="relative flex h-full min-h-0 min-w-0 flex-col">
            {invalidInitialStart && !startNoticeDismissed && (
                <div
                    role="alert"
                    className="flex items-center gap-3 border-b fl-border-border fl-bg-surface px-3 py-2 text-sm fl-text-text"
                >
                    <p className="m-0 min-w-0 flex-1">
                        {__(
                            'The selected reading position is outside this PDF. It opened at the last page.',
                            'free-library',
                        )}
                    </p>
                    <button
                        type="button"
                        className="button button-small"
                        onClick={() => setStartNoticeDismissed(true)}
                    >
                        {__('Dismiss', 'free-library')}
                    </button>
                </div>
            )}
            {!displaySlot.compact && (
                <ReaderPlaceBar
                    label={words.controls}
                    chapter={place?.chapter || ''}
                    detail={place?.detail || ''}
                    progress={progress}
                    floating={isFullscreen}
                    hidden={chromeHidden}
                    layoutHidden={manualControls && chromeHidden}
                    canGoPrevious={canGoPrevious}
                    canGoNext={canGoNext}
                    onPrevious={goPrevious}
                    onNext={goNext}
                    {...(numPages > 0
                        ? { page: { value: pageNumber, count: numPages, onGoTo: goToPage } }
                        : {})}
                    zoom={{
                        percentage: zoom,
                        canZoomIn: zoom < 2,
                        canZoomOut: zoom > 0.6,
                        onZoomIn: zoomPdfIn,
                        onZoomOut: zoomPdfOut,
                    }}
                    {...(onReaderInteraction ? { onInteraction: onReaderInteraction } : {})}
                />
            )}
            {displaySlot.slot &&
                createPortal(
                    <PdfDisplaySections
                        eink={eink}
                        backdrop={backdrop}
                        onBackdropChange={(next) => {
                            setBackdrop(next);
                            savePdfBackdrop(next);
                        }}
                        viewMode={shownViewMode}
                        spreadAvailable={spreadAvailable}
                        onViewModeChange={selectViewMode}
                        fitMode={fitMode}
                        onFitModeChange={selectFitMode}
                        highContrast={highContrast}
                        onHighContrastChange={setHighContrast}
                    />,
                    displaySlot.slot,
                )}
            <ReaderTouchPager
                visible={isFullscreen && chromeHidden}
                indicator={`${pageLabel} / ${numPages || '-'}`}
                canGoPrevious={canGoPrevious}
                canGoNext={canGoNext}
                onPrevious={goPrevious}
                onNext={goNext}
            />
            <div
                data-pdf-high-contrast={highContrast ? 'true' : undefined}
                data-pdf-backdrop={eink ? 'eink' : backdrop}
                className={`relative min-h-0 min-w-0 flex-1 ${eink ? 'fl-reader-eink-paper' : ''}`}
                style={surfaceBackground ? { backgroundColor: surfaceBackground } : undefined}
            >
                {/* One loading cover over the whole surface, in the app's colours, until the
                    document opens: react-pdf's own slot sits in a shrink-wrapped row. */}
                {!currentDocument && failedOwner !== assetOwner && (
                    <ReaderLoading overlay status={loadingStatus} />
                )}
                {/* This focusable read-only document surface stays scroll-tracked and keyboard reachable. */}
                <div
                    ref={viewportRef}
                    role="region"
                    onScroll={trackScrollPosition}
                    aria-label={words.document}
                    tabIndex={0}
                    onPointerDown={(event) => {
                        const target = event.target as Element | null;
                        if (target?.closest?.('button, a, input, textarea, select')) return;
                        event.currentTarget.focus({ preventScroll: true });
                    }}
                    className={`absolute inset-0 overflow-auto ${isFullscreen ? 'p-0.5 pb-12 sm:p-4 sm:pointer-coarse:pb-14' : 'p-1.5 sm:p-5'}`}
                >
                    <Suspense fallback={null}>
                        <DocumentComponent
                            file={file as NonNullable<DocumentProps['file']>}
                            {...(pdfDocumentOptions ? { options: pdfDocumentOptions } : {})}
                            noData={null}
                            onLoadProgress={({ loaded, total }) => {
                                setDownloadProgress(total ? Math.round((loaded / total) * 100) : 0);
                                // The first data carries the file's length.
                                trackLoadSize(total);
                            }}
                            onLoadError={handleDocumentError}
                            onSourceError={handleDocumentError}
                            onItemClick={({ pageNumber: targetPage }) =>
                                onNavigate({ format: 'pdf', page: targetPage })
                            }
                            onLoadSuccess={(pdfDocument) => {
                                if (committedOwner.current?.assetOwner !== assetOwner) return;
                                setPageLabels(null);
                                if (typeof pdfDocument.getPageLabels === 'function') {
                                    void pdfDocument
                                        .getPageLabels()
                                        .then((labels) => {
                                            if (
                                                committedOwner.current?.assetOwner === assetOwner &&
                                                Array.isArray(labels)
                                            )
                                                setPageLabels(labels.map((label) => String(label)));
                                        })
                                        .catch(() => undefined);
                                }
                                onDocumentLoaded(pdfDocument);
                                setLoadedDocument({ owner: assetOwner, document: pdfDocument });
                                onSearchReady(pdfSearch(pdfDocument));
                                const loadedPages = pdfDocument.numPages;
                                setNumPages(loadedPages);
                                setPageRenderFailures({});
                                const restoredPage = getPdfPageFromLocator(
                                    initialProgress?.locator,
                                );
                                if (restoredPage) {
                                    restoredInitialProgressKeyRef.current = getLocatorKey(
                                        initialProgress?.locator,
                                    );
                                }
                                const openingPage = restoredPage
                                    ? clampNumber(restoredPage, 1, loadedPages)
                                    : 1;
                                pendingPositionRef.current = { page: openingPage, fraction: 0 };
                                setPageNumber(openingPage);
                            }}
                            loading={null}
                            error={
                                <div className="p-8 text-center fl-text-danger">
                                    {words.loadError}
                                </div>
                            }
                            className={`relative mx-auto flex w-max min-w-full ${isScrolling ? 'flex-col items-center gap-4' : `items-start justify-center ${pageMode === 'spread' ? 'gap-4' : ''}`}`}
                        >
                            {virtualScroll && windowStart > 1 && (
                                <div
                                    aria-hidden="true"
                                    style={{
                                        height: beforeSpacerHeight,
                                        flexShrink: 0,
                                    }}
                                />
                            )}
                            {renderedPages.map((currentPageNumber) => {
                                const isHidden =
                                    !isScrolling && !visiblePages.includes(currentPageNumber);
                                const shouldRender = isScrolling
                                    ? nearbyPages.has(currentPageNumber) ||
                                      currentPageNumber === pageNumber
                                    : !isHidden || canPreload;
                                const pageSize =
                                    pageSizes[currentPageNumber] || DEFAULT_PDF_PAGE_SIZE;
                                const pageAspectRatio = getPdfAspectRatioFromSize(pageSize);
                                const pageRenderWidth = getPageRenderWidth(currentPageNumber);
                                const pagePlaceholderStyle = {
                                    minHeight: Math.max(
                                        1,
                                        Math.round(pageRenderWidth / pageAspectRatio),
                                    ),
                                    width: pageRenderWidth,
                                };
                                const highlightsForPage = highlightAnnotations.flatMap(
                                    (annotation) => {
                                        const rects = getPdfHighlightRectsFromLocator(
                                            annotation.locator,
                                        );
                                        // The first rectangle on this page is the focus
                                        // stop; the rest only paint the same highlight.
                                        const firstOnPage = rects.findIndex(
                                            (rect) => rect.page === currentPageNumber,
                                        );
                                        return rects
                                            .map((rect, rectIndex) => ({
                                                annotation,
                                                rect,
                                                rectIndex,
                                                focusable: rectIndex === firstOnPage,
                                            }))
                                            .filter(({ rect }) => rect.page === currentPageNumber);
                                    },
                                );

                                return (
                                    <div
                                        key={currentPageNumber}
                                        className="relative flex-shrink-0 overflow-hidden rounded shadow"
                                        data-reader-page-number={
                                            isHidden ? undefined : currentPageNumber
                                        }
                                        aria-hidden={isHidden || undefined}
                                        style={{
                                            ...pagePlaceholderStyle,
                                            display: isHidden ? 'none' : undefined,
                                        }}
                                    >
                                        {shouldRender && (
                                            <ReaderPdfPage
                                                key={`${currentPageNumber}:${pageRetries[currentPageNumber] ?? 0}`}
                                                highlights={searchHighlights}
                                                rootRef={pdfRootRef}
                                                pageNumber={currentPageNumber}
                                                width={pageRenderWidth}
                                                devicePixelRatio={pdfDevicePixelRatio}
                                                renderAnnotationLayer={!isHidden}
                                                renderTextLayer={!isHidden}
                                                onLoadSuccess={(page) => {
                                                    const nextSize = getPdfPageSize(page);
                                                    const previousSize =
                                                        pageSizes[currentPageNumber] ||
                                                        DEFAULT_PDF_PAGE_SIZE;
                                                    if (
                                                        isScrolling &&
                                                        (Math.abs(
                                                            previousSize.width - nextSize.width,
                                                        ) > 0.5 ||
                                                            Math.abs(
                                                                previousSize.height -
                                                                    nextSize.height,
                                                            ) > 0.5)
                                                    )
                                                        rememberPosition();
                                                    setPageSizes((previous) => {
                                                        const existing =
                                                            previous[currentPageNumber];
                                                        if (
                                                            existing &&
                                                            Math.abs(
                                                                existing.width - nextSize.width,
                                                            ) < 0.5 &&
                                                            Math.abs(
                                                                existing.height - nextSize.height,
                                                            ) < 0.5
                                                        )
                                                            return previous;
                                                        return {
                                                            ...previous,
                                                            [currentPageNumber]: nextSize,
                                                        };
                                                    });
                                                }}
                                                onLoadError={onAssetError}
                                                onRenderError={() => {
                                                    // A page failure stays on its page: the
                                                    // document loaded, so it is not an asset
                                                    // failure, and a full reload would discard
                                                    // the page's own error and retry.
                                                    setPageRenderFailures((previous) => ({
                                                        ...previous,
                                                        [currentPageNumber]: true,
                                                    }));
                                                }}
                                                onRenderSuccess={() => {
                                                    readyPagesRef.current.add(currentPageNumber);
                                                    if (
                                                        visiblePages.every((number) =>
                                                            readyPagesRef.current.has(number),
                                                        )
                                                    )
                                                        setCanPreload(true);
                                                    setPageRenderFailures((previous) => {
                                                        if (!previous[currentPageNumber])
                                                            return previous;
                                                        const next = { ...previous };
                                                        delete next[currentPageNumber];
                                                        return next;
                                                    });
                                                }}
                                                error={
                                                    <div
                                                        className="flex flex-shrink-0 items-center justify-center rounded border fl-border-danger fl-bg-danger-surface p-6 text-center text-sm font-medium fl-text-danger"
                                                        style={pagePlaceholderStyle}
                                                        role="alert"
                                                    >
                                                        {words.pageError}
                                                    </div>
                                                }
                                                loading={
                                                    <div
                                                        className="fl-skeleton flex flex-shrink-0 items-center justify-center rounded"
                                                        style={pagePlaceholderStyle}
                                                    >
                                                        <span className="sr-only">
                                                            {__('Loading page...', 'free-library')}
                                                        </span>
                                                    </div>
                                                }
                                                className="overflow-hidden rounded"
                                            />
                                        )}
                                        {pageRenderFailures[currentPageNumber] && (
                                            <div
                                                className="absolute inset-0 z-20 flex items-center justify-center border fl-border-danger fl-bg-danger-surface p-6 text-center text-sm font-medium fl-text-danger"
                                                role="alert"
                                            >
                                                <div>
                                                    <p>{words.pageError}</p>
                                                    <button
                                                        type="button"
                                                        className="button mt-3"
                                                        onClick={() => {
                                                            setPageRenderFailures((previous) => {
                                                                if (!previous[currentPageNumber])
                                                                    return previous;
                                                                const next = {
                                                                    ...previous,
                                                                };
                                                                delete next[currentPageNumber];
                                                                return next;
                                                            });
                                                            setPageRetries((previous) => ({
                                                                ...previous,
                                                                [currentPageNumber]:
                                                                    (previous[currentPageNumber] ??
                                                                        0) + 1,
                                                            }));
                                                        }}
                                                    >
                                                        {__('Try again', 'free-library')}
                                                    </button>
                                                </div>
                                            </div>
                                        )}
                                        {highlightsForPage.length > 0 && (
                                            <div className="pointer-events-none absolute inset-0 z-10 overflow-hidden">
                                                {highlightsForPage.map(
                                                    ({
                                                        annotation,
                                                        rect,
                                                        rectIndex,
                                                        focusable,
                                                    }) => {
                                                        const isActive =
                                                            activeAnnotationId === annotation.id;
                                                        const label =
                                                            getReaderNotePlainText(
                                                                annotation.note,
                                                            ) ||
                                                            annotation.selected_text ||
                                                            __('Saved highlight', 'free-library');
                                                        // One tab stop per highlight on this page:
                                                        // every other rectangle only paints it.
                                                        return (
                                                            <button
                                                                key={`${annotation.id}-${rectIndex}`}
                                                                type="button"
                                                                tabIndex={
                                                                    focusable ? undefined : -1
                                                                }
                                                                aria-hidden={
                                                                    focusable ? undefined : true
                                                                }
                                                                aria-label={
                                                                    focusable ? label : undefined
                                                                }
                                                                data-reader-saved-highlight={
                                                                    isActive ? 'active' : 'saved'
                                                                }
                                                                onClick={(event) => {
                                                                    event.preventDefault();
                                                                    event.stopPropagation();
                                                                    onAnnotationSelect(
                                                                        annotation,
                                                                        event.currentTarget,
                                                                    );
                                                                }}
                                                                className={`pointer-events-auto absolute rounded-[1px] transition-colors focus:outline-none focus-visible:ring-1 focus-visible:ring-[var(--iarf-appearance-focus)] ${
                                                                    isActive
                                                                        ? 'shadow-[inset_0_-1px_0_var(--iarf-appearance-warning)]'
                                                                        : 'hover:brightness-90'
                                                                }`}
                                                                style={{
                                                                    ...getPdfHighlightRectStyle(
                                                                        rect,
                                                                    ),
                                                                    // A wash of the semantic warning colour
                                                                    // stays legible over the page in every
                                                                    // appearance; E-ink swaps it for its own
                                                                    // saved-highlight border.
                                                                    backgroundColor: `color-mix(in srgb, var(--iarf-appearance-warning, #6b4900) ${isActive ? 45 : 28}%, transparent)`,
                                                                }}
                                                                title={label}
                                                            />
                                                        );
                                                    },
                                                )}
                                            </div>
                                        )}
                                    </div>
                                );
                            })}
                            {virtualScroll && windowEnd < numPages && (
                                <div
                                    aria-hidden="true"
                                    style={{
                                        height: afterSpacerHeight,
                                        flexShrink: 0,
                                    }}
                                />
                            )}
                        </DocumentComponent>
                    </Suspense>
                </div>
            </div>
        </div>
    );
};

export default PdfReader;
