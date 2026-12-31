import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { ReaderAnnotationPopover } from '../ReaderAnnotationPopover';
import { readerAnnotation } from '../__fixtures__/readerState';
import type { ReaderAnnotation } from '../readerAnnotations';

jest.mock('../readerNoteField');

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const onWriting = jest.fn<(writing: boolean) => void>();
let root: Root;
let host: HTMLDivElement;
beforeEach(() => {
    onWriting.mockReset();
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
    window.matchMedia = ((query: string) =>
        ({
            matches: false,
            media: query,
            onchange: null,
            addEventListener: jest.fn(),
            removeEventListener: jest.fn(),
            addListener: jest.fn(),
            removeListener: jest.fn(),
            dispatchEvent: jest.fn(),
        }) as unknown) as typeof window.matchMedia;
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

const setCompact = (matches: boolean) => {
    window.matchMedia = ((query: string) =>
        ({
            matches,
            media: query,
            onchange: null,
            addEventListener: jest.fn(),
            removeEventListener: jest.fn(),
            addListener: jest.fn(),
            removeListener: jest.fn(),
            dispatchEvent: jest.fn(),
        }) as unknown) as typeof window.matchMedia;
};

const typeInto = (textarea: HTMLTextAreaElement, value: string) => {
    const setter = Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype, 'value')?.set;
    setter?.call(textarea, value);
    textarea.dispatchEvent(new Event('input', { bubbles: true }));
};

const renderPopover = (annotation: ReaderAnnotation, overrides: Record<string, unknown> = {}) => {
    const onSaveNote = jest.fn<
        (id: number, note: string, isDraftCurrent: () => boolean) => Promise<boolean>
    >(async () => true);
    const onShowInMyNotes = jest.fn();
    const onDelete = jest.fn();
    const onClose = jest.fn();
    act(() =>
        root.render(
            <ReaderAnnotationPopover
                annotation={annotation}
                anchor={null}
                isSaving={false}
                onWriting={onWriting}
                onClose={onClose}
                onSaveNote={onSaveNote}
                onShowInMyNotes={onShowInMyNotes}
                onDelete={onDelete}
                {...overrides}
            />,
        ),
    );
    return { onSaveNote, onShowInMyNotes, onDelete, onClose };
};

const openEditor = (onClose: jest.Mock) => {
    const annotation: ReaderAnnotation = {
        ...readerAnnotation(9),
        annotation_type: 'highlight',
        selected_text: 'Quoted words',
        note: 'Saved note',
    };
    const { onSaveNote, onShowInMyNotes } = renderPopover(annotation, { onClose });
    act(() =>
        [...host.querySelectorAll('button')]
            .find((button) => button.textContent === 'Edit note')!
            .click(),
    );
    const textarea = host.querySelector('textarea')!;
    act(() => typeInto(textarea, 'Unsaved edit'));
    return { textarea, onSaveNote, onShowInMyNotes };
};

test('a bare highlight is titled Highlight with its clamped passage and both actions', () => {
    const annotation: ReaderAnnotation = {
        ...readerAnnotation(5),
        annotation_type: 'highlight',
        selected_text: 'A passage worth keeping',
        note: null,
    };
    renderPopover(annotation);
    expect(host.textContent).toContain('Highlight');
    const quote = host.querySelector('blockquote p')!;
    expect(quote.textContent).toBe('A passage worth keeping');
    expect(quote.className).toContain('line-clamp-3');
    expect([...host.querySelectorAll('button')].map((b) => b.textContent)).toContain('Edit note');
    expect([...host.querySelectorAll('button')].map((b) => b.textContent)).toContain(
        'Show in My notes',
    );
});

test('a highlight with note text is titled Note and shows the note', () => {
    const annotation: ReaderAnnotation = {
        ...readerAnnotation(6),
        annotation_type: 'highlight',
        selected_text: 'Quoted words',
        note: 'My thought',
    };
    renderPopover(annotation);
    expect(host.querySelector('h2')!.textContent).toBe('Note');
    expect(host.textContent).toContain('My thought');
});

test('opened to write a note, it closes when the note is saved or given up', async () => {
    const highlight: ReaderAnnotation = {
        ...readerAnnotation(9),
        annotation_type: 'highlight',
        selected_text: 'Quoted words',
    };
    const press = (name: string) =>
        act(async () =>
            [...host.querySelectorAll('button')]
                .find((button) => button.textContent === name)!
                .click(),
        );
    const first = renderPopover(highlight, { startsEditing: true });
    act(() => typeInto(host.querySelector('textarea')!, 'A thought'));
    await press('Save note');
    expect(first.onSaveNote.mock.calls[0]?.slice(0, 2)).toEqual([9, 'A thought']);
    expect(first.onClose).toHaveBeenCalledTimes(1);
    act(() => root.render(null));
    const second = renderPopover(highlight, { startsEditing: true });
    await press('Cancel');
    expect(second.onClose).toHaveBeenCalledTimes(1);
});

test('Edit note opens the editor in the shell and saves through the callback', async () => {
    const annotation: ReaderAnnotation = {
        ...readerAnnotation(7),
        annotation_type: 'highlight',
        selected_text: 'Quoted words',
        note: 'Draft',
    };
    const { onSaveNote } = renderPopover(annotation);
    act(() =>
        [...host.querySelectorAll('button')]
            .find((button) => button.textContent === 'Edit note')!
            .click(),
    );
    const textarea = host.querySelector('textarea')!;
    expect(textarea).not.toBeNull();
    expect(textarea.value).toBe('Draft');
    await act(async () => {
        textarea.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    });
    expect(onSaveNote).toHaveBeenCalledWith(7, 'Draft', expect.any(Function));
});

test('Escape and outside taps ask before discarding a dirty note, while clean notes close at once', () => {
    const onClose = jest.fn();
    const { textarea } = openEditor(onClose);
    // Escape routed through the shell guard shows the inline prompt instead of
    // closing the popover and losing the text.
    act(() =>
        textarea.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }),
        ),
    );
    expect(host.textContent).toContain('Discard your changes?');
    expect(onClose).not.toHaveBeenCalled();
    expect(host.ownerDocument.activeElement).toBe(
        [...host.querySelectorAll('button')].find((button) => button.textContent === 'Discard'),
    );
    act(() =>
        [...host.querySelectorAll('button')]
            .find((button) => button.textContent === 'Keep editing')!
            .click(),
    );
    expect(host.textContent).not.toContain('Discard your changes?');
    expect(textarea.value).toBe('Unsaved edit');
    expect(host.ownerDocument.activeElement).toBe(textarea);
    // Pressing outside the popover also asks, keeping the draft in place.
    act(() =>
        document.body.dispatchEvent(new Event('pointerdown', { bubbles: true, cancelable: true })),
    );
    expect(host.textContent).toContain('Discard your changes?');
    expect(onClose).not.toHaveBeenCalled();
    act(() =>
        [...host.querySelectorAll('button')]
            .find((button) => button.textContent === 'Discard')!
            .click(),
    );
    expect(onClose).toHaveBeenCalledTimes(1);

    // A clean composer closes immediately from the close control and outside press.
    const cleanClose = jest.fn();
    const annotation: ReaderAnnotation = {
        ...readerAnnotation(10),
        annotation_type: 'highlight',
        selected_text: 'Quoted words',
        note: 'Saved note',
    };
    renderPopover(annotation, { onClose: cleanClose });
    act(() =>
        [...host.querySelectorAll('button')]
            .find((button) => button.textContent === 'Edit note')!
            .click(),
    );
    act(() => host.querySelector<HTMLButtonElement>('[aria-label="Close"]')!.click());
    expect(cleanClose).toHaveBeenCalledTimes(1);
});

