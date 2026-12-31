import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { readerAnnotation } from '../__fixtures__/readerState';
import ReaderView from '../ReaderView';
import type { ReaderAnnotation } from '../readerAnnotations';
import { takeMicrophone } from '../../../speech/speaking';
import type { ReaderTextSelectionState } from '../readerSelection';
import type { ReaderToastMessage } from '../../ui/ReaderToast';
import type { ReaderLocationState } from '../readerNavigationTypes';

jest.mock('../readerNoteField');

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

jest.mock('react-router-dom', () => {
    const React = jest.requireActual<typeof import('react')>('react');
    return {
        Link: ({
            children,
            to,
            ...rest
        }: {
            children?: import('react').ReactNode;
            to?: unknown;
            [key: string]: unknown;
        }) =>
            React.createElement(
                'a',
                { href: typeof to === 'string' ? to : '#', ...rest },
                children,
            ),
        useHref: (to: unknown) => (typeof to === 'string' ? to : '/'),
        useNavigate: () => jest.fn(),
        useParams: () => ({ versionId: '8' }),
        useSearchParams: () => [new URLSearchParams(), jest.fn()],
    };
});
let mockMove: (location: ReaderLocationState) => void = () => undefined;
let mockTap: (annotation: ReaderAnnotation) => void = () => undefined;
jest.mock('../ReaderPdfEngine', () => {
    const React = jest.requireActual<typeof import('react')>('react');
    const { ReaderDisplayContext } =
        jest.requireMock<typeof import('../ReaderDisplayPanel')>('../ReaderDisplayPanel');
    const Engine = ({
        onLocationChange,
        onAnnotationSelect,
    }: {
        onLocationChange: (location: ReaderLocationState) => void;
        onAnnotationSelect: (annotation: ReaderAnnotation) => void;
    }) => {
        mockMove = onLocationChange;
        mockTap = onAnnotationSelect;
        const { registerPager } = React.useContext(ReaderDisplayContext);
        React.useEffect(() => {
            registerPager({
                previous: () => undefined,
                next: () => undefined,
                canGoPrevious: true,
                canGoNext: true,
                rightToLeft: false,
                page: { value: 3, count: 10, onGoTo: (page: number) => mockGoTo(page) },
            });
            return () => registerPager(null);
        }, [registerPager]);
        return React.createElement('div', { 'data-testid': 'pdf-reader' });
    };
    return { __esModule: true, default: Engine };
});
let mockMarker: unknown = null;
let mockSelect: (selection: ReaderTextSelectionState) => void = () => undefined;
jest.mock('../ReaderEpubEngine', () => ({
    __esModule: true,
    default: ({
        marker,
        onTextSelection,
    }: {
        marker: unknown;
        onTextSelection: (selection: ReaderTextSelectionState) => void;
    }) => {
        mockMarker = marker;
        mockSelect = onTextSelection;
        return null;
    },
}));
jest.mock('../ReaderWorkspaceSidebar', () => {
    const React = jest.requireActual<typeof import('react')>('react');
    const MobileReaderSidebar = ({ isOpen, onClose }: { isOpen: boolean; onClose: () => void }) =>
        isOpen
            ? React.createElement(
                  'div',
                  { 'data-reader-workspace-drawer': '' },
                  React.createElement('button', { autoFocus: true, onClick: onClose }, 'Done'),
              )
            : null;
    return {
        ReaderWorkspaceSidebar: () => React.createElement('aside', { 'data-testid': 'sidebar' }),
        MobileReaderSidebar,
    };
});
jest.mock('../ReaderDisplayPanel', () => {
    const React = jest.requireActual<typeof import('react')>('react');
    return {
        ReaderDisplayContext: React.createContext(null),
        ReaderDisplayPanel: () => null,
    };
});
jest.mock('../ReaderMoreMenu', () => ({ ReaderMoreMenu: () => null }));
jest.mock('../ReaderShortcutsDialog', () => ({ ReaderShortcutsDialog: () => null }));
jest.mock('../ReaderSelectionToolbar', () => ({ __esModule: true, default: () => null }));
jest.mock('../BookSearch', () => {
    const React = jest.requireActual<typeof import('react')>('react');
    return {
        BookSearch: ({
            renderTrigger,
        }: {
            renderTrigger: (trigger: {
                ref: React.RefObject<HTMLButtonElement | null>;
                onClick: () => void;
                open: boolean;
                label: string;
            }) => React.ReactNode;
        }) =>
            renderTrigger({
                ref: React.createRef<HTMLButtonElement>(),
                onClick: () => {},
                open: false,
                label: 'Search',
            }),
    };
});
let mockToast: ReaderToastMessage | null = null;
jest.mock('../../ui/ReaderToast', () => ({
    ReaderToast: ({ toast }: { toast: ReaderToastMessage | null }) => {
        mockToast = toast;
        return null;
    },
}));
jest.mock('../../modals/ShareModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../../../hooks/useShareToken', () => ({
    __esModule: true,
    default: () => '',
    withShareTokenFragment: (href: string) => href,
    shareTokenHeaders: () => ({}),
}));
jest.mock('../../../display/useLibraryDisplay', () => ({
    useDisplayPolicy: () => ({ autoHideReaderControls: false, profile: 'default' }),
    useDisplayVariant: <T,>(standard: T) => [standard, jest.fn()],
}));
jest.mock('../useReaderPayload', () => {
    const payload = jest
        .requireActual<typeof import('../__fixtures__/readerState')>('../__fixtures__/readerState')
        .readerPayload(8);
    const owner = { isCurrent: () => true };
    return {
        readReaderSession: () => ({ isLoggedIn: true, userId: 17, nonce: 'nonce-1' }),
        useReaderPayload: () => ({
            payload,
            owner,
            isLoading: false,
            error: '',
            updatePayload: jest.fn(),
            isCurrent: () => true,
        }),
    };
});
const savedStateSnapshot = (overrides: Record<string, unknown> = {}) => ({
    initialProgress: null,
    appPlace: null,
    appPlaceOffered: false,
    clearAppPlace: jest.fn(),
    bookmarks: [],
    selectionAnnotations: [],
    readingStateError: '',
    isProgressStateLoading: false,
    isAnnotationsLoading: false,
    progressReadFailed: false,
    readyAt: { current: 0 },
    canPersistReadingState: true,
    setBookmarks: jest.fn(),
    setSelectionAnnotations: jest.fn(),
    setReadingStateError: jest.fn(),
    ...overrides,
});
let mockSavedState = savedStateSnapshot();
jest.mock('../useReaderSavedState', () => ({ useReaderSavedState: () => mockSavedState }));
const mockUseReaderProgress = jest.fn();
jest.mock('../readerProgress', () => ({
    useReaderProgress: (options: unknown) => mockUseReaderProgress(options),
}));
jest.mock('../useReaderAssetWindow', () => ({
    useReaderAssetWindow: () => ({
        openAsset: jest.fn(),
        isOpeningAsset: false,
        assetOpenError: '',
    }),
}));
jest.mock('../useReaderAssetSource', () => ({
    useReaderAssetSource: () => ({
        versionId: 8,
        contentKey: 'a'.repeat(32),
        fileSize: 1024,
        storable: true,
        renewAssetUrl: jest.fn(),
    }),
}));
jest.mock('../useReaderAnnotationWrites', () => ({
    useReaderAnnotationWrites: () => ({
        create: jest.fn(async () => false),
        update: jest.fn(async () => false),
        remove: jest.fn(async () => false),
        isBookmarking: false,
        isSavingLocationNote: false,
        isSavingSelection: false,
        busyAnnotationIds: [],
        error: '',
    }),
}));
jest.mock('../useReaderOpenControls', () => ({
    useReaderOpenControls: () => undefined,
}));

