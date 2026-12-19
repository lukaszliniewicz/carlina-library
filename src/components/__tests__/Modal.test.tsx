import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test } from '@jest/globals';
import Modal from '../Modal';
import {
    NotificationsProvider,
    useNotifications,
    type NotificationsContextValue,
} from '../../contexts/NotificationsContext';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

test.each(['open', 'closed-before-bubble'])(
    'Escape belongs to the native media frame when %s',
    (phase) => {
        const mount = document.createElement('div');
        const native = document.createElement('div');
        native.className = 'media-modal';
        const control = document.createElement('button');
        native.appendChild(control);
        document.body.append(mount, native);
        const root = createRoot(mount);
        let closed = 0;
        try {
            act(() =>
                root.render(
                    <Modal title="Author" isOpen onClose={() => closed++} trapFocus>
                        Author form
                    </Modal>,
                ),
            );
            document.body.classList.add('free-library-media-frame-open');
            if (phase === 'closed-before-bubble') {
                native.addEventListener(
                    'keydown',
                    () => document.body.classList.remove('free-library-media-frame-open'),
                    { once: true },
                );
            }
            const target = phase === 'open' ? document : control;
            act(() =>
                target.dispatchEvent(
                    new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, composed: true }),
                ),
            );
            expect(closed).toBe(0);
            document.body.classList.remove('free-library-media-frame-open');
            native.remove();
            act(() => document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' })));
            expect(closed).toBe(1);
        } finally {
            act(() => root.unmount());
            document.body.classList.remove('free-library-media-frame-open');
            mount.remove();
            native.remove();
        }
    },
);

test('the default modal traps Tab, inerts the page behind it, and keeps the backdrop out of tab order', () => {
    const pageControl = document.createElement('button');
    pageControl.textContent = 'Page control';
    const mount = document.createElement('div');
    document.body.append(pageControl, mount);
    const root = createRoot(mount);
    try {
        act(() =>
            root.render(
                <Modal title="Share" isOpen onClose={() => {}}>
                    <button type="button">First action</button>
                    <button type="button">Last action</button>
                </Modal>,
            ),
        );
        const host = Array.from(document.body.children).find(
            (element): element is HTMLElement =>
                element instanceof HTMLElement &&
                Boolean(element.shadowRoot?.querySelector('[role="dialog"]')),
        );
        if (!host?.shadowRoot) throw new Error('Modal portal did not mount.');
        const shadow = host.shadowRoot;
        const dialog = shadow.querySelector<HTMLElement>('[role="dialog"]')!;
        const controls = Array.from(dialog.querySelectorAll<HTMLButtonElement>('button'));
        expect(controls).toHaveLength(3);
        expect(pageControl.hasAttribute('inert')).toBe(true);

        const first = controls[0]!;
        const last = controls[controls.length - 1]!;
        last.focus();
        const forward = new KeyboardEvent('keydown', {
            key: 'Tab',
            bubbles: true,
            composed: true,
            cancelable: true,
        });
        act(() => last.dispatchEvent(forward));
        expect(forward.defaultPrevented).toBe(true);
        expect(shadow.activeElement).toBe(first);

        first.focus();
        const backward = new KeyboardEvent('keydown', {
            key: 'Tab',
            shiftKey: true,
            bubbles: true,
            composed: true,
            cancelable: true,
        });
        act(() => first.dispatchEvent(backward));
        expect(backward.defaultPrevented).toBe(true);
        expect(shadow.activeElement).toBe(last);

        const backdrop = shadow.querySelector<HTMLElement>('[data-modal-backdrop]')!;
        expect(backdrop.tabIndex).toBe(-1);

        act(() => root.unmount());
        expect(pageControl.hasAttribute('inert')).toBe(false);
    } finally {
        act(() => root.unmount());
        mount.remove();
        pageControl.remove();
    }
});

