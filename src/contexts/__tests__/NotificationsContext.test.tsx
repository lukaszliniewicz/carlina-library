import { act } from 'react';
import { createRoot, Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import {
    NotificationsContextValue,
    NotificationsProvider,
    useNotifications,
} from '../NotificationsContext';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let roots: Root[] = [];

const renderProvider = () => {
    const mount = document.createElement('div');
    document.body.appendChild(mount);

    let notifications: NotificationsContextValue | null = null;
    const Probe = () => {
        notifications = useNotifications();
        return <button type="button">Open notification</button>;
    };

    const root = createRoot(mount);
    roots.push(root);
    act(() => {
        root.render(
            <NotificationsProvider>
                <Probe />
            </NotificationsProvider>,
        );
    });

    return {
        mount,
        get notifications() {
            if (!notifications) throw new Error('Notifications context did not mount.');
            return notifications;
        },
        get shadowRoot() {
            const host = document.body.querySelector<HTMLElement>(
                '[data-free-library-notifications="true"]',
            );
            if (!host?.shadowRoot) throw new Error('Notifications shadow root did not mount.');
            return host.shadowRoot;
        },
    };
};

beforeEach(() => {
    document.body.replaceChildren();
});

afterEach(() => {
    act(() => {
        roots.forEach((root) => root.unmount());
    });
    roots = [];
    document.body.replaceChildren();
});

describe('NotificationsProvider', () => {
    test('moves dialogs into a fullscreen shadow host and restores inert preimages', async () => {
        const view = renderProvider();
        const portal = view.shadowRoot.host;
        const fullscreen = document.createElement('div');
        const shadow = fullscreen.attachShadow({ mode: 'open' });
        shadow.appendChild(view.mount);
        document.body.appendChild(fullscreen);
        const retained = document.createElement('div');
        retained.inert = true;
        document.body.appendChild(retained);
        try {
            Object.defineProperty(document, 'fullscreenElement', {
                configurable: true,
                value: fullscreen,
            });
            act(() => document.dispatchEvent(new Event('fullscreenchange')));
            expect(portal.parentNode).toBe(shadow);
            let result!: Promise<boolean>;
            act(() => {
                result = view.notifications.confirm({
                    message: 'Discard draft?',
                    destructive: true,
                });
            });
            expect(fullscreen.inert).not.toBe(true);
            expect(view.mount.inert).toBe(true);
            Object.defineProperty(document, 'fullscreenElement', {
                configurable: true,
                value: null,
            });
            act(() => document.dispatchEvent(new Event('fullscreenchange')));
            expect(portal.parentNode).toBe(document.body);
            expect(view.mount.inert).not.toBe(true);
            expect(fullscreen.inert).toBe(true);
            const dialog = portal.shadowRoot?.querySelector<HTMLElement>('[role="alertdialog"]');
            expect(dialog).not.toBeNull();
            await act(async () => {
                dialog?.dispatchEvent(
                    new KeyboardEvent('keydown', { bubbles: true, key: 'Escape' }),
                );
                await expect(result).resolves.toBe(false);
            });
            expect(fullscreen.inert).not.toBe(true);
            expect(retained.inert).toBe(true);
        } finally {
            Reflect.deleteProperty(document, 'fullscreenElement');
        }
    });
    test('renders dismissible toasts and announces their severity', () => {
        const view = renderProvider();

        act(() => view.notifications.notify('Saved successfully', { kind: 'success' }));
        expect(view.shadowRoot.querySelector('[role="status"]')?.textContent).toBe(
            'Saved successfully',
        );
        expect(view.shadowRoot.querySelector('[role="region"]')?.textContent).toContain(
            'Saved successfully',
        );

        act(() => view.notifications.notify('Saving failed', { kind: 'error' }));
        expect(view.shadowRoot.querySelector('[role="alert"]')?.textContent).toBe('Saving failed');

        const dismissButtons = view.shadowRoot.querySelectorAll<HTMLButtonElement>(
            'button[aria-label="Dismiss notification"]',
        );
        expect(dismissButtons).toHaveLength(2);
        act(() => dismissButtons[0]?.click());
        expect(view.shadowRoot.querySelector('[role="region"]')?.textContent).not.toContain(
            'Saved successfully',
        );
        expect(view.shadowRoot.querySelector('[role="status"]')?.textContent).toBe(
            'Saved successfully',
        );
    });

    test('makes destructive confirmations modal, fail-safe, and focus restoring', async () => {
        const view = renderProvider();
        const opener = view.mount.querySelector<HTMLButtonElement>('button');
        opener?.focus();

        let result!: Promise<boolean>;
        act(() => {
            result = view.notifications.confirm({
                title: 'Delete item?',
                message: 'This cannot be undone.',
                destructive: true,
            });
        });

        const dialog = view.shadowRoot.querySelector<HTMLElement>('[role="alertdialog"]');
        expect(dialog).not.toBeNull();
        expect(view.mount.hasAttribute('inert')).toBe(true);
        expect(view.shadowRoot.activeElement?.textContent).toBe('Cancel');

        await act(async () => {
            dialog?.dispatchEvent(new KeyboardEvent('keydown', { bubbles: true, key: 'Escape' }));
            await expect(result).resolves.toBe(false);
        });

        expect(view.mount.hasAttribute('inert')).toBe(false);
        expect(opener?.ownerDocument.activeElement).toBe(opener);
    });

    test('keeps prompt cancellation distinct from an accepted empty value', async () => {
        const view = renderProvider();

        let accepted!: Promise<string | null>;
        act(() => {
            accepted = view.notifications.prompt({ label: 'URL' });
        });
        const applyButton = Array.from(
            view.shadowRoot.querySelectorAll<HTMLButtonElement>('button'),
        ).find((button) => button.textContent === 'Save');
        await act(async () => {
            applyButton?.click();
            await expect(accepted).resolves.toBe('');
        });

        let cancelled!: Promise<string | null>;
        act(() => {
            cancelled = view.notifications.prompt({
                label: 'URL',
                defaultValue: 'https://example.test',
            });
        });
        const promptDialog = view.shadowRoot.querySelector<HTMLElement>('[role="dialog"]');
        await act(async () => {
            promptDialog?.dispatchEvent(
                new KeyboardEvent('keydown', { bubbles: true, key: 'Escape' }),
            );
            await expect(cancelled).resolves.toBeNull();
        });
    });

    test('typing into a prompt keeps every typed character', async () => {
        const view = renderProvider();
        let accepted!: Promise<string | null>;
        act(() => {
            accepted = view.notifications.prompt({ label: 'URL' });
        });
        const input = view.shadowRoot.querySelector<HTMLInputElement>('input[type="text"]');
        if (!input) throw new Error('Prompt input did not mount.');
        const typeCharacter = (character: string) => {
            const start = input.selectionStart ?? input.value.length;
            const end = input.selectionEnd ?? start;
            const value = `${input.value.slice(0, start)}${character}${input.value.slice(end)}`;
            Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(
                input,
                value,
            );
            input.setSelectionRange(start + 1, start + 1);
            act(() => {
                input.dispatchEvent(new Event('input', { bubbles: true }));
            });
        };
        ['h', 't', 't', 'p', 's'].forEach(typeCharacter);
        expect(input.value).toBe('https');
        const applyButton = Array.from(
            view.shadowRoot.querySelectorAll<HTMLButtonElement>('button'),
        ).find((button) => button.textContent === 'Save');
        await act(async () => {
            applyButton?.click();
            await expect(accepted).resolves.toBe('https');
        });
    });

    test('defaults success and info toasts to auto-dismiss, keeps errors, and pauses while hovered or focused', () => {
        jest.useFakeTimers();
        try {
            const view = renderProvider();
            act(() => {
                view.notifications.notify('Saved successfully', { kind: 'success' });
                view.notifications.notify('An update is ready', { kind: 'info' });
                view.notifications.notify('Saving failed', { kind: 'error' });
            });
            const region = view.shadowRoot.querySelector<HTMLElement>('[role="region"]')!;
            const toastFor = (text: string) =>
                Array.from(region.children).find((entry) =>
                    entry.textContent?.includes(text),
                ) as HTMLElement;
            act(() => jest.advanceTimersByTime(5999));
            expect(region.textContent).toContain('Saved successfully');
            expect(region.textContent).toContain('An update is ready');
            expect(region.textContent).toContain('Saving failed');
            act(() => jest.advanceTimersByTime(1));
            expect(region.textContent).not.toContain('Saved successfully');
            expect(region.textContent).not.toContain('An update is ready');
            expect(region.textContent).toContain('Saving failed');

            act(() => view.notifications.notify('Focused toast', { kind: 'success' }));
            const focusedDismiss =
                toastFor('Focused toast').querySelector<HTMLButtonElement>('button')!;
            act(() => jest.advanceTimersByTime(3000));
            act(() => focusedDismiss.dispatchEvent(new FocusEvent('focusin', { bubbles: true })));
            act(() => jest.advanceTimersByTime(5000));
            expect(region.textContent).toContain('Focused toast');
            act(() =>
                focusedDismiss.dispatchEvent(
                    new FocusEvent('focusout', { bubbles: true, relatedTarget: document.body }),
                ),
            );
            act(() => jest.advanceTimersByTime(2999));
            expect(region.textContent).toContain('Focused toast');
            act(() => jest.advanceTimersByTime(1));
            expect(region.textContent).not.toContain('Focused toast');

            act(() => view.notifications.notify('Hovered toast', { kind: 'info' }));
            const hovered = toastFor('Hovered toast');
            act(() => jest.advanceTimersByTime(3000));
            act(() =>
                hovered.dispatchEvent(
                    new MouseEvent('mouseover', { bubbles: true, relatedTarget: document.body }),
                ),
            );
            act(() => jest.advanceTimersByTime(5000));
            expect(region.textContent).toContain('Hovered toast');
            act(() =>
                hovered.dispatchEvent(
                    new MouseEvent('mouseout', { bubbles: true, relatedTarget: document.body }),
                ),
            );
            act(() => jest.advanceTimersByTime(2999));
            expect(region.textContent).toContain('Hovered toast');
            act(() => jest.advanceTimersByTime(1));
            expect(region.textContent).not.toContain('Hovered toast');
        } finally {
            jest.useRealTimers();
        }
    });

    test('permits only one dialog across independently mounted application roots', async () => {
        const first = renderProvider();
        const second = renderProvider();

        let pending!: Promise<boolean>;
        act(() => {
            pending = first.notifications.confirm({ message: 'First action' });
        });
        await expect(second.notifications.confirm({ message: 'Second action' })).resolves.toBe(
            false,
        );

        const cancel = Array.from(
            first.shadowRoot.querySelectorAll<HTMLButtonElement>('button'),
        ).find((button) => button.textContent === 'Cancel');
        await act(async () => {
            cancel?.click();
            await expect(pending).resolves.toBe(false);
        });
    });
});