let root: Root;
let host: HTMLDivElement;
const mockGoTo = jest.fn();
const mediaDescriptor = Object.getOwnPropertyDescriptor(window, 'matchMedia');

beforeEach(() => {
    localStorage.clear();
    mockSavedState = savedStateSnapshot();
    mockUseReaderProgress.mockClear();
    Object.defineProperty(window, 'matchMedia', {
        configurable: true,
        value: (query: string) => ({
            matches: false,
            media: query,
            onchange: null,
            addEventListener: jest.fn(),
            removeEventListener: jest.fn(),
        }),
    });
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    if (mediaDescriptor) Object.defineProperty(window, 'matchMedia', mediaDescriptor);
    else Reflect.deleteProperty(window, 'matchMedia');
});

test('full screen is offered without the Fullscreen API and falls back to the expanded viewport', async () => {
    const descriptor = Object.getOwnPropertyDescriptor(document, 'fullscreenEnabled');
    Object.defineProperty(document, 'fullscreenEnabled', { configurable: true, value: false });
    try {
        await act(async () => {
            root.render(<ReaderView />);
        });
        const button = host.querySelector<HTMLButtonElement>('[aria-label="Full screen"]');
        expect(button).not.toBeNull();
        await act(async () => button!.click());
        expect(document.body.classList.contains('free-library-reader-expanded')).toBe(true);
        const exit = host.querySelector<HTMLButtonElement>('[aria-label="Exit full screen"]');
        expect(exit).not.toBeNull();
        await act(async () => exit!.click());
        expect(document.body.classList.contains('free-library-reader-expanded')).toBe(false);
    } finally {
        if (descriptor) Object.defineProperty(document, 'fullscreenEnabled', descriptor);
        else Reflect.deleteProperty(document, 'fullscreenEnabled');
    }
});

