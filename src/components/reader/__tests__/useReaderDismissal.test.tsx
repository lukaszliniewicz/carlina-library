import { act, useRef } from 'react';
import { createRoot } from 'react-dom/client';
import { describe, expect, jest, test } from '@jest/globals';
import type { ReactNode } from 'react';
import { useReaderDetailsDismissal, useReaderDismissal } from '../useReaderDismissal';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const pointerdown = () => new Event('pointerdown', { bubbles: true, cancelable: true });

const escapeKey = () =>
    new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true });

const mount = (node: ReactNode) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    act(() => root.render(node));
    return { host, root };
};

const unmount = (host: HTMLElement, root: ReturnType<typeof createRoot>) => {
    act(() => root.unmount());
    host.remove();
};

const flushMicrotasks = async () => {
    await act(async () => {
        await new Promise((resolve) => setTimeout(resolve, 0));
    });
};

type MutableRef<T> = { current: T | null };

const LayerHarness = ({
    onDismiss,
    enabled = true,
    extraRef,
    rootRef,
    restoreRef,
}: {
    onDismiss: () => void;
    enabled?: boolean;
    extraRef?: MutableRef<HTMLElement>;
    rootRef?: MutableRef<HTMLDivElement>;
    restoreRef?: MutableRef<HTMLElement>;
}) => {
    const layer = useRef<HTMLDivElement>(null);
    useReaderDismissal(layer, onDismiss, enabled, {
        ...(extraRef ? { extraRefs: [extraRef] } : {}),
        ...(rootRef ? { rootRef } : {}),
        ...(restoreRef ? { restoreFocusTo: restoreRef } : {}),
    });
    const bindExtra = (node: HTMLButtonElement | null) => {
        if (extraRef) extraRef.current = node;
    };
    const bindRestore = (node: HTMLButtonElement | null) => {
        if (restoreRef) restoreRef.current = node;
    };
    return (
        <div ref={rootRef}>
            <div ref={layer}>
                <button type="button">Inside</button>
                <input aria-label="Inside input" />
            </div>
            {extraRef ? (
                <button type="button" ref={bindExtra}>
                    Extra
                </button>
            ) : null}
            {restoreRef ? (
                <button type="button" ref={bindRestore}>
                    Restore
                </button>
            ) : null}
        </div>
    );
};

const IframeHarness = ({
    onDismiss,
    withRoot = true,
}: {
    onDismiss: () => void;
    withRoot?: boolean;
}) => {
    const layer = useRef<HTMLDivElement>(null);
    const root = useRef<HTMLDivElement>(null);
    useReaderDismissal(layer, onDismiss, true, withRoot ? { rootRef: root } : undefined);
    return (
        <div ref={withRoot ? root : undefined}>
            <div ref={layer}>
                <button type="button">Inside</button>
            </div>
            <iframe title="book" src="about:blank" />
        </div>
    );
};

