import { act } from 'react';
import type { RefObject } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { ReaderPopover } from '../ReaderPopover';
import { ReaderToast } from '../../ui/ReaderToast';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let root: Root;
let host: HTMLDivElement;
let anchor: HTMLButtonElement;
const boxDescriptors = {
    offsetWidth: Object.getOwnPropertyDescriptor(HTMLElement.prototype, 'offsetWidth'),
    offsetHeight: Object.getOwnPropertyDescriptor(HTMLElement.prototype, 'offsetHeight'),
};
const resizeObserverDescriptor = Object.getOwnPropertyDescriptor(globalThis, 'ResizeObserver');

const rect = (left: number, top: number, width: number, height: number) =>
    ({
        left,
        top,
        width,
        height,
        right: left + width,
        bottom: top + height,
        x: left,
        y: top,
        toJSON: () => ({}),
    }) as DOMRect;

// One mutable media state: a test can cross the breakpoint while the popover
// stays mounted, as a rotation or window resize does.
let compactMatches = false;
let compactListeners: Array<() => void> = [];
const setCompact = (matches: boolean) => {
    compactMatches = matches;
    window.matchMedia = ((query: string) =>
        ({
            get matches() {
                return query.includes('max-width') ? compactMatches : false;
            },
            media: query,
            onchange: null,
            addEventListener: (_event: string, listener: () => void) =>
                compactListeners.push(listener),
            removeEventListener: jest.fn(),
            addListener: jest.fn(),
            removeListener: jest.fn(),
            dispatchEvent: jest.fn(),
        }) as unknown) as typeof window.matchMedia;
};
const crossBreakpoint = (matches: boolean) => {
    compactMatches = matches;
    act(() => compactListeners.forEach((listener) => listener()));
};

beforeEach(() => {
    compactMatches = false;
    compactListeners = [];
    setCompact(false);
    host = document.createElement('div');
    document.body.append(host);
    anchor = document.createElement('button');
    anchor.type = 'button';
    document.body.append(anchor);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    anchor.remove();
    for (const [name, descriptor] of Object.entries(boxDescriptors)) {
        if (descriptor) Object.defineProperty(HTMLElement.prototype, name, descriptor);
    }
    if (resizeObserverDescriptor)
        Object.defineProperty(globalThis, 'ResizeObserver', resizeObserverDescriptor);
    else Reflect.deleteProperty(globalThis, 'ResizeObserver');
});

const render = (onClose: () => void, compactView: boolean) => {
    setCompact(compactView);
    act(() =>
        root.render(
            <div data-free-library-reader-shell="true">
                <header data-testid="reader-header">
                    <span>Reader chrome</span>
                </header>
                <ReaderPopover title="Note 1" onClose={onClose} anchor={anchor}>
                    <p>Note body</p>
                    <button type="button">Inside action</button>
                </ReaderPopover>
            </div>,
        ),
    );
};

test('wide screens get a non-modal anchored popover that returns focus to the anchor', () => {
    const onClose = jest.fn();
    render(onClose, false);
    const dialog = host.querySelector('[role="dialog"]')!;
    expect(dialog.getAttribute('aria-modal')).toBeNull();
    expect(dialog.hasAttribute('data-reader-popover')).toBe(true);
    expect(host.ownerDocument.activeElement).toBe(dialog);
    // No inerting outside a sheet.
    expect(host.querySelector('[data-testid="reader-header"]')!.hasAttribute('inert')).toBe(false);
    act(() => root.unmount());
    expect(host.ownerDocument.activeElement).toBe(anchor);
});

test('wide screens focus the popover only once it is visible', () => {
    const onClose = jest.fn();
    const originalFocus = HTMLElement.prototype.focus;
    const focusedWhileHidden: boolean[] = [];
    HTMLElement.prototype.focus = function (
        this: HTMLElement,
        ...args: Parameters<HTMLElement['focus']>
    ) {
        if (this.hasAttribute('data-reader-popover'))
            focusedWhileHidden.push(this.style.visibility === 'hidden');
        return originalFocus.apply(this, args);
    };
    try {
        render(onClose, false);
    } finally {
        HTMLElement.prototype.focus = originalFocus;
    }
    expect(focusedWhileHidden.length).toBeGreaterThan(0);
    expect(focusedWhileHidden.every((hidden) => !hidden)).toBe(true);
    expect(host.ownerDocument.activeElement).toBe(host.querySelector('[role="dialog"]'));
});