test('closing the contents drawer returns focus to its opener', async () => {
    Object.defineProperty(window, 'matchMedia', {
        configurable: true,
        value: (query: string) => ({
            matches: query === '(max-width: 899px)',
            media: query,
            onchange: null,
            addEventListener: jest.fn(),
            removeEventListener: jest.fn(),
        }),
    });
    await act(async () => {
        root.render(<ReaderView />);
    });
    const opener = Array.from(host.querySelectorAll('button')).find((button) =>
        button.textContent?.includes('Contents'),
    );
    expect(opener).toBeDefined();
    await act(async () => opener!.focus());
    await act(async () => opener!.click());
    await act(async () => {});
    const done = host.querySelector<HTMLButtonElement>('[data-reader-workspace-drawer] button');
    expect(done).not.toBeNull();
    expect(host.ownerDocument.activeElement).toBe(done);
    await act(async () => done!.click());
    await act(async () => {});
    expect(host.ownerDocument.activeElement).toBe(opener);
});

test('the search shortcut names the command key only on Apple platforms', async () => {
    Object.defineProperty(window, 'matchMedia', {
        configurable: true,
        value: (query: string) => ({
            matches: query === '(max-width: 899px)',
            media: query,
            onchange: null,
            addEventListener: jest.fn(),
            removeEventListener: jest.fn(),
        }),
    });
    const platform = Object.getOwnPropertyDescriptor(navigator, 'platform');
    const userAgent = Object.getOwnPropertyDescriptor(navigator, 'userAgent');
    const searchTitle = () =>
        Array.from(host.querySelectorAll('button'))
            .map((button) => button.title)
            .find((title) => /\+F\)$/.test(title));
    const setName = (name: 'platform' | 'userAgent', value: string) =>
        Object.defineProperty(navigator, name, { configurable: true, value });
    try {
        setName('platform', 'MacIntel');
        setName('userAgent', 'Macintosh');
        await act(async () => root.render(<ReaderView />));
        expect(searchTitle()).toBe('Search (⌘+F)');

        act(() => root.unmount());
        setName('platform', 'Win32');
        setName('userAgent', 'Windows NT');
        root = createRoot(host);
        await act(async () => root.render(<ReaderView />));
        expect(searchTitle()).toBe('Search (Ctrl+F)');
    } finally {
        for (const [name, descriptor] of [
            ['platform', platform],
            ['userAgent', userAgent],
        ] as const) {
            if (descriptor) Object.defineProperty(navigator, name, descriptor);
            else Reflect.deleteProperty(navigator, name);
        }
    }
});

test('single keys open and close Display and the side panel at the right place', async () => {
    await act(async () => root.render(<ReaderView />));
    const press = (key: string) =>
        act(async () => {
            window.dispatchEvent(new KeyboardEvent('keydown', { key, cancelable: true }));
        });
    const display = () =>
        [...host.querySelectorAll('button')]
            .find(({ textContent }) => textContent === 'Display')
            ?.getAttribute('aria-expanded');
    const sidebar = () =>
        host.querySelector('button[title="Contents and notes (S)"]')?.getAttribute('aria-pressed');
    expect(display()).toBe('false');
    await press('d');
    expect(display()).toBe('true');
    await press('d');
    expect(display()).toBe('false');
    const before = sidebar();
    await press('s');
    expect(sidebar()).not.toBe(before);
    if (sidebar() === 'true') await press('s');
    await press('m');
    expect(sidebar()).toBe('true');
    // Another place in the open panel; the same key again closes it.
    await press('c');
    expect(sidebar()).toBe('true');
    await press('c');
    expect(sidebar()).toBe('false');
});

