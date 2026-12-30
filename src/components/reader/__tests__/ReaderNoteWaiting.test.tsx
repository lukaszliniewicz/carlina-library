import { afterEach, beforeAll, expect, jest, test } from '@jest/globals';
import { act, createRef } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { ReaderNoteComposer } from '../ReaderNote';
import ReaderNotePlainField from '../ReaderNotePlainField';
import { isReaderKeyboardEventEditable } from '../readerKeyboard';
import type { ReaderNoteField, ReaderNoteFieldHandle } from '../readerNoteField';

let arrive: (field: ReaderNoteField) => void = () => undefined;

jest.mock('../readerNoteField', () => ({
    readerNoteFieldNow: () => undefined,
    loadReaderNoteField: () =>
        new Promise<ReaderNoteField>((resolve) => {
            arrive = resolve;
        }),
}));

let root: Root | undefined;

beforeAll(() => {
    Reflect.set(globalThis, 'IS_REACT_ACT_ENVIRONMENT', true);
});

afterEach(() => {
    act(() => root?.unmount());
    document.body.replaceChildren();
});

const open = (savedValue?: string) => {
    const host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
    act(() =>
        root?.render(
            <ReaderNoteComposer
                value="A note"
                {...(savedValue ? { savedValue } : {})}
                onChange={() => undefined}
                onSubmit={() => undefined}
                onCancel={() => undefined}
                focusOnMount
            />,
        ),
    );
    return host;
};

const focused = (host: HTMLElement) => host.querySelector(':focus');

test('a field that comes late takes the focus from the box that waits for it', async () => {
    const host = open();
    expect(focused(host)?.getAttribute('aria-busy')).toBe('true');
    await act(async () => arrive(ReaderNotePlainField));
    expect(focused(host)?.tagName).toBe('TEXTAREA');
});

test('whoever keeps editing while the field is on its way gets it when it comes', async () => {
    const host = open('Another note');
    const press = (label: string) =>
        [...host.querySelectorAll('button')].find((button) => button.textContent === label);
    act(() => press('Cancel')?.click());
    act(() => press('Keep editing')?.click());
    expect(focused(host)?.getAttribute('aria-busy')).toBe('true');
    await act(async () => arrive(ReaderNotePlainField));
    expect(focused(host)?.tagName).toBe('TEXTAREA');
});

test('an arrow that is pressed before the field is there turns no page', () => {
    const host = open();
    const seen: boolean[] = [];
    const reader = (event: KeyboardEvent) => seen.push(isReaderKeyboardEventEditable(event));
    window.addEventListener('keydown', reader);
    focused(host)?.dispatchEvent(
        new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }),
    );
    window.removeEventListener('keydown', reader);
    expect(seen).toEqual([true]);
});

test.each([
    ['a |**word**', 'a new **word**'],
    ['a **|word**', 'a **new word**'],
    ['a **word**|', 'a **word** new'],
    ['2 *|', '2 * new'],
    ['word **|**', 'word **new**'],
])('the plain field puts what is said into %j without joining words', (marked, after) => {
    const at = marked.indexOf('|');
    const handle = createRef<ReaderNoteFieldHandle>();
    const told = jest.fn();
    const host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
    act(() =>
        root?.render(
            <ReaderNotePlainField
                ref={handle}
                value={marked.replace('|', '')}
                onChange={told}
                onSubmit={() => undefined}
                onEscape={() => undefined}
                focusOnMount={false}
                placeholder=""
                ariaLabel="Note"
                className=""
            />,
        ),
    );
    host.querySelector('textarea')?.setSelectionRange(at, at);
    act(() => handle.current?.speak('new'));
    expect(told).toHaveBeenCalledWith(after);
});

test('whoever has gone on to a button meanwhile stays there', async () => {
    const host = open();
    const cancel = [...host.querySelectorAll('button')].find(
        (button) => button.textContent === 'Cancel',
    );
    act(() => cancel?.focus());
    await act(async () => arrive(ReaderNotePlainField));
    expect(host.querySelector('textarea')).not.toBeNull();
    expect(focused(host)).toBe(cancel);
});
