import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { useFlushOnPageLeave } from '../../../hooks/useFlushOnPageLeave';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let root: Root;
let host: HTMLDivElement;
let visibility: DocumentVisibilityState = 'visible';
beforeEach(() => {
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    visibility = 'visible';
    Object.defineProperty(document, 'visibilityState', {
        configurable: true,
        get: () => visibility,
    });
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

const Probe = ({ flush }: { flush: () => void }) => {
    useFlushOnPageLeave(flush);
    return null;
};

test('flushes when the page is hidden, not when it shows again', async () => {
    const flush = jest.fn();
    await act(async () => root.render(<Probe flush={flush} />));
    visibility = 'hidden';
    document.dispatchEvent(new Event('visibilitychange'));
    expect(flush).toHaveBeenCalledTimes(1);
    visibility = 'visible';
    document.dispatchEvent(new Event('visibilitychange'));
    expect(flush).toHaveBeenCalledTimes(1);
});

test('flushes on pagehide, on unmount, and with the old function when it changes', async () => {
    const first = jest.fn();
    const second = jest.fn();
    await act(async () => root.render(<Probe flush={first} />));
    window.dispatchEvent(new Event('pagehide'));
    expect(first).toHaveBeenCalledTimes(1);
    await act(async () => root.render(<Probe flush={second} />));
    expect(first).toHaveBeenCalledTimes(2);
    expect(second).not.toHaveBeenCalled();
    await act(async () => root.render(<></>));
    expect(second).toHaveBeenCalledTimes(1);
    window.dispatchEvent(new Event('pagehide'));
    expect(second).toHaveBeenCalledTimes(1);
});