test('the reader shell is a labelled region, not an application role', async () => {
    await act(async () => {
        root.render(<ReaderView />);
    });
    const shell = host.querySelector('[data-free-library-reader-shell="true"]');
    expect(shell).not.toBeNull();
    expect(shell!.getAttribute('role')).not.toBe('application');
    expect(shell!.getAttribute('role')).toBe('region');
    expect(shell!.getAttribute('aria-label')).toBe('Document reader');
    expect(host.querySelector('[data-testid="pdf-reader"]')).not.toBeNull();
});

test('a failed saved-progress read reaches the progress writer', async () => {
    mockSavedState = savedStateSnapshot({ progressReadFailed: true });
    await act(async () => {
        root.render(<ReaderView />);
    });
    expect(mockUseReaderProgress).toHaveBeenLastCalledWith(
        expect.objectContaining({ savedProgressUnavailable: true }),
    );
    mockSavedState = savedStateSnapshot();
});

test.each([
    ['opening the book', { kind: 'page', number: 84, percentage: 0.4, device: 'Kobo' }],
    ['declining the offer', null],
])('%s does not save over a reading app’s later place', async (_step, appPlace) => {
    mockSavedState = savedStateSnapshot({ appPlace, appPlaceOffered: true });
    await act(async () => root.render(<ReaderView />));
    expect(mockUseReaderProgress).toHaveBeenLastCalledWith(
        expect.objectContaining({ savedProgressUnavailable: true }),
    );
});

test('a page turn or another highlight closes an open note, but not one that somebody is writing', async () => {
    const annotation = { ...readerAnnotation(31), note: 'Kept.' };
    const other = { ...readerAnnotation(32), note: 'Another.' };
    mockSavedState = savedStateSnapshot({ selectionAnnotations: [annotation, other] });
    await act(async () => root.render(<ReaderView />));
    // With the side panel open a highlight is shown there instead.
    act(() => {
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'c', bubbles: true }));
    });
    const at = (page: number): ReaderLocationState => ({
        key: String(page),
        format: 'pdf',
        locator: { format: 'pdf', page },
        progress_percent: page,
        label: '',
        observed_at: Date.now(),
        user_initiated: true,
    });
    const note = () => document.querySelector<HTMLTextAreaElement>('.fl-reader-note-input');
    const button = (label: string) =>
        [...document.querySelectorAll('button')].find(({ textContent }) => textContent === label);
    await act(async () => mockMove(at(3)));
    await act(async () => mockTap(annotation));
    expect(button('Edit note')).toBeTruthy();
    await act(async () => mockMove(at(4)));
    expect(button('Edit note')).toBeUndefined();
    await act(async () => mockTap(other));
    await act(async () => mockTap(annotation));
    await act(async () => button('Edit note')?.click());
    // The keyboard of a phone comes up and moves the place, before a word is written.
    await act(async () => mockMove({ ...at(6), user_initiated: false }));
    expect(note()).not.toBeNull();
    const setter = Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype, 'value')?.set;
    await act(async () => {
        setter?.call(note(), 'Half a thought');
        note()?.dispatchEvent(new Event('input', { bubbles: true }));
    });
    await act(async () => mockMove(at(5)));
    // With the keyboard no press outside has asked before.
    await act(async () => mockTap(other));
    expect(document.body.textContent).toContain('Discard your changes?');
    await act(async () => button('Keep editing')?.click());
    expect(note()?.value).toBe('Half a thought');
    await act(async () => mockTap(other));
    await act(async () => button('Discard')?.click());
    expect(note()).toBeNull();
    expect(document.body.textContent).toContain('Another.');
    // Deleted from its window it is gone at once, and comes back without the window.
    const bin = () => document.querySelector<HTMLButtonElement>('button[aria-label="Delete"]');
    await act(async () => bin()?.click());
    expect(bin()).toBeNull();
    expect(mockToast?.message).toBe('Note deleted');
    await act(async () => mockToast?.actions?.[0]?.onClick());
    expect(bin()).toBeNull();
    await act(async () => mockTap(other));
    expect(bin()).not.toBeNull();
});

test('the offer waits for an answer until somebody reads on, and never again after that', async () => {
    mockSavedState = savedStateSnapshot({
        appPlace: { kind: 'page', number: 84, percentage: 0.4, device: 'Kobo' },
        appPlaceOffered: true,
    });
    await act(async () => root.render(<ReaderView />));
    const at = (page: number, turned = false): ReaderLocationState => ({
        key: String(page),
        format: 'pdf',
        locator: { format: 'pdf', page },
        progress_percent: page,
        label: '',
        observed_at: Date.now(),
        ...(turned ? { user_initiated: true } : {}),
    });
    act(() => mockMove(at(3)));
    expect(mockToast?.stays).toBe(true);
    act(() => mockMove(at(4, true)));
    expect(mockToast?.stays).toBe(false);
    // Printed page labels that arrive late describe the same place once more.
    act(() => mockMove(at(4)));
    expect(mockToast?.stays).toBe(false);
});