test('Modal traps focus and inerts the page when trapFocus is not passed', () => {
    const pageControl = document.createElement('button');
    pageControl.textContent = 'Page control';
    const mount = document.createElement('div');
    document.body.append(pageControl, mount);
    const root = createRoot(mount);
    try {
        act(() =>
            root.render(
                <Modal title="Citation" isOpen onClose={() => {}}>
                    <button type="button">Copy citation</button>
                </Modal>,
            ),
        );
        const host = Array.from(document.body.children).find(
            (element): element is HTMLElement =>
                element instanceof HTMLElement &&
                Boolean(element.shadowRoot?.querySelector('[role="dialog"]')),
        );
        if (!host?.shadowRoot) throw new Error('Modal portal did not mount.');
        const dialog = host.shadowRoot.querySelector<HTMLElement>('[role="dialog"]')!;
        expect(dialog.getAttribute('aria-modal')).toBe('true');
        expect(pageControl.hasAttribute('inert')).toBe(true);
        const controls = Array.from(dialog.querySelectorAll<HTMLButtonElement>('button'));
        const last = controls[controls.length - 1]!;
        last.focus();
        const tab = new KeyboardEvent('keydown', {
            key: 'Tab',
            bubbles: true,
            composed: true,
            cancelable: true,
        });
        act(() => last.dispatchEvent(tab));
        expect(tab.defaultPrevented).toBe(true);
        expect(host.shadowRoot.activeElement).toBe(controls[0]);
        act(() => root.unmount());
        expect(pageControl.hasAttribute('inert')).toBe(false);
    } finally {
        act(() => root.unmount());
        mount.remove();
        pageControl.remove();
    }
});

test('a requested return target takes focus when the opener is gone', () => {
    const trigger = document.createElement('button');
    trigger.textContent = 'Actions';
    const menuItem = document.createElement('button');
    menuItem.textContent = 'Share';
    const mount = document.createElement('div');
    document.body.append(trigger, menuItem, mount);
    const root = createRoot(mount);
    const returnFocus = { current: trigger };
    try {
        menuItem.focus();
        act(() =>
            root.render(
                <Modal title="Share" isOpen onClose={() => {}} returnFocus={returnFocus}>
                    Content
                </Modal>,
            ),
        );
        // The popover item that opened the dialog disappears with its menu.
        menuItem.remove();
        act(() =>
            root.render(
                <Modal title="Share" isOpen={false} onClose={() => {}} returnFocus={returnFocus}>
                    Content
                </Modal>,
            ),
        );
        expect(trigger.ownerDocument.activeElement).toBe(trigger);
    } finally {
        act(() => root.unmount());
        mount.remove();
        trigger.remove();
        menuItem.remove();
    }
});

test('a non-modal use can opt out of trapping and inerting the page', () => {
    const pageControl = document.createElement('button');
    pageControl.textContent = 'Page control';
    const mount = document.createElement('div');
    document.body.append(pageControl, mount);
    const root = createRoot(mount);
    try {
        act(() =>
            root.render(
                <Modal title="Panel" isOpen onClose={() => {}} trapFocus={false}>
                    <button type="button">Action</button>
                </Modal>,
            ),
        );
        const host = Array.from(document.body.children).find(
            (element): element is HTMLElement =>
                element instanceof HTMLElement &&
                Boolean(element.shadowRoot?.querySelector('[role="dialog"]')),
        );
        if (!host?.shadowRoot) throw new Error('Modal portal did not mount.');
        const shadow = host.shadowRoot;
        const actions = Array.from(
            shadow.querySelectorAll<HTMLButtonElement>('[role="dialog"] button'),
        );
        const action = actions[actions.length - 1]!;
        action.focus();
        const forward = new KeyboardEvent('keydown', {
            key: 'Tab',
            bubbles: true,
            composed: true,
            cancelable: true,
        });
        act(() => action.dispatchEvent(forward));
        expect(forward.defaultPrevented).toBe(false);
        expect(pageControl.hasAttribute('inert')).toBe(false);
    } finally {
        act(() => root.unmount());
        mount.remove();
        pageControl.remove();
    }
});

