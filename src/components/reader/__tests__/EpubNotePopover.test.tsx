import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { describe, expect, jest, test } from '@jest/globals';
import { EpubNotePopover } from '../EpubNotePopover';
import type { EpubNoteState } from '../epubNotes';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

describe('EPUB note dialog', () => {
    test('focus lands on the container, Escape and navigation work, and the opener is restored', () => {
        const opener = document.createElement('a');
        opener.href = '#note';
        document.body.appendChild(opener);
        const host = document.createElement('div');
        document.body.appendChild(host);
        const root = createRoot(host);
        const close = jest.fn(),
            navigate = jest.fn();
        const note: EpubNoteState = {
            label: '1',
            status: 'ready',
            target: 'notes.xhtml#n1',
            opener,
            truncated: false,
            content: [
                { tag: 'p', children: ['A ', { tag: 'em', children: ['useful'] }, ' note.'] },
            ],
        };
        act(() =>
            root.render(<EpubNotePopover note={note} onClose={close} onNavigate={navigate} />),
        );
        const dialog = host.querySelector('[role="dialog"]')!;
        const closeButton = host.querySelector<HTMLButtonElement>('[aria-label="Close"]')!;
        const openButton = Array.from(dialog.querySelectorAll('button')).find(
            (button) => button.textContent === 'Go to the note in the book',
        )!;
        expect(dialog.textContent).toContain('Note 1');
        expect(host.ownerDocument.activeElement).toBe(dialog);
        expect(dialog.querySelector('em')?.textContent).toBe('useful');
        act(() =>
            closeButton.dispatchEvent(
                new KeyboardEvent('keydown', {
                    key: 'Tab',
                    shiftKey: true,
                    bubbles: true,
                    cancelable: true,
                }),
            ),
        );
        // The popover is not modal on wide screens: Tab is not trapped.
        expect(close).not.toHaveBeenCalled();
        act(() =>
            closeButton.dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }),
            ),
        );
        expect(close).toHaveBeenCalledTimes(1);
        act(() => openButton.click());
        expect(navigate).toHaveBeenCalledWith('notes.xhtml#n1');
        act(() => root.unmount());
        expect(host.ownerDocument.activeElement).toBe(opener);
        host.remove();
        opener.remove();
    });
    test('failed unsafe targets have no navigation action and remain dismissible', () => {
        const opener = document.createElement('a');
        const host = document.createElement('div');
        document.body.appendChild(host);
        const root = createRoot(host);
        const close = jest.fn();
        act(() =>
            root.render(
                <EpubNotePopover
                    note={{
                        label: 'Broken',
                        status: 'error',
                        target: null,
                        opener,
                        truncated: false,
                        content: [],
                    }}
                    onClose={close}
                    onNavigate={jest.fn()}
                />,
            ),
        );
        expect(host.textContent).toContain('Your reading position has not changed');
        expect(host.textContent).not.toContain('Go to the note in the book');
        act(() => host.querySelector<HTMLButtonElement>('[aria-label="Close"]')!.click());
        expect(close).toHaveBeenCalledTimes(1);
        act(() => root.unmount());
        host.remove();
    });
    test('outside pointer dismisses while inside activity and links keep working', () => {
        const opener = document.createElement('a');
        opener.href = '#note';
        document.body.appendChild(opener);
        const host = document.createElement('div');
        document.body.appendChild(host);
        const root = createRoot(host);
        const close = jest.fn();
        const note: EpubNoteState = {
            label: '2',
            status: 'ready',
            target: null,
            opener,
            truncated: false,
            content: [
                {
                    tag: 'p',
                    children: [
                        'See ',
                        { tag: 'a', href: 'https://example.com/note', children: ['external'] },
                        ' for more.',
                    ],
                },
            ],
        };
        act(() =>
            root.render(<EpubNotePopover note={note} onClose={close} onNavigate={jest.fn()} />),
        );
        const dialog = host.querySelector('[role="dialog"]')!;
        const link = dialog.querySelector('a')!;
        expect(link.getAttribute('href')).toBe('https://example.com/note');
        expect(link.getAttribute('target')).toBe('_blank');
        act(() => {
            dialog.dispatchEvent(new Event('pointerdown', { bubbles: true, cancelable: true }));
            link.dispatchEvent(new Event('pointerdown', { bubbles: true, cancelable: true }));
        });
        expect(close).not.toHaveBeenCalled();
        act(() =>
            document.body.dispatchEvent(
                new Event('pointerdown', { bubbles: true, cancelable: true }),
            ),
        );
        expect(close).toHaveBeenCalledTimes(1);
        act(() => root.unmount());
        host.remove();
        opener.remove();
    });
    test('document-level Escape with focus inside the note dismisses once', () => {
        const opener = document.createElement('a');
        opener.href = '#note';
        document.body.appendChild(opener);
        const host = document.createElement('div');
        document.body.appendChild(host);
        const root = createRoot(host);
        const close = jest.fn();
        const note: EpubNoteState = {
            label: '3',
            status: 'ready',
            target: null,
            opener,
            truncated: false,
            content: [{ tag: 'p', children: ['Escape me.'] }],
        };
        act(() =>
            root.render(<EpubNotePopover note={note} onClose={close} onNavigate={jest.fn()} />),
        );
        const dialog = host.querySelector('[role="dialog"]')!;
        expect(host.ownerDocument.activeElement).toBe(dialog);
        const event = new KeyboardEvent('keydown', {
            key: 'Escape',
            bubbles: true,
            cancelable: true,
        });
        act(() => dialog.dispatchEvent(event));
        expect(event.defaultPrevented).toBe(true);
        expect(close).toHaveBeenCalledTimes(1);
        act(() => root.unmount());
        host.remove();
        opener.remove();
    });
});
