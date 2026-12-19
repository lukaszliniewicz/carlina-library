import { act, createRef } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { ReaderOverlayPanel } from '../ReaderOverlayPanel';

Reflect.set(globalThis, 'IS_REACT_ACT_ENVIRONMENT', true);

const pointerdown = () => new Event('pointerdown', { bubbles: true, cancelable: true });
const escape = () =>
    new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true });

let host: HTMLDivElement;
let root: Root;
beforeEach(() => {
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

const render = (
    open: boolean,
    onClose: () => void,
    trigger = createRef<HTMLButtonElement>(),
    sheet = false,
    hideTitle = false,
) => {
    act(() =>
        root.render(
            <div data-free-library-reader-shell="true">
                <button ref={trigger} type="button">
                    Display
                </button>
                <iframe title="book" src="about:blank" />
                <ReaderOverlayPanel
                    open={open}
                    sheet={sheet}
                    title="Display"
                    hideTitle={hideTitle}
                    onClose={onClose}
                    triggerRef={trigger}
                >
                    <button type="button">Larger text</button>
                </ReaderOverlayPanel>
            </div>,
        ),
    );
    return trigger;
};

test('a hidden menu title stays sr-only without hiding the desktop close button', () => {
    const onClose = jest.fn();
    render(true, onClose, createRef<HTMLButtonElement>(), false, true);
    const heading = host.querySelector('h2')!;
    const close = host.querySelector<HTMLButtonElement>(
        '[role="dialog"] button[aria-label="Close"]',
    )!;
    expect(heading.className).toContain('sr-only');
    expect(close.closest('.sr-only')).toBeNull();
});

test('a press in the book’s frame closes the panel, as a press anywhere else outside does', () => {
    const onClose = jest.fn();
    render(true, onClose);
    act(() => host.querySelector('iframe')!.contentDocument!.dispatchEvent(pointerdown()));
    expect(onClose).toHaveBeenCalledTimes(1);
    act(() => document.body.dispatchEvent(pointerdown()));
    expect(onClose).toHaveBeenCalledTimes(2);
});

test('presses inside the panel or on its own control leave it open', () => {
    const onClose = jest.fn();
    const trigger = render(true, onClose);
    act(() => host.querySelector('[role="dialog"] button')!.dispatchEvent(pointerdown()));
    act(() => trigger.current!.dispatchEvent(pointerdown()));
    expect(onClose).not.toHaveBeenCalled();
});

test('a phone sheet is modal: the rest of the reader is inert and Tab is trapped', () => {
    const onClose = jest.fn();
    const trigger = render(true, onClose, createRef<HTMLButtonElement>(), true);
    const panel = host.querySelector('[role="dialog"]')!;
    expect(panel.getAttribute('aria-modal')).toBe('true');
    expect(trigger.current!.hasAttribute('inert')).toBe(true);
    const inside = host.querySelector<HTMLButtonElement>(
        '[data-reader-overlay-panel] button:last-of-type',
    )!;
    act(() => inside.focus());
    act(() =>
        inside.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true }),
        ),
    );
    // Wrapped to the panel's first control (its Done button).
    const firstControl = panel.querySelector<HTMLButtonElement>('button')!;
    expect(host.ownerDocument.activeElement).toBe(firstControl);
    render(false, onClose, trigger, true);
    expect(trigger.current!.hasAttribute('inert')).toBe(false);
    expect(host.ownerDocument.activeElement).toBe(trigger.current);
});

test('Escape closes it once and focus goes back to the control that opened it', () => {
    const onClose = jest.fn();
    const trigger = createRef<HTMLButtonElement>();
    render(true, onClose, trigger);
    const event = escape();
    act(() => host.querySelector('[role="dialog"] button')!.dispatchEvent(event));
    expect(onClose).toHaveBeenCalledTimes(1);
    expect(event.defaultPrevented).toBe(true);
    render(false, onClose, trigger);
    expect(host.ownerDocument.activeElement).toBe(trigger.current);
});
