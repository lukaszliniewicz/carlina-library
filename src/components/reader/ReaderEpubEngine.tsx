import type { Book, Contents, Location, Rendition } from 'epubjs';
import type Navigation from 'epubjs/types/navigation';
import type { RenditionOptions } from 'epubjs/types/rendition';
import type Section from 'epubjs/types/section';
import { mapEpubTocEntries, savedEpubHighlightAt } from './readerEpubNavigation';
import { createPortal, useEffect, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { readerWorkerUrl } from './readerAssetUrls';
import { ReaderPlaceBar, ReaderTouchPager } from './ReaderEngineControls';
import { isAnchoredReaderAnnotation } from './readerAnnotationPresentation';
import {
    READER_ACTION_SHORTCUT_EVENT,
    isReaderKeyboardEventEditable,
    isReaderKeyboardEventControl,
    readerActionKey,
    useReaderActionKeys,
} from './readerKeyboard';
import {
    clearReaderTextSelection,
    getSelectionBoundsFromValues,
    getSelectionKey,
    type ReaderTextSelectionState,
} from './readerSelection';
import type {
    ReaderLocationState,
    ReaderContentEntry,
    ReaderJumpRequest,
} from './readerNavigationTypes';
import type { ReaderProgress } from './readerProgressRecords';
import type { ReaderAnnotation } from './readerAnnotations';
import type { SearchBook, BookSearchHighlights } from './bookSearchTypes';
import { epubSearch } from './bookSearchEngines';
import { epubSearchHighlights } from './bookSearchHighlights';
import { readReaderPreferences, saveReaderPreferences } from './readerPreferences';
import { prepareEpubFont, type EpubFont } from './epubFonts';
import { createReaderPageNavigation } from './readerPageNavigation';
import { readEpubMarkerPage } from './readerEpubMarker';
import type { MarkerPage } from './readerMarkerGlass';
import { type ReaderMarker, ReaderMarkerSheet } from './ReaderMarkerSheet';
import {
    applyEpubReadingTheme,
    applyEpubStylesToContents,
    epubGeometryChanged,
    installEpubLayout,
    getEpubBackgroundColors,
    getEpubSurface,
    getEpubPageGap,
    normalizeReaderColor,
    reflowEpubInPlace,
    type EpubAppearance,
    type ReaderSurfaceTone,
} from './epubAppearance';
import { EpubDisplaySections } from './EpubDisplaySections';
import { useReaderDisplaySlot, useReaderPager } from './ReaderDisplayPanel';
import {
    isCompactReaderScreen,
    marginSteps,
    type MarginStep,
    useCompactReaderScreen,
    stepEpubFontSize,
} from './readerDisplaySteps';
import { readerPlaceDetail } from './readerPlace';
import { createEpubNoteController, type EpubNoteState } from './epubNotes';
import { EpubNotePopover } from './EpubNotePopover';
import { resolveEpubLayout, type EpubColumnMode, type EpubReadingWidth } from './epubLayout';
import { useAppearanceMode } from '../../contexts/AppearanceContext';
import { useDisplayPolicy, useDisplayVariant } from '../../display/useLibraryDisplay';
import { getEpubCfiFromLocator, getEpubHrefFromLocator, getLocatorKey } from './locatorUtils';
import { clampNumber } from './readerSizing';
import { keyShowsReaderBars } from './readerControlsMode';
import { ReaderLoading } from './ReaderLoading';
import { epubTocFragmentAt, epubTocFragmentsByDocument } from './epubTocAnchor';
import { epubReference } from './readerShareLinks';
import { wholeBookCache } from './readerBookCache';
import type { StoredFormat } from './readerPayload';
import type { ReaderAssetSource } from './useReaderAssetSource';

// Matches the length of the arrival flash in the app stylesheet.
const EPUB_LOCATED_FLASH_MS = 1600;

// epub.js 0.3.93 emits displayError when the manager fails, without settling
// the promise display() returned; treat either signal as one failed display.
const displayRendition = (rendition: Rendition, target?: string): Promise<void> =>
    new Promise((resolve, reject) => {
        let settled = false;
        const detach = () => {
            if (settled) return false;
            settled = true;
            rendition.off('displayError', onDisplayError);
            return true;
        };
        const onDisplayError = (error: unknown) => {
            if (detach()) reject(error);
        };
        rendition.on('displayError', onDisplayError);
        void Promise.resolve(
            target === undefined ? rendition.display() : rendition.display(target),
        ).then(
            () => {
                if (detach()) resolve();
            },
            (error: unknown) => {
                if (detach()) reject(error);
            },
        );
    });

// epub.js copies the spine's page-progression-direction into its settings on
// start; the declared options type omits the field.
const progressesRightToLeft = (rendition: Rendition) =>
    Reflect.get(rendition.settings, 'direction') === 'rtl';

// Arrow keys follow the visible page direction, as the pager and tap zones do:
// in a right-to-left book the right arrow goes back and the left arrow forward.
const arrowTurnDirection = (
    rendition: Rendition | null,
    key: string,
): 'previous' | 'next' | null => {
    if (!rendition || (key !== 'ArrowLeft' && key !== 'ArrowRight')) return null;
    const forward = key === 'ArrowRight';
    return forward !== progressesRightToLeft(rendition) ? 'next' : 'previous';
};

// A visible text anchor avoids the drift of rounded SDK CFIs after reflow.
const getVisibleEpubAnchor = (
    currentContents: readonly Contents[],
    container: HTMLElement | null,
): string => {
    if (!container) return '';
    const viewport = container.getBoundingClientRect();
    for (const contents of currentContents) {
        const doc = contents.document;
        const frame = doc?.defaultView?.frameElement?.getBoundingClientRect();
        if (!frame || !doc.body) continue;
        const walker = doc.createTreeWalker(doc.body, 4 /* SHOW_TEXT */);
        let node = walker.nextNode();
        while (node) {
            if (node.textContent?.trim()) {
                const range = doc.createRange();
                range.selectNodeContents(node);
                for (const rect of Array.from(range.getClientRects())) {
                    const left = Math.max(rect.left, viewport.left - frame.left);
                    const right = Math.min(rect.right, viewport.right - frame.left);
                    if (
                        right - left < 2 ||
                        rect.height <= 0 ||
                        rect.top + frame.top < viewport.top ||
                        rect.bottom + frame.top > viewport.bottom
                    )
                        continue;
                    const x = left + Math.min(12, (right - left) / 2);
                    const y = rect.top + rect.height / 2;
                    const caret = doc.caretRangeFromPoint?.(x, y);
                    if (caret?.startContainer.nodeType === 3) return contents.cfiFromRange(caret);
                    const position = doc.caretPositionFromPoint?.(x, y);
                    if (position?.offsetNode.nodeType === 3) {
                        range.setStart(position.offsetNode, position.offset);
                        range.collapse(true);
                        return contents.cfiFromRange(range);
                    }
                }
            }
            node = walker.nextNode();
        }
    }
    return '';
};

// Reuse available locations; ordinary reading never generates a whole-book index.
const getEpubProgressPercent = (book: Book, cfi: string, location?: Location) => {
    try {
        const generatedLocations = Number(book.locations?.length?.() || 0);
        if (generatedLocations > 0 && book.locations?.percentageFromCfi) {
            const generated = Number(book.locations.percentageFromCfi(cfi));
            if (Number.isFinite(generated)) return clampNumber(Math.round(generated * 100), 0, 100);
        }

        const section = location?.start || book.spine?.get?.(cfi);
        const sectionIndex = Number(section?.index);
        // The SDK omits spineItems from its declarations. Reading only its
        // array length keeps relocation O(1), without generating locations.
        const sections: unknown = Reflect.get(book.spine, 'spineItems');
        const sectionCount = Array.isArray(sections) ? sections.length : 0;
        if (!Number.isFinite(sectionIndex) || sectionIndex < 0 || sectionCount < 1) return 0;
        if (location?.atEnd) return 100;

        const displayedPage = Number(location?.start?.displayed?.page || 1);
        const displayedTotal = Math.max(1, Number(location?.start?.displayed?.total || 1));
        const withinSection = clampNumber((displayedPage - 1) / displayedTotal, 0, 0.999);
        return clampNumber(
            Math.round(((sectionIndex + withinSection) / sectionCount) * 100),
            0,
            100,
        );
    } catch {
        return 0;
    }
};

// The middle margin step for this screen; phones get narrower margins.
const getDefaultEpubPageMargin = () => marginSteps(isCompactReaderScreen()).normal;

const EpubReader = ({
    assetUrl,
    assetSource,
    initialProgress,
    jumpRequest,
    annotations,
    activeAnnotationId,
    chromeHidden = false,
    isFullscreen = false,
    onLocationChange,
    onContentsChange,
    onTextSelection,
    onSearchReady,
    searchHighlights,
    onNavigate,
    onRememberPosition,
    onAssetError,
    onAnnotationSelect,
    onReaderInteraction,
    onToggleControls,
    place,
    marker,
    storedFormat,
}: {
    assetUrl: string;
    /** Set for a Kindle book, which becomes an EPUB before it is opened. */
    storedFormat?: StoredFormat | undefined;
    assetSource?: ReaderAssetSource | null;
    initialProgress: ReaderProgress | null;
    jumpRequest: ReaderJumpRequest | null;
    annotations: ReaderAnnotation[];
    activeAnnotationId: number | null;
    chromeHidden?: boolean;
    /** The bars float over the page (phones). */
    isFullscreen?: boolean;
    /** Manual (E-ink) mode: the place bar docks, or leaves the layout when hidden. */
    onLocationChange: (location: ReaderLocationState) => void;
    onContentsChange: (contents: ReaderContentEntry[]) => void;
    onTextSelection: (selection: ReaderTextSelectionState) => void;
    onSearchReady: (search: SearchBook) => void;
    searchHighlights: BookSearchHighlights;
    onNavigate: (locator: unknown) => void;
    onRememberPosition: () => void;
    onAssetError: () => void;
    onAnnotationSelect: (annotation: ReaderAnnotation, anchor?: HTMLElement | null) => void;
    onToggleControls?: () => void;
    onReaderInteraction?: () => void;
    /** The chapter and page the coordinator names from the book's contents. */
    place?: { chapter: string; detail: string };
    /** Set while the marker is on. */
    marker?: ReaderMarker | null;
}) => {
    const [preferences] = useState(readReaderPreferences);
    const [epubRuntime, setEpubRuntime] = useState<typeof import('./epubRuntime') | null>(null);
    const [downloadProgress, setDownloadProgress] = useState({ loaded: 0, total: 0 });
    const [isOpening, setIsOpening] = useState(true);
    useEffect(() => {
        let active = true;
        void import('./epubRuntime')
            .then((module) => {
                if (active) setEpubRuntime(module);
            })
            .catch(() => {
                if (active) {
                    setError(__('Unable to load the EPUB reader.', 'free-library'));
                    onAssetError();
                }
            });
        return () => {
            active = false;
        };
    }, [onAssetError]);
    const appearanceMode = useAppearanceMode();
    const displayPolicy = useDisplayPolicy();
    const displayProfile = displayPolicy.profile;
    const backgroundColors = getEpubBackgroundColors(appearanceMode);
    const containerRef = useRef<HTMLDivElement | null>(null);
    const epubSurfaceRef = useRef<HTMLDivElement | null>(null);
    const noteControllerRef = useRef<ReturnType<typeof createEpubNoteController> | null>(null);
    const [epubNote, setEpubNote] = useState<EpubNoteState | null>(null);
    const renditionRef = useRef<Rendition | null>(null);
    const markerGlassRef = useRef<{ drop: () => void } | null>(null);
    const readMarkerPageRef = useRef<() => MarkerPage | 'loading' | 'no-text'>(() => 'loading');
    const readerInteractionRef = useRef(onReaderInteraction);
    const barsFloatRef = useRef(isFullscreen);
    barsFloatRef.current = isFullscreen;
    const toggleControlsRef = useRef(onToggleControls);
    toggleControlsRef.current = onToggleControls;
    const locationChangeRef = useRef(onLocationChange);
    const textSelectionRef = useRef(onTextSelection);
    const onContentsChangeRef = useRef(onContentsChange);
    onContentsChangeRef.current = onContentsChange;
    const initialProgressRef = useRef(initialProgress);
    const jumpRequestRef = useRef(jumpRequest);
    // Read when the book opens; a new source object alone must not reopen it.
    const assetSourceRef = useRef(assetSource);
    assetSourceRef.current = assetSource;
    const progressRef = useRef(0);
    const readingSettingsRef = useRef<EpubAppearance>({
        surfaceTone: 'neutral',
        appearanceMode,
        customBackground: null,
        lineHeight: 1.65,
        pageMargin: getDefaultEpubPageMargin(),
        fontSize: 100,
        font: 'system',
        pageMode: 'auto',
        readingWidth: 'comfortable',
        ...preferences,
        displayProfile,
        ...(displayProfile === 'eink' ? { pageMode: 'single' } : {}),
    });
    const appliedSettingsRef = useRef(readingSettingsRef.current);
    const restoredInitialCfiRef = useRef('');
    const reflowAnchorRef = useRef('');
    const settingsAnchorRef = useRef('');
    const hasUserNavigatedRef = useRef(false);
    const userTurnRef = useRef(false);
    const activeEpubHighlightCfisRef = useRef<string[]>([]);
    // The saved item a jump has just arrived at, marked until its flash has played.
    const [locatedAnnotationId, setLocatedAnnotationId] = useState<number | null>(null);
    useEffect(() => {
        if (locatedAnnotationId === null) return undefined;
        const timer = window.setTimeout(() => setLocatedAnnotationId(null), EPUB_LOCATED_FLASH_MS);
        return () => window.clearTimeout(timer);
    }, [locatedAnnotationId]);
    const [pageIndicator, setPageIndicator] = useState('');
    const [canGoPreviousPage, setCanGoPreviousPage] = useState(true);
    const [canGoNextPage, setCanGoNextPage] = useState(true);
    const [progress, setProgress] = useState(0);
    const [fontSize, setFontSize] = useState(preferences.fontSize ?? 100);
    useReaderActionKeys((key) => {
        if (key !== '+' && key !== '-') return false;
        setFontSize((size) => stepEpubFontSize(size, key === '+' ? 1 : -1));
        return true;
    });
    const [font, setFont] = useState<EpubFont>(preferences.font ?? 'system');
    const [requestedFont, setRequestedFont] = useState<EpubFont>(preferences.font ?? 'system');
    const [fontLoading, setFontLoading] = useState(false);
    const [fontError, setFontError] = useState('');
    const fontRequestRef = useRef(0);
    const fontAssetBase = new URL('reader-fonts/', readerWorkerUrl).href;
    const selectFont = async (next: EpubFont) => {
        const request = ++fontRequestRef.current;
        setRequestedFont(next);
        setFontError('');
        setFontLoading(next !== 'system');
        try {
            const currentDocs = () =>
                renditionRef.current && epubRuntime
                    ? epubRuntime
                          .readEpubContents(renditionRef.current.getContents())
                          .map((contents) => contents.document)
                    : [];
            let docs = currentDocs();
            for (;;) {
                await prepareEpubFont(next, docs, fontAssetBase);
                if (fontRequestRef.current !== request) return;
                const liveDocs = currentDocs();
                if (liveDocs.every((doc: Document) => docs.includes(doc))) break;
                docs = liveDocs;
            }
            setFont(next);
        } catch {
            if (fontRequestRef.current !== request) return;
            setRequestedFont(font);
            setFontError(
                __(
                    'This font could not be loaded. Your previous font is still in use. Please try again.',
                    'free-library',
                ),
            );
        } finally {
            if (fontRequestRef.current === request) setFontLoading(false);
        }
    };
    useEffect(
        () => () => {
            fontRequestRef.current++;
        },
        [],
    );

    const [lineHeight, setLineHeight] = useState(preferences.lineHeight ?? 1.65);
    // The step is the choice; its width follows the layout, so a rotation keeps the name.
    const compactScreen = useCompactReaderScreen();
    const [marginStep, setMarginStep] = useState<MarginStep>(preferences.margins ?? 'normal');
    const pageMargin = marginSteps(compactScreen)[marginStep];
    const [standardPageMode, setStandardPageMode] = useState<EpubColumnMode>(
        preferences.pageMode ?? 'auto',
    );
    const [pageMode, setPageMode] = useDisplayVariant<EpubColumnMode>(
        standardPageMode,
        setStandardPageMode,
        'single',
    );
    const [readingWidth, setReadingWidth] = useState<EpubReadingWidth>(
        preferences.readingWidth ?? 'comfortable',
    );
    const [availableWidth, setAvailableWidth] = useState(0);
    const [surfaceTone, setSurfaceTone] = useState<ReaderSurfaceTone>(
        preferences.surfaceTone ?? 'neutral',
    );
    const [customBackground, setCustomBackground] = useState<string | null>(
        preferences.customBackground ?? null,
    );
    const [error, setError] = useState('');
    // The book's page progression, known once the rendition has started.
    const [rightToLeft, setRightToLeft] = useState(false);

    useEffect(() => {
        readerInteractionRef.current = onReaderInteraction;
    }, [onReaderInteraction]);

    useEffect(() => {
        locationChangeRef.current = onLocationChange;
        textSelectionRef.current = onTextSelection;
    }, [onLocationChange, onTextSelection]);

    useEffect(() => {
        initialProgressRef.current = initialProgress;
        jumpRequestRef.current = jumpRequest;
        progressRef.current = progress;
    }, [initialProgress, jumpRequest, pageMode, progress]);

    // Keep chapter hooks current before passive book creation or queued rendering.
    useLayoutEffect(() => {
        readingSettingsRef.current = {
            surfaceTone,
            appearanceMode,
            displayProfile,
            customBackground,
            lineHeight,
            pageMargin,
            fontSize,
            font,
            pageMode,
            readingWidth,
        };
    }, [
        font,
        fontSize,
        lineHeight,
        pageMargin,
        surfaceTone,
        customBackground,
        pageMode,
        readingWidth,
        appearanceMode,
        displayProfile,
    ]);

    useEffect(() => {
        saveReaderPreferences(
            {
                surfaceTone,
                customBackground,
                lineHeight,
                pageMargin,
                fontSize,
                font,
                pageMode: standardPageMode,
                readingWidth,
            },
            compactScreen,
        );
    }, [
        compactScreen,
        font,
        fontSize,
        lineHeight,
        pageMargin,
        surfaceTone,
        customBackground,
        standardPageMode,
        readingWidth,
    ]);

    useEffect(() => {
        const handleEpubWindowKeyDown = (event: KeyboardEvent) => {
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

            const direction = arrowTurnDirection(renditionRef.current, event.key);
            if (direction) {
                event.preventDefault();
                hasUserNavigatedRef.current = true;
                userTurnRef.current = true;
                settingsAnchorRef.current = '';
                if (direction === 'next') renditionRef.current?.next();
                else renditionRef.current?.prev();
            }
        };

        window.addEventListener('keydown', handleEpubWindowKeyDown);
        return () => window.removeEventListener('keydown', handleEpubWindowKeyDown);
    }, []);

    useEffect(() => {
        if (!containerRef.current || !epubSurfaceRef.current || !epubRuntime) return;

        const container = containerRef.current;
        const surface = epubSurfaceRef.current;
        restoredInitialCfiRef.current = '';
        reflowAnchorRef.current = '';
        settingsAnchorRef.current = '';
        hasUserNavigatedRef.current = false;
        userTurnRef.current = false;
        setError('');
        setProgress(0);
        setPageIndicator('');
        onContentsChangeRef.current([]);
        const unloadable = storedFormat
            ? __('Unable to load this book.', 'free-library')
            : __('Unable to load this EPUB.', 'free-library');
        /** Why the book cannot be opened at all. */
        let refusal = '';

        let book: Book;
        try {
            book = epubRuntime.createBook(
                assetUrl,
                (loaded, total) => setDownloadProgress({ loaded, total }),
                wholeBookCache(assetSourceRef.current),
                storedFormat
                    ? (bytes) =>
                          import('./kindle/kindleToEpub').then(({ kindleToEpub }) =>
                              kindleToEpub(bytes),
                          )
                    : undefined,
            );
            setIsOpening(true);
        } catch {
            setError(__('Unable to initialize the EPUB reader.', 'free-library'));
            return;
        }

        // gap is consumed by the installed manager but absent from its options type.
        const options: RenditionOptions & { gap: number } = {
            width: '100%',
            height: '100%',
            flow: 'paginated',
            spread:
                resolveEpubLayout(
                    readingSettingsRef.current,
                    container.parentElement?.clientWidth || container.clientWidth,
                ).columns === 2
                    ? 'always'
                    : 'none',
            minSpreadWidth: 640,
            gap: getEpubPageGap(readingSettingsRef.current.pageMargin),
        };
        const rendition = book.renderTo(container, options);
        const currentContents = () => epubRuntime.readEpubContents(rendition.getContents());

        let disposed = false;
        let disposeLayout: () => void = () => undefined;
        rendition.on('started', () => {
            if (disposed) return;
            setRightToLeft(progressesRightToLeft(rendition));
            disposeLayout = installEpubLayout(
                rendition,
                container,
                () => readingSettingsRef.current,
                () =>
                    settingsAnchorRef.current ||
                    getVisibleEpubAnchor(currentContents(), container) ||
                    rendition.location?.start?.cfi ||
                    '',
                (anchor) => {
                    reflowAnchorRef.current = anchor;
                    settingsAnchorRef.current = anchor;
                },
                () => {
                    reflowAnchorRef.current = '';
                    rendition.reportLocation();
                },
            );
        });
        renditionRef.current = rendition;

        const noteController = createEpubNoteController(book, (note) => {
            setEpubNote(note);
            // Opening a note is an interaction; closing it (for example on a
            // page turn) must not reveal reader controls hidden by a centre tap.
            // Nor may bars that stand in the layout move the page under it.
            if (note && barsFloatRef.current) readerInteractionRef.current?.();
        });
        noteControllerRef.current = noteController;
        setEpubNote(null);
        const attachPageNavigation = createReaderPageNavigation({
            // epub.js columns overflow horizontally by design; nested book
            // scrollers still retain native wheel behavior.
            isPaginationContainer: (element) =>
                element === element.ownerDocument.body ||
                element.classList.contains('epub-container'),
            // Reading width limits the stage, not the interactive page surface.
            // Include its surrounding margins in the same three-zone geometry.
            bounds: () => surface.getBoundingClientRect(),
            selectionActive: () =>
                currentContents().some((contents) =>
                    Boolean(contents.document?.getSelection()?.toString()),
                ),
            toggleControls: () => toggleControlsRef.current?.(),
            // Saved highlights are drawn over the chapter, outside its document.
            opensAt: (x, y) => savedEpubHighlightAt(surface, x, y) !== null,
            rightToLeft: () => progressesRightToLeft(rendition),
            turn: (direction) => {
                hasUserNavigatedRef.current = true;
                userTurnRef.current = true;
                settingsAnchorRef.current = '';
                return direction === 'previous' ? rendition.prev() : rendition.next();
            },
        });
        const detachPageNavigation = attachPageNavigation(surface);
        const noteCleanups = new Map<Document, () => void>();
        const contentOwners = new Map<Document, object>();
        const retireContent = (doc: Document) => {
            contentOwners.delete(doc);
            noteCleanups.get(doc)?.();
            noteCleanups.delete(doc);
        };
        rendition.hooks?.unloaded?.register?.((view: { contents?: Pick<Contents, 'document'> }) => {
            const doc = view.contents?.document;
            if (doc) retireContent(doc);
        });
        appliedSettingsRef.current = readingSettingsRef.current;
        applyEpubReadingTheme(currentContents(), readingSettingsRef.current, container);
        rendition.hooks?.content?.register?.(async (contents: Contents) => {
            if (disposed) return;
            const doc: Document = contents.document;
            retireContent(doc);
            const owner = {};
            contentOwners.set(doc, owner);
            const isCurrent = () =>
                !disposed && renditionRef.current === rendition && contentOwners.get(doc) === owner;
            try {
                let prepared: EpubFont;
                do {
                    if (!isCurrent()) return;
                    prepared = readingSettingsRef.current.font || 'system';
                    await prepareEpubFont(prepared, [contents.document], fontAssetBase);
                } while (prepared !== readingSettingsRef.current.font);
            } catch {
                if (!isCurrent()) return;
                setFontError(
                    __(
                        'This font could not be loaded. Please choose another font.',
                        'free-library',
                    ),
                );
            }
            if (!isCurrent()) return;
            applyEpubStylesToContents(contents, readingSettingsRef.current);
            noteCleanups.set(contents.document, noteController.attach(contents));

            const handleReaderInteraction = (event?: Event) => {
                if (event?.type === 'click' && (event.target as Element)?.closest?.('a[href]')) {
                    settingsAnchorRef.current = '';
                    onRememberPosition();
                    readerInteractionRef.current?.();
                } else if (event?.type !== 'click') {
                    readerInteractionRef.current?.();
                }
            };
            const detachNavigation = attachPageNavigation(
                contents.document,
                contents.document.defaultView?.frameElement,
            );
            const detachNote = noteCleanups.get(contents.document);
            const handleEpubKeyDown = (event: KeyboardEvent) => {
                if (keyShowsReaderBars(event.key, barsFloatRef.current)) handleReaderInteraction();
                if (
                    (event.ctrlKey || event.metaKey) &&
                    event.key.toLowerCase() === 'f' &&
                    !event.altKey
                ) {
                    event.preventDefault();
                    window.dispatchEvent(
                        new KeyboardEvent('keydown', {
                            key: 'f',
                            ctrlKey: event.ctrlKey,
                            metaKey: event.metaKey,
                        }),
                    );
                    return;
                }
                if (event.key === 'Escape' && !event.defaultPrevented) {
                    // Focus inside the book's frame never reaches the reader's
                    // own Escape handlers (popovers, book search, sheets): forward
                    // it through the host frame element so document listeners see it.
                    // The reader stands in a shadow tree, which only a composed event leaves.
                    event.preventDefault();
                    const frame = contents.document.defaultView?.frameElement;
                    (frame instanceof Element ? frame : window).dispatchEvent(
                        new KeyboardEvent('keydown', {
                            key: 'Escape',
                            bubbles: true,
                            cancelable: true,
                            composed: true,
                        }),
                    );
                    return;
                }
                // The frame hears the key first; the reader outside does what it stands for.
                const action = readerActionKey(event);
                if (action) {
                    event.preventDefault();
                    window.dispatchEvent(
                        new CustomEvent(READER_ACTION_SHORTCUT_EVENT, { detail: action }),
                    );
                    return;
                }
                if (
                    event.defaultPrevented ||
                    event.altKey ||
                    event.ctrlKey ||
                    event.metaKey ||
                    event.shiftKey ||
                    isReaderKeyboardEventEditable(event)
                )
                    return;

                const direction = arrowTurnDirection(renditionRef.current, event.key);
                if (direction) {
                    event.preventDefault();
                    hasUserNavigatedRef.current = true;
                    userTurnRef.current = true;
                    settingsAnchorRef.current = '';
                    if (direction === 'next') renditionRef.current?.next();
                    else renditionRef.current?.prev();
                }
            };
            noteCleanups.set(doc, () => {
                detachNote?.();
                detachNavigation();
                doc.removeEventListener('click', handleReaderInteraction, true);
                doc.removeEventListener('keydown', handleEpubKeyDown, true);
            });
            try {
                contents.document?.addEventListener?.('click', handleReaderInteraction, true);
                contents.document?.addEventListener?.('keydown', handleEpubKeyDown, true);
            } catch {
                // Cross-document interaction hooks are best-effort inside EPUB iframes.
            }
        });

        let prefetchTimer: ReturnType<typeof setTimeout> | undefined;
        let prefetchGeneration = 0;
        let prefetchedSection: Section | null = null;
        let prefetchInFlight = false;
        let prefetchIndex = 0;
        const prefetchNext = (index: number) => {
            prefetchIndex = index;
            clearTimeout(prefetchTimer);
            const generation = ++prefetchGeneration;
            // next() declares SpineItem, but the actual value is the native
            // Section. Resolve its index through the same spine without cloning.
            const nextItem = book.spine.get(index)?.next();
            const next = nextItem ? book.spine.get(nextItem.index) : null;
            if (
                prefetchedSection &&
                prefetchedSection !== next &&
                prefetchedSection.index !== index
            )
                prefetchedSection.unload();
            prefetchedSection = next;
            const connection: unknown = Reflect.get(navigator, 'connection');
            const saveData =
                connection && typeof connection === 'object' && 'saveData' in connection
                    ? connection.saveData
                    : false;
            const effectiveType =
                connection && typeof connection === 'object' && 'effectiveType' in connection
                    ? connection.effectiveType
                    : '';
            if (saveData || /(^|-)2g$/.test(typeof effectiveType === 'string' ? effectiveType : ''))
                return;
            prefetchTimer = setTimeout(() => {
                if (disposed || generation !== prefetchGeneration || prefetchInFlight) return;
                const section = next;
                if (!section || section.document) return;
                prefetchInFlight = true;
                void Promise.resolve<unknown>(section.load(book.load.bind(book)))
                    .then(() => {
                        if (disposed) return;
                        if (
                            generation !== prefetchGeneration &&
                            section.index !== rendition.location?.start?.index
                        )
                            section.unload();
                    })
                    .catch(() => undefined)
                    .finally(() => {
                        prefetchInFlight = false;
                        if (!disposed && generation !== prefetchGeneration)
                            prefetchNext(prefetchIndex);
                    });
            }, 350);
        };
        // The contents' anchors by file, so a place in a file that holds several chapters
        // can say which one it is in. Filled once the navigation has loaded.
        let tocFragments = new Map<string, string[]>();
        // The last page start, so a selection on it can carry its page.
        let lastStart: { index: number; displayed: unknown } | null = null;
        const viewFor = (index: number): Contents | undefined => {
            const views: unknown = rendition.getContents();
            const list = (Array.isArray(views) ? views : views ? [views] : []) as Contents[];
            return list.find((view) => view?.sectionIndex === index);
        };
        const tocFragmentFor = (
            href: string,
            view: Contents | undefined,
            range: Range | null,
        ): string => {
            const fragments = tocFragments.get(epubReference(href)?.document ?? '');
            if (!fragments?.length || !view?.document || !range) return '';
            return epubTocFragmentAt(view.document, fragments, range);
        };
        const startRange = (view: Contents | undefined, cfi: string): Range | null => {
            if (!view || !cfi) return null;
            try {
                return view.range(cfi);
            } catch {
                return null;
            }
        };
        // Documents in reading order, so a page in a file the contents do not list still
        // finds the chapter before it. Read once the spine has loaded.
        let spineDocuments: string[] | null = null;
        const readSpineDocuments = () => {
            const items: unknown = Reflect.get(book.spine, 'spineItems');
            return Array.isArray(items)
                ? items.map((item: unknown) => {
                      const href: unknown =
                          item && typeof item === 'object' ? Reflect.get(item, 'href') : '';
                      return typeof href === 'string' ? href : '';
                  })
                : [];
        };
        rendition.on('relocated', (location: Location) => {
            if (disposed) return;
            // A page turn leaves the note behind, and a box that is being drawn.
            noteController.close();
            markerGlassRef.current?.drop();
            if (!spineDocuments?.length) spineDocuments = readSpineDocuments();
            prefetchNext(Number(location?.start?.index || 0));
            if (reflowAnchorRef.current) return;
            const userInitiated = userTurnRef.current;
            userTurnRef.current = false;
            // Persist the visible-text anchor too: saving the library's rounded
            // boundary CFI would reintroduce the drift on the next reader load.
            const cfi = settingsAnchorRef.current || location?.start?.cfi || '';
            const progressPercent = getEpubProgressPercent(book, cfi, location);
            const displayed = location?.start?.displayed;
            const startIndex = Number(location?.start?.index);
            lastStart = Number.isFinite(startIndex)
                ? { index: startIndex, displayed: displayed ?? null }
                : null;
            setPageIndicator(
                displayed?.page && displayed.total ? `${displayed.page} / ${displayed.total}` : '',
            );
            setCanGoPreviousPage(!location?.atStart);
            setCanGoNextPage(!location?.atEnd);
            setProgress(progressPercent);

            if (cfi) {
                const href = location?.start?.href || '';
                const view = viewFor(startIndex);
                const tocFragment = tocFragmentFor(
                    href,
                    view,
                    startRange(view, location?.start?.cfi || ''),
                );
                const locator = {
                    format: 'epub',
                    cfi,
                    href,
                    progress_percent: progressPercent,
                    displayed: location?.start?.displayed || null,
                    ...(tocFragment ? { toc_fragment: tocFragment } : {}),
                };
                locationChangeRef.current({
                    format: 'epub',
                    locator,
                    progress_percent: progressPercent,
                    // The coordinator puts the chapter in front of this.
                    label: readerPlaceDetail('epub', locator, { sentenceStart: true }),
                    key: getLocatorKey(locator),
                    observed_at: Date.now(),
                    ...(userInitiated ? { user_initiated: true } : {}),
                    ...(spineDocuments ? { spine: spineDocuments } : {}),
                });
            }
        });

        /** A highlight or note that somebody may make of this range. */
        const selectionFrom = (
            contents: Contents,
            range: Range | null,
            cfiRange: string,
            selectedText: string,
            clearSelection: () => void,
        ): ReaderTextSelectionState => {
            const progressPercent = getEpubProgressPercent(book, cfiRange) || progressRef.current;

            // The file, page and contents anchor of the selection, so a highlight names its
            // chapter and page as bookmarks and notes do.
            const sectionIndex = Number(contents?.sectionIndex);
            const sectionHref = Number.isFinite(sectionIndex)
                ? book.spine.get(sectionIndex)?.href || ''
                : '';
            const tocFragment = sectionHref ? tocFragmentFor(sectionHref, contents, range) : '';
            const locator = {
                format: 'epub',
                cfi: cfiRange,
                progress_percent: progressPercent,
                ...(sectionHref ? { href: sectionHref } : {}),
                ...(lastStart?.index === sectionIndex && lastStart.displayed
                    ? { displayed: lastStart.displayed }
                    : {}),
                ...(tocFragment ? { toc_fragment: tocFragment } : {}),
            };
            const rangeRect = range?.getBoundingClientRect();
            const frameRect =
                contents?.document?.defaultView?.frameElement?.getBoundingClientRect();
            return {
                format: 'epub',
                selected_text: selectedText,
                locator,
                progress_percent: progressPercent,
                // The page on screen; the coordinator adds the chapter.
                label: readerPlaceDetail('epub', rendition.location?.start, {
                    sentenceStart: true,
                }),
                key: getSelectionKey(selectedText, locator),
                bounds:
                    rangeRect && frameRect
                        ? getSelectionBoundsFromValues(
                              frameRect.top + rangeRect.top,
                              frameRect.left + rangeRect.left,
                              rangeRect.width,
                              rangeRect.height,
                          )
                        : undefined,
                clearSelection,
            };
        };

        rendition.on('selected', (cfiRange: string, contents: Contents) => {
            if (disposed) return;
            const contentSelection = contents?.window?.getSelection?.();
            const selectedText = contentSelection?.toString?.().replace(/\s+/g, ' ').trim() || '';
            if (!selectedText || selectedText.length < 2 || !cfiRange) return;
            const range = contentSelection?.rangeCount ? contentSelection.getRangeAt(0) : null;
            textSelectionRef.current(
                selectionFrom(contents, range, cfiRange, selectedText, () => {
                    contentSelection?.removeAllRanges?.();
                    clearReaderTextSelection(contents?.document?.defaultView?.frameElement);
                }),
            );
        });

        readMarkerPageRef.current = () => {
            const chapters = currentContents();
            if (disposed || !chapters.length) return 'loading';
            return readEpubMarkerPage(
                chapters,
                container.getBoundingClientRect(),
                (contents, range, text) =>
                    selectionFrom(
                        contents,
                        range,
                        contents.cfiFromRange(range),
                        text,
                        () => undefined,
                    ),
            );
        };

        Promise.resolve(book.loaded?.navigation || book.ready.then(() => book.navigation))
            .then((navigation: Navigation) => {
                const toc = Array.isArray(navigation?.toc)
                    ? navigation.toc
                    : Array.isArray(book.navigation?.toc)
                      ? book.navigation.toc
                      : [];
                if (disposed) return;
                const entries = mapEpubTocEntries(toc);
                tocFragments = epubTocFragmentsByDocument(entries);
                onContentsChangeRef.current(entries);
            })
            .catch(() => {
                if (!disposed) onContentsChangeRef.current([]);
            });

        void book.opened
            .then(() => {
                if (!disposed) onSearchReady(epubSearch(book));
            })
            .catch((reason: unknown) => {
                if (disposed) return;
                // Trying again would not open it either.
                if (reason instanceof Error && reason.message === 'kindle_protected') {
                    refusal = __(
                        'This book has copy protection. It opens only on a Kindle, or in the Kindle app of the person who bought it.',
                        'free-library',
                    );
                    setIsOpening(false);
                    setError(refusal);
                } else onAssetError();
            });

        const initialCfi = getEpubCfiFromLocator(initialProgressRef.current?.locator);
        const initialHref = getEpubHrefFromLocator(initialProgressRef.current?.locator);
        if (initialCfi) {
            restoredInitialCfiRef.current = initialCfi;
        }
        const pendingCfi = getEpubCfiFromLocator(jumpRequestRef.current?.locator);
        const pendingHref = getEpubHrefFromLocator(jumpRequestRef.current?.locator);
        const initialDestination =
            pendingCfi || pendingHref || initialCfi || initialHref || undefined;
        if (pendingCfi || pendingHref) {
            hasUserNavigatedRef.current = true;
            // Reflows before the reader moves on keep the requested place, not the chapter start.
            settingsAnchorRef.current = pendingCfi;
        }
        const pendingAnnotationId = jumpRequestRef.current?.annotationId;
        displayRendition(rendition, initialDestination)
            .then(() => {
                if (disposed) return;
                setIsOpening(false);
                if (pendingAnnotationId && (pendingCfi || pendingHref))
                    setLocatedAnnotationId(pendingAnnotationId);
            })
            .catch(() => {
                if (disposed) return;
                setIsOpening(false);
                if (initialHref && !initialCfi && !pendingCfi) {
                    setError(
                        __('The selected reading position could not be opened.', 'free-library'),
                    );
                    return;
                }
                if (initialDestination) {
                    void displayRendition(rendition).catch(() => {
                        if (!disposed) setError(refusal || unloadable);
                    });
                    return;
                }
                setError(refusal || unloadable);
            });

        const resizeRendition = () => {
            setAvailableWidth(container.parentElement?.clientWidth || container.clientWidth);
            const activeRendition = renditionRef.current;
            if (
                activeRendition !== rendition ||
                !Reflect.get(activeRendition, 'manager') ||
                typeof activeRendition.resize !== 'function'
            )
                return;

            try {
                // The SDK forwards these supported dimensions to its stage;
                // its resize declaration incorrectly accepts only numbers.
                Reflect.apply(activeRendition.resize, activeRendition, ['100%', '100%']);
            } catch {
                // epub.js can receive resize events before its manager is ready.
            }
        };

        const resizeObserver =
            typeof ResizeObserver !== 'undefined' ? new ResizeObserver(resizeRendition) : null;
        resizeObserver?.observe(container.parentElement || container);
        setAvailableWidth(container.parentElement?.clientWidth || container.clientWidth);

        return () => {
            disposed = true;
            ++prefetchGeneration;
            clearTimeout(prefetchTimer);
            resizeObserver?.disconnect();
            disposeLayout();
            noteController.dispose();
            detachPageNavigation();
            contentOwners.clear();
            noteCleanups.forEach((detach) => detach());
            noteCleanups.clear();
            noteControllerRef.current = null;
            try {
                rendition.destroy();
                book.destroy();
            } catch {
                // Ignore teardown errors from the EPUB iframe lifecycle.
            }
            renditionRef.current = null;
        };
    }, [
        assetUrl,
        fontAssetBase,
        epubRuntime,
        storedFormat,
        onAssetError,
        onSearchReady,
        onRememberPosition,
    ]);

    useLayoutEffect(() => {
        const rendition = renditionRef.current;
        if (!rendition || !epubRuntime) return;
        // Coalesce rapid controls/native color previews into one atomic paint.
        // Do not mutate the iframe before this callback: it would paint new
        // typography at the old scroll offset for a frame.
        const frame = window.requestAnimationFrame(() => {
            if (renditionRef.current !== rendition) return;
            const settings = readingSettingsRef.current;
            const geometryChanged = epubGeometryChanged(appliedSettingsRef.current, settings);
            const cfi = geometryChanged
                ? settingsAnchorRef.current ||
                  getVisibleEpubAnchor(
                      epubRuntime.readEpubContents(rendition.getContents()),
                      containerRef.current,
                  ) ||
                  rendition.location?.start?.cfi
                : '';
            if (cfi) {
                settingsAnchorRef.current = cfi;
                reflowAnchorRef.current = cfi;
            }
            const finish = () => {
                if (renditionRef.current !== rendition) return;
                reflowAnchorRef.current = '';
                rendition.reportLocation();
            };
            const restoreFailed = () => {
                if (renditionRef.current !== rendition) return;
                reflowAnchorRef.current = '';
                setError(
                    __(
                        'Unable to restore this reading position. Please choose a section from the contents.',
                        'free-library',
                    ),
                );
            };
            try {
                applyEpubReadingTheme(
                    epubRuntime.readEpubContents(rendition.getContents()),
                    settings,
                    containerRef.current,
                );
                appliedSettingsRef.current = settings;
                if (cfi) {
                    if (reflowEpubInPlace(rendition, cfi, settings, containerRef.current)) finish();
                    // Guarded compatibility path for a different/fixed-layout
                    // manager. Never clear an already visible chapter ourselves.
                    else displayRendition(rendition, cfi).then(finish).catch(restoreFailed);
                }
            } catch {
                restoreFailed();
            }
        });
        return () => window.cancelAnimationFrame(frame);
    }, [
        font,
        fontSize,
        lineHeight,
        pageMargin,
        surfaceTone,
        customBackground,
        pageMode,
        readingWidth,
        appearanceMode,
        displayProfile,
        epubRuntime,
    ]);

    // Redraw once the book has rendered too (isOpening): saved items often load before it.
    useEffect(() => {
        const rendition = renditionRef.current;
        if (!rendition?.annotations) return;

        activeEpubHighlightCfisRef.current.forEach((cfi) => {
            try {
                rendition.annotations.remove(cfi, 'highlight');
            } catch {
                // Ignore stale EPUB annotation handles from iframe lifecycle changes.
            }
        });
        activeEpubHighlightCfisRef.current = [];

        annotations.filter(isAnchoredReaderAnnotation).forEach((annotation) => {
            const cfi = getEpubCfiFromLocator(annotation.locator);
            if (!cfi) return;
            const isActive = activeAnnotationId === annotation.id;
            // One class token: the SDK adds it with classList.add, which refuses a space,
            // and a refused mark is never drawn. The fill below carries the active look.
            const className =
                locatedAnnotationId === annotation.id
                    ? 'free-library-epub-highlight-located'
                    : isActive
                      ? 'free-library-epub-highlight-active'
                      : 'free-library-epub-highlight';

            try {
                rendition.annotations.highlight(
                    cfi,
                    { annotationId: annotation.id },
                    (event: Event) => {
                        // The SDK calls this for the touch and again for the click of the same tap.
                        // Opened by the touch, the window would be closed by that click.
                        if (event?.type === 'touchstart') return;
                        event?.preventDefault?.();
                        event?.stopPropagation?.();
                        const target = (event as Event & { target?: unknown })?.target;
                        onAnnotationSelect(
                            annotation,
                            target instanceof Element ? (target as HTMLElement) : null,
                        );
                    },
                    className,
                    {
                        fill:
                            displayProfile === 'eink'
                                ? 'transparent'
                                : isActive
                                  ? '#f59e0b'
                                  : '#facc15',
                        'fill-opacity': displayProfile === 'eink' ? '0' : isActive ? '0.45' : '0.3',
                        stroke: displayProfile === 'eink' ? '#111' : 'none',
                        'stroke-width': isActive ? '2' : '1',
                        'stroke-dasharray': isActive ? 'none' : '3 2',
                        'mix-blend-mode': 'multiply',
                    },
                );
                activeEpubHighlightCfisRef.current.push(cfi);
            } catch {
                // Invalid or stale CFI ranges should not break the reader.
            }
        });

        return () => {
            const cleanupRendition = renditionRef.current;
            if (!cleanupRendition?.annotations) return;

            activeEpubHighlightCfisRef.current.forEach((cfi) => {
                try {
                    cleanupRendition.annotations.remove(cfi, 'highlight');
                } catch {
                    // Ignore teardown errors from the EPUB iframe lifecycle.
                }
            });
            activeEpubHighlightCfisRef.current = [];
        };
    }, [
        activeAnnotationId,
        annotations,
        onAnnotationSelect,
        displayProfile,
        isOpening,
        locatedAnnotationId,
    ]);

    useEffect(() => {
        const rendition = renditionRef.current;
        if (!rendition || !epubRuntime) return;
        const currentContents = () => epubRuntime.readEpubContents(rendition.getContents());
        const paint = () => epubSearchHighlights(rendition, currentContents(), searchHighlights);
        paint();
        rendition.on('rendered', paint);
        rendition.on('relocated', paint);
        rendition.on('resized', paint);
        return () => {
            rendition.off('rendered', paint);
            rendition.off('relocated', paint);
            rendition.off('resized', paint);
            epubSearchHighlights(rendition, currentContents(), { results: [], activeIndex: -1 });
        };
    }, [searchHighlights, isOpening, epubRuntime]);

    useEffect(() => {
        const rendition = renditionRef.current;
        const cfi = getEpubCfiFromLocator(jumpRequest?.locator);
        const href = getEpubHrefFromLocator(jumpRequest?.locator);
        if (!rendition || (!cfi && !href)) return;
        hasUserNavigatedRef.current = true;
        userTurnRef.current = true;
        // Until the reader moves on, any reflow keeps this place rather than whatever was visible.
        settingsAnchorRef.current = cfi;
        const annotationId = jumpRequest?.annotationId;
        rendition
            .display(cfi || href)
            .then(() => {
                if (annotationId && renditionRef.current === rendition)
                    setLocatedAnnotationId(annotationId);
            })
            .catch(() => undefined);
    }, [jumpRequest]);

    useEffect(() => {
        const rendition = renditionRef.current;
        const cfi = getEpubCfiFromLocator(initialProgress?.locator);
        if (
            !rendition ||
            !cfi ||
            hasUserNavigatedRef.current ||
            restoredInitialCfiRef.current === cfi
        )
            return;

        restoredInitialCfiRef.current = cfi;
        rendition.display(cfi).catch(() => undefined);
    }, [initialProgress?.id, initialProgress?.locator]);

    const turnPage = (direction: 'previous' | 'next') => {
        hasUserNavigatedRef.current = true;
        userTurnRef.current = true;
        settingsAnchorRef.current = '';
        if (direction === 'previous') renditionRef.current?.prev();
        else renditionRef.current?.next();
    };
    useReaderPager({
        previous: () => turnPage('previous'),
        next: () => turnPage('next'),
        canGoPrevious: canGoPreviousPage,
        canGoNext: canGoNextPage,
        rightToLeft,
    });
    const surfaceBackground = getEpubSurface({
        surfaceTone,
        customBackground,
        appearanceMode,
        displayProfile,
    }).background;

    const displaySlot = useReaderDisplaySlot();
    const resetDisplay = () => {
        void selectFont('system');
        setFontSize(100);
        setLineHeight(1.65);
        setMarginStep('normal');
        // Reset the standard preference; the E-ink column variant stays alone.
        setStandardPageMode('auto');
        setReadingWidth('comfortable');
        setSurfaceTone('neutral');
        setCustomBackground(null);
    };
    const resetDisplayRef = useRef(resetDisplay);
    resetDisplayRef.current = resetDisplay;
    const { registerReset } = displaySlot;
    useEffect(() => {
        registerReset(() => resetDisplayRef.current());
        return () => registerReset(null);
    }, [registerReset]);

    return (
        <div className="fl-reader-engine relative flex h-full min-h-0 min-w-0 flex-col">
            {epubNote && (
                <EpubNotePopover
                    note={epubNote}
                    stageRef={epubSurfaceRef}
                    onClose={() => noteControllerRef.current?.close()}
                    onNavigate={(target) => {
                        noteControllerRef.current?.close();
                        onNavigate({ format: 'epub', href: target });
                    }}
                />
            )}
            {!displaySlot.compact && (
                <ReaderPlaceBar
                    label={__('EPUB reader controls', 'free-library')}
                    chapter={place?.chapter || ''}
                    detail={place?.detail || ''}
                    progress={progress}
                    hidden={chromeHidden}
                    rightToLeft={rightToLeft}
                    canGoPrevious={canGoPreviousPage}
                    canGoNext={canGoNextPage}
                    onPrevious={() => turnPage('previous')}
                    onNext={() => turnPage('next')}
                    {...(onReaderInteraction ? { onInteraction: onReaderInteraction } : {})}
                />
            )}
            {displaySlot.slot &&
                createPortal(
                    <EpubDisplaySections
                        compact={displaySlot.compact}
                        eink={displayProfile === 'eink'}
                        appearanceMode={appearanceMode}
                        backgroundColors={backgroundColors}
                        surfaceTone={surfaceTone}
                        customBackground={customBackground}
                        onSurfaceToneChange={(tone) => {
                            setCustomBackground(null);
                            setSurfaceTone(tone);
                        }}
                        onCustomBackgroundChange={(colour) =>
                            setCustomBackground(normalizeReaderColor(colour))
                        }
                        fontSize={fontSize}
                        onFontSizeChange={setFontSize}
                        font={requestedFont}
                        fontLoading={fontLoading}
                        fontError={fontError}
                        onFontChange={(next) => void selectFont(next)}
                        lineHeight={lineHeight}
                        onLineHeightChange={setLineHeight}
                        marginStep={marginStep}
                        onMarginStepChange={setMarginStep}
                        pageMode={pageMode}
                        onPageModeChange={setPageMode}
                        readingWidth={readingWidth}
                        onReadingWidthChange={setReadingWidth}
                        availableWidth={availableWidth}
                    />,
                    displaySlot.slot,
                )}
            <ReaderTouchPager
                visible={isFullscreen && chromeHidden && !marker}
                indicator={pageIndicator}
                rightToLeft={rightToLeft}
                canGoPrevious={canGoPreviousPage}
                canGoNext={canGoNextPage}
                onPrevious={() => turnPage('previous')}
                onNext={() => turnPage('next')}
            />
            {/* Full-screen touch reading keeps the last line clear of the page arrows. */}
            <div
                ref={epubSurfaceRef}
                data-reader-epub-surface=""
                className={`relative min-h-0 flex-1 ${isFullscreen ? 'pointer-coarse:pb-[calc(3rem+env(safe-area-inset-bottom))]' : ''}`}
                style={{ backgroundColor: surfaceBackground }}
            >
                {isOpening && !error && (
                    <ReaderLoading
                        overlay
                        status={
                            downloadProgress.total
                                ? sprintf(
                                      /* translators: %d: downloaded percentage. */
                                      __('Loading book… %d%%', 'free-library'),
                                      Math.round(
                                          (downloadProgress.loaded / downloadProgress.total) * 100,
                                      ),
                                  )
                                : __('Opening book…', 'free-library')
                        }
                    />
                )}
                {error && (
                    <div
                        role="alert"
                        className="absolute inset-x-0 top-0 z-10 p-4 text-center fl-text-danger"
                    >
                        {error}
                    </div>
                )}
                <div
                    ref={containerRef}
                    className="h-full w-full"
                    style={{ backgroundColor: surfaceBackground }}
                />
                {marker && (
                    <ReaderMarkerSheet
                        ref={markerGlassRef}
                        read={() => readMarkerPageRef.current()}
                        marker={marker}
                        savedAt={(x, y) =>
                            epubSurfaceRef.current &&
                            savedEpubHighlightAt(epubSurfaceRef.current, x, y)
                        }
                    />
                )}
            </div>
        </div>
    );
};

export default EpubReader;
