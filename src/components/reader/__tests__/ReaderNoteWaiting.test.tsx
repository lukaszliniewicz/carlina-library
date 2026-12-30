import { afterEach, beforeAll, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { ReaderNoteComposer } from '../ReaderNote';
import ReaderNotePlainField from '../ReaderNotePlainField';
import type { ReaderNoteField } from '../readerNoteField';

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

const open = () => {
    const host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
    act(() =>
        root?.render(
            <ReaderNoteComposer
                value="A note"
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
