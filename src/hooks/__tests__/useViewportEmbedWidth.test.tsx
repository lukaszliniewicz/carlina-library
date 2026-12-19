import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { useViewportEmbedWidth } from '../useViewportEmbedWidth';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
class FixtureResizeObserver implements ResizeObserver {
    observe = jest.fn<(target: Element) => void>();
    unobserve = jest.fn<(target: Element) => void>();
    disconnect = jest.fn<() => void>();
    constructor() {
        observers.push(this);
    }
}
const observers: FixtureResizeObserver[] = [];
const frames = new Map<number, FrameRequestCallback>();
const globals = ['ResizeObserver', 'requestAnimationFrame', 'cancelAnimationFrame'] as const;
const original = globals.map((property) => ({
    property,
    descriptor: Object.getOwnPropertyDescriptor(globalThis, property),
}));
const viewport = Object.getOwnPropertyDescriptor(document.documentElement, 'clientWidth');
let root: Root | null;
let mount: HTMLDivElement;
let hosts: HTMLDivElement[];
let nextFrame: number;
const Harness = ({ host, enabled }: { host: HTMLElement; enabled: boolean }) => {
    useViewportEmbedWidth(host, enabled);
    return null;
};
const createHost = () => {
    const host = document.createElement('div');
    host.style.width = '70%';
    host.style.maxWidth = '640px';
    host.style.marginLeft = '12px';
    host.style.marginRight = '7px';
    jest.spyOn(host, 'getBoundingClientRect').mockReturnValue(new DOMRect(100, 0, 300, 200));
    document.body.appendChild(host);
    hosts.push(host);
    return host;
};
const styles = (host: HTMLElement) => ({
    width: host.style.width,
    maxWidth: host.style.maxWidth,
    marginLeft: host.style.marginLeft,
    marginRight: host.style.marginRight,
});
const before = { width: '70%', maxWidth: '640px', marginLeft: '12px', marginRight: '7px' };
const render = (host: HTMLElement, enabled = true) =>
    act(() => root?.render(<Harness host={host} enabled={enabled} />));
beforeEach(() => {
    observers.length = 0;
    frames.clear();
    hosts = [];
    nextFrame = 0;
    Object.defineProperty(document.documentElement, 'clientWidth', {
        configurable: true,
        value: 1000,
    });
    Object.defineProperty(globalThis, 'ResizeObserver', {
        configurable: true,
        writable: true,
        value: FixtureResizeObserver,
    });
    Object.defineProperty(globalThis, 'requestAnimationFrame', {
        configurable: true,
        writable: true,
        value: (callback: FrameRequestCallback) => {
            const id = ++nextFrame;
            frames.set(id, callback);
            return id;
        },
    });
    Object.defineProperty(globalThis, 'cancelAnimationFrame', {
        configurable: true,
        writable: true,
        value: (id: number) => {
            frames.delete(id);
        },
    });
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root?.unmount());
    mount.remove();
    for (const host of hosts) host.remove();
    for (const { property, descriptor } of original) {
        if (descriptor) Object.defineProperty(globalThis, property, descriptor);
        else Reflect.deleteProperty(globalThis, property);
    }
    if (viewport) Object.defineProperty(document.documentElement, 'clientWidth', viewport);
    else Reflect.deleteProperty(document.documentElement, 'clientWidth');
});

test('disabling an embed restores every native style and cancels its scheduled update', () => {
    const host = createHost();
    render(host);
    expect(styles(host)).toEqual({
        width: '900px',
        maxWidth: 'none',
        marginLeft: '-50px',
        marginRight: '0px',
    });
    act(() => window.dispatchEvent(new Event('resize')));
    expect(frames.size).toBe(1);
    render(host, false);
    expect(styles(host)).toEqual(before);
    expect(frames.size).toBe(0);
    expect(observers.every((observer) => observer.disconnect.mock.calls.length === 1)).toBe(true);
    act(() => window.dispatchEvent(new Event('resize')));
    expect(frames.size).toBe(0);
});

test('switching hosts restores the old native styles and keeps cleanup scoped to each host', () => {
    const oldHost = createHost();
    const newHost = createHost();
    newHost.style.width = '300px';
    render(oldHost);
    act(() => window.dispatchEvent(new Event('resize')));
    render(newHost);
    expect(styles(oldHost)).toEqual(before);
    expect(newHost.style.width).toBe('900px');
    expect(frames.size).toBe(0);
    act(() => root?.unmount());
    root = null;
    expect(styles(newHost)).toEqual({ ...before, width: '300px' });
    expect(styles(oldHost)).toEqual(before);
});
