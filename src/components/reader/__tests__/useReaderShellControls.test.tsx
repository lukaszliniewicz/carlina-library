import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { useReaderShellControls } from '../useReaderShellControls';
import { READER_BODY_CLASS, READER_SHELL_STYLE_ID } from '../readerShell';
import { keyShowsReaderBars } from '../readerControlsMode';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let mockAutoHide = true;
jest.mock('../../../display/useLibraryDisplay', () => ({
    useDisplayPolicy: () => ({ autoHideReaderControls: mockAutoHide, profile: 'default' }),
}));

let current: ReturnType<typeof useReaderShellControls>;
let root: Root;
let host: HTMLDivElement;
let compact = false;
const mediaDescriptor = Object.getOwnPropertyDescriptor(window, 'matchMedia');

const Harness = ({ autoHide, isCompact }: { autoHide: boolean; isCompact: boolean }) => {
    mockAutoHide = autoHide;
    compact = isCompact;
    current = useReaderShellControls({
        payloadOwner: null,
        bookShown: true,
        readingReady: true,
    });
    return <div ref={current.readerShellRef} data-testid="shell" />;
};

const render = async (autoHide = true, isCompact = false) => {
    await act(async () => {
        root.render(
            <Harness key={`${autoHide}:${isCompact}`} autoHide={autoHide} isCompact={isCompact} />,
        );
    });
};

beforeEach(() => {
    localStorage.clear();
    compact = false;
    mockAutoHide = true;
    Object.defineProperty(window, 'matchMedia', {
        configurable: true,
        value: (query: string) => ({
            matches: query === '(max-width: 899px)' ? compact : false,
            media: query,
            onchange: null,
            addEventListener: jest.fn(),
            removeEventListener: jest.fn(),
        }),
    });
    document.body.className = '';
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    document.body.className = '';
    document.getElementById(READER_SHELL_STYLE_ID)?.remove();
    localStorage.clear();
    if (mediaDescriptor) Object.defineProperty(window, 'matchMedia', mediaDescriptor);
    else Reflect.deleteProperty(window, 'matchMedia');
});

test('compact and fullscreen state drive the overlay controls mode', async () => {
    await render(true, false);
    expect(current.isCompactViewport).toBe(false);
    expect(current.readerOverlay).toBe(false);
    expect(current.isOverlayControls).toBe(false);
    expect(current.isManualControls).toBe(false);
    expect(document.body.classList.contains(READER_BODY_CLASS)).toBe(true);

    await render(true, true);
    expect(current.isCompactViewport).toBe(true);
    expect(current.readerOverlay).toBe(true);
    expect(current.isOverlayControls).toBe(true);
    expect(current.isManualControls).toBe(false);

    await render(false, true);
    expect(current.isManualControls).toBe(true);
    expect(current.isOverlayControls).toBe(false);
});

test('the document-level shell style leaves PDF layer rules to the shadow reset', async () => {
    await render(true, false);
    const style = document.getElementById(READER_SHELL_STYLE_ID);
    expect(style).not.toBeNull();
    expect(style!.textContent).toContain(`body.${READER_BODY_CLASS}`);
    // These selectors cannot match inside the shadow root; index.tsx owns them.
    expect(style!.textContent).not.toContain('react-pdf');
    expect(style!.textContent).not.toContain('textLayer');
    expect(style!.textContent).not.toContain('annotationLayer');
});

test('fullscreen falls back to the expanded viewport when unavailable', async () => {
    await render(false, false);
    expect(current.isReaderFullscreen).toBe(false);
    await act(async () => current.handleToggleFullscreen());
    expect(current.isReaderFullscreen).toBe(true);
    expect(document.body.classList.contains('free-library-reader-expanded')).toBe(true);
    await act(async () => current.handleToggleFullscreen());
    expect(current.isReaderFullscreen).toBe(false);
    expect(document.body.classList.contains('free-library-reader-expanded')).toBe(false);
});

test('full screen on a computer keeps the bars in their places until the page is clicked', async () => {
    jest.useFakeTimers();
    try {
        await render(true, false);
        await act(async () => current.handleToggleFullscreen());
        expect(current.isReaderFullscreen).toBe(true);
        expect(current.isOverlayControls).toBe(false);
        expect(current.isManualControls).toBe(true);
        act(() => jest.advanceTimersByTime(60_000));
        expect(current.readerControlsVisible).toBe(true);
        await act(async () => current.toggleReaderControls());
        expect(current.readerControlsVisible).toBe(false);
        act(() => jest.advanceTimersByTime(60_000));
        expect(current.readerControlsVisible).toBe(false);
        await act(async () => current.handleToggleFullscreen());
        expect(current.readerControlsVisible).toBe(true);
        await act(async () => current.toggleReaderControls());
        expect(current.readerControlsVisible).toBe(true);
    } finally {
        jest.useRealTimers();
    }
});

test('manual controls hide and reveal the bars for an overlay reader', async () => {
    await render(false, true);
    expect(current.readerControlsVisible).toBe(true);
    await act(async () => current.toggleReaderControls());
    expect(current.readerControlsVisible).toBe(false);
    await act(async () => current.toggleReaderControls());
    expect(current.readerControlsVisible).toBe(true);
    await act(async () => current.setHideControls(false));
    expect(current.isMobileImmersive).toBe(false);
    expect(localStorage.getItem('free-library-reader-hide-controls-v1')).toBe('off');
});

test('the bars stay while the keyboard is on the marker’s line in them', async () => {
    jest.useFakeTimers();
    try {
        await render(true, true);
        const strip = document.createElement('div');
        strip.setAttribute('data-reader-marker-strip', '');
        const button = document.createElement('button');
        strip.append(button);
        current.readerShellRef.current?.append(strip);
        button.focus();
        act(() => current.showReaderControls());
        act(() => jest.advanceTimersByTime(9_000));
        expect(current.readerControlsVisible).toBe(true);
        button.blur();
        act(() => jest.advanceTimersByTime(4_300));
        expect(current.readerControlsVisible).toBe(false);
    } finally {
        jest.useRealTimers();
    }
});

test('only bars that float come back with any key', () => {
    expect(['s', ' ', 'PageDown', 'Tab'].map((key) => keyShowsReaderBars(key, true))).toEqual([
        true,
        true,
        true,
        true,
    ]);
    expect(keyShowsReaderBars('ArrowRight', true)).toBe(false);
    expect(['s', ' ', 'PageDown', 'ArrowRight'].some((key) => keyShowsReaderBars(key, false))).toBe(
        false,
    );
    expect(keyShowsReaderBars('Tab', false)).toBe(true);
});