describe('useReaderDismissal', () => {
    test('ignores pointerdown inside the layer, including inputs and buttons', () => {
        const onDismiss = jest.fn();
        const { host, root } = mount(<LayerHarness onDismiss={onDismiss} />);
        act(() => {
            host.querySelector('button')!.dispatchEvent(pointerdown());
            host.querySelector('input')!.dispatchEvent(pointerdown());
        });
        expect(onDismiss).not.toHaveBeenCalled();
        unmount(host, root);
    });

    test('dismisses on pointerdown outside without touching propagation or defaults', () => {
        const onDismiss = jest.fn();
        const { host, root } = mount(<LayerHarness onDismiss={onDismiss} />);
        let observed: Event | null = null;
        const witness = (event: Event) => {
            observed = event;
        };
        document.addEventListener('pointerdown', witness);
        const event = pointerdown();
        act(() => document.body.dispatchEvent(event));
        document.removeEventListener('pointerdown', witness);
        expect(onDismiss).toHaveBeenCalledTimes(1);
        expect(event.defaultPrevented).toBe(false);
        expect(observed).toBe(event);
        unmount(host, root);
    });

    test('capture reaches outside pointers even when content stops propagation', () => {
        const onDismiss = jest.fn();
        const { host, root } = mount(<LayerHarness onDismiss={onDismiss} />);
        const interceptor = document.createElement('div');
        const outsider = document.createElement('button');
        outsider.textContent = 'Outside';
        interceptor.appendChild(outsider);
        document.body.appendChild(interceptor);
        interceptor.addEventListener('pointerdown', (event) => event.stopPropagation());
        act(() => outsider.dispatchEvent(pointerdown()));
        expect(onDismiss).toHaveBeenCalledTimes(1);
        interceptor.remove();
        unmount(host, root);
    });

    test('resolves Shadow DOM retargeting through composedPath', () => {
        const onDismiss = jest.fn();
        const { host, root } = mount(<LayerHarness onDismiss={onDismiss} />);
        const layer = host.firstElementChild!.firstElementChild!;
        const inside = host.querySelector('button')!;
        const outsider = document.createElement('button');
        document.body.appendChild(outsider);
        // Retargeted target (the shadow host) with a path that stays inside.
        const retargeted = pointerdown();
        Object.defineProperty(retargeted, 'composedPath', {
            value: () => [inside, layer, host],
        });
        act(() => outsider.dispatchEvent(retargeted));
        expect(onDismiss).not.toHaveBeenCalled();
        // Genuinely outside path dismisses even when the target looks familiar.
        const outsidePath = pointerdown();
        Object.defineProperty(outsidePath, 'composedPath', {
            value: () => [outsider, document.body],
        });
        act(() => inside.dispatchEvent(outsidePath));
        expect(onDismiss).toHaveBeenCalledTimes(1);
        outsider.remove();
        unmount(host, root);
    });

    test('honours extra refs as inside', () => {
        const onDismiss = jest.fn();
        const extraRef: MutableRef<HTMLElement> = { current: null };
        const { host, root } = mount(<LayerHarness onDismiss={onDismiss} extraRef={extraRef} />);
        const extra = Array.from(host.querySelectorAll('button')).find(
            (button) => button.textContent === 'Extra',
        )!;
        act(() => extra.dispatchEvent(pointerdown()));
        expect(onDismiss).not.toHaveBeenCalled();
        unmount(host, root);
    });

    test('handled Escape prevents default and stops propagation as the single path', () => {
        const onDismiss = jest.fn();
        const { host, root } = mount(<LayerHarness onDismiss={onDismiss} />);
        const inside = host.querySelector('button')!;
        inside.focus();
        let bubbled = false;
        const witness = () => {
            bubbled = true;
        };
        document.addEventListener('keydown', witness);
        const event = escapeKey();
        act(() => inside.dispatchEvent(event));
        document.removeEventListener('keydown', witness);
        expect(onDismiss).toHaveBeenCalledTimes(1);
        expect(event.defaultPrevented).toBe(true);
        expect(bubbled).toBe(false);
        unmount(host, root);
    });

    test('ignores Escape with focus outside the layer', () => {
        const onDismiss = jest.fn();
        const { host, root } = mount(<LayerHarness onDismiss={onDismiss} />);
        (host.ownerDocument.activeElement as HTMLElement | null)?.blur?.();
        const event = escapeKey();
        act(() => document.body.dispatchEvent(event));
        expect(onDismiss).not.toHaveBeenCalled();
        expect(event.defaultPrevented).toBe(false);
        unmount(host, root);
    });

    test('ignores Escape during IME composition and already-handled keys', () => {
        const onDismiss = jest.fn();
        const { host, root } = mount(<LayerHarness onDismiss={onDismiss} />);
        const inside = host.querySelector('button')!;
        inside.focus();
        const composing = new KeyboardEvent('keydown', {
            key: 'Escape',
            bubbles: true,
            cancelable: true,
        });
        Object.defineProperty(composing, 'isComposing', { value: true });
        const prevented = new KeyboardEvent('keydown', {
            key: 'Escape',
            bubbles: true,
            cancelable: true,
        });
        prevented.preventDefault();
        act(() => {
            inside.dispatchEvent(composing);
            inside.dispatchEvent(prevented);
        });
        expect(onDismiss).not.toHaveBeenCalled();
        unmount(host, root);
    });

    test('restores focus to restoreFocusTo after an Escape dismissal', () => {
        const onDismiss = jest.fn();
        const restoreRef: MutableRef<HTMLElement> = { current: null };
        const { host, root } = mount(
            <LayerHarness onDismiss={onDismiss} restoreRef={restoreRef} />,
        );
        const inside = host.querySelector('button')!;
        const restore = Array.from(host.querySelectorAll('button')).find(
            (button) => button.textContent === 'Restore',
        )!;
        inside.focus();
        act(() => inside.dispatchEvent(escapeKey()));
        expect(onDismiss).toHaveBeenCalledTimes(1);
        expect(host.ownerDocument.activeElement).toBe(restore);
        unmount(host, root);
    });

    test('dismisses on pointerdown inside a same-origin iframe', () => {
        const onDismiss = jest.fn();
        const { host, root } = mount(<IframeHarness onDismiss={onDismiss} />);
        const frame = host.querySelector('iframe')!;
        const inner = frame.contentDocument;
        expect(inner).not.toBeNull();
        act(() => inner!.dispatchEvent(pointerdown()));
        expect(onDismiss).toHaveBeenCalledTimes(1);
        unmount(host, root);
    });

    test('dismisses on Escape inside a same-origin iframe only with a reader root', () => {
        const withRootDismiss = jest.fn();
        const withRoot = mount(<IframeHarness onDismiss={withRootDismiss} withRoot />);
        act(() =>
            withRoot.host.querySelector('iframe')!.contentDocument!.body.dispatchEvent(escapeKey()),
        );
        expect(withRootDismiss).toHaveBeenCalledTimes(1);
        unmount(withRoot.host, withRoot.root);

        // Without rootRef the iframe cannot be proven inside the reader, so
        // Escape stays conservative while outside pointers still dismiss.
        const withoutRootDismiss = jest.fn();
        const withoutRoot = mount(
            <IframeHarness onDismiss={withoutRootDismiss} withRoot={false} />,
        );
        const frame = withoutRoot.host.querySelector('iframe')!;
        act(() => frame.contentDocument!.body.dispatchEvent(escapeKey()));
        expect(withoutRootDismiss).not.toHaveBeenCalled();
        act(() => frame.contentDocument!.dispatchEvent(pointerdown()));
        expect(withoutRootDismiss).toHaveBeenCalledTimes(1);
        unmount(withoutRoot.host, withoutRoot.root);
    });

    test('detaches removed iframe documents instead of accumulating them', async () => {
        const onDismiss = jest.fn();
        const { host, root } = mount(<IframeHarness onDismiss={onDismiss} />);
        const frame = host.querySelector('iframe')!;
        const inner = frame.contentDocument!;
        frame.remove();
        await flushMicrotasks();
        act(() => inner.dispatchEvent(pointerdown()));
        expect(onDismiss).not.toHaveBeenCalled();
        act(() => document.body.dispatchEvent(pointerdown()));
        expect(onDismiss).toHaveBeenCalledTimes(1);
        unmount(host, root);
    });

    test('survives cross-origin iframes added while enabled', async () => {
        const onDismiss = jest.fn();
        const { host, root } = mount(<IframeHarness onDismiss={onDismiss} />);
        const blocked = document.createElement('iframe');
        blocked.title = 'blocked';
        Object.defineProperty(blocked, 'contentDocument', {
            configurable: true,
            get() {
                throw new Error('cross-origin blocked');
            },
        });
        await act(async () => {
            host.appendChild(blocked);
            await new Promise((resolve) => setTimeout(resolve, 0));
        });
        act(() => document.body.dispatchEvent(pointerdown()));
        expect(onDismiss).toHaveBeenCalledTimes(1);
        blocked.remove();
        unmount(host, root);
    });

    test('removes the load listener of a frame whose document is unreadable', async () => {
        const onDismiss = jest.fn();
        const { host, root } = mount(<IframeHarness onDismiss={onDismiss} />);
        const blocked = document.createElement('iframe');
        Object.defineProperty(blocked, 'contentDocument', { configurable: true, get: () => null });
        const add = jest.spyOn(blocked, 'addEventListener');
        const remove = jest.spyOn(blocked, 'removeEventListener');
        await act(async () => {
            // Inside the reader root, where the mutation observer looks.
            host.querySelector('div')!.appendChild(blocked);
            await new Promise((resolve) => setTimeout(resolve, 0));
        });
        expect(add.mock.calls.filter(([type]) => type === 'load')).toHaveLength(1);
        unmount(host, root);
        expect(remove.mock.calls.filter(([type]) => type === 'load')).toHaveLength(1);
        add.mockRestore();
        remove.mockRestore();
    });

    test('attaches nothing while disabled and detaches on unmount', async () => {
        const onDismiss = jest.fn();
        const observe = jest.fn();
        const disconnect = jest.fn();
        const original = window.MutationObserver;
        (window as unknown as { MutationObserver: unknown }).MutationObserver = jest.fn(() => ({
            observe,
            disconnect,
        }));
        try {
            const { host, root } = mount(<LayerHarness onDismiss={onDismiss} enabled={false} />);
            expect((window.MutationObserver as unknown as jest.Mock).mock.calls.length).toBe(0);
            act(() => document.body.dispatchEvent(pointerdown()));
            act(() => document.body.dispatchEvent(escapeKey()));
            expect(onDismiss).not.toHaveBeenCalled();
            unmount(host, root);
        } finally {
            window.MutationObserver = original;
        }
        const live = mount(<LayerHarness onDismiss={onDismiss} enabled />);
        act(() => document.body.dispatchEvent(pointerdown()));
        expect(onDismiss).toHaveBeenCalledTimes(1);
        unmount(live.host, live.root);
        // Queued observer work after cleanup must not crash or re-dismiss.
        await flushMicrotasks();
        act(() => document.body.dispatchEvent(pointerdown()));
        expect(onDismiss).toHaveBeenCalledTimes(1);
    });
});