test('the marker has the place of the note in the phone bar, and the H key turns it on and off', async () => {
    Object.defineProperty(window, 'matchMedia', {
        configurable: true,
        value: (query: string) => ({
            matches: query === '(max-width: 899px)',
            media: query,
            onchange: null,
            addEventListener: jest.fn(),
            removeEventListener: jest.fn(),
        }),
    });
    const { useReaderPayload } =
        jest.requireMock<typeof import('../useReaderPayload')>('../useReaderPayload');
    const payload = useReaderPayload({} as Parameters<typeof useReaderPayload>[0]).payload!;
    const names = () =>
        [...host.querySelectorAll('[data-reader-bottom-bar] .grid button')].map(
            (button) => button.textContent,
        );
    await act(async () => root.render(<ReaderView />));
    // In a PDF as well.
    expect(names()).toEqual(['Contents', 'Search', 'Bookmark', 'Marker', 'Display']);
    payload.format = 'epub';
    try {
        act(() => root.unmount());
        root = createRoot(host);
        await act(async () => root.render(<ReaderView />));
        expect(names()).toEqual(['Contents', 'Search', 'Bookmark', 'Marker', 'Display']);
        const button = [...host.querySelectorAll('button')].find(
            ({ textContent }) => textContent === 'Marker',
        );
        expect(button?.getAttribute('aria-pressed')).toBe('false');
        expect(mockMarker).toBeNull();
        await act(async () => button?.click());
        expect(button?.getAttribute('aria-pressed')).toBe('true');
        expect(mockMarker).not.toBeNull();
        expect(host.querySelector('[data-reader-bottom-bar]')?.textContent).toContain(
            'Draw a box over a passage',
        );
        await act(async () => {
            document.dispatchEvent(new KeyboardEvent('keydown', { key: 'h', bubbles: true }));
        });
        expect(mockMarker).toBeNull();
        await act(async () => button?.click());
        expect(mockMarker).not.toBeNull();
        await act(async () => {
            document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
            await new Promise((resolve) => setTimeout(resolve, 5));
        });
        expect(mockMarker).toBeNull();
        // What somebody is saying for a selected passage is not text yet, and must not be lost.
        const clearSelection = jest.fn();
        await act(async () =>
            mockSelect({
                format: 'epub',
                selected_text: 'A passage',
                locator: { format: 'epub', cfi: 'epubcfi(/6/2!/4/2,/1:0,/1:9)' },
                progress_percent: 0,
                label: '',
                key: 'passage',
                clearSelection,
            }),
        );
        const microphone = takeMicrophone();
        microphone?.speaks();
        await act(async () => button?.click());
        expect(clearSelection).not.toHaveBeenCalled();
        expect(mockMarker).toBeNull();
        microphone?.giveBack();
        await act(async () => button?.click());
        expect(clearSelection).toHaveBeenCalledTimes(1);
        expect(mockMarker).not.toBeNull();
    } finally {
        payload.format = 'pdf';
    }
});

test('the phone bottom bar offers the engine page field with a full touch target', async () => {
    Object.defineProperty(window, 'matchMedia', {
        configurable: true,
        value: (query: string) => ({
            matches: query === '(max-width: 899px)',
            media: query,
            onchange: null,
            addEventListener: jest.fn(),
            removeEventListener: jest.fn(),
        }),
    });
    await act(async () => {
        root.render(<ReaderView />);
    });
    const bar = host.querySelector('[data-reader-bottom-bar]');
    expect(bar).not.toBeNull();
    const field = bar?.querySelector<HTMLInputElement>('input[inputmode="numeric"]');
    expect(field).not.toBeNull();
    expect(field!.value).toBe('3');
    // A phone touch target, while both page arrows stay in the bar.
    expect(field!.className).toContain('h-11');
    expect(field!.className).toContain('shrink-0');
    expect(bar!.querySelectorAll('button[aria-label$="page"]')).toHaveLength(2);
    act(() => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(field, '7');
        field!.dispatchEvent(new Event('input', { bubbles: true }));
    });
    await act(async () => {
        field!
            .closest('form')!
            .dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    });
    expect(mockGoTo).toHaveBeenCalledWith(7);
});