test('crossing the compact breakpoint moves focus into the new layout', () => {
    render(jest.fn(), false);
    expect(host.ownerDocument.activeElement).toBe(host.querySelector('[data-reader-popover]'));
    // A rotation or resize across the breakpoint swaps the wide dialog for a sheet.
    crossBreakpoint(true);
    const sheetDialog = host.querySelector('[data-reader-overlay-sheet]');
    expect(sheetDialog).not.toBeNull();
    expect(host.ownerDocument.activeElement).toBe(sheetDialog);
});

test('phones get a modal sheet: backdrop, inert chrome, trapped Tab', () => {
    const onClose = jest.fn();
    render(onClose, true);
    const dialog = host.querySelector('[role="dialog"]')!;
    expect(dialog.getAttribute('aria-modal')).toBe('true');
    expect(dialog.hasAttribute('data-reader-overlay-sheet')).toBe(true);
    const backdrop = host.querySelector<HTMLButtonElement>('[data-reader-note-backdrop]')!;
    expect(backdrop).not.toBeNull();
    const header = host.querySelector('[data-testid="reader-header"]')!;
    expect(header.hasAttribute('inert')).toBe(true);
    expect(host.ownerDocument.activeElement).toBe(dialog);

    const closeButton = host.querySelector<HTMLButtonElement>('[aria-label="Close"]')!;
    const inside = [...dialog.querySelectorAll('button')].find(
        (button) => button.textContent === 'Inside action',
    )!;
    // Tab wraps from the last control back to the first (the close button).
    act(() => inside.focus());
    act(() =>
        inside.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true }),
        ),
    );
    expect(host.ownerDocument.activeElement).toBe(closeButton);

    act(() => backdrop.click());
    expect(onClose).toHaveBeenCalledTimes(1);

    act(() => root.unmount());
    expect(header.hasAttribute('inert')).toBe(false);
});

const mockBox = (width: number, height: number) => {
    Object.defineProperty(HTMLElement.prototype, 'offsetWidth', {
        configurable: true,
        get(this: HTMLElement) {
            return this.hasAttribute('data-reader-popover') ? width : 0;
        },
    });
    Object.defineProperty(HTMLElement.prototype, 'offsetHeight', {
        configurable: true,
        get(this: HTMLElement) {
            return this.hasAttribute('data-reader-popover') ? height : 0;
        },
    });
};

const renderAnchored = (onClose: () => void, stageRef: RefObject<HTMLElement | null>) => {
    setCompact(false);
    act(() =>
        root.render(
            <div data-free-library-reader-shell="true">
                <header data-testid="reader-header">Reader chrome</header>
                <ReaderPopover title="Note 1" onClose={onClose} anchor={anchor} stageRef={stageRef}>
                    <p>Note body</p>
                </ReaderPopover>
            </div>,
        ),
    );
    return host.querySelector<HTMLElement>('[data-reader-popover]')!;
};

const stageWithBounds = () => {
    const stage = document.createElement('div');
    stage.getBoundingClientRect = () => rect(0, 0, 800, 600);
    return { current: stage } as RefObject<HTMLElement | null>;
};

test('growing panel content repositions the popover and flips it above the anchor', () => {
    mockBox(300, 100);
    const callbacks: ResizeObserverCallback[] = [];
    class MockResizeObserver {
        constructor(callback: ResizeObserverCallback) {
            callbacks.push(callback);
        }
        observe = jest.fn();
        unobserve = jest.fn();
        disconnect = jest.fn();
    }
    Object.defineProperty(globalThis, 'ResizeObserver', {
        configurable: true,
        value: MockResizeObserver,
    });
    anchor.getBoundingClientRect = () => rect(350, 450, 40, 20);
    const onClose = jest.fn();
    const panel = renderAnchored(onClose, stageWithBounds());
    // Fits below the anchor at its compact height: 450 + 20 + 10.
    expect(Number.parseFloat(panel.style.top)).toBe(480);
    // Opening the note editor makes the panel taller than the room below.
    mockBox(300, 220);
    act(() => callbacks.forEach((callback) => callback([], {} as ResizeObserver)));
    // It flips above the anchor: 450 - 220 - 10.
    expect(Number.parseFloat(panel.style.top)).toBe(220);
    expect(onClose).not.toHaveBeenCalled();
});