test('a phone sheet routes its backdrop through the dirty-note prompt too', () => {
    setCompact(true);
    const onClose = jest.fn();
    const { textarea } = openEditor(onClose);
    act(() =>
        textarea.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }),
        ),
    );
    expect(host.textContent).toContain('Discard your changes?');
    expect(onClose).not.toHaveBeenCalled();
    // Keep editing, then dismiss through the sheet backdrop.
    act(() =>
        [...host.querySelectorAll('button')]
            .find((button) => button.textContent === 'Keep editing')!
            .click(),
    );
    act(() => host.querySelector<HTMLButtonElement>('[data-reader-note-backdrop]')!.click());
    expect(host.textContent).toContain('Discard your changes?');
    expect(onClose).not.toHaveBeenCalled();
    act(() =>
        [...host.querySelectorAll('button')]
            .find((button) => button.textContent === 'Discard')!
            .click(),
    );
    expect(onClose).toHaveBeenCalledTimes(1);
});

test('switching to another annotation resets the open editor and draft', () => {
    const first: ReaderAnnotation = {
        ...readerAnnotation(11),
        annotation_type: 'highlight',
        selected_text: 'First quote',
        note: 'First note',
    };
    const second: ReaderAnnotation = {
        ...readerAnnotation(12),
        annotation_type: 'highlight',
        selected_text: 'Second quote',
        note: 'Second note',
    };
    const onSaveNote = jest.fn(async () => true);
    const renderFor = (annotation: ReaderAnnotation) =>
        act(() =>
            root.render(
                <ReaderAnnotationPopover
                    annotation={annotation}
                    anchor={null}
                    isSaving={false}
                    onWriting={onWriting}
                    onClose={jest.fn()}
                    onSaveNote={onSaveNote}
                    onShowInMyNotes={jest.fn()}
                    onDelete={jest.fn()}
                />,
            ),
        );
    renderFor(first);
    act(() =>
        [...host.querySelectorAll('button')]
            .find((button) => button.textContent === 'Edit note')!
            .click(),
    );
    act(() => typeInto(host.querySelector('textarea')!, 'Draft for first'));
    expect(host.querySelector('textarea')!.value).toBe('Draft for first');

    renderFor(second);
    expect(host.querySelector('textarea')).toBeNull();
    expect(host.textContent).toContain('Second quote');
    expect(host.textContent).not.toContain('Discard your changes?');
    act(() =>
        [...host.querySelectorAll('button')]
            .find((button) => button.textContent === 'Edit note')!
            .click(),
    );
    expect(host.querySelector('textarea')!.value).toBe('Second note');
});

