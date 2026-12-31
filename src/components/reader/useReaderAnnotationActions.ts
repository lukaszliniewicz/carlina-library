import { useCallback, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { heldBySpeech } from '../../speech/speaking';
import { useDelayedAnnotationDeletion } from '../../hooks/useDelayedAnnotationDeletion';
import { getLocatorKey } from './locatorUtils';
import { clearReaderTextSelection, type ReaderTextSelectionState } from './readerSelection';
import { withReaderPlaceChapter } from './readerPlace';
import { sortBookmarks, type ReaderAnnotationFilter } from './readerAnnotationPresentation';
import { isReaderTocId } from './readerShareLinks';
import { sendReaderAnnotationDeletion } from './readerAnnotationDeletion';
import type { ReaderAnnotation } from './readerAnnotations';
import type {
    ReaderContentEntry,
    ReaderJumpRequest,
    ReaderLocationState,
} from './readerNavigationTypes';
import type { ReaderDraftIsCurrent } from './useReaderAnnotationDraft';
import type { ReaderCreatedAnnotationKeeper } from './useReaderCreatedAnnotation';
import type { ReaderLoadOwner } from './useReaderPayload';
import type { ReaderSidebarTab } from './ReaderWorkspaceSidebar';
import type { ReaderToastAction, ReaderToastMessage } from '../ui/ReaderToast';

type ReaderAnnotationWrites = ReturnType<
    typeof import('./useReaderAnnotationWrites').useReaderAnnotationWrites
>;

export interface ReaderAnnotationUiState {
    pendingLocationNoteLocation: ReaderLocationState | null;
    pendingTextSelection: ReaderTextSelectionState | null;
    selectionAnnotationNote: string;
    focusedAnnotationId: number | null;
    attention: string;
}

interface ReaderAnnotationPopoverTarget {
    id: number;
    anchor: HTMLElement | null;
}

type AnnotationRowsUpdater = (update: (rows: ReaderAnnotation[]) => ReaderAnnotation[]) => void;
type HiddenIdsUpdater = (update: (ids: readonly number[]) => readonly number[]) => void;
type FocusedAnnotationUpdater = (
    value: number | null | ((current: number | null) => number | null),
) => void;

interface ReaderAnnotationActionsOptions {
    payloadOwner: ReaderLoadOwner | null;
    readerPrincipalId: number;
    readerNonce: string;
    shareToken: string;
    rawCreateAnnotation: ReaderAnnotationWrites['create'];
    rawUpdateAnnotation: ReaderAnnotationWrites['update'];
    removeAnnotation: ReaderAnnotationWrites['remove'];
    bookmarks: ReaderAnnotation[];
    selectionAnnotations: ReaderAnnotation[];
    visibleBookmarks: ReaderAnnotation[];
    setBookmarks: AnnotationRowsUpdater;
    setSelectionAnnotations: AnnotationRowsUpdater;
    setHiddenAnnotationIds: HiddenIdsUpdater;
    locationRef: { current: ReaderLocationState | null };
    currentLocation: ReaderLocationState | null;
    annotationUi: { current: ReaderAnnotationUiState };
    pendingLocationNoteLocation: ReaderLocationState | null;
    setPendingLocationNoteLocation: (location: ReaderLocationState | null) => void;
    pendingTextSelection: ReaderTextSelectionState | null;
    setPendingTextSelection: (selection: ReaderTextSelectionState | null) => void;
    setIsSelectionComposerOpen: (open: boolean) => void;
    selectionAnnotationNote: string;
    setSelectionAnnotationNote: (note: string) => void;
    captureSelectionDraft: () => ReaderDraftIsCurrent;
    markSelectionDraftChanged: () => void;
    copySelectedText: (text: string, key: string) => unknown;
    createdLocationNote: ReaderCreatedAnnotationKeeper;
    createdSelectionNote: ReaderCreatedAnnotationKeeper;
    canPersistReadingState: boolean;
    isBookmarking: boolean;
    isSavingLocationNote: boolean;
    isSavingSelection: boolean;
    chapterOf: (locator: unknown, spine?: readonly string[]) => string;
    focusedAnnotationId: number | null;
    setFocusedAnnotationId: FocusedAnnotationUpdater;
    setActiveSidebarTab: (tab: ReaderSidebarTab) => void;
    setAnnotationFilter: (filter: ReaderAnnotationFilter) => void;
    setAnnotationTagFilter: (tag: string) => void;
    isSidebarOpen: boolean;
    setIsSidebarOpen: (open: boolean) => void;
    isMobileSidebarOpen: boolean;
    setIsMobileSidebarOpen: (open: boolean) => void;
    overlaySidebar: boolean;
    overlaySidebarRef: { current: boolean };
    isCompactViewport: boolean;
    setAnnotationPopover: (value: ReaderAnnotationPopoverTarget | null) => void;
    /** Goes on at once, or when somebody has answered what becomes of the note in the popover. */
    leavePopoverNote: (proceed: () => void) => void;
    rememberPosition: () => void;
    setJumpRequest: (request: ReaderJumpRequest | null) => void;
    updateFocusedAnnotationParam: (annotationId: number | null, removedId?: number) => void;
    updateFocusedTocParam: (tocId: string | null) => void;
    appliedUrlAnnotationIdRef: { current: number | null };
    deepLinkActions: {
        current: {
            openAnnotation?: (annotation: ReaderAnnotation) => void;
            openContent?: (entry: ReaderContentEntry) => void;
        };
    };
    readerShellRef: { current: HTMLDivElement | null };
}

/**
 * Reader annotation actions: selecting, editing, saving and deleting saved
 * items, the pending note editors, and the undo toasts they raise.
 */
export function useReaderAnnotationActions({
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
    leavePopoverNote,
    rememberPosition,
    setJumpRequest,
    updateFocusedAnnotationParam,
    updateFocusedTocParam,
    appliedUrlAnnotationIdRef,
    deepLinkActions,
    readerShellRef,
}: ReaderAnnotationActionsOptions) {
    const [toast, setToast] = useState<ReaderToastMessage | null>(null);
    const toastRef = useRef<(ReaderToastMessage & { onExpire?: (() => void) | undefined }) | null>(
        null,
    );
    const toastIdRef = useRef(0);
    const [noteEditRequest, setNoteEditRequest] = useState<{
        id: number;
        annotationId: number;
    } | null>(null);

    const handleStartSelectionAnnotation = () => {
        if (!pendingTextSelection || !canPersistReadingState || isSavingSelection) return;
        if (heldBySpeech()) return;
        markSelectionDraftChanged();
        setPendingLocationNoteLocation(null);
        setSelectionAnnotationNote('');
        setIsSelectionComposerOpen(true);
    };

    const handleCopySelectedText = () => {
        void copySelectedText(pendingTextSelection?.selected_text || '', 'selection');
    };

    const handleBookmarkSelect = useCallback(
        (annotation: ReaderAnnotation, syncUrl = true) => {
            if (syncUrl && focusedAnnotationId === annotation.id) {
                setFocusedAnnotationId(null);
                updateFocusedAnnotationParam(null);
                return;
            }
            // Where the notes lie over the book, going to a place closes them.
            if (overlaySidebar && heldBySpeech()) return;

            rememberPosition();
            setJumpRequest({
                id: Date.now(),
                locator: annotation.locator,
                annotationId: annotation.id,
            });
            setFocusedAnnotationId(annotation.id);
            setActiveSidebarTab('annotations');
            setIsSidebarOpen(true);
            setIsMobileSidebarOpen(false);
            if (syncUrl) {
                updateFocusedAnnotationParam(annotation.id);
            }
        },
        [
            focusedAnnotationId,
            overlaySidebar,
            updateFocusedAnnotationParam,
            rememberPosition,
            setFocusedAnnotationId,
            setJumpRequest,
            setActiveSidebarTab,
            setIsMobileSidebarOpen,
            setIsSidebarOpen,
        ],
    );

    // A tap on a saved highlight in the book: select it without jumping. With
    // the sidebar already open on a wider screen the card in My notes takes
    // the selection; otherwise the shared popover/sheet shows the highlight.
    // A second tap keeps the selection (never toggles it off).
    const showTapped = useCallback(
        (annotation: ReaderAnnotation, anchor?: HTMLElement | null) => {
            appliedUrlAnnotationIdRef.current = annotation.id;
            setFocusedAnnotationId(annotation.id);
            updateFocusedAnnotationParam(annotation.id);
            const sidebarShown = overlaySidebar ? isMobileSidebarOpen : isSidebarOpen;
            if (!isCompactViewport && sidebarShown) {
                setAnnotationPopover(null);
                setActiveSidebarTab('annotations');
                setAnnotationFilter('all');
                setAnnotationTagFilter('');
                return;
            }
            setAnnotationPopover({ id: annotation.id, anchor: anchor ?? null });
        },
        [
            appliedUrlAnnotationIdRef,
            isCompactViewport,
            isMobileSidebarOpen,
            isSidebarOpen,
            overlaySidebar,
            setActiveSidebarTab,
            setAnnotationFilter,
            setAnnotationPopover,
            setAnnotationTagFilter,
            setFocusedAnnotationId,
            updateFocusedAnnotationParam,
        ],
    );

    const handleAnnotationTap = useCallback(
        (annotation: ReaderAnnotation, anchor?: HTMLElement | null) => {
            if (heldBySpeech()) return;
            leavePopoverNote(() => showTapped(annotation, anchor));
        },
        [leavePopoverNote, showTapped],
    );

    const handleShowAnnotationInMyNotes = useCallback(
        (annotation: ReaderAnnotation) => {
            if (heldBySpeech()) return;
            setAnnotationPopover(null);
            setActiveSidebarTab('annotations');
            setAnnotationFilter('all');
            setAnnotationTagFilter('');
            setFocusedAnnotationId(annotation.id);
            appliedUrlAnnotationIdRef.current = annotation.id;
            updateFocusedAnnotationParam(annotation.id);
            if (overlaySidebar) setIsMobileSidebarOpen(true);
            else setIsSidebarOpen(true);
        },
        [
            appliedUrlAnnotationIdRef,
            overlaySidebar,
            setActiveSidebarTab,
            setAnnotationFilter,
            setAnnotationPopover,
            setAnnotationTagFilter,
            setFocusedAnnotationId,
            setIsMobileSidebarOpen,
            setIsSidebarOpen,
            updateFocusedAnnotationParam,
        ],
    );

    const handleContentSelect = useCallback(
        (entry: ReaderContentEntry, syncUrl = true) => {
            if (!entry.locator) return;

            rememberPosition();
            setJumpRequest({ id: Date.now(), locator: entry.locator });
            setFocusedAnnotationId(null);
            setActiveSidebarTab('contents');
            setIsSidebarOpen(true);
            setIsMobileSidebarOpen(false);
            if (syncUrl) {
                updateFocusedTocParam(isReaderTocId(entry.id) ? entry.id : null);
            }
        },
        [
            rememberPosition,
            setActiveSidebarTab,
            setFocusedAnnotationId,
            setIsMobileSidebarOpen,
            setIsSidebarOpen,
            setJumpRequest,
            updateFocusedTocParam,
        ],
    );

    deepLinkActions.current = {
        openAnnotation: (annotation) => handleBookmarkSelect(annotation, false),
        openContent: (entry) => handleContentSelect(entry, false),
    };

    const revealSavedAnnotations = useCallback(
        (attention: string, annotationId?: number) => {
            if (annotationUi.current.attention !== attention) return;
            setActiveSidebarTab('annotations');
            setAnnotationFilter('all');
            setAnnotationTagFilter('');
            setIsSidebarOpen(true);
            if (annotationId !== undefined) {
                setFocusedAnnotationId(annotationId);
                updateFocusedAnnotationParam(annotationId);
            }
        },
        [
            annotationUi,
            setActiveSidebarTab,
            setAnnotationFilter,
            setAnnotationTagFilter,
            setFocusedAnnotationId,
            setIsSidebarOpen,
            updateFocusedAnnotationParam,
        ],
    );

    const dismissToast = useCallback(() => {
        const current = toastRef.current;
        toastRef.current = null;
        setToast(null);
        current?.onExpire?.();
    }, []);
    const resetToast = useCallback(() => {
        toastRef.current = null;
        setToast(null);
    }, []);
    const clearNoteEditRequest = useCallback(() => {
        setNoteEditRequest(null);
    }, []);
    const showToast = useCallback(
        (message: string, actions: readonly ReaderToastAction[] = [], onExpire?: () => void) => {
            const previous = toastRef.current;
            toastIdRef.current += 1;
            const next = { id: toastIdRef.current, message, actions, onExpire };
            toastRef.current = next;
            setToast(next);
            previous?.onExpire?.();
        },
        [],
    );

    // A failed save says so at once, with a Try again that repeats the same
    // write. Nothing is shown as saved before the server accepts it, so the
    // member is never left believing a failed save landed.
    const createAnnotation = useCallback(
        (
            draft: Parameters<ReaderAnnotationWrites['create']>[0],
            accepted: Parameters<ReaderAnnotationWrites['create']>[1],
            errorMessage: string,
        ) => {
            const attempt = (): Promise<boolean> =>
                rawCreateAnnotation(draft, accepted, errorMessage).catch((saveError: unknown) => {
                    if (!(saveError instanceof DOMException && saveError.name === 'AbortError')) {
                        const message =
                            draft.annotation_type === 'bookmark'
                                ? __("Couldn't save your bookmark.", 'free-library')
                                : draft.annotation_type === 'highlight'
                                  ? __("Couldn't save your highlight.", 'free-library')
                                  : draft.annotation_type === 'citation'
                                    ? __("Couldn't save your citation.", 'free-library')
                                    : __("Couldn't save your note.", 'free-library');
                        showToast(message, [
                            {
                                label: __('Try again', 'free-library'),
                                onClick: () => {
                                    void attempt().catch(() => undefined);
                                },
                            },
                        ]);
                    }
                    throw saveError;
                });
            return attempt();
        },
        [rawCreateAnnotation, showToast],
    );
    const updateAnnotation = useCallback(
        (
            annotation: Parameters<ReaderAnnotationWrites['update']>[0],
            edit: Parameters<ReaderAnnotationWrites['update']>[1],
            accepted: Parameters<ReaderAnnotationWrites['update']>[2],
            errorMessage: string,
        ) => {
            const attempt = (): Promise<boolean> =>
                rawUpdateAnnotation(annotation, edit, accepted, errorMessage).catch(
                    (saveError: unknown) => {
                        const isNoteEdit = 'note' in edit;
                        const isCitationEdit = 'citation_text' in edit;
                        if (
                            (isNoteEdit || isCitationEdit) &&
                            !(saveError instanceof DOMException && saveError.name === 'AbortError')
                        ) {
                            showToast(
                                isCitationEdit
                                    ? __("Couldn't save your citation.", 'free-library')
                                    : __("Couldn't save your note.", 'free-library'),
                                [
                                    {
                                        label: __('Try again', 'free-library'),
                                        onClick: () => {
                                            void attempt().catch(() => undefined);
                                        },
                                    },
                                ],
                            );
                        }
                        throw saveError;
                    },
                );
            return attempt();
        },
        [rawUpdateAnnotation, showToast],
    );

    const forgetAnnotation = useCallback(
        (annotationId: number) => {
            setBookmarks((rows) => rows.filter((row) => row.id !== annotationId));
            setSelectionAnnotations((rows) => rows.filter((row) => row.id !== annotationId));
            setHiddenAnnotationIds((ids) => ids.filter((id) => id !== annotationId));
            if (annotationUi.current.focusedAnnotationId === annotationId) {
                setFocusedAnnotationId((current) => (current === annotationId ? null : current));
                updateFocusedAnnotationParam(null, annotationId);
            }
        },
        [
            annotationUi,
            setBookmarks,
            setFocusedAnnotationId,
            setHiddenAnnotationIds,
            setSelectionAnnotations,
            updateFocusedAnnotationParam,
        ],
    );

    const unhideAnnotation = useCallback(
        (annotation: ReaderAnnotation) => {
            setHiddenAnnotationIds((ids) => ids.filter((id) => id !== annotation.id));
        },
        [setHiddenAnnotationIds],
    );

    // A delete still waiting for its toast goes out when the reader closes, the tab does or
    // the page is hidden. Once sent it cannot be undone, so its toast goes with it.
    const { deleteWithUndo } = useDelayedAnnotationDeletion<ReaderAnnotation>({
        commitDeletion: async (annotation) => {
            await removeAnnotation(
                annotation,
                () => {
                    forgetAnnotation(annotation.id);
                    return true;
                },
                __('Could not delete. It is back in My notes.', 'free-library'),
            );
        },
        onHide: (annotation) =>
            setHiddenAnnotationIds((ids) => [
                ...ids.filter((id) => id !== annotation.id),
                annotation.id,
            ]),
        onRestore: unhideAnnotation,
        onFailure: unhideAnnotation,
        onFlushOnLeave: (annotation) => {
            sendReaderAnnotationDeletion(annotation.id, {
                userId: readerPrincipalId,
                nonce: readerNonce,
                shareToken,
            });
            dismissToast();
        },
        showUndoToast: (message, onUndo, onExpire) =>
            showToast(message, [{ label: __('Undo', 'free-library'), onClick: onUndo }], onExpire),
        messageFor: (annotation) =>
            annotation.annotation_type === 'bookmark'
                ? __('Bookmark removed', 'free-library')
                : annotation.annotation_type === 'highlight'
                  ? __('Highlight deleted', 'free-library')
                  : annotation.annotation_type === 'citation'
                    ? __('Citation deleted', 'free-library')
                    : __('Note deleted', 'free-library'),
        // A new book sends the old book's waiting delete with its own credentials.
        sessionKey: payloadOwner,
    });

    const handleDeleteBookmark = useCallback(
        (annotationId: number) => {
            const annotation = [...bookmarks, ...selectionAnnotations].find(
                (row) => row.id === annotationId,
            );
            if (annotation) deleteWithUndo(annotation);
        },
        [bookmarks, selectionAnnotations, deleteWithUndo],
    );

    const requestNoteEdit = useCallback(
        (annotationId: number) => {
            setActiveSidebarTab('annotations');
            setAnnotationFilter('all');
            setAnnotationTagFilter('');
            setFocusedAnnotationId(annotationId);
            setIsSidebarOpen(true);
            if (overlaySidebarRef.current) setIsMobileSidebarOpen(true);
            setNoteEditRequest({ id: Date.now(), annotationId });
        },
        [
            overlaySidebarRef,
            setActiveSidebarTab,
            setAnnotationFilter,
            setAnnotationTagFilter,
            setFocusedAnnotationId,
            setIsMobileSidebarOpen,
            setIsSidebarOpen,
        ],
    );

    const handleToggleBookmark = useCallback(() => {
        const location = locationRef.current;
        if (!location || !canPersistReadingState || isBookmarking) return;
        const existing = visibleBookmarks.find(
            (bookmark) => getLocatorKey(bookmark.locator) === location.key,
        );
        if (existing) {
            deleteWithUndo(existing);
            return;
        }
        void createAnnotation(
            {
                annotation_type: 'bookmark',
                locator: withReaderPlaceChapter(
                    location.locator,
                    chapterOf(location.locator, location.spine),
                ),
                note: '',
            },
            (annotation) => {
                setBookmarks((rows) =>
                    sortBookmarks([...rows.filter((row) => row.id !== annotation.id), annotation]),
                );
                showToast(__('Bookmark added', 'free-library'), [
                    {
                        label: __('Add a note', 'free-library'),
                        onClick: () => requestNoteEdit(annotation.id),
                    },
                    {
                        label: __('Undo', 'free-library'),
                        onClick: () =>
                            void removeAnnotation(
                                annotation,
                                () => {
                                    forgetAnnotation(annotation.id);
                                    return true;
                                },
                                __('Could not remove the bookmark.', 'free-library'),
                            ).catch(() => undefined),
                    },
                ]);
                return true;
            },
            __('Could not save bookmark.', 'free-library'),
        ).catch(() => undefined);
    }, [
        canPersistReadingState,
        chapterOf,
        createAnnotation,
        deleteWithUndo,
        forgetAnnotation,
        isBookmarking,
        locationRef,
        removeAnnotation,
        requestNoteEdit,
        setBookmarks,
        showToast,
        visibleBookmarks,
    ]);

    // The selection composer holds one draft: closing it always retires that
    // draft, so a later selection is neither blocked nor silently restored.
    const clearSelectionComposer = useCallback(() => {
        markSelectionDraftChanged();
        setPendingTextSelection(null);
        setIsSelectionComposerOpen(false);
        setSelectionAnnotationNote('');
    }, [
        markSelectionDraftChanged,
        setPendingTextSelection,
        setIsSelectionComposerOpen,
        setSelectionAnnotationNote,
    ]);

    /** `place`: another page that is in view, or `null` for the one the reader names as its place. */
    const handleStartNoteAt = useCallback(
        (place: ReaderLocationState | null) => {
            if (!currentLocation || !canPersistReadingState || isSavingLocationNote) return;
            if (heldBySpeech()) return;
            setPendingLocationNoteLocation(place ?? currentLocation);
            clearSelectionComposer();
            setActiveSidebarTab('annotations');
            setAnnotationFilter('all');
            setAnnotationTagFilter('');
            setIsSidebarOpen(true);
            if (overlaySidebarRef.current) setIsMobileSidebarOpen(true);
        },
        [
            canPersistReadingState,
            clearSelectionComposer,
            currentLocation,
            isSavingLocationNote,
            overlaySidebarRef,
            setActiveSidebarTab,
            setAnnotationFilter,
            setAnnotationTagFilter,
            setIsMobileSidebarOpen,
            setIsSidebarOpen,
            setPendingLocationNoteLocation,
        ],
    );
    const handleStartLocationNote = useCallback(() => handleStartNoteAt(null), [handleStartNoteAt]);

    const handleCancelPendingLocationNote = useCallback(() => {
        setPendingLocationNoteLocation(null);
    }, [setPendingLocationNoteLocation]);

    const handleCancelPendingTextSelection = useCallback(() => {
        if (
            !payloadOwner?.isCurrent() ||
            annotationUi.current.pendingTextSelection !== pendingTextSelection ||
            annotationUi.current.selectionAnnotationNote !== selectionAnnotationNote
        )
            return;
        clearSelectionComposer();
    }, [
        annotationUi,
        clearSelectionComposer,
        payloadOwner,
        pendingTextSelection,
        selectionAnnotationNote,
    ]);

    const handleCreateLocationNote = useCallback(
        (note: string, isDraftCurrent: ReaderDraftIsCurrent) => {
            const cleanNote = note.trim();
            if (!pendingLocationNoteLocation || !cleanNote || !isDraftCurrent())
                return Promise.resolve(false);
            const location = pendingLocationNoteLocation;
            const attention = annotationUi.current.attention;
            const finishSave = (annotation: ReaderAnnotation) => {
                createdLocationNote.remember(location, annotation);
                setSelectionAnnotations((rows) =>
                    sortBookmarks([...rows.filter((row) => row.id !== annotation.id), annotation]),
                );
                if (
                    !isDraftCurrent() ||
                    annotationUi.current.pendingLocationNoteLocation !== location
                )
                    return false;
                setPendingLocationNoteLocation(null);
                revealSavedAnnotations(attention, annotation.id);
                return true;
            };
            const created = createdLocationNote.recall(location);
            if (created) {
                return updateAnnotation(
                    created,
                    { note: cleanNote },
                    finishSave,
                    __('Could not save location note.', 'free-library'),
                );
            }
            return createAnnotation(
                {
                    annotation_type: 'note',
                    locator: withReaderPlaceChapter(
                        location.locator,
                        chapterOf(location.locator, location.spine),
                    ),
                    note: cleanNote,
                },
                finishSave,
                __('Could not save location note.', 'free-library'),
            );
        },
        [
            annotationUi,
            chapterOf,
            createAnnotation,
            createdLocationNote,
            pendingLocationNoteLocation,
            revealSavedAnnotations,
            setPendingLocationNoteLocation,
            setSelectionAnnotations,
            updateAnnotation,
        ],
    );

    const updateSavedAnnotation = useCallback(
        (
            annotationId: number,
            edit: { note: string } | { citation_text: string } | { tags: string[] },
            isDraftCurrent: ReaderDraftIsCurrent,
            errorMessage: string,
        ) => {
            const annotation = [...bookmarks, ...selectionAnnotations].find(
                (row) => row.id === annotationId,
            );
            if (!annotation || !isDraftCurrent()) return Promise.resolve(false);
            return updateAnnotation(
                annotation,
                edit,
                (updated) => {
                    setBookmarks((rows) =>
                        sortBookmarks(rows.map((row) => (row.id === updated.id ? updated : row))),
                    );
                    setSelectionAnnotations((rows) =>
                        sortBookmarks(rows.map((row) => (row.id === updated.id ? updated : row))),
                    );
                    return isDraftCurrent();
                },
                errorMessage,
            );
        },
        [bookmarks, selectionAnnotations, updateAnnotation, setBookmarks, setSelectionAnnotations],
    );

    const handleUpdateBookmarkNote = useCallback(
        (id: number, note: string, isDraftCurrent: ReaderDraftIsCurrent) =>
            updateSavedAnnotation(
                id,
                { note },
                isDraftCurrent,
                __('Could not save bookmark note.', 'free-library'),
            ),
        [updateSavedAnnotation],
    );
    const handleUpdateBookmarkCitation = useCallback(
        (id: number, citationText: string, isDraftCurrent: ReaderDraftIsCurrent) =>
            updateSavedAnnotation(
                id,
                { citation_text: citationText },
                isDraftCurrent,
                __('Could not save citation.', 'free-library'),
            ),
        [updateSavedAnnotation],
    );
    const handleUpdateBookmarkTags = useCallback(
        (id: number, tags: string[], isDraftCurrent: ReaderDraftIsCurrent) =>
            updateSavedAnnotation(
                id,
                { tags },
                isDraftCurrent,
                __('Could not save tags.', 'free-library'),
            ),
        [updateSavedAnnotation],
    );

    const handleCreateSelectionAnnotation = useCallback(
        (note: string) => {
            if (!pendingTextSelection) return Promise.resolve(false);
            const selection = pendingTextSelection;
            const isDraftCurrent = captureSelectionDraft();
            const attention = annotationUi.current.attention;
            const finishSave = (annotation: ReaderAnnotation) => {
                createdSelectionNote.remember(selection, annotation);
                setSelectionAnnotations((rows) =>
                    sortBookmarks([...rows.filter((row) => row.id !== annotation.id), annotation]),
                );
                if (!isDraftCurrent() || annotationUi.current.pendingTextSelection !== selection)
                    return false;
                selection.clearSelection?.();
                clearReaderTextSelection(readerShellRef.current);
                markSelectionDraftChanged();
                setPendingTextSelection(null);
                setIsSelectionComposerOpen(false);
                setSelectionAnnotationNote('');
                revealSavedAnnotations(attention);
                return true;
            };
            const created = createdSelectionNote.recall(selection);
            if (created) {
                return updateAnnotation(
                    created,
                    { note },
                    finishSave,
                    __('Could not save selected text.', 'free-library'),
                );
            }
            return createAnnotation(
                {
                    annotation_type: 'highlight',
                    locator: withReaderPlaceChapter(
                        selection.locator,
                        chapterOf(selection.locator),
                    ),
                    selected_text: selection.selected_text,
                    note,
                    color: '#fef08a',
                },
                finishSave,
                __('Could not save selected text.', 'free-library'),
            );
        },
        [
            annotationUi,
            captureSelectionDraft,
            chapterOf,
            createAnnotation,
            createdSelectionNote,
            markSelectionDraftChanged,
            pendingTextSelection,
            readerShellRef,
            revealSavedAnnotations,
            setPendingTextSelection,
            setIsSelectionComposerOpen,
            setSelectionAnnotationNote,
            setSelectionAnnotations,
            updateAnnotation,
        ],
    );

    return {
        handleStartSelectionAnnotation,
        handleCopySelectedText,
        handleBookmarkSelect,
        handleAnnotationTap,
        handleShowAnnotationInMyNotes,
        handleContentSelect,
        handleDeleteBookmark,
        handleToggleBookmark,
        handleStartLocationNote,
        handleStartNoteAt,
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
    };
}