test('a window resize repositions the popover instead of closing it', () => {
    mockBox(300, 100);
    let anchorTop = 100;
    anchor.getBoundingClientRect = () => rect(350, anchorTop, 40, 20);
    const onClose = jest.fn();
    const panel = renderAnchored(onClose, stageWithBounds());
    expect(Number.parseFloat(panel.style.top)).toBe(130);
    anchorTop = 200;
    act(() => window.dispatchEvent(new Event('resize')));
    expect(onClose).not.toHaveBeenCalled();
    expect(Number.parseFloat(panel.style.top)).toBe(230);
});

test('a reader toast stays interactive behind a modal sheet while the trap holds', () => {
    setCompact(true);
    const onClose = jest.fn();
    const retry = jest.fn();
    act(() =>
        root.render(
            <div data-free-library-reader-shell="true">
                <header data-testid="reader-header">Reader chrome</header>
                <ReaderPopover title="Note 1" onClose={onClose} anchor={anchor}>
                    <p>Note body</p>
                </ReaderPopover>
                <ReaderToast
                    toast={{
                        id: 1,
                        message: "Couldn't save your note.",
                        actions: [{ label: 'Try again', onClick: retry }],
                    }}
                    position="plain"
                    onDismiss={jest.fn()}
                />
            </div>,
        ),
    );
    const toast = host.querySelector('[role="status"]')!;
    expect(host.querySelector('[data-testid="reader-header"]')!.hasAttribute('inert')).toBe(true);
    expect(toast.hasAttribute('inert')).toBe(false);
    const retryButton = [...toast.querySelectorAll('button')].find(
        (button) => button.textContent === 'Try again',
    )!;
    act(() => retryButton.click());
    expect(retry).toHaveBeenCalledTimes(1);
});

test('a highlight that is drawn anew is pointed at again', () => {
    mockBox(300, 100);
    anchor.getBoundingClientRect = () => rect(350, 100, 40, 20);
    const again = document.createElement('button');
    again.getBoundingClientRect = () => rect(350, 200, 40, 20);
    document.body.append(again);
    const stage = stageWithBounds();
    act(() =>
        root.render(
            <ReaderPopover
                title="Highlight"
                onClose={jest.fn()}
                anchor={anchor}
                findAnchor={() => again}
                stageRef={stage}
            >
                <p>Words</p>
            </ReaderPopover>,
        ),
    );
    const panel = host.querySelector<HTMLElement>('[data-reader-popover]')!;
    expect(Number.parseFloat(panel.style.top)).toBe(130);
    anchor.remove();
    act(() => window.dispatchEvent(new Event('resize')));
    expect(Number.parseFloat(panel.style.top)).toBe(230);
    again.remove();
});

/** A phone's keyboard lies over the page: only the visual viewport gets smaller. */
const withKeyboard = (height: number, run: (rise: () => void) => void) => {
    const view = Object.assign(new EventTarget(), { offsetTop: 0, height: 600 });
    Object.defineProperty(window, 'visualViewport', { configurable: true, value: view });
    try {
        run(() => {
            view.height = height;
            act(() => void view.dispatchEvent(new Event('resize')));
        });
    } finally {
        Reflect.deleteProperty(window, 'visualViewport');
    }
};

test('on a phone, whoever writes gets all the room above the keyboard', () => {
    setCompact(true);
    jest.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockReturnValue(
        rect(0, 0, 390, 600),
    );
    const show = (isWriting: boolean) =>
        act(() =>
            root.render(
                <ReaderPopover title="Note" onClose={jest.fn()} isWriting={isWriting}>
                    <p>Words</p>
                </ReaderPopover>,
            ),
        );
    withKeyboard(280, (rise) => {
        show(true);
        const panel = host.querySelector<HTMLElement>('[data-reader-popover]')!;
        expect([panel.style.bottom, panel.style.height]).toEqual(['0px', '600px']);
        rise();
        expect([panel.style.bottom, panel.style.height]).toEqual(['320px', '280px']);
        show(false);
        expect([panel.style.bottom, panel.style.height]).toEqual(['', '']);
    });
    jest.restoreAllMocks();
});

test('on a tablet the popover stays above the keyboard', () => {
    mockBox(300, 100);
    anchor.getBoundingClientRect = () => rect(350, 450, 40, 20);
    withKeyboard(300, (rise) => {
        const panel = renderAnchored(jest.fn(), stageWithBounds());
        expect(Number.parseFloat(panel.style.top)).toBe(480);
        rise();
        expect(Number.parseFloat(panel.style.top)).toBe(192);
    });
});