test('it says whether somebody has the note open, also while nothing is written yet', () => {
    const annotation: ReaderAnnotation = { ...readerAnnotation(9), annotation_type: 'highlight' };
    renderPopover(annotation);
    expect(onWriting).toHaveBeenLastCalledWith(false);
    act(() =>
        [...host.querySelectorAll('button')]
            .find((button) => button.textContent === 'Edit note')!
            .click(),
    );
    expect(onWriting).toHaveBeenLastCalledWith(true);
    act(() =>
        [...host.querySelectorAll('button')]
            .find((button) => button.textContent === 'Cancel')!
            .click(),
    );
    expect(onWriting).toHaveBeenLastCalledWith(false);
});

test('a failed save keeps the editor open and leaves no unhandled rejection', async () => {
    const annotation: ReaderAnnotation = {
        ...readerAnnotation(13),
        annotation_type: 'highlight',
        selected_text: 'Quoted words',
        note: 'Draft',
    };
    const rejections: unknown[] = [];
    const onRejection = (reason: unknown) => rejections.push(reason);
    process.on('unhandledRejection', onRejection);
    try {
        const onSaveNote = jest.fn(async () => {
            throw new Error('synthetic save failure');
        });
        renderPopover(annotation, { onSaveNote });
        act(() =>
            [...host.querySelectorAll('button')]
                .find((button) => button.textContent === 'Edit note')!
                .click(),
        );
        await act(async () => {
            host.querySelector('form')!.dispatchEvent(
                new Event('submit', { bubbles: true, cancelable: true }),
            );
            await new Promise((resolve) => setTimeout(resolve, 0));
        });
        expect(onSaveNote).toHaveBeenCalledTimes(1);
        expect(host.querySelector('textarea')).not.toBeNull();
        expect(rejections).toEqual([]);
    } finally {
        process.off('unhandledRejection', onRejection);
    }
});

test('Show in My notes hands the annotation back', () => {
    const annotation: ReaderAnnotation = {
        ...readerAnnotation(8),
        annotation_type: 'highlight',
        selected_text: 'Quoted words',
        note: null,
    };
    const { onShowInMyNotes } = renderPopover(annotation);
    act(() =>
        [...host.querySelectorAll('button')]
            .find((button) => button.textContent === 'Show in My notes')!
            .click(),
    );
    expect(onShowInMyNotes).toHaveBeenCalledWith(expect.objectContaining({ id: 8 }));
});

test('the bin deletes the highlight and closes its window, and is not there while somebody writes', () => {
    const annotation: ReaderAnnotation = { ...readerAnnotation(9), annotation_type: 'highlight' };
    const { onDelete, onClose } = renderPopover(annotation);
    const bin = () => host.querySelector<HTMLButtonElement>('button[aria-label="Delete"]');
    act(() => bin()!.click());
    expect(onDelete).toHaveBeenCalledWith(9);
    expect(onClose).toHaveBeenCalledTimes(1);
    act(() =>
        [...host.querySelectorAll('button')]
            .find((button) => button.textContent === 'Edit note')!
            .click(),
    );
    expect(bin()).toBeNull();
});