const DetailsHarness = ({ enabled = true }: { enabled?: boolean }) => {
    const root = useRef<HTMLDivElement>(null);
    useReaderDetailsDismissal(root, enabled);
    return (
        <div ref={root}>
            <details open data-testid="menu-a">
                <summary>Menu A</summary>
                <button type="button">Action A</button>
            </details>
            <details open data-testid="menu-b">
                <summary>Menu B</summary>
                <button type="button">Action B</button>
            </details>
        </div>
    );
};

describe('useReaderDetailsDismissal', () => {
    test('closes every open details on outside pointerdown and keeps inside ones open', () => {
        const { host, root } = mount(<DetailsHarness />);
        const menus = Array.from(host.querySelectorAll('details'));
        act(() => host.querySelector('button')!.dispatchEvent(pointerdown()));
        expect(menus.every((menu) => menu.open)).toBe(true);
        act(() => document.body.dispatchEvent(pointerdown()));
        expect(menus.every((menu) => !menu.open)).toBe(true);
        unmount(host, root);
    });

    test('closes on Escape with focus inside and returns focus to the owning summary', () => {
        const { host, root } = mount(<DetailsHarness />);
        const first = host.querySelector('[data-testid="menu-a"]')!;
        const action = first.querySelector('button')!;
        const summary = first.querySelector('summary')!;
        action.focus();
        let bubbled = false;
        document.addEventListener('keydown', () => {
            bubbled = true;
        });
        const event = escapeKey();
        act(() => action.dispatchEvent(event));
        expect(event.defaultPrevented).toBe(true);
        expect(bubbled).toBe(false);
        expect(Array.from(host.querySelectorAll('details')).every((menu) => !menu.open)).toBe(true);
        expect(host.ownerDocument.activeElement).toBe(summary);
        unmount(host, root);
    });

    test('leaves disclosures alone: an outside press and Escape pass them by', () => {
        const Harness = () => {
            const root = useRef<HTMLDivElement>(null);
            useReaderDetailsDismissal(root);
            return (
                <div ref={root}>
                    <details open data-reader-disclosure="" data-testid="sections">
                        <summary>Subsections</summary>
                        <button type="button">Section</button>
                    </details>
                </div>
            );
        };
        const { host, root } = mount(<Harness />);
        const sections = host.querySelector('details')!;
        act(() => document.body.dispatchEvent(pointerdown()));
        expect(sections.open).toBe(true);
        const inside = host.querySelector('button')!;
        inside.focus();
        const event = escapeKey();
        act(() => inside.dispatchEvent(event));
        // Not handled here, so the Display or More panel's own Escape still gets it.
        expect(event.defaultPrevented).toBe(false);
        expect(sections.open).toBe(true);
        unmount(host, root);
    });

    test('ignores Escape with focus outside the reader root', () => {
        const { host, root } = mount(<DetailsHarness />);
        (host.ownerDocument.activeElement as HTMLElement | null)?.blur?.();
        const event = escapeKey();
        act(() => document.body.dispatchEvent(event));
        expect(event.defaultPrevented).toBe(false);
        expect(Array.from(host.querySelectorAll('details')).every((menu) => menu.open)).toBe(true);
        unmount(host, root);
    });

    test('does nothing while disabled', () => {
        const { host, root } = mount(<DetailsHarness enabled={false} />);
        act(() => document.body.dispatchEvent(pointerdown()));
        expect(Array.from(host.querySelectorAll('details')).every((menu) => menu.open)).toBe(true);
        unmount(host, root);
    });
});