test('modal follows the visible fullscreen shadow root and returns to the body', () => {
    const app = document.createElement('div');
    document.body.appendChild(app);
    const shadow = app.attachShadow({ mode: 'open' });
    const mount = document.createElement('div');
    shadow.appendChild(mount);
    const root = createRoot(mount);
    const original = Object.getOwnPropertyDescriptor(document, 'fullscreenElement');
    let fullscreen: Element | null = app;
    Object.defineProperty(document, 'fullscreenElement', {
        configurable: true,
        get: () => fullscreen,
    });
    try {
        act(() =>
            root.render(
                <Modal title="Share" isOpen onClose={() => {}}>
                    Content
                </Modal>,
            ),
        );
        const portal = Array.from(shadow.children).find((element) => element.shadowRoot)!;
        expect(portal.shadowRoot?.querySelector('[role="dialog"]')?.textContent).toContain(
            'Content',
        );
        fullscreen = null;
        act(() => document.dispatchEvent(new Event('fullscreenchange')));
        expect(portal.parentNode).toBe(document.body);
        fullscreen = app;
        act(() => document.dispatchEvent(new Event('fullscreenchange')));
        expect(portal.parentNode).toBe(shadow);
        act(() => root.unmount());
        expect(portal.isConnected).toBe(false);
    } finally {
        if (original) Object.defineProperty(document, 'fullscreenElement', original);
        else Reflect.deleteProperty(document, 'fullscreenElement');
        app.remove();
    }
});

test('a confirm opened from inside the default modal stays usable, and the page stays inert behind the modal', async () => {
    const pageControl = document.createElement('button');
    pageControl.textContent = 'Page control';
    const mount = document.createElement('div');
    document.body.append(pageControl, mount);
    const root = createRoot(mount);
    let notifications: NotificationsContextValue | null = null;
    let closed = 0;
    const Probe = ({ open }: { open: boolean }) => {
        notifications = useNotifications();
        return (
            <Modal title="Share" isOpen={open} onClose={() => closed++}>
                <button type="button">Revoke secret link</button>
            </Modal>
        );
    };
    const inertAncestor = (start: Node | null): Element | null => {
        let node: Node | null = start;
        while (node) {
            if (node instanceof Element && node.hasAttribute('inert')) return node;
            const parent: Node | null = node.parentNode;
            node = parent instanceof ShadowRoot ? parent.host : parent;
        }
        return null;
    };
    try {
        act(() =>
            root.render(
                <NotificationsProvider>
                    <Probe open={false} />
                </NotificationsProvider>,
            ),
        );
        act(() =>
            root.render(
                <NotificationsProvider>
                    <Probe open />
                </NotificationsProvider>,
            ),
        );
        const host = document.body.querySelector<HTMLElement>(
            '[data-free-library-notifications="true"]',
        );
        expect(host).not.toBeNull();
        expect(host?.hasAttribute('inert')).toBe(false);
        expect(pageControl.hasAttribute('inert')).toBe(true);

        let answer: Promise<boolean> | null = null;
        act(() => {
            answer = notifications!.confirm({
                title: 'Revoke secret link?',
                message: 'The old link stops working.',
                confirmLabel: 'Revoke link',
            });
        });
        const confirmButton =
            Array.from(host?.shadowRoot?.querySelectorAll('button') ?? []).find(
                (button) => button.textContent === 'Revoke link',
            ) ?? null;
        expect(confirmButton).not.toBeNull();
        expect(inertAncestor(confirmButton)).toBeNull();

        await act(async () => {
            confirmButton!.click();
            await answer;
        });
        expect(pageControl.hasAttribute('inert')).toBe(true);
        expect(host?.hasAttribute('inert')).toBe(false);

        // Escape answers the confirm only; the modal behind it stays open.
        let cancelled: Promise<boolean> | null = null;
        act(() => {
            cancelled = notifications!.confirm({
                title: 'Rotate secret link?',
                message: 'The old link stops working.',
                confirmLabel: 'Rotate link',
            });
        });
        const panel = host?.shadowRoot?.querySelector<HTMLElement>(
            '[role="alertdialog"], [role="dialog"]',
        );
        expect(panel).not.toBeNull();
        await act(async () => {
            panel!.dispatchEvent(
                new KeyboardEvent('keydown', {
                    key: 'Escape',
                    bubbles: true,
                    composed: true,
                    cancelable: true,
                }),
            );
            await expect(cancelled).resolves.toBe(false);
        });
        expect(closed).toBe(0);
    } finally {
        act(() => root.unmount());
        mount.remove();
        pageControl.remove();
    }
});
