import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { ReaderToast, type ReaderToastMessage } from '../../ui/ReaderToast';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
let root: Root;
let host: HTMLDivElement;

beforeEach(() => {
    jest.useFakeTimers();
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    jest.useRealTimers();
});

const show = (
    toast: ReaderToastMessage | null,
    onDismiss = jest.fn(),
    position: 'phone' | 'floating' | 'plain' = 'plain',
) => {
    act(() => root.render(<ReaderToast toast={toast} position={position} onDismiss={onDismiss} />));
    return onDismiss;
};
const card = () => host.querySelector('[data-reader-toast]') as HTMLElement;
const advance = (ms: number) => act(() => void jest.advanceTimersByTime(ms));
const pointer = (type: 'pointerover' | 'pointerout') =>
    act(() => {
        // React derives pointerenter and pointerleave from over and out events.
        card().dispatchEvent(
            new MouseEvent(type, {
                bubbles: true,
                relatedTarget: type === 'pointerout' ? document.body : null,
            }),
        );
    });

test('dismisses after eight seconds, not before', () => {
    const onDismiss = show({ id: 1, message: 'Note deleted' });
    expect(card().textContent).toContain('Note deleted');
    advance(7999);
    expect(onDismiss).not.toHaveBeenCalled();
    advance(1);
    expect(onDismiss).toHaveBeenCalledTimes(1);
});

test('the pointer holds it, and leaving restarts the full eight seconds', () => {
    const onDismiss = show({ id: 1, message: 'Held' });
    advance(5000);
    pointer('pointerover');
    advance(60000);
    expect(onDismiss).not.toHaveBeenCalled();
    pointer('pointerout');
    advance(7999);
    expect(onDismiss).not.toHaveBeenCalled();
    advance(1);
    expect(onDismiss).toHaveBeenCalledTimes(1);
});

test('focus inside holds it, and moving focus out restarts the timer', () => {
    const onDismiss = show({
        id: 1,
        message: 'Focused',
        actions: [{ label: 'Undo', onClick: jest.fn() }],
    });
    const undo = host.querySelector('button') as HTMLButtonElement;
    act(() => undo.focus());
    advance(30000);
    expect(onDismiss).not.toHaveBeenCalled();
    act(() => undo.blur());
    advance(7999);
    expect(onDismiss).not.toHaveBeenCalled();
    advance(1);
    expect(onDismiss).toHaveBeenCalledTimes(1);
});

test('a new toast id restarts the timer, the same id does not', () => {
    const onDismiss = jest.fn();
    show({ id: 1, message: 'First' }, onDismiss);
    advance(6000);
    show({ id: 1, message: 'First, reworded' }, onDismiss);
    advance(2000);
    expect(onDismiss).toHaveBeenCalledTimes(1);
    onDismiss.mockClear();
    show({ id: 2, message: 'Second' }, onDismiss);
    advance(6000);
    show({ id: 3, message: 'Second' }, onDismiss);
    advance(7999);
    expect(onDismiss).not.toHaveBeenCalled();
    advance(1);
    expect(onDismiss).toHaveBeenCalledTimes(1);
});

test('an action runs, then dismisses', () => {
    const order: string[] = [];
    const onDismiss = jest.fn(() => order.push('dismiss'));
    const onClick = jest.fn(() => order.push('action'));
    show({ id: 1, message: 'Deleted', actions: [{ label: 'Undo', onClick }] }, onDismiss);
    act(() => (host.querySelector('button') as HTMLButtonElement).click());
    expect(order).toEqual(['action', 'dismiss']);
});

test('the Dismiss button only dismisses', () => {
    const onClick = jest.fn();
    const onDismiss = show({ id: 1, message: 'Deleted', actions: [{ label: 'Undo', onClick }] });
    const dismiss = host.querySelector('button[aria-label="Dismiss"]') as HTMLButtonElement;
    act(() => dismiss.click());
    expect(onDismiss).toHaveBeenCalledTimes(1);
    expect(onClick).not.toHaveBeenCalled();
});

test('the live region stays mounted with no toast and no timer runs', () => {
    const onDismiss = show(null);
    const region = host.querySelector('[role="status"]');
    expect(region).not.toBeNull();
    expect(region?.getAttribute('aria-live')).toBe('polite');
    expect(card()).toBeNull();
    advance(20000);
    expect(onDismiss).not.toHaveBeenCalled();
    show({ id: 1, message: 'Later' }, onDismiss);
    expect(host.querySelector('[role="status"]')).toBe(region);
    expect(region?.textContent).toContain('Later');
    show(null, onDismiss);
    expect(host.querySelector('[role="status"]')).toBe(region);
});

test.each([
    ['phone', 'bottom-[calc(7.25rem+env(safe-area-inset-bottom))]'],
    ['floating', 'bottom-20'],
    ['plain', 'bottom-6'],
] as const)('position %s uses its own bottom offset', (position, expected) => {
    show(null, jest.fn(), position);
    const classes = host.querySelector('[role="status"]')?.className.split(' ') ?? [];
    expect(classes).toContain(expected);
    const others = ['bottom-20', 'bottom-6', 'bottom-[calc(7.25rem+env(safe-area-inset-bottom))]'];
    expect(classes.filter((name) => others.includes(name))).toEqual([expected]);
});

test('a toast that waits for an answer stays until it gets one', () => {
    const onDismiss = show({ id: 1, message: 'Offer', stays: true });
    advance(60000);
    expect(onDismiss).not.toHaveBeenCalled();
    expect(card()).not.toBeNull();
});
