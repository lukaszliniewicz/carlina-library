import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { useRef } from '@wordpress/element';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { useReaderZoomShortcuts } from '../useReaderZoomShortcuts';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let host: HTMLDivElement;
let shadow: ShadowRoot;
let root: Root;
const zoomIn = jest.fn();
const zoomOut = jest.fn();
const reset = jest.fn();

function Harness({ enabled = true }: { enabled?: boolean }) {
    const ref = useRef<HTMLDivElement | null>(null);
    useReaderZoomShortcuts(ref, { onZoomIn: zoomIn, onZoomOut: zoomOut, onReset: reset, enabled });
    return (
        <div ref={ref}>
            <button>PDF surface</button>
            <input aria-label="Page" />
            <div contentEditable suppressContentEditableWarning>
                Note
            </div>
        </div>
    );
}

const key = (target: EventTarget, init: KeyboardEventInit) => {
    const event = new KeyboardEvent('keydown', {
        bubbles: true,
        composed: true,
        cancelable: true,
        ...init,
    });
    act(() => target.dispatchEvent(event));
    return event;
};

beforeEach(async () => {
    jest.clearAllMocks();
    host = document.createElement('div');
    document.body.appendChild(host);
    shadow = host.attachShadow({ mode: 'open' });
    const mount = document.createElement('div');
    shadow.appendChild(mount);
    root = createRoot(mount);
    await act(async () => root.render(<Harness />));
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test('Ctrl plus/equal and numpad plus zoom the PDF inside Shadow DOM', () => {
    const target = shadow.querySelector('button')!;
    expect(key(target, { key: '+', ctrlKey: true }).defaultPrevented).toBe(true);
    expect(key(target, { key: '=', ctrlKey: true }).defaultPrevented).toBe(true);
    expect(key(target, { key: '+', code: 'NumpadAdd', ctrlKey: true }).defaultPrevented).toBe(true);
    expect(zoomIn).toHaveBeenCalledTimes(3);
});

test('Cmd/Ctrl minus and zero reduce or reset PDF zoom', () => {
    const target = shadow.querySelector('button')!;
    expect(key(target, { key: '-', metaKey: true }).defaultPrevented).toBe(true);
    expect(key(target, { key: '-', code: 'NumpadSubtract', ctrlKey: true }).defaultPrevented).toBe(
        true,
    );
    expect(key(target, { key: '0', ctrlKey: true }).defaultPrevented).toBe(true);
    expect(key(target, { key: '0', code: 'Numpad0', metaKey: true }).defaultPrevented).toBe(true);
    expect(zoomOut).toHaveBeenCalledTimes(2);
    expect(reset).toHaveBeenCalledTimes(2);
});

test('typing, IME, AltGraph and unrelated shortcuts retain browser behavior', () => {
    expect(key(shadow.querySelector('input')!, { key: '+', ctrlKey: true }).defaultPrevented).toBe(
        false,
    );
    expect(
        key(shadow.querySelector('[contenteditable]')!, { key: '+', metaKey: true })
            .defaultPrevented,
    ).toBe(false);
    expect(
        key(shadow.querySelector('button')!, { key: '+', ctrlKey: true, altKey: true })
            .defaultPrevented,
    ).toBe(false);
    expect(
        key(shadow.querySelector('button')!, { key: '+', ctrlKey: true, isComposing: true })
            .defaultPrevented,
    ).toBe(false);
    expect(key(shadow.querySelector('button')!, { key: 'f', ctrlKey: true }).defaultPrevented).toBe(
        false,
    );
    expect(key(shadow.querySelector('button')!, { key: '+' }).defaultPrevented).toBe(false);
    expect(zoomIn).not.toHaveBeenCalled();
});

test('unfocused reader accepts zoom but other focused page controls do not', () => {
    expect(key(document.body, { key: '+', ctrlKey: true }).defaultPrevented).toBe(true);
    const outside = document.createElement('button');
    document.body.appendChild(outside);
    expect(key(outside, { key: '+', ctrlKey: true }).defaultPrevented).toBe(false);
    outside.remove();
    expect(zoomIn).toHaveBeenCalledTimes(1);
});

test('disabled reader leaves native shortcuts untouched and removes the listener', async () => {
    await act(async () => root.render(<Harness enabled={false} />));
    expect(key(shadow.querySelector('button')!, { key: '+', ctrlKey: true }).defaultPrevented).toBe(
        false,
    );
    expect(zoomIn).not.toHaveBeenCalled();
});
