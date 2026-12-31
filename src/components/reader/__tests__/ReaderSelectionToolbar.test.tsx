import { afterEach, expect, jest, test } from '@jest/globals';
import { act, type ComponentProps } from 'react';
import { createRoot } from 'react-dom/client';
import ReaderSelectionToolbar from '../ReaderSelectionToolbar';

jest.mock('../readerNoteField');

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const mediaDescriptor = Object.getOwnPropertyDescriptor(window, 'matchMedia');
const viewportDescriptor = Object.getOwnPropertyDescriptor(window, 'visualViewport');
afterEach(() => {
    jest.restoreAllMocks();
    if (mediaDescriptor) Object.defineProperty(window, 'matchMedia', mediaDescriptor);
    else Reflect.deleteProperty(window, 'matchMedia');
    if (viewportDescriptor) Object.defineProperty(window, 'visualViewport', viewportDescriptor);
    else Reflect.deleteProperty(window, 'visualViewport');
});

const mount = (
    docked: boolean,
    overrides: Partial<ComponentProps<typeof ReaderSelectionToolbar>> = {},
) => {
    Object.defineProperty(window, 'matchMedia', {
        configurable: true,
        value: () => ({
            matches: docked,
            addEventListener: jest.fn(),
            removeEventListener: jest.fn(),
        }),
    });
    const shell = document.createElement('div');
    const header = document.createElement('header');
    shell.appendChild(header);
    document.body.appendChild(shell);
    const host = document.createElement('div');
    shell.appendChild(host);
    const bounds = new DOMRect(0, 0, 600, 800);
    jest.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockImplementation(function (
        this: HTMLElement,
    ) {
        if (this === shell) return bounds;
        if (this === header) return new DOMRect(0, 0, 600, 64);
        return new DOMRect(0, 0, 320, 52);
    });
    const onCopy = jest.fn();
    const onCancelAnnotation = jest.fn();
    const onClose = jest.fn();
    let props: ComponentProps<typeof ReaderSelectionToolbar> = {
        selection: {
            format: 'pdf',
            selected_text: 'A selected passage',
            locator: { format: 'pdf', page: 1 },
            progress_percent: 10,
            label: 'Page 1',
            key: 'passage',
            bounds: { top: 400, bottom: 420, left: 20, width: 200, height: 20 },
        },
        shellRef: { current: shell },
        isVisible: true,
        isSaving: false,
        isAnnotating: false,
        annotationNote: '',
        canSave: true,
        copied: false,
        onCopy,
        onShare: jest.fn(),
        onHighlight: jest.fn(),
        onAnnotate: jest.fn(),
        onAnnotationNoteChange: jest.fn(),
        onSaveAnnotation: jest.fn(),
        onCancelAnnotation,
        onClose,
        ...overrides,
    };
    const root = createRoot(host);
    const render = () => act(() => root.render(<ReaderSelectionToolbar {...props} />));
    render();
    return {
        shell,
        host,
        root,
        props,
        onCopy,
        onCancelAnnotation,
        onClose,
        rerender: (next: Partial<ComponentProps<typeof ReaderSelectionToolbar>>) => {
            props = { ...props, ...next };
            render();
        },
        destroy: () => {
            act(() => root.unmount());
            shell.remove();
        },
    };
};

test.each([true, false])('selected passage actions retain clicks with docked=%s', (docked) => {
    const app = mount(docked);
    try {
        const toolbar = app.host.querySelector<HTMLElement>('.reader-selection-popover')!;
        expect(toolbar.dataset.selectionLayout).toBe(docked ? 'docked' : 'floating');
        expect(Number.parseFloat(toolbar.style.top)).toBe(docked ? 64 : 336);
        act(() => app.host.querySelector('button')!.click());
        expect(app.onCopy).toHaveBeenCalledTimes(1);
        expect(app.host.textContent).toContain('Highlight');
    } finally {
        app.destroy();
    }
});

test('dismissing a dirty selection note asks inline; Discard or Keep editing route correctly', () => {
    const app = mount(false, { isAnnotating: true });
    try {
        app.rerender({ annotationNote: 'Unsaved selection note' });
        const textarea = app.host.querySelector('textarea')!;
        // Escape is captured by the toolbar dismissal hook; it must reach the editor prompt.
        act(() =>
            textarea.dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }),
            ),
        );
        expect(app.host.textContent).toContain('Discard your changes?');
        expect(app.onClose).not.toHaveBeenCalled();
        expect(app.onCancelAnnotation).not.toHaveBeenCalled();
        act(() =>
            [...app.host.querySelectorAll('button')]
                .find((button) => button.textContent === 'Keep editing')!
                .click(),
        );
        expect(app.host.textContent).not.toContain('Discard your changes?');
        // Cancel button asks, then Discard cancels the note editor only.
        act(() =>
            [...app.host.querySelectorAll('button')]
                .find((button) => button.textContent === 'Cancel')!
                .click(),
        );
        expect(app.host.textContent).toContain('Discard your changes?');
        act(() =>
            [...app.host.querySelectorAll('button')]
                .find((button) => button.textContent === 'Discard')!
                .click(),
        );
        expect(app.onCancelAnnotation).toHaveBeenCalledTimes(1);
        expect(app.onClose).not.toHaveBeenCalled();
        // Outside press asks, and Discard completes that dismissal.
        act(() =>
            document.body.dispatchEvent(
                new Event('pointerdown', { bubbles: true, cancelable: true }),
            ),
        );
        expect(app.host.textContent).toContain('Discard your changes?');
        act(() =>
            [...app.host.querySelectorAll('button')]
                .find((button) => button.textContent === 'Discard')!
                .click(),
        );
        expect(app.onClose).toHaveBeenCalledTimes(1);
    } finally {
        app.destroy();
    }
});

test('docked passage actions follow the visible top when the visual viewport moves', () => {
    const viewport = Object.assign(new EventTarget(), {
        width: 390,
        height: 400,
        offsetTop: 90,
        offsetLeft: 0,
    });
    Object.defineProperty(window, 'visualViewport', { configurable: true, value: viewport });
    const app = mount(true);
    try {
        const toolbar = app.host.querySelector<HTMLElement>('.reader-selection-popover')!;
        expect(toolbar.style.top).toBe('90px');
        expect(toolbar.style.width).toBe('390px');
        viewport.offsetTop = 120;
        act(() => viewport.dispatchEvent(new Event('scroll')));
        expect(toolbar.style.top).toBe('120px');
    } finally {
        app.destroy();
    }
});

test('Escape and the button let go of the words; a press elsewhere leaves that to the browser', () => {
    const clearSelection = jest.fn();
    const app = mount(false);
    try {
        app.rerender({ selection: { ...app.props.selection!, clearSelection } });
        act(() => {
            document.body.dispatchEvent(new Event('pointerdown', { bubbles: true }));
        });
        expect(app.onClose).toHaveBeenCalledTimes(1);
        // The page has to find the selection still there, or this press would turn it.
        expect(clearSelection).not.toHaveBeenCalled();
        act(() => {
            app.shell.dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }),
            );
        });
        expect(clearSelection).toHaveBeenCalledTimes(1);
        act(() => app.host.querySelector<HTMLButtonElement>('[title="Clear selection"]')!.click());
        expect(clearSelection).toHaveBeenCalledTimes(2);
        expect(app.onClose).toHaveBeenCalledTimes(3);
    } finally {
        app.destroy();
    }
});
