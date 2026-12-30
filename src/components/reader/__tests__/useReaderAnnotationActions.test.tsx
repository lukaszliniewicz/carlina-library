import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { takeMicrophone } from '../../../speech/speaking';
import { useReaderAnnotationActions } from '../useReaderAnnotationActions';
import { readerAnnotation } from '../__fixtures__/readerState';
import type { ReaderAnnotation } from '../readerAnnotations';
import type { ReaderTextSelectionState } from '../readerSelection';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let root: Root;
let host: HTMLDivElement;
beforeEach(() => {
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

const keeper = () => ({ recall: jest.fn(() => null), remember: jest.fn() });
const selection = (): ReaderTextSelectionState => ({
    format: 'pdf',
    selected_text: 'Selected words',
    locator: { format: 'pdf', page: 2 },
    progress_percent: 10,
    label: 'Page 2',
    key: 'page-2',
    bounds: undefined,
    clearSelection: jest.fn(),
});

async function renderActions(overrides: Record<string, unknown> = {}) {
    const options = {
        payloadOwner: { isCurrent: () => true },
        readerPrincipalId: 17,
        readerNonce: 'nonce-1',
        shareToken: '',
        rawCreateAnnotation: jest.fn(async () => false),
        rawUpdateAnnotation: jest.fn(async () => false),
        removeAnnotation: jest.fn(async () => false),
        bookmarks: [],
        selectionAnnotations: [],
        visibleBookmarks: [],
        setBookmarks: jest.fn(),
        setSelectionAnnotations: jest.fn(),
        setHiddenAnnotationIds: jest.fn(),
        locationRef: { current: null },
        currentLocation: null,
        annotationUi: {
            current: {
                pendingLocationNoteLocation: null,
                pendingTextSelection: null,
                selectionAnnotationNote: '',
                focusedAnnotationId: null,
                attention: '',
            },
        },
        pendingLocationNoteLocation: null,
        setPendingLocationNoteLocation: jest.fn(),
        pendingTextSelection: null,
        setPendingTextSelection: jest.fn(),
        setIsSelectionComposerOpen: jest.fn(),
        selectionAnnotationNote: '',
        setSelectionAnnotationNote: jest.fn(),
        captureSelectionDraft: jest.fn(() => () => true),
        markSelectionDraftChanged: jest.fn(),
        copySelectedText: jest.fn<(text: string, key: string) => Promise<boolean>>(
            async () => true,
        ),
        createdLocationNote: keeper(),
        createdSelectionNote: keeper(),
        canPersistReadingState: true,
        isBookmarking: false,
        isSavingLocationNote: false,
        isSavingSelection: false,
        chapterOf: jest.fn(() => ''),
        focusedAnnotationId: null,
        setFocusedAnnotationId: jest.fn(),
        setActiveSidebarTab: jest.fn(),
        setAnnotationFilter: jest.fn(),
        setAnnotationTagFilter: jest.fn(),
        isSidebarOpen: false,
        setIsSidebarOpen: jest.fn(),
        isMobileSidebarOpen: false,
        setIsMobileSidebarOpen: jest.fn(),
        overlaySidebar: false,
        overlaySidebarRef: { current: false },
        isCompactViewport: false,
        setAnnotationPopover: jest.fn(),
        leavePopoverNote: (proceed: () => void) => proceed(),
        rememberPosition: jest.fn(),
        setJumpRequest: jest.fn(),
        updateFocusedAnnotationParam: jest.fn(),
        updateFocusedTocParam: jest.fn(),
        appliedUrlAnnotationIdRef: { current: null },
        deepLinkActions: { current: {} },
        readerShellRef: { current: null },
        ...overrides,
    };
    let current!: ReturnType<typeof useReaderAnnotationActions>;
    const Harness = () => {
        current = useReaderAnnotationActions(options);
        return null;
    };
    await act(async () => root.render(<Harness />));
    return { current, options };
}

test('selecting an annotation jumps, focuses it and updates the URL', async () => {
    const annotation: ReaderAnnotation = {
        ...readerAnnotation(5),
        locator: { format: 'pdf', page: 4 },
    };
    const { current, options } = await renderActions();
    act(() => current.handleBookmarkSelect(annotation));
    expect(options.rememberPosition).toHaveBeenCalledTimes(1);
    expect(options.setJumpRequest).toHaveBeenCalledWith(
        expect.objectContaining({ locator: annotation.locator, annotationId: 5 }),
    );
    expect(options.setFocusedAnnotationId).toHaveBeenCalledWith(5);
    expect(options.setActiveSidebarTab).toHaveBeenCalledWith('annotations');
    expect(options.setIsSidebarOpen).toHaveBeenCalledWith(true);
    expect(options.setIsMobileSidebarOpen).toHaveBeenCalledWith(false);
    expect(options.updateFocusedAnnotationParam).toHaveBeenCalledWith(5);

    const deepLinkActions = options.deepLinkActions as {
        current: { openAnnotation?: (annotation: ReaderAnnotation) => void };
    };
    expect(deepLinkActions.current.openAnnotation).toBeDefined();
    jest.clearAllMocks();
    act(() => deepLinkActions.current.openAnnotation?.(annotation));
    expect(options.setJumpRequest).toHaveBeenCalledTimes(1);
    expect(options.updateFocusedAnnotationParam).not.toHaveBeenCalled();
});

test('a selection annotation composer opens only for the pending selection', async () => {
    const pending = selection();
    const { current, options } = await renderActions({ pendingTextSelection: pending });
    act(() => current.handleStartSelectionAnnotation());
    expect(options.markSelectionDraftChanged).toHaveBeenCalledTimes(1);
    expect(options.setPendingLocationNoteLocation).toHaveBeenCalledWith(null);
    expect(options.setSelectionAnnotationNote).toHaveBeenCalledWith('');
    expect(options.setIsSelectionComposerOpen).toHaveBeenCalledWith(true);

    jest.clearAllMocks();
    const blocked = await renderActions({
        pendingTextSelection: pending,
        canPersistReadingState: false,
    });
    act(() => blocked.current.handleStartSelectionAnnotation());
    expect(blocked.options.setIsSelectionComposerOpen).not.toHaveBeenCalled();
});

test('starting a place note closes and clears the selection composer', async () => {
    const pending = selection();
    const { current, options } = await renderActions({
        pendingTextSelection: pending,
        currentLocation: {
            format: 'pdf',
            key: 'page-3',
            locator: { format: 'pdf', page: 3 },
            label: 'Page 3',
            progress_percent: 20,
            observed_at: 0,
            spine: [],
        },
        selectionAnnotationNote: 'half-typed note',
    });
    act(() => current.handleStartLocationNote());
    expect(options.markSelectionDraftChanged).toHaveBeenCalledTimes(1);
    expect(options.setPendingTextSelection).toHaveBeenCalledWith(null);
    expect(options.setIsSelectionComposerOpen).toHaveBeenCalledWith(false);
    expect(options.setSelectionAnnotationNote).toHaveBeenCalledWith('');
    expect(options.setPendingLocationNoteLocation).toHaveBeenCalledWith(
        expect.objectContaining({ key: 'page-3' }),
    );
});

test('copying the selected text uses the pending selection', async () => {
    const pending = selection();
    const { current, options } = await renderActions({ pendingTextSelection: pending });
    act(() => current.handleCopySelectedText());
    expect(options.copySelectedText).toHaveBeenCalledWith('Selected words', 'selection');
});

test('nothing takes the place of a note that somebody is speaking', async () => {
    const annotation: ReaderAnnotation = {
        ...readerAnnotation(5),
        locator: { format: 'pdf', page: 4 },
    };
    const currentLocation = {
        format: 'pdf',
        key: 'page-3',
        locator: { format: 'pdf', page: 3 },
        label: 'Page 3',
        progress_percent: 20,
        observed_at: 0,
        spine: [],
    };
    const { current, options } = await renderActions({
        currentLocation,
        pendingTextSelection: selection(),
        overlaySidebar: true,
    });
    const remind = jest.fn();
    const microphone = takeMicrophone(remind);
    microphone?.speaks();
    act(() => {
        current.handleStartLocationNote();
        current.handleStartSelectionAnnotation();
        current.handleAnnotationTap(annotation);
        current.handleShowAnnotationInMyNotes(annotation);
        current.handleBookmarkSelect(annotation);
    });
    expect(options.setPendingLocationNoteLocation).not.toHaveBeenCalled();
    expect(options.setIsSelectionComposerOpen).not.toHaveBeenCalled();
    expect(options.setAnnotationPopover).not.toHaveBeenCalled();
    expect(options.setIsMobileSidebarOpen).not.toHaveBeenCalled();
    expect(remind).toHaveBeenCalledTimes(5);

    microphone?.giveBack();
    act(() => current.handleStartLocationNote());
    expect(options.setPendingLocationNoteLocation).toHaveBeenCalledWith(
        expect.objectContaining({ key: 'page-3' }),
    );
});
