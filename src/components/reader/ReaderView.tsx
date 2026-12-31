import { heldBySpeech, isSpeaking, unlessSpoken } from '../../speech/speaking';
import { getLibraryCopyLabel, readInsteadLabel } from '../../utils/libraryFiles';
import { itemPath as itemPagePath } from '../../utils/itemPath';
import EpubReader from './ReaderEpubEngine';
import PdfReader from './ReaderPdfEngine';
import { useReaderActionKeys, useReaderEscape } from './readerKeyboard';
import type { ReaderTextSelectionState } from './readerSelection';
import {
    ReaderWorkspaceSidebar,
    MobileReaderSidebar,
    type ReaderSidebarProps,
    type ReaderSidebarTab,
} from './ReaderWorkspaceSidebar';
import {
    getBookmarkLocationLabel,
    sortBookmarks,
    type ReaderAnnotationFilter,
} from './readerAnnotationPresentation';
import type {
    ReaderLocationState,
    ReaderContentEntry,
    ReaderJumpRequest,
} from './readerNavigationTypes';
import {
    READER_SIDEBAR_DEFAULT_WIDTH,
    clampReaderSidebarWidth,
    readerSidebarStartsOpen,
} from './readerSidebarSizing';
import { BookSearch } from './BookSearch';
import type { SearchBook, BookSearchHighlights } from './bookSearchTypes';
import { useReaderProgress } from './readerProgress';
import { useReaderShellControls } from './useReaderShellControls';
import { useReaderUrlSync, type ReaderDeepLinkActions } from './useReaderUrlSync';
import {
    useReaderAnnotationActions,
    type ReaderAnnotationUiState,
} from './useReaderAnnotationActions';
import type { ReaderProgress } from './readerProgressRecords';
import type { ReaderAnnotation } from './readerAnnotations';
import { shownFormat, type ReaderPayload } from './readerPayload';
import { readReaderSession, useReaderPayload, type ReaderLoadOwner } from './useReaderPayload';
import { useReaderSavedState } from './useReaderSavedState';
import { useReaderAssetWindow } from './useReaderAssetWindow';
import { useReaderAssetSource } from './useReaderAssetSource';
import { readReaderPreviewCourseId } from './readerRequestPath';
import { useReaderAnnotationWrites } from './useReaderAnnotationWrites';
import { useCopyFeedback } from '../../hooks/useCopyFeedback';
import { useSidebarResize } from '../../hooks/useSidebarResize';
import { useReaderAnnotationDraft } from './useReaderAnnotationDraft';
import { useReaderCreatedAnnotation } from './useReaderCreatedAnnotation';
import {
    createPortal,
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Link, useHref, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { generateReaderCitationText } from '../../utils/citation';
import { absoluteLibraryUrl } from '../../utils/libraryAddress';
import { getLoginUrl } from '../../utils/libraryAccess';
import { MY_LIBRARY_ROUTE, previousEntryIs, readLibraryReturn } from '../../utils/libraryReturn';
import { prefixedPageHref } from '../../utils/prefixedRoute';
import { isApplePlatform } from '../../utils/platform';
import { useReaderDetailsDismissal } from './useReaderDismissal';
import { useReaderNotesDraft } from './ReaderNotesPanel';
import ReaderSelectionToolbar from './ReaderSelectionToolbar';
import { ReaderAnnotationPopover } from './ReaderAnnotationPopover';
import { ReaderMarkerStatus, ReaderMarkerStrip } from './ReaderMarkerStrip';
import { useReaderMarker } from './useReaderMarker';
import { useReaderNoteDismissGuard } from './ReaderNoteDismiss';
import { ALargeSmall, Highlighter, Maximize, Minimize, PanelLeft, Undo2 } from 'lucide-react';
import Icon from '../Icon';
import { ReaderLoading } from './ReaderLoading';
import { readRecordings } from '../listen/listeningPayload';
import { ReaderUnavailable } from './ReaderUnavailable';
import ShareModal from '../modals/ShareModal';
import {
    makeReaderShareTarget,
    readerShareLocationLabel,
    readerAddressStart,
    ReaderShareTarget,
} from './readerShareLinks';
import { getLocatorKey, getPdfPageFromLocator, getPdfPageLabelFromLocator } from './locatorUtils';
import { getDeepActiveElement } from '../../utils/focusTrap';
import { ReaderDisplayContext, ReaderDisplayPanel, type ReaderPager } from './ReaderDisplayPanel';
import { ReaderPageField } from './ReaderEngineControls';
import { ReaderMoreMenu, type ReaderFormatSwitch } from './ReaderMoreMenu';
import { ReaderToast } from '../ui/ReaderToast';
import { ReaderShortcutsDialog } from './ReaderShortcutsDialog';
import { readerChapterFor, readerPlaceDetail, withReaderPlaceChapter } from './readerPlace';
import { isReaderLocationMove } from './readerLocationChange';
import { appPlaceOffer } from './readerAppPlace';
import { getReaderNotePlainText } from './readerNoteText';
import useShareToken, { withShareTokenFragment } from '../../hooks/useShareToken';
import { TocContributorRole, TocEntry } from '../toc/types';

const readerTocRoleLabel = (role: TocContributorRole) => {
    switch (role) {
        case 'author':
            return __('Author', 'free-library');
        case 'editor':
            return __('Editor', 'free-library');
        case 'translator':
            return __('Translator', 'free-library');
        case 'compiler':
            return __('Compiler', 'free-library');
        case 'corporate_author':
            return __('Corporate author', 'free-library');
        default:
            return __('Contributor', 'free-library');
    }
};

/** The item's own credits, in the same "Name · Role" shape as a contents entry byline. */
const itemContributorsByline = (authors: ReaderPayload['item']['authors_full']): string => {
    const roles: readonly TocContributorRole[] = [
        'author',
        'editor',
        'translator',
        'compiler',
        'contributor',
        'corporate_author',
    ];
    return authors
        .map((author) => {
            const name = String(author.display_name || author.name || '').trim();
            if (!name) return '';
            const role = String(author.role || author.author_role || 'author').trim();
            const label = readerTocRoleLabel(
                (roles as readonly string[]).includes(role)
                    ? (role as TocContributorRole)
                    : 'contributor',
            );
            return `${name} · ${label}`;
        })
        .filter(Boolean)
        .join('; ');
};

const mapPersistedTocEntries = (
    entries: TocEntry[],
    format: ReaderPayload['format'],
    itemByline = '',
): ReaderContentEntry[] => {
    if (!Array.isArray(entries)) return [];

    return entries.map((entry) => {
        const children = mapPersistedTocEntries(
            Array.isArray(entry.children) ? entry.children : [],
            format,
            itemByline,
        );
        let locator: unknown = null;
        let locationLabel = '';
        if (format === 'pdf' && entry.target?.type === 'pdf' && Number(entry.target.page) > 0) {
            locator = { format: 'pdf', page: Number(entry.target.page) };
            locationLabel =
                String(entry.target.page_label || '').trim() ||
                sprintf(
                    /* translators: %s: PDF page number. */
                    __('p. %s', 'free-library'),
                    String(Number(entry.target.page)),
                );
        } else if (
            format === 'epub' &&
            entry.target?.type === 'epub' &&
            String(entry.target.href || '').trim()
        ) {
            locator = { format: 'epub', href: String(entry.target.href).trim() };
        }
        const contributorsByline = (entry.contributors || [])
            .map((contributor) => `${contributor.name} · ${readerTocRoleLabel(contributor.role)}`)
            .join('; ');
        // An entry credited with the item's own contributors adds nothing.
        const byline = contributorsByline === itemByline ? '' : contributorsByline;

        return {
            id: entry.id,
            label: entry.label,
            byline,
            locationLabel,
            locator,
            children,
        };
    });
};

const ReaderView = () => {
    const { versionId } = useParams();
    const [searchParams, setSearchParams] = useSearchParams();
    const navigate = useNavigate();
    // A link from My Library carries the list's address; anything else returns to plain My Library.
    const libraryHref = useHref(MY_LIBRARY_ROUTE);
    const returnToParam = searchParams.get('return_to');
    const libraryReturnRoute = returnToParam
        ? readLibraryReturn(
              returnToParam,
              libraryHref,
              typeof window === 'undefined' ? 'http://localhost/' : window.location.href,
          ) || MY_LIBRARY_ROUTE
        : null;
    const libraryReturnHref = useHref(libraryReturnRoute || MY_LIBRARY_ROUTE);
    const shareToken = useShareToken();
    const [retryAttempt, setRetryAttempt] = useState(0);
    const readerSession = readReaderSession();
    const { userId: readerPrincipalId, nonce: readerNonce } = readerSession;
    const {
        payload,
        owner: payloadOwner,
        isLoading,
        error,
        updatePayload,
    } = useReaderPayload({
        versionId,
        shareToken,
        retryAttempt,
        session: readerSession,
        previewCourseId: readReaderPreviewCourseId(searchParams),
    });
    const {
        openAsset: handleOpenAsset,
        isOpeningAsset,
        assetOpenError,
    } = useReaderAssetWindow({
        owner: payloadOwner,
        payload,
        shareToken,
        nonce: readerNonce,
    });
    // File identity, size and link renewal for the document engines.
    const readerAssetSource = useReaderAssetSource({
        owner: payloadOwner,
        payload,
        shareToken,
        nonce: readerNonce,
    });
    const {
        initialProgress,
        appPlace,
        appPlaceOffered,
        clearAppPlace,
        bookmarks,
        selectionAnnotations,
        readingStateError: savedReadingStateError,
        isProgressStateLoading,
        isAnnotationsLoading,
        progressReadFailed,
        readyAt: readingStateReadyAtRef,
        canPersistReadingState: canPersistSession,
        setBookmarks,
        setSelectionAnnotations,
        setReadingStateError,
    } = useReaderSavedState({
        owner: payloadOwner,
        payload,
        session: readerSession,
        shareToken,
        sortAnnotations: sortBookmarks,
    });
    const { copy: copyCitationText } = useCopyFeedback(payloadOwner, payload);
    const [shareTarget, setShareTarget] = useState<ReaderShareTarget | null>(null);
    const [displayOpen, setDisplayOpen] = useState(false);
    const [moreOpen, setMoreOpen] = useState(false);
    const [shortcutsOpen, setShortcutsOpen] = useState(false);
    const [displaySlot, setDisplaySlot] = useState<HTMLElement | null>(null);
    const displayResetRef = useRef<(() => void) | null>(null);
    const registerDisplayReset = useCallback((reset: (() => void) | null) => {
        displayResetRef.current = reset;
    }, []);
    // Phones: the open engine's page turns, for the arrows beside the place line.
    const [pager, setPager] = useState<ReaderPager | null>(null);
    const registerPager = useCallback((next: ReaderPager | null) => setPager(next), []);
    const displayTriggerRef = useRef<HTMLButtonElement | null>(null);
    // The header or the phone's bottom bar, whichever shows: Search keeps one instance (and its
    // query and results) when the layout changes, and only its button moves.
    const [searchSlot, setSearchSlot] = useState<HTMLElement | null>(null);
    const moreTriggerRef = useRef<HTMLButtonElement | null>(null);
    // A delete waits for its toast to close, so Undo keeps the same item, tags and links.
    const [hiddenAnnotationIds, setHiddenAnnotationIds] = useState<readonly number[]>([]);
    // Unsaved My notes text outlives the panel (closing it, or the phone layout's swap).
    const notesDraft = useReaderNotesDraft(payload?.version.id ?? '');
    const [isSidebarOpen, setIsSidebarOpen] = useState(
        () => typeof window === 'undefined' || readerSidebarStartsOpen(window.innerWidth),
    );
    const [isMobileSidebarOpen, setIsMobileSidebarOpen] = useState(false);
    // The phone drawer covers the page: closing it returns the keyboard to
    // whatever opened it, as the reader's other sheets do.
    const mobileSidebarOpener = useRef<HTMLElement | null>(null);
    const mobileSidebarOpen = useRef(isMobileSidebarOpen);
    mobileSidebarOpen.current = isMobileSidebarOpen;
    const rememberMobileSidebarOpener = useCallback(() => {
        const active = getDeepActiveElement(document);
        mobileSidebarOpener.current = active && active !== document.body ? active : null;
    }, []);
    useEffect(() => {
        if (isMobileSidebarOpen) return;
        const opener = mobileSidebarOpener.current;
        mobileSidebarOpener.current = null;
        if (!opener?.isConnected) return;
        // A dialog opened from the drawer (share, for one) owns the focus now.
        const active = getDeepActiveElement(document);
        if (active && active !== document.body) return;
        opener.focus();
    }, [isMobileSidebarOpen]);
    const [activeSidebarTab, setActiveSidebarTab] = useState<ReaderSidebarTab>('contents');
    const [annotationFilter, setAnnotationFilter] = useState<ReaderAnnotationFilter>('all');
    const [annotationTagFilter, setAnnotationTagFilter] = useState('');
    const [focusedAnnotationId, setFocusedAnnotationId] = useState<number | null>(null);
    const [annotationPopover, setAnnotationPopover] = useState<{
        id: number;
        anchor: HTMLElement | null;
        startsEditing?: boolean;
    } | null>(null);
    const popoverNote = useReaderNoteDismissGuard();
    const isWritingInPopover = useRef(false);
    const noteWritingInPopover = useCallback((writing: boolean) => {
        isWritingInPopover.current = writing;
    }, []);
    const [sidebarWidth, setSidebarWidth] = useState(() => {
        try {
            const stored = window.localStorage.getItem('freeLibraryReaderSidebarWidth');
            const width = stored ? Number(stored) : READER_SIDEBAR_DEFAULT_WIDTH;
            return Number.isFinite(width)
                ? clampReaderSidebarWidth(width)
                : READER_SIDEBAR_DEFAULT_WIDTH;
        } catch {
            return READER_SIDEBAR_DEFAULT_WIDTH;
        }
    });
    const [loadedContents, setLoadedContents] = useState<{
        owner: ReaderLoadOwner;
        entries: ReaderContentEntry[];
    } | null>(null);
    const [currentLocation, setCurrentLocation] = useState<ReaderLocationState | null>(null);
    /** Somebody has turned a page since this book was opened. */
    const [readOn, setReadOn] = useState(false);
    const [pendingLocationNoteLocation, setPendingLocationNoteLocation] =
        useState<ReaderLocationState | null>(null);
    const [pendingTextSelection, setPendingTextSelection] =
        useState<ReaderTextSelectionState | null>(null);
    const [jumpRequest, setJumpRequest] = useState<ReaderJumpRequest | null>(null);
    const locationRef = useRef(currentLocation);
    locationRef.current = currentLocation;
    const [searchHighlights, setSearchHighlights] = useState<BookSearchHighlights>({
        results: [],
        activeIndex: -1,
    });
    const [searchBook, setSearchBook] = useState<SearchBook | null>(null);
    const onSearchReady = useCallback(
        (search: SearchBook) => {
            if (payloadOwner?.isCurrent()) setSearchBook(() => search);
        },
        [payloadOwner],
    );
    const [positionHistory, setPositionHistory] = useState<ReaderLocationState[]>([]);
    const rememberPosition = useCallback(() => {
        const location = locationRef.current;
        if (location) setPositionHistory((history) => [...history, location].slice(-10));
    }, []);
    const navigateInBook = useCallback(
        (locator: unknown) => {
            rememberPosition();
            setJumpRequest({ id: Date.now(), locator });
        },
        [rememberPosition],
    );
    const [resumeLocation, setResumeLocation] = useState<unknown>(null);
    const [assetFailure, setAssetFailure] = useState(false);
    const automaticRetryRef = useRef(false);
    const retryReader = useCallback(() => {
        setResumeLocation(locationRef.current?.locator || null);
        setSearchBook(null);
        setAssetFailure(false);
        setRetryAttempt((attempt) => attempt + 1);
    }, []);
    const onAssetError = useCallback(() => {
        if (!payloadOwner?.isCurrent()) return;
        setAssetFailure(true);
        if (!automaticRetryRef.current) {
            automaticRetryRef.current = true;
            retryReader();
        }
    }, [retryReader, payloadOwner]);
    useEffect(() => {
        automaticRetryRef.current = false;
        setPositionHistory([]);
        setResumeLocation(null);
        setSearchBook(null);
        setAssetFailure(false);
    }, [versionId, shareToken]);

    const visibleBookmarks = useMemo(
        () =>
            hiddenAnnotationIds.length
                ? bookmarks.filter((row) => !hiddenAnnotationIds.includes(row.id))
                : bookmarks,
        [bookmarks, hiddenAnnotationIds],
    );
    const visibleSelectionAnnotations = useMemo(
        () =>
            hiddenAnnotationIds.length
                ? selectionAnnotations.filter((row) => !hiddenAnnotationIds.includes(row.id))
                : selectionAnnotations,
        [selectionAnnotations, hiddenAnnotationIds],
    );

    const isReadingStateLoading = isProgressStateLoading || isAnnotationsLoading;
    // An older initial read must finish before it can overwrite a saved mutation.
    const canPersistReadingState = canPersistSession && !isAnnotationsLoading;
    const {
        create: rawCreateAnnotation,
        update: rawUpdateAnnotation,
        remove: removeAnnotation,
        isBookmarking,
        isSavingLocationNote,
        isSavingSelection,
        busyAnnotationIds,
        error: annotationWriteError,
    } = useReaderAnnotationWrites({
        owner: payloadOwner,
        payload,
        session: readerSession,
        shareToken,
        annotationsLoading: isAnnotationsLoading,
    });
    const readingStateError = annotationWriteError || savedReadingStateError;
    const { changed: markSelectionDraftChanged, capture: captureSelectionDraft } =
        useReaderAnnotationDraft();
    const [isSelectionComposerOpen, setIsSelectionComposerOpen] = useState(false);
    const [selectionAnnotationNote, setSelectionAnnotationNote] = useState('');
    const { copy: copySelectedText, copiedKey: selectionCopyKey } = useCopyFeedback(
        payloadOwner,
        pendingTextSelection,
    );
    const selectionCopied = selectionCopyKey === 'selection';
    const {
        readerShellRef,
        isCompactViewport,
        isMobileImmersive,
        readerControlsVisible,
        showCentreHint,
        isReaderFullscreen,
        readerOverlay,
        isOverlayControls,
        isManualControls,
        showReaderControls,
        toggleReaderControls,
        handleToggleFullscreen,
        setHideControls,
        setShowCentreHint,
    } = useReaderShellControls({
        payloadOwner,
        bookShown: currentLocation !== null,
        readingReady: Boolean(payload) && !isLoading,
    });
    const readerStageRef = useRef<HTMLElement | null>(null);
    const lastLocationRef = useRef<ReaderLocationState | null>(null);
    // A create whose editor stayed open (the save raced a draft change) must
    // update its annotation on a second save, never create a duplicate. Each
    // keeper is scoped to that one open editor and forgets it when it closes.
    const createdLocationNote = useReaderCreatedAnnotation(pendingLocationNoteLocation);
    const createdSelectionNote = useReaderCreatedAnnotation(
        isSelectionComposerOpen ? pendingTextSelection : null,
    );
    useReaderDetailsDismissal(readerShellRef, Boolean(payload) && !isLoading);
    const annotationAttention = JSON.stringify([
        searchParams.toString(),
        focusedAnnotationId,
        activeSidebarTab,
        annotationFilter,
        annotationTagFilter,
        isSidebarOpen,
        isMobileSidebarOpen,
    ]);
    const annotationUi = useRef<ReaderAnnotationUiState>({
        pendingLocationNoteLocation,
        pendingTextSelection,
        selectionAnnotationNote,
        focusedAnnotationId,
        attention: annotationAttention,
    });
    useLayoutEffect(() => {
        annotationUi.current = {
            pendingLocationNoteLocation,
            pendingTextSelection,
            selectionAnnotationNote,
            focusedAnnotationId,
            attention: annotationAttention,
        };
    }, [
        pendingLocationNoteLocation,
        pendingTextSelection,
        selectionAnnotationNote,
        focusedAnnotationId,
        annotationAttention,
    ]);
    const persistedContents = useMemo(
        () =>
            mapPersistedTocEntries(
                payload?.toc || [],
                payload?.format || 'pdf',
                payload ? itemContributorsByline(payload.item.authors_full) : '',
            ),
        [payload],
    );
    const contents =
        loadedContents?.owner === payloadOwner ? loadedContents.entries : persistedContents;
    // Phones show Contents and My notes over the book rather than beside it; read
    // through a ref by callbacks that open them. Full screen uses the same docked
    // sidebar as a windowed reader, so the book reflows as it opens and closes.
    const overlaySidebar = isCompactViewport;
    const overlaySidebarRef = useRef(overlaySidebar);
    overlaySidebarRef.current = overlaySidebar;
    useEffect(() => {
        if (!overlaySidebar) setIsMobileSidebarOpen(false);
    }, [overlaySidebar]);

    const deepLinkActionsRef = useRef<ReaderDeepLinkActions>({});
    const { updateFocusedAnnotationParam, updateFocusedTocParam, appliedUrlAnnotationIdRef } =
        useReaderUrlSync({
            versionId,
            searchParams,
            setSearchParams,
            setFocusedAnnotationId,
            setAnnotationFilter,
            setAnnotationTagFilter,
            bookmarks,
            selectionAnnotations,
            isReadingStateLoading,
            contents,
            deepLinkActions: deepLinkActionsRef,
        });

    useEffect(() => {
        if (typeof window === 'undefined') return;
        try {
            window.localStorage.setItem('freeLibraryReaderSidebarWidth', String(sidebarWidth));
        } catch {
            /* Optional preference. */
        }
    }, [sidebarWidth]);

    const contentsRef = useRef(contents);
    contentsRef.current = contents;
    const readerFormat = payload?.format;
    const chapterOf = useCallback(
        (locator: unknown, spine?: readonly string[]) =>
            readerFormat
                ? readerChapterFor(
                      readerFormat,
                      locator,
                      contentsRef.current,
                      spine ?? locationRef.current?.spine,
                  )
                : '',
        [readerFormat],
    );

    const handleSidebarResizeStart = useSidebarResize({
        width: sidebarWidth,
        onWidthChange: setSidebarWidth,
        clampWidth: clampReaderSidebarWidth,
        enabled: Boolean(payloadOwner && payload) && isSidebarOpen && !isCompactViewport,
        owner: payloadOwner,
        ...(payloadOwner ? { isCurrent: payloadOwner.isCurrent } : {}),
    });

    const handleSidebarResizeChange = useCallback((width: number) => {
        setSidebarWidth(clampReaderSidebarWidth(width));
    }, []);

    const {
        handleStartSelectionAnnotation,
        handleCopySelectedText,
        handleBookmarkSelect,
        handleAnnotationTap,
        handleShowAnnotationInMyNotes,
        handleContentSelect,
        handleDeleteBookmark,
        handleToggleBookmark,
        handleStartLocationNote,
        handleCancelPendingLocationNote,
        handleCancelPendingTextSelection,
        handleCreateLocationNote,
        handleUpdateBookmarkNote,
        handleUpdateBookmarkCitation,
        handleUpdateBookmarkTags,
        handleCreateSelectionAnnotation,
        forgetAnnotation,
        toast,
        dismissToast,
        resetToast,
        showToast,
        noteEditRequest,
        clearNoteEditRequest,
    } = useReaderAnnotationActions({
        payloadOwner,
        readerPrincipalId,
        readerNonce,
        shareToken,
        rawCreateAnnotation,
        rawUpdateAnnotation,
        removeAnnotation,
        bookmarks,
        selectionAnnotations,
        visibleBookmarks,
        setBookmarks,
        setSelectionAnnotations,
        setHiddenAnnotationIds,
        locationRef,
        currentLocation,
        annotationUi,
        pendingLocationNoteLocation,
        setPendingLocationNoteLocation,
        pendingTextSelection,
        setPendingTextSelection,
        setIsSelectionComposerOpen,
        selectionAnnotationNote,
        setSelectionAnnotationNote,
        captureSelectionDraft,
        markSelectionDraftChanged,
        copySelectedText,
        createdLocationNote,
        createdSelectionNote,
        canPersistReadingState,
        isBookmarking,
        isSavingLocationNote,
        isSavingSelection,
        chapterOf,
        focusedAnnotationId,
        setFocusedAnnotationId,
        setActiveSidebarTab,
        setAnnotationFilter,
        setAnnotationTagFilter,
        isSidebarOpen,
        setIsSidebarOpen,
        isMobileSidebarOpen,
        setIsMobileSidebarOpen,
        overlaySidebar,
        overlaySidebarRef,
        isCompactViewport,
        setAnnotationPopover,
        leavePopoverNote: popoverNote.dismiss,
        rememberPosition,
        setJumpRequest,
        updateFocusedAnnotationParam,
        updateFocusedTocParam,
        appliedUrlAnnotationIdRef,
        deepLinkActions: deepLinkActionsRef,
        readerShellRef,
    });

    // PDF and DjVu follow. Until then their bar keeps the note where it was.
    const canMark = payload?.format === 'epub';
    const marker = useReaderMarker({
        owner: payloadOwner,
        payload,
        session: readerSession,
        shareToken,
        enabled: canPersistReadingState && canMark,
        saved: visibleSelectionAnnotations,
        withChapter: (locator) => withReaderPlaceChapter(locator, chapterOf(locator)),
        setSaved: setSelectionAnnotations,
        remove: removeAnnotation,
        forget: forgetAnnotation,
        writeNote: ({ id }) => setAnnotationPopover({ id, anchor: null, startsEditing: true }),
    });
    const { drop: dropMarkerNews } = marker;
    const deleteAnnotation = useCallback(
        (annotationId: number) => {
            dropMarkerNews(annotationId);
            handleDeleteBookmark(annotationId);
        },
        [dropMarkerNews, handleDeleteBookmark],
    );
    const poppedAnnotation = visibleSelectionAnnotations.find(
        ({ id }) => id === annotationPopover?.id,
    );
    const focusStage = () => readerStageRef.current?.focus({ preventScroll: true });
    const toggleMarker = () => {
        // What somebody is saying is not text yet, and would be lost with the form.
        if (heldBySpeech()) return;
        // The press has already asked what is to become of the note. Without an answer it stays.
        if (isSelectionComposerOpen && getReaderNotePlainText(selectionAnnotationNote).trim())
            return;
        if (pendingTextSelection) {
            pendingTextSelection.clearSelection?.();
            handleCancelPendingTextSelection();
        }
        setShowCentreHint(false);
        marker.toggle();
    };
    useReaderEscape(
        () => {
            if (focusedAnnotationId !== null) {
                setFocusedAnnotationId(null);
                updateFocusedAnnotationParam(null);
                return;
            }
            marker.turnOff();
            focusStage();
        },
        focusedAnnotationId !== null || marker.isOn,
    );

    useLayoutEffect(() => {
        lastLocationRef.current = null;
        setCurrentLocation(null);
        setReadOn(false);
        setPendingLocationNoteLocation(null);
        setHiddenAnnotationIds([]);
        resetToast();
        clearNoteEditRequest();
        setDisplayOpen(false);
        setMoreOpen(false);
        setPendingTextSelection(null);
        setSelectionAnnotationNote('');
        setIsSelectionComposerOpen(false);
        markSelectionDraftChanged();
        setJumpRequest(null);
        setShareTarget(null);
        setAnnotationPopover(null);
    }, [payloadOwner, markSelectionDraftChanged, resetToast, clearNoteEditRequest]);

    useReaderProgress({
        payload,
        location: currentLocation,
        enabled: canPersistSession,
        loading: isProgressStateLoading,
        // Neither opening the book nor declining the offer may put the older place here over
        // a reading app's. Turning a page may.
        savedProgressUnavailable: progressReadFailed || appPlaceOffered,
        readyAt: readingStateReadyAtRef,
        shareToken,
        userId: readerPrincipalId,
        nonce: readerNonce,
        onError: (failed) => {
            const message = __(
                'Could not save reading progress. It will retry when you reconnect or continue reading.',
                'free-library',
            );
            setReadingStateError((previous) =>
                failed ? message : previous === message ? '' : previous,
            );
        },
    });

    const handleLocationChange = useCallback(
        (location: ReaderLocationState) => {
            if (!payloadOwner?.isCurrent()) return;
            const moved = isReaderLocationMove(lastLocationRef.current, location);
            lastLocationRef.current = location;
            setCurrentLocation(location);
            if (location.user_initiated) setReadOn(true);
            // A page turn leaves an open annotation popover behind, unless
            // somebody is writing or speaking in it: a phone's keyboard alone makes the
            // page smaller and moves its place. A same-page update such as printed page
            // labels arriving late does not close it either.
            if (moved && !isWritingInPopover.current && !isSpeaking()) setAnnotationPopover(null);
        },
        [payloadOwner],
    );

    const handleContentsChange = useCallback(
        (nextContents: ReaderContentEntry[]) => {
            if (payloadOwner?.isCurrent())
                setLoadedContents({
                    owner: payloadOwner,
                    entries: persistedContents.length > 0 ? persistedContents : nextContents,
                });
        },
        [persistedContents, payloadOwner],
    );

    const handleTextSelection = useCallback(
        (selection: ReaderTextSelectionState) => {
            if (!payloadOwner?.isCurrent()) return;
            // A new pointer selection must not overwrite a draft while its
            // outside-click discard confirmation is pending. Nor may it close
            // any note that somebody is speaking.
            if (
                heldBySpeech() ||
                (isSelectionComposerOpen && getReaderNotePlainText(selectionAnnotationNote).trim())
            )
                return;
            markSelectionDraftChanged();
            setShowCentreHint(false);
            setPendingTextSelection(selection);
            setPendingLocationNoteLocation(null);
            setIsSelectionComposerOpen(false);
            setSelectionAnnotationNote('');
            setReadingStateError('');
        },
        [
            isSelectionComposerOpen,
            selectionAnnotationNote,
            payloadOwner,
            setReadingStateError,
            markSelectionDraftChanged,
            setShowCentreHint,
        ],
    );

    const handleCopyCitation = () => {
        if (!payload) return;
        const location = locationRef.current;
        const printedPage =
            payload.format === 'pdf' && location
                ? getPdfPageLabelFromLocator(location.locator)
                : '';
        const page: number | string =
            payload.format === 'pdf' && location
                ? printedPage || getPdfPageFromLocator(location.locator)
                : 0;
        const chapter =
            payload.format === 'epub' && location
                ? chapterOf(location.locator, location.spine)
                : '';
        const slugPath = itemPagePath(payload.item.slug);
        const address = slugPath ? absoluteLibraryUrl(slugPath) : '';
        const citation = generateReaderCitationText(payload.item, {
            address,
            ...(page ? { page } : {}),
            ...(chapter ? { chapter } : {}),
        });
        void copyCitationText(citation, 'citation').then((copied) => {
            if (!copied) {
                showToast(__('Could not copy the citation.', 'free-library'));
                return;
            }
            showToast(
                page
                    ? sprintf(
                          /* translators: %s: page number. */
                          __('Citation copied with page %s and the book’s address', 'free-library'),
                          String(page),
                      )
                    : chapter
                      ? __(
                            'Citation copied with the chapter and the book’s address',
                            'free-library',
                        )
                      : address
                        ? __('Citation copied with the book’s address', 'free-library')
                        : __('Citation copied', 'free-library'),
            );
        });
    };

    const displayContext = useMemo(
        () => ({
            slot: displayOpen ? displaySlot : null,
            compact: isCompactViewport,
            registerReset: registerDisplayReset,
            registerPager,
        }),
        [displayOpen, displaySlot, isCompactViewport, registerDisplayReset, registerPager],
    );

    const toggleDisplay = () => {
        setMoreOpen(false);
        setDisplayOpen((open) => !open);
    };
    const toggleMore = () => {
        setDisplayOpen(false);
        setMoreOpen((open) => !open);
    };
    const showSidebar = (show: boolean) => {
        if (!isCompactViewport) setIsSidebarOpen(show);
        else {
            if (show && !isMobileSidebarOpen) rememberMobileSidebarOpener();
            setIsMobileSidebarOpen(show);
        }
    };
    const sidebarShown = isCompactViewport ? isMobileSidebarOpen : isSidebarOpen;
    const toggleSidebarTab = (tab: ReaderSidebarTab) => {
        showSidebar(!sidebarShown || activeSidebarTab !== tab);
        setActiveSidebarTab(tab);
    };
    // The page field may be hidden with the other controls, which come back first.
    const goToPageField = () => {
        const field = () =>
            readerShellRef.current?.querySelector<HTMLElement>('[data-reader-page-field]');
        if (!field()) return false;
        showReaderControls();
        window.requestAnimationFrame(() => field()?.focus());
        return true;
    };
    useReaderActionKeys((key) => {
        // Nothing to act on while a book loads, or when it could not be opened.
        if (!readerShellRef.current || isSelectionComposerOpen) return false;
        const actions: Record<string, (() => unknown) | false> = {
            b: canPersistReadingState && currentLocation !== null && handleToggleBookmark,
            c: () => toggleSidebarTab('contents'),
            d: toggleDisplay,
            f: handleToggleFullscreen,
            g: goToPageField,
            h:
                canPersistReadingState &&
                (pendingTextSelection
                    ? !isSavingSelection &&
                      (() => void handleCreateSelectionAnnotation('').catch(() => undefined))
                    : canMark && toggleMarker),
            m: () => toggleSidebarTab('annotations'),
            n:
                canPersistReadingState &&
                (pendingTextSelection
                    ? handleStartSelectionAnnotation
                    : currentLocation !== null && handleStartLocationNote),
            s: () => showSidebar(!sidebarShown),
            '?': () => setShortcutsOpen(true),
        };
        const action = actions[key];
        return action ? action() !== false : false;
    });

    if (isLoading) return <ReaderLoading status={__('Loading reader...', 'free-library')} />;

    if (error || !payload) {
        return (
            <ReaderUnavailable
                message={error || __('Reader data was not available.', 'free-library')}
                isSignedIn={readerPrincipalId > 0}
                onRetry={retryReader}
                onBack={() =>
                    // A prefixed page's memory router holds only this page.
                    window.freeLibrarySettings?.content_language
                        ? window.history.back()
                        : navigate(-1)
                }
            />
        );
    }

    const sharedStart =
        resumeLocation ||
        readerAddressStart(searchParams, payload.format, {
            loading: isProgressStateLoading,
            progress: initialProgress,
        });
    const readerInitialProgress: ReaderProgress | null = sharedStart
        ? {
              id: 0,
              item_id: payload.item.id,
              version_id: payload.version.id,
              format: payload.format,
              locator: sharedStart,
              progress_percent: 0,
              last_read_at: '',
              updated_at: '',
          }
        : initialProgress;
    const appOffer = appPlaceOffer(appPlace, currentLocation, contents, readOn, navigateInBook);
    const currentLocator = currentLocation?.locator;
    const pageCount =
        Number(
            currentLocator !== null && typeof currentLocator === 'object'
                ? Reflect.get(currentLocator, 'page_count')
                : undefined,
        ) || undefined;
    const shareFromContents = (entry: ReaderContentEntry) => {
        if (!entry.locator) return;
        setIsMobileSidebarOpen(false);
        setShareTarget(
            makeReaderShareTarget(payload.version.id, entry.locator, entry.label, {
                format: payload.format,
                pageCount,
                tocId: entry.id,
            }),
        );
    };
    const shareAnnotation = (annotation: ReaderAnnotation) => {
        if (heldBySpeech()) return;
        setIsMobileSidebarOpen(false);
        setShareTarget(
            makeReaderShareTarget(
                annotation.version_id || payload.version.id,
                annotation.locator,
                getBookmarkLocationLabel(annotation),
                {
                    format: annotation.format || payload.format,
                    pageCount: annotation.version_id === payload.version.id ? pageCount : undefined,
                    excerpt: annotation.selected_text ?? undefined,
                    note: getReaderNotePlainText(annotation.note || ''),
                    citation: annotation.citation_text ?? undefined,
                },
            ),
        );
    };
    const shareSelection = () => {
        if (!pendingTextSelection) return;
        const selection = pendingTextSelection;
        handleCancelPendingTextSelection();
        setShareTarget(
            makeReaderShareTarget(payload.version.id, selection.locator, selection.label, {
                format: selection.format,
                pageCount,
                excerpt: selection.selected_text,
            }),
        );
    };
    // Without a slug the way out is the catalogue, which the item's share token is not for.
    const itemAddress = itemPagePath(payload.item.slug);
    const itemPath = itemAddress ? withShareTokenFragment(itemAddress, shareToken) : '/';
    const closePath = libraryReturnRoute || itemPath;
    const closeTitle = libraryReturnRoute
        ? __('Back to My Library', 'free-library')
        : __('Back to the book page', 'free-library');
    const closeLabel = libraryReturnRoute
        ? __('My Library', 'free-library')
        : __('Book page', 'free-library');
    // When the list is the entry just behind the book, go back to it: a new entry
    // would make the browser's Back button open the book again.
    const handleClose = (event: React.MouseEvent<HTMLAnchorElement>) => {
        if (event.button === 0 && !event.metaKey && !event.ctrlKey && heldBySpeech()) {
            event.preventDefault();
            return;
        }
        if (
            !libraryReturnRoute ||
            event.defaultPrevented ||
            event.button !== 0 ||
            event.metaKey ||
            event.altKey ||
            event.ctrlKey ||
            event.shiftKey ||
            !previousEntryIs(
                'navigation' in window ? window.navigation : undefined,
                // Under a language prefix the list's own entry is the prefixed one.
                new URL(
                    prefixedPageHref(
                        String(window.freeLibrarySettings?.content_language || ''),
                        MY_LIBRARY_ROUTE,
                        libraryReturnRoute.slice(MY_LIBRARY_ROUTE.length),
                    ) || libraryReturnHref,
                    window.location.href,
                ),
            )
        )
            return;
        event.preventDefault();
        window.history.back();
    };
    const formatLabel = shownFormat(payload.version);
    const availableVersions = payload.available_versions;
    const hasAlternativeFormats = availableVersions.length > 1;
    const switchVersion = (nextVersionId: number) => {
        if (
            !Number.isFinite(nextVersionId) ||
            nextVersionId <= 0 ||
            nextVersionId === payload.version.id ||
            heldBySpeech()
        )
            return;

        const nextParams = new URLSearchParams(searchParams);
        nextParams.delete('annotation');
        nextParams.delete('annotation_id');
        nextParams.delete('reader_page');
        nextParams.delete('resume');
        nextParams.delete('cfi');
        nextParams.delete('toc');
        const query = nextParams.toString();
        navigate(
            withShareTokenFragment(
                `/reader/${nextVersionId}${query ? `?${query}` : ''}`,
                shareToken,
            ),
        );
    };
    const formatSwitches: ReaderFormatSwitch[] = availableVersions
        .filter((version) => version.id !== payload.version.id)
        .map((version) => ({
            id: version.id,
            label:
                availableVersions.filter((option) => shownFormat(option) === shownFormat(version))
                    .length === 1
                    ? readInsteadLabel(shownFormat(version))
                    : sprintf(
                          /* translators: %s: another reading copy, such as "PDF · Deutsch". */
                          __('Switch to %s', 'free-library'),
                          getLibraryCopyLabel(version, availableVersions),
                      ),
            onSelect: () => switchVersion(version.id),
        }));
    const recording = readRecordings(payload.recordings)[0];
    if (recording)
        formatSwitches.push({
            id: recording.id,
            label: __('Listen instead', 'free-library'),
            onSelect: unlessSpoken(() =>
                navigate(withShareTokenFragment(`/listen/${recording.id}`, shareToken)),
            ),
        });
    const currentLocationBookmarked = currentLocation
        ? visibleBookmarks.some(
              (bookmark) => getLocatorKey(bookmark.locator) === currentLocation.key,
          )
        : false;
    const currentLocationNotePending = Boolean(
        currentLocation && pendingLocationNoteLocation?.key === currentLocation.key,
    );
    const workingPreview = Boolean(payload.reading_context);
    // Signed-out readers keep the words and go to sign in, rather than meeting a dead button.
    const signedOut = !readerSession.isLoggedIn && !workingPreview;
    const loginUrl = getLoginUrl(window.freeLibrarySettings?.login_url);
    const goToLogin = () => window.location.assign(loginUrl);
    const bookmarkTitle = workingPreview
        ? __('Bookmarks are available after course publication', 'free-library')
        : signedOut
          ? __('Log in to save bookmarks', 'free-library')
          : currentLocationBookmarked
            ? __('Remove this bookmark (B)', 'free-library')
            : __('Bookmark this place (B)', 'free-library');
    const noteTitle = workingPreview
        ? __('Saved notes are available after course publication', 'free-library')
        : signedOut
          ? __('Log in to save notes', 'free-library')
          : __('Add a note here (N)', 'free-library');
    const bookmarkDisabled =
        workingPreview ||
        (!signedOut && (!canPersistReadingState || !currentLocation || isBookmarking));
    const noteDisabled =
        workingPreview ||
        (!signedOut && (!canPersistReadingState || !currentLocation || isSavingLocationNote));
    const markerTitle = workingPreview
        ? __('Saved notes are available after course publication', 'free-library')
        : signedOut
          ? __('Log in to save highlights', 'free-library')
          : marker.isOn
            ? __('Turn the marker off (H)', 'free-library')
            : __('Marker: draw a box over a passage to highlight it (H)', 'free-library');
    const markerButton = (className: (active: boolean) => string, icon: string) =>
        canMark && (
            <button
                type="button"
                onClick={signedOut ? goToLogin : toggleMarker}
                disabled={workingPreview || (!signedOut && !canPersistReadingState)}
                aria-pressed={signedOut ? undefined : marker.isOn}
                title={markerTitle}
                className={className(marker.isOn)}
            >
                <Icon name={Highlighter} className={icon} />
                <span>{__('Marker', 'free-library')}</span>
            </button>
        );
    const onBookmark = signedOut ? goToLogin : handleToggleBookmark;
    const onNote = signedOut ? goToLogin : handleStartLocationNote;
    const placeChapter = currentLocation
        ? chapterOf(currentLocation.locator, currentLocation.spine)
        : '';
    const place = {
        chapter: placeChapter,
        detail: currentLocation
            ? readerPlaceDetail(payload.format, currentLocation.locator, {
                  sentenceStart: !placeChapter,
              })
            : '',
    };
    const shareCurrentPlace = () => {
        if (!currentLocation) return;
        setShareTarget(
            makeReaderShareTarget(
                payload.version.id,
                currentLocation.locator,
                readerShareLocationLabel(currentLocation.locator, contents, currentLocation.label),
                { format: payload.format, pageCount },
            ),
        );
    };
    const readerChromeHidden =
        (readerOverlay && !readerControlsVisible) ||
        (isOverlayControls && isCompactViewport && searchHighlights.activeIndex >= 0);
    const readerToolbarHidden =
        readerChromeHidden || (isCompactViewport && Boolean(pendingTextSelection));
    // Manual mode hidden: the bars leave the layout altogether, not just fade.
    const readerBarsLayoutHidden = isManualControls && !readerControlsVisible;
    // On phones it stands in the bar while that is there. On wide screens the button shows that the marker is on.
    const hasMarkerNews = marker.isOn || marker.trouble !== null;
    const isMarkerInBar = hasMarkerNews && isCompactViewport && !readerToolbarHidden;
    const isMarkerFloating =
        hasMarkerNews &&
        !isMarkerInBar &&
        // Its "Add note" would take the place of a note that is being typed.
        !poppedAnnotation &&
        (isCompactViewport ||
            readerChromeHidden ||
            marker.news !== null ||
            marker.trouble !== null);
    const headerButton = (active = false) =>
        `inline-flex h-9 shrink-0 items-center gap-1.5 rounded-lg px-2.5 text-sm font-medium leading-none disabled:cursor-not-allowed disabled:opacity-45 ${
            active ? 'fl-bg-selection fl-text-link' : 'fl-text-text hover:fl-bg-sunken'
        }`;
    const iconButton = (active = false) =>
        `inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg disabled:cursor-not-allowed disabled:opacity-45 pointer-coarse:h-11 pointer-coarse:w-11 ${
            active ? 'fl-bg-selection fl-text-link' : 'fl-text-text hover:fl-bg-sunken'
        }`;
    const barButton = (active = false) =>
        `flex min-h-14 min-w-0 flex-col items-center justify-center gap-1 px-1 text-[0.6875rem] font-medium leading-none disabled:cursor-not-allowed disabled:opacity-45 ${
            active ? 'fl-text-link' : 'fl-text-text'
        }`;
    // Phones: page arrows either side of the place line, as on wider screens. Sides are
    // physical, so in a right-to-left book the left arrow goes on.
    const pagerArrow = (side: 'left' | 'right') => {
        if (!pager) return <span aria-hidden="true" className="w-11 shrink-0" />;
        const forward = (side === 'right') !== pager.rightToLeft;
        const label = forward
            ? __('Next page', 'free-library')
            : __('Previous page', 'free-library');
        return (
            <button
                type="button"
                onClick={forward ? pager.next : pager.previous}
                disabled={forward ? !pager.canGoNext : !pager.canGoPrevious}
                aria-label={label}
                title={label}
                className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full fl-text-muted hover:fl-text-text disabled:cursor-not-allowed disabled:opacity-40"
            >
                <Icon
                    name={side === 'left' ? 'arrow-left-alt2' : 'arrow-right-alt2'}
                    className="h-4 w-4"
                />
            </button>
        );
    };
    const renderReturnButton = (labeled: boolean) =>
        positionHistory.length > 0 && (
            <button
                type="button"
                title={__('Back to where you were', 'free-library')}
                aria-label={__('Back to where you were', 'free-library')}
                className={labeled ? headerButton() : iconButton()}
                onClick={() => {
                    const previous = positionHistory[positionHistory.length - 1];
                    if (!previous) return;
                    setPositionHistory((history) => history.slice(0, -1));
                    setJumpRequest({ id: Date.now(), locator: previous.locator });
                }}
            >
                <Icon name={Undo2} className="h-4 w-4" />
                {/* Below this width the text would push the book's title out and lie under the format menu. */}
                {labeled && (
                    <span className="hidden 2xl:inline">
                        {__('Back to where you were', 'free-library')}
                    </span>
                )}
            </button>
        );
    const bookSearch = (
        <BookSearch
            panelContainer={() => readerShellRef.current}
            onClose={showReaderControls}
            search={searchBook}
            navigate={navigateInBook}
            onHighlights={setSearchHighlights}
            renderTrigger={(trigger) =>
                searchSlot &&
                createPortal(
                    <button
                        ref={trigger.ref}
                        type="button"
                        onClick={trigger.onClick}
                        aria-expanded={trigger.open}
                        title={`${trigger.label} (${isApplePlatform() ? '⌘' : 'Ctrl'}+F)`}
                        className={
                            isCompactViewport ? barButton(trigger.open) : headerButton(trigger.open)
                        }
                    >
                        <Icon name="search" className={isCompactViewport ? 'h-5 w-5' : 'h-4 w-4'} />
                        <span>{__('Search', 'free-library')}</span>
                    </button>,
                    searchSlot,
                )
            }
        />
    );
    const bookmarkIcon = (size: string) => (
        <Icon
            name="bookmark"
            className={`${size} ${currentLocationBookmarked ? 'fill-current' : ''}`}
        />
    );
    const bookmarkLabel = currentLocationBookmarked
        ? __('Bookmarked', 'free-library')
        : __('Bookmark', 'free-library');

    const sidebarProps = {
        notesDraft,
        activeTab: activeSidebarTab,
        payload: payload,
        owner: payloadOwner,
        contents: contents,
        sidebarWidth: sidebarWidth,
        currentLocation: currentLocation,
        bookmarks: visibleBookmarks,
        selectionAnnotations: visibleSelectionAnnotations,
        focusedAnnotationId: focusedAnnotationId,
        annotationFilter: annotationFilter,
        annotationTagFilter: annotationTagFilter,
        pendingLocationNoteLocation: pendingLocationNoteLocation,
        isReadingStateLoading: isReadingStateLoading,
        readingStateError: readingStateError,
        isSavingLocationNote: isSavingLocationNote,
        busyAnnotationIds: busyAnnotationIds,
        onTabChange: (tab: ReaderSidebarTab) => {
            if (tab === activeSidebarTab || !heldBySpeech()) setActiveSidebarTab(tab);
        },
        onContentSelect: handleContentSelect,
        onContentShare: shareFromContents,
        onAnnotationShare: shareAnnotation,
        onAnnotationFilterChange: setAnnotationFilter,
        onAnnotationTagFilterChange: setAnnotationTagFilter,
        onBookmarkSelect: handleBookmarkSelect,
        onCreateLocationNote: handleCreateLocationNote,
        onCancelPendingLocationNote: handleCancelPendingLocationNote,
        onUpdateBookmarkNote: handleUpdateBookmarkNote,
        onUpdateBookmarkCitation: handleUpdateBookmarkCitation,
        onUpdateBookmarkTags: handleUpdateBookmarkTags,
        onDeleteBookmark: deleteAnnotation,
        noteEditRequest: noteEditRequest,
        onNoteEditRequestHandled: clearNoteEditRequest,
        onResizeStart: handleSidebarResizeStart,
        onResizeChange: handleSidebarResizeChange,
    } satisfies ReaderSidebarProps;

    return (
        // Keyboard activity reveals controls; reading-surface taps use the shared three-zone controller.
        // eslint-disable-next-line jsx-a11y/no-noninteractive-element-interactions
        <div
            ref={readerShellRef}
            data-free-library-reader-shell="true"
            role="region"
            aria-label={__('Document reader', 'free-library')}
            tabIndex={0}
            className={`relative flex h-full min-h-0 w-full flex-col font-sans fl-text-text fl-bg-canvas ${readerOverlay ? 'free-library-reader-fullscreen' : ''}`}
            onKeyDown={(event) => {
                if (readerOverlay && !['ArrowLeft', 'ArrowRight'].includes(event.key))
                    showReaderControls();
            }}
        >
            {workingPreview && !readerOverlay && (
                <p
                    role="status"
                    className="shrink-0 border-b px-4 py-2 text-sm fl-border-border fl-bg-surface fl-text-text"
                >
                    {__(
                        'Course draft preview. Publish the course to make this version available to learners.',
                        'free-library',
                    )}
                </p>
            )}
            {readerOverlay && showCentreHint && (
                <div
                    role="status"
                    className="pointer-events-none absolute left-1/2 top-1/2 z-40 -translate-x-1/2 -translate-y-1/2 rounded-lg px-4 py-2 text-center text-sm shadow-lg fl-bg-surface fl-text-text"
                >
                    {__('Tap the centre to show or hide controls.', 'free-library')}
                </div>
            )}
            {shareTarget && (
                <ShareModal
                    isOpen
                    onClose={() => setShareTarget(null)}
                    entityId={payload.item.id}
                    entityType="item"
                    entityTitle={payload.item.title}
                    entitySlug={payload.item.slug}
                    visibility={payload.item.visibility}
                    onVisibilityChange={(visibility) =>
                        updatePayload((previous) => ({
                            ...previous,
                            item: { ...previous.item, visibility },
                        }))
                    }
                    canManageAccess={payload.item.can_share}
                    canChangeVisibility={payload.item.can_edit}
                    existingToken={shareToken}
                    readerTarget={shareTarget}
                />
            )}
            {isCompactViewport ? (
                <header
                    onPointerDownCapture={showReaderControls}
                    onFocusCapture={showReaderControls}
                    className={`reader-header ${readerBarsLayoutHidden ? 'hidden' : 'flex'} h-14 items-center gap-1 px-1.5 transition-opacity duration-200 ${
                        isOverlayControls
                            ? 'absolute inset-x-0 top-0 z-40 border-b fl-border-border fl-bg-elevated shadow-lg'
                            : 'flex-shrink-0 border-b fl-border-border fl-bg-surface'
                    } ${readerChromeHidden ? 'pointer-events-none opacity-0' : 'opacity-100'}`}
                    {...(readerBarsLayoutHidden
                        ? { hidden: true }
                        : isOverlayControls && readerChromeHidden
                          ? { inert: '' }
                          : {})}
                >
                    <Link
                        to={closePath}
                        onClick={handleClose}
                        className={iconButton()}
                        aria-label={closeTitle}
                        title={closeTitle}
                    >
                        <Icon name="arrow-left-alt2" className="h-5 w-5" />
                    </Link>
                    <div className="min-w-0 flex-1 px-1">
                        <h1 className="m-0 truncate text-[0.9375rem] font-semibold leading-snug fl-text-text">
                            {payload.item.title}
                        </h1>
                        <p className="m-0 truncate text-xs leading-snug fl-text-muted">
                            {hasAlternativeFormats
                                ? getLibraryCopyLabel(payload.version, availableVersions) ||
                                  formatLabel
                                : formatLabel}
                        </p>
                    </div>
                    {renderReturnButton(false)}
                    <button
                        ref={moreTriggerRef}
                        type="button"
                        onClick={toggleMore}
                        aria-expanded={moreOpen}
                        aria-haspopup="dialog"
                        aria-label={__('More', 'free-library')}
                        title={__('More', 'free-library')}
                        className={iconButton(moreOpen)}
                    >
                        <Icon name="kebab" className="h-5 w-5" />
                    </button>
                </header>
            ) : (
                <header
                    onPointerDownCapture={showReaderControls}
                    onFocusCapture={showReaderControls}
                    className={`reader-header ${readerBarsLayoutHidden ? 'hidden' : 'flex'} h-14 items-center gap-2 px-3 transition-opacity duration-200 ${
                        isOverlayControls
                            ? 'absolute inset-x-0 top-0 z-40 border-b fl-border-border fl-bg-elevated shadow-xl'
                            : 'flex-shrink-0 border-b fl-border-border fl-bg-surface'
                    } ${readerChromeHidden ? 'pointer-events-none opacity-0' : 'opacity-100'}`}
                    {...(readerBarsLayoutHidden
                        ? { hidden: true }
                        : isOverlayControls && readerChromeHidden
                          ? { inert: '' }
                          : {})}
                >
                    <div className="flex min-w-0 flex-1 items-center gap-1">
                        <Link
                            to={closePath}
                            onClick={handleClose}
                            className={`${headerButton()} no-underline`}
                            aria-label={closeTitle}
                            title={closeTitle}
                        >
                            <Icon name="arrow-left-alt2" className="h-4 w-4" />
                            <span className="hidden xl:inline">{closeLabel}</span>
                        </Link>
                        <button
                            type="button"
                            onClick={() => {
                                if (!heldBySpeech()) setIsSidebarOpen((open) => !open);
                            }}
                            aria-pressed={isSidebarOpen}
                            aria-label={__('Contents and notes', 'free-library')}
                            title={__('Contents and notes (S)', 'free-library')}
                            className={iconButton(isSidebarOpen)}
                        >
                            <Icon name={PanelLeft} className="h-4 w-4" />
                        </button>
                        <div className="ml-1 flex min-w-0 items-center gap-2">
                            <h1 className="m-0 min-w-0 truncate text-base font-semibold leading-tight fl-text-text">
                                {payload.item.title}
                            </h1>
                            {hasAlternativeFormats ? (
                                <label
                                    htmlFor="free-library-reader-format"
                                    className="m-0 block flex-shrink-0"
                                    title={__('Switch reading format', 'free-library')}
                                >
                                    <span className="sr-only">
                                        {__('Reading format', 'free-library')}
                                    </span>
                                    <span className="relative block w-40 max-w-56 lg:w-52">
                                        <select
                                            id="free-library-reader-format"
                                            value={payload.version.id}
                                            onChange={(event) =>
                                                switchVersion(Number(event.target.value))
                                            }
                                            className="h-8 w-full rounded-md fl-border-border fl-bg-sunken pe-8 ps-2 py-0 text-xs font-medium fl-text-muted shadow-none hover:fl-border-control-border hover:fl-text-text"
                                            aria-label={__('Reading format', 'free-library')}
                                        >
                                            {availableVersions.map((version) => (
                                                <option key={version.id} value={version.id}>
                                                    {getLibraryCopyLabel(
                                                        version,
                                                        availableVersions,
                                                    )}
                                                </option>
                                            ))}
                                        </select>
                                        <Icon
                                            name="arrow-down-alt2"
                                            className="pointer-events-none absolute end-2 top-1/2 -translate-y-1/2 fl-text-muted"
                                        />
                                    </span>
                                </label>
                            ) : (
                                <span className="fl-metadata-label fl-metadata-label--badge inline-flex h-5 shrink-0 items-center rounded border fl-border-border fl-bg-sunken px-1.5 text-[10px] font-bold leading-none fl-text-muted">
                                    {formatLabel}
                                </span>
                            )}
                        </div>
                    </div>
                    <div className="flex shrink-0 items-center gap-1">
                        {renderReturnButton(true)}
                        <span ref={setSearchSlot} className="contents" />
                        <button
                            type="button"
                            onClick={onBookmark}
                            disabled={bookmarkDisabled}
                            aria-pressed={signedOut ? undefined : currentLocationBookmarked}
                            title={bookmarkTitle}
                            className={headerButton(currentLocationBookmarked)}
                        >
                            {bookmarkIcon('h-4 w-4')}
                            <span>{bookmarkLabel}</span>
                        </button>
                        <button
                            type="button"
                            onClick={onNote}
                            disabled={noteDisabled}
                            title={noteTitle}
                            className={headerButton(currentLocationNotePending)}
                        >
                            <Icon name="edit-page" className="h-4 w-4" />
                            <span>{__('Note', 'free-library')}</span>
                        </button>
                        {markerButton(headerButton, 'h-4 w-4')}
                        <button
                            type="button"
                            onClick={shareCurrentPlace}
                            disabled={!currentLocation}
                            title={__('Share this place', 'free-library')}
                            className={headerButton()}
                        >
                            <Icon name="share" className="h-4 w-4" />
                            <span>{__('Share', 'free-library')}</span>
                        </button>
                        <span aria-hidden="true" className="mx-1 h-6 border-l fl-border-border" />
                        <button
                            ref={displayTriggerRef}
                            type="button"
                            onClick={toggleDisplay}
                            aria-expanded={displayOpen}
                            aria-haspopup="dialog"
                            title={__('Display: theme, page and text (D)', 'free-library')}
                            className={headerButton(displayOpen)}
                        >
                            <Icon name={ALargeSmall} className="h-4 w-4" />
                            <span>{__('Display', 'free-library')}</span>
                        </button>
                        {/* The handler falls back to the expanded viewport where the
                            Fullscreen API is absent, so the control is always offered. */}
                        <button
                            type="button"
                            onClick={handleToggleFullscreen}
                            aria-label={
                                isReaderFullscreen
                                    ? __('Exit full screen', 'free-library')
                                    : __('Full screen', 'free-library')
                            }
                            title={
                                isReaderFullscreen
                                    ? __('Exit full screen', 'free-library')
                                    : __('Full screen', 'free-library')
                            }
                            className={iconButton(isReaderFullscreen)}
                        >
                            <Icon
                                name={isReaderFullscreen ? Minimize : Maximize}
                                className="h-4 w-4"
                            />
                        </button>
                        <button
                            ref={moreTriggerRef}
                            type="button"
                            onClick={toggleMore}
                            aria-expanded={moreOpen}
                            aria-haspopup="dialog"
                            aria-label={__('More', 'free-library')}
                            title={__('More', 'free-library')}
                            className={iconButton(moreOpen)}
                        >
                            <Icon name="kebab" className="h-4 w-4" />
                        </button>
                    </div>
                </header>
            )}
            {assetOpenError && (
                <div
                    className="absolute right-3 top-14 z-50 max-w-sm rounded border fl-border-danger fl-bg-danger-surface px-3 py-2 text-xs fl-text-danger shadow-lg"
                    role="alert"
                >
                    {assetOpenError}
                </div>
            )}

            <div className="relative flex min-h-0 flex-1">
                {overlaySidebar ? (
                    <MobileReaderSidebar
                        {...sidebarProps}
                        layout={isCompactViewport ? 'sheet' : 'side'}
                        isOpen={isMobileSidebarOpen}
                        onClose={() => {
                            setIsMobileSidebarOpen(false);
                            showReaderControls();
                        }}
                    />
                ) : (
                    <ReaderWorkspaceSidebar {...sidebarProps} isOpen={isSidebarOpen} />
                )}

                <main
                    ref={readerStageRef}
                    tabIndex={-1}
                    className="flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden fl-bg-canvas outline-none"
                >
                    {assetFailure && (
                        <div role="alert" className="p-3 fl-bg-danger-surface fl-text-danger">
                            {__(
                                'Could not load the book. Try again to refresh access.',
                                'free-library',
                            )}{' '}
                            <button className="button" onClick={retryReader}>
                                {__('Retry', 'free-library')}
                            </button>
                        </div>
                    )}
                    <ReaderDisplayContext.Provider value={displayContext}>
                        {payload.format === 'pdf' ? (
                            <PdfReader
                                place={place}
                                key={`${payload.version.id}:${retryAttempt}`}
                                onSearchReady={onSearchReady}
                                searchHighlights={searchHighlights}
                                onNavigate={navigateInBook}
                                onAssetError={onAssetError}
                                assetUrl={payload.asset_url}
                                storedFormat={payload.version.stored_format}
                                assetSource={readerAssetSource}
                                initialProgress={readerInitialProgress}
                                jumpRequest={jumpRequest}
                                annotations={visibleSelectionAnnotations}
                                activeAnnotationId={focusedAnnotationId}
                                chromeHidden={readerToolbarHidden}
                                isFullscreen={isOverlayControls}
                                manualControls={isManualControls}
                                onToggleControls={toggleReaderControls}
                                onReaderInteraction={showReaderControls}
                                onLocationChange={handleLocationChange}
                                onContentsChange={handleContentsChange}
                                onTextSelection={handleTextSelection}
                                onAnnotationSelect={handleAnnotationTap}
                            />
                        ) : (
                            <EpubReader
                                // A note that is being written has the page to itself.
                                marker={poppedAnnotation ? null : marker.marker}
                                storedFormat={payload.version.stored_format}
                                place={place}
                                onRememberPosition={rememberPosition}
                                key={`${payload.version.id}:${retryAttempt}`}
                                onSearchReady={onSearchReady}
                                searchHighlights={searchHighlights}
                                onNavigate={navigateInBook}
                                onAssetError={onAssetError}
                                assetUrl={payload.asset_url}
                                assetSource={readerAssetSource}
                                initialProgress={readerInitialProgress}
                                jumpRequest={jumpRequest}
                                annotations={visibleSelectionAnnotations}
                                activeAnnotationId={focusedAnnotationId}
                                chromeHidden={readerToolbarHidden}
                                isFullscreen={isOverlayControls}
                                manualControls={isManualControls}
                                onToggleControls={toggleReaderControls}
                                onLocationChange={handleLocationChange}
                                onContentsChange={handleContentsChange}
                                onTextSelection={handleTextSelection}
                                onAnnotationSelect={handleAnnotationTap}
                                onReaderInteraction={showReaderControls}
                            />
                        )}
                    </ReaderDisplayContext.Provider>
                </main>
            </div>
            {annotationPopover && poppedAnnotation && (
                <ReaderAnnotationPopover
                    annotation={poppedAnnotation}
                    anchor={annotationPopover.anchor}
                    stageRef={readerStageRef}
                    isSaving={busyAnnotationIds.includes(poppedAnnotation.id)}
                    startsEditing={annotationPopover.startsEditing === true}
                    onClose={() => setAnnotationPopover(null)}
                    guard={popoverNote}
                    onWriting={noteWritingInPopover}
                    onSaveNote={handleUpdateBookmarkNote}
                    onShowInMyNotes={handleShowAnnotationInMyNotes}
                    onDelete={deleteAnnotation}
                />
            )}
            {isCompactViewport && (
                <nav
                    aria-label={__('Reader controls', 'free-library')}
                    data-reader-bottom-bar=""
                    onPointerDownCapture={showReaderControls}
                    onFocusCapture={showReaderControls}
                    className={`border-t fl-border-border fl-bg-elevated pb-[env(safe-area-inset-bottom)] transition-opacity duration-200 ${
                        isOverlayControls
                            ? 'absolute inset-x-0 bottom-0 z-40 shadow-[0_-6px_20px_rgb(0_0_0/0.12)]'
                            : 'relative shrink-0'
                    } ${readerBarsLayoutHidden ? 'hidden' : ''} ${readerToolbarHidden ? 'pointer-events-none opacity-0' : 'opacity-100'}`}
                    {...(readerBarsLayoutHidden
                        ? { hidden: true }
                        : isOverlayControls && readerToolbarHidden
                          ? { inert: '' }
                          : {})}
                >
                    <div className="relative flex items-center gap-1 px-1 pb-1 pt-0.5">
                        {isMarkerInBar ? (
                            <ReaderMarkerStrip
                                marker={marker}
                                floating={false}
                                onLeave={focusStage}
                            />
                        ) : (
                            <>
                                {pagerArrow('left')}
                                <p
                                    className="m-0 min-w-0 flex-1 truncate text-center text-xs leading-snug fl-text-text"
                                    aria-live="polite"
                                >
                                    {place.chapter && (
                                        <span className="font-semibold">{place.chapter}</span>
                                    )}
                                    {place.chapter && place.detail && (
                                        <span className="fl-text-muted"> · </span>
                                    )}
                                    {place.detail && (
                                        <span className="fl-text-muted">{place.detail}</span>
                                    )}
                                </p>
                                {pagerArrow('right')}
                                {pager?.page && <ReaderPageField {...pager.page} touch />}
                            </>
                        )}
                        <span
                            aria-hidden="true"
                            data-reader-bottom-progress=""
                            className="pointer-events-none absolute inset-x-12 bottom-0 h-0.5 overflow-hidden rounded-full fl-bg-sunken"
                        >
                            <span
                                className="block h-full rounded-full fl-bg-action"
                                style={{
                                    width: `${Math.max(0, Math.min(100, currentLocation?.progress_percent ?? 0))}%`,
                                }}
                            />
                        </span>
                    </div>
                    <div className="grid grid-cols-5">
                        <button
                            type="button"
                            aria-expanded={isMobileSidebarOpen}
                            onClick={() => {
                                rememberMobileSidebarOpener();
                                setActiveSidebarTab('contents');
                                setIsMobileSidebarOpen(true);
                            }}
                            className={barButton()}
                        >
                            <Icon name="list-view" className="h-5 w-5" />
                            <span>{__('Contents', 'free-library')}</span>
                        </button>
                        <span ref={setSearchSlot} className="contents" />
                        <button
                            type="button"
                            onClick={onBookmark}
                            disabled={bookmarkDisabled}
                            aria-pressed={signedOut ? undefined : currentLocationBookmarked}
                            title={bookmarkTitle}
                            className={barButton(currentLocationBookmarked)}
                        >
                            {bookmarkIcon('h-5 w-5')}
                            <span>{bookmarkLabel}</span>
                        </button>
                        {/* Five places: with the marker here, the note is in the More menu. */}
                        {markerButton(barButton, 'h-5 w-5') || (
                            <button
                                type="button"
                                onClick={onNote}
                                disabled={noteDisabled}
                                title={noteTitle}
                                className={barButton(currentLocationNotePending)}
                            >
                                <Icon name="edit-page" className="h-5 w-5" />
                                <span>{__('Note', 'free-library')}</span>
                            </button>
                        )}
                        <button
                            ref={displayTriggerRef}
                            type="button"
                            onClick={toggleDisplay}
                            aria-expanded={displayOpen}
                            aria-haspopup="dialog"
                            className={barButton(displayOpen)}
                        >
                            <Icon name={ALargeSmall} className="h-5 w-5" />
                            <span>{__('Display', 'free-library')}</span>
                        </button>
                    </div>
                </nav>
            )}
            <ReaderDisplayPanel
                open={displayOpen}
                sheet={isCompactViewport}
                onClose={() => setDisplayOpen(false)}
                triggerRef={displayTriggerRef}
                onSlot={setDisplaySlot}
                onReset={() => {
                    displayResetRef.current?.();
                    if (isCompactViewport) setHideControls(true);
                }}
                fullscreen={{
                    active: isReaderFullscreen,
                    supported: true,
                    onToggle: handleToggleFullscreen,
                }}
                {...(isCompactViewport
                    ? { controlsHide: { value: isMobileImmersive, onChange: setHideControls } }
                    : {})}
            />
            <ReaderMoreMenu
                open={moreOpen}
                sheet={isCompactViewport}
                onClose={() => setMoreOpen(false)}
                triggerRef={moreTriggerRef}
                itemId={Number(payload.item.id)}
                itemSlug={payload.item.slug || ''}
                itemTitle={payload.item.title}
                session={readerSession}
                loginUrl={loginUrl}
                onCopyCitation={handleCopyCitation}
                onOpenFile={handleOpenAsset}
                openingFile={isOpeningAsset}
                onShare={shareCurrentPlace}
                onNote={canMark && isCompactViewport ? onNote : undefined}
                noteDisabled={noteDisabled}
                formatSwitches={formatSwitches}
                onShowShortcuts={() => setShortcutsOpen(true)}
            />
            <ReaderShortcutsDialog
                open={shortcutsOpen}
                onClose={() => setShortcutsOpen(false)}
                format={payload.format}
            />
            {canMark && <ReaderMarkerStatus marker={marker} />}
            {isMarkerFloating && (
                <ReaderMarkerStrip marker={marker} floating onLeave={focusStage} />
            )}
            {bookSearch}
            <ReaderToast
                toast={toast ?? appOffer}
                position={
                    isCompactViewport
                        ? annotationPopover !== null ||
                          displayOpen ||
                          moreOpen ||
                          isMobileSidebarOpen ||
                          Boolean(pendingTextSelection)
                            ? 'phone-top'
                            : 'phone'
                        : isReaderFullscreen || (!toast && appOffer)
                          ? 'floating'
                          : 'plain'
                }
                onDismiss={toast ? dismissToast : clearAppPlace}
            />
            <ReaderSelectionToolbar
                selection={pendingTextSelection}
                shellRef={readerShellRef}
                isVisible={Boolean(pendingTextSelection)}
                isSaving={isSavingSelection}
                isAnnotating={isSelectionComposerOpen}
                annotationNote={selectionAnnotationNote}
                canSave={canPersistReadingState}
                copied={selectionCopied}
                onCopy={handleCopySelectedText}
                onShare={shareSelection}
                onHighlight={() => handleCreateSelectionAnnotation('').catch(() => undefined)}
                onAnnotate={handleStartSelectionAnnotation}
                onAnnotationNoteChange={(value) => {
                    markSelectionDraftChanged();
                    setSelectionAnnotationNote(value);
                }}
                onSaveAnnotation={() =>
                    handleCreateSelectionAnnotation(selectionAnnotationNote).catch(() => undefined)
                }
                onCancelAnnotation={() => {
                    setIsSelectionComposerOpen(false);
                    setSelectionAnnotationNote('');
                }}
                onClose={handleCancelPendingTextSelection}
            />
        </div>
    );
};

export default ReaderView;
