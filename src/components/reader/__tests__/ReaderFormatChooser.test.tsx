import type { ActionReadingCopy } from '../../item-view/itemActionFiles';
import { act, useState } from 'react';
import { createRoot, Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import ReaderFormatChooser from '../ReaderFormatChooser';

jest.mock('react-router-dom', () => ({
    Link: ({ to, children, ...props }: any) => (
        <a href={to} {...props}>
            {children}
        </a>
    ),
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const copy = (overrides: Partial<ActionReadingCopy> = {}): ActionReadingCopy => ({
    id: 41,
    format: 'PDF',
    variant_label: '',
    language_code: '',
    language_label: '',
    is_primary: false,
    machine: null,
    ...overrides,
});

let roots: Root[] = [];

beforeEach(() => {
    document.body.replaceChildren();
});

afterEach(() => {
    act(() => roots.forEach((root) => root.unmount()));
    roots = [];
    document.body.replaceChildren();
});

describe('ReaderFormatChooser', () => {
    test('offers every readable file by format name and closes with Escape', () => {
        const mount = document.createElement('div');
        document.body.appendChild(mount);
        const onClose = jest.fn();
        const root = createRoot(mount);
        roots.push(root);

        act(() => {
            root.render(
                <ReaderFormatChooser
                    isOpen
                    onClose={onClose}
                    itemTitle="Two-format book"
                    files={[
                        copy({ is_primary: true }),
                        copy({ id: 42, format: 'EPUB', is_primary: true }),
                    ]}
                    getReaderPath={(file) => `/reader/${file.id}`}
                />,
            );
        });

        const modalHost = Array.from(document.body.children).find(
            (element) => element !== mount && (element as HTMLElement).shadowRoot,
        ) as HTMLElement | undefined;
        const shadow = modalHost?.shadowRoot;
        expect(shadow?.querySelector('[role="dialog"]')?.getAttribute('aria-label')).toContain(
            'Two-format book',
        );
        // The dialog title already says "read"; each choice names only its format, so the
        // label and the Primary badge stay on one line in every language.
        const labels = Array.from(shadow?.querySelectorAll('a') || []).map((link) =>
            link.querySelector('.text-base')?.textContent?.trim(),
        );
        expect(labels).toEqual(['PDF', 'EPUB']);
        // One file per format: every choice is its format's primary, so no badge.
        expect(shadow?.textContent).not.toContain('Primary');
        expect(shadow?.textContent).toContain('saved separately');

        act(() => document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' })));
        expect(onClose).toHaveBeenCalledTimes(1);
    });

    test('marks the primary copy only when a format has more than one', () => {
        const mount = document.createElement('div');
        document.body.appendChild(mount);
        const root = createRoot(mount);
        roots.push(root);

        act(() => {
            root.render(
                <ReaderFormatChooser
                    isOpen
                    onClose={() => {}}
                    files={[
                        copy({ is_primary: true }),
                        copy({ id: 42, format: 'EPUB', is_primary: true }),
                        copy({ id: 43, format: 'EPUB', variant_label: 'Large print edition' }),
                    ]}
                    getReaderPath={(file) => `/reader/${file.id}`}
                />,
            );
        });

        const modalHost = Array.from(document.body.children).find(
            (element) => element !== mount && (element as HTMLElement).shadowRoot,
        ) as HTMLElement | undefined;
        const badges = Array.from(modalHost?.shadowRoot?.querySelectorAll('a') || []).map((link) =>
            (link.textContent || '').includes('Primary'),
        );
        expect(badges).toEqual([false, true, false]);
    });

    test('hides technical role names from reader details while keeping real variant names', () => {
        const mount = document.createElement('div');
        document.body.appendChild(mount);
        const root = createRoot(mount);
        roots.push(root);

        act(() => {
            root.render(
                <ReaderFormatChooser
                    isOpen
                    onClose={() => {}}
                    files={[
                        copy({ id: 43 }),
                        copy({ id: 44, format: 'EPUB', variant_label: 'Large print edition' }),
                    ]}
                    getReaderPath={(file) => `/reader/${file.id}`}
                />,
            );
        });

        const modalHost = Array.from(document.body.children).find(
            (element) => element !== mount && (element as HTMLElement).shadowRoot,
        ) as HTMLElement | undefined;
        const shadow = modalHost?.shadowRoot;
        expect(shadow?.textContent).not.toMatch(/(^|·\s*)main(\s*·|$)/i);
        expect(shadow?.textContent).not.toContain('large-print.epub');
        expect(shadow?.textContent).toContain('Large print edition');
    });

    test('returns focus to a Read button inside the application shadow root', () => {
        const appHost = document.createElement('div');
        const appShadow = appHost.attachShadow({ mode: 'open' });
        const opener = document.createElement('button');
        opener.textContent = 'Read';
        const mount = document.createElement('div');
        appShadow.append(opener, mount);
        document.body.appendChild(appHost);
        opener.focus();

        const Harness = () => {
            const [isOpen, setIsOpen] = useState(true);
            return (
                <ReaderFormatChooser
                    isOpen={isOpen}
                    onClose={() => setIsOpen(false)}
                    files={[copy(), copy({ id: 42, format: 'EPUB' })]}
                    getReaderPath={(file) => `/reader/${file.id}`}
                />
            );
        };

        const root = createRoot(mount);
        roots.push(root);
        act(() => root.render(<Harness />));
        act(() => document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' })));

        expect(appShadow.activeElement).toBe(opener);
    });
});
