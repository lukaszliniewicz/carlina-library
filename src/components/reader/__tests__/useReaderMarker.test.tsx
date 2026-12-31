import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import apiFetch from '@wordpress/api-fetch';
import { readerAnnotation, readerPayload } from '../__fixtures__/readerState';
import type { ReaderAnnotation } from '../readerAnnotations';
import { pdfPagePlace } from '../readerPdfPassage';
import { ReaderMarkerStatus, ReaderMarkerStrip } from '../ReaderMarkerStrip';
import type { ReaderTextSelectionState } from '../readerSelection';
import { useReaderMarker } from '../useReaderMarker';
import { readReaderSession } from '../useReaderPayload';

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
Reflect.set(globalThis, 'IS_REACT_ACT_ENVIRONMENT', true);

const fetchMock =
    jest.mocked<(options: { method?: string; data?: object }) => Promise<unknown>>(apiFetch);
type Options = Parameters<typeof useReaderMarker>[0];

let version = 100;
let host: HTMLElement;
let root: Root;
let marker: ReturnType<typeof useReaderMarker>;
let rows: ReaderAnnotation[];
let options: Options;
const remove = jest.fn<Options['remove']>(async (_, accepted) => accepted());
const forget = jest.fn();
const writeNote = jest.fn();
const onLeave = jest.fn();
const onNote = jest.fn();

const Reader = (props: Options) => {
    marker = useReaderMarker(props);
    return (
        <>
            <ReaderMarkerStatus marker={marker} />
            {(marker.isOn || marker.trouble) && (
                <ReaderMarkerStrip marker={marker} floating onNote={onNote} onLeave={onLeave} />
            )}
        </>
    );
};
const render = (changes: Partial<Options> = {}) => {
    options = { ...options, ...changes };
    act(() => root.render(<Reader {...options} />));
};
const selection = (cfi: string): ReaderTextSelectionState => ({
    format: 'epub',
    selected_text: 'Some words',
    locator: { format: 'epub', cfi: `epubcfi(${cfi})` },
    progress_percent: 0,
    label: '',
    key: cfi,
    clearSelection: () => undefined,
});
const text = () => host.querySelector('[data-reader-marker-strip]')?.textContent ?? '';
const spoken = () => host.querySelector('[role="status"]')?.textContent;
const press = (name: string) =>
    act(async () => {
        [...host.querySelectorAll('button')]
            .find((button) => (button.textContent || button.title) === name)
            ?.click();
    });
const save = (cfi: string) =>
    act(async () => {
        void marker.marker?.save(selection(cfi));
    });

beforeEach(() => {
    jest.useFakeTimers();
    jest.clearAllMocks();
    version += 1;
    Reflect.set(window, 'freeLibrarySettings', {
        is_logged_in: true,
        user_id: 77,
        rest_nonce: 'one',
    });
    rows = [];
    let id = 0;
    fetchMock.mockImplementation(async ({ method, data }) =>
        method === 'POST' ? { ...readerAnnotation(++id, version), ...data } : [],
    );
    const payload = readerPayload(version);
    options = {
        owner: { isCurrent: () => true },
        payload: { ...payload, format: 'epub' },
        session: readReaderSession(),
        shareToken: '',
        enabled: true,
        saved: [],
        withChapter: (locator) => locator,
        setSaved: (update) => {
            rows = update(rows);
        },
        remove,
        forget,
        writeNote,
    };
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
    render();
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    sessionStorage.clear();
    jest.useRealTimers();
});

test('it is off until it is turned on, and says what to do', async () => {
    expect(marker.marker).toBeNull();
    expect(text()).toBe('');
    expect(spoken()).toBe('');
    act(() => marker.toggle());
    expect(spoken()).toBe('Draw a box over a passage');
    expect(marker.marker).not.toBeNull();
    expect(text()).toContain('Draw a box over a passage');
    await press('Turn the marker off');
    expect(marker.isOn).toBe(false);
    expect(onLeave).toHaveBeenCalledTimes(1);
});

test('a saved highlight joins the others and can have a note', async () => {
    act(() => marker.toggle());
    await save('/6/2');
    expect(rows).toHaveLength(1);
    expect(text()).toContain('Highlighted');
    await press('Add note');
    expect(writeNote).toHaveBeenCalledWith(rows[0]);
    expect(text()).toContain('Draw a box over a passage');
});

test('undo takes the last one away', async () => {
    act(() => marker.toggle());
    await save('/6/2');
    await press('Undo');
    expect(remove.mock.calls[0]?.[0]).toBe(rows[0]);
    expect(forget).toHaveBeenCalledWith(rows[0]?.id);
});

test('undo without a connection says so, and can be tried again', async () => {
    act(() => marker.toggle());
    await save('/6/2');
    remove.mockRejectedValueOnce(new Error('offline'));
    await press('Undo');
    expect(text()).toContain('Could not remove the highlight.');
    remove.mockResolvedValueOnce(false);
    await press('Try again');
    expect(text()).toContain('Could not remove the highlight.');
    await press('Try again');
    expect(forget).toHaveBeenCalledTimes(1);
    expect(text()).toContain('Draw a box over a passage');
});

test('only the last box is news, whichever answer comes first', async () => {
    const answers: Array<(value: unknown) => void> = [];
    fetchMock.mockImplementation(() => new Promise((resolve) => answers.push(resolve)));
    const answer = (nth: number, cfi: string) =>
        act(async () =>
            answers[nth]?.({
                ...readerAnnotation(nth + 1, version),
                format: 'epub',
                annotation_type: 'highlight',
                locator: selection(cfi).locator,
            }),
        );
    act(() => marker.toggle());
    await save('/6/2');
    await save('/6/4');
    await answer(1, '/6/4');
    expect(text()).toContain('Highlighted');
    await answer(0, '/6/2');
    expect(rows).toHaveLength(2);
    await press('Undo');
    expect(remove.mock.calls[0]?.[0].id).toBe(2);
    // A box without text is news as well.
    await save('/6/6');
    act(() => marker.marker?.miss('no-text', null));
    await answer(2, '/6/6');
    expect(rows).toHaveLength(3);
    expect(text()).toContain('This page has no text to highlight');
});

test('a passage is not highlighted twice', async () => {
    act(() => marker.toggle());
    await save('/6/2');
    render({ saved: rows });
    await save('/6/2');
    expect(text()).toContain('Already highlighted');
    expect(rows).toHaveLength(1);
});

test('a page that is only a picture says so, and offers the note that is left to write there', async () => {
    act(() => marker.toggle());
    // Of two pages that lie side by side, the note is for the one under the box.
    const on = pdfPagePlace(3, 9, 'spread');
    act(() => marker.marker?.miss('no-text', on));
    expect(text()).toContain('This page has no text to highlight');
    await press('Add note');
    expect(onNote.mock.calls).toEqual([[on]]);
    expect(writeNote).not.toHaveBeenCalled();
});

test('the message goes after a while, and waits for a finger that rests on it', async () => {
    act(() => marker.toggle());
    act(() => marker.marker?.miss('beside', null));
    expect(text()).toContain('There is no text in this box');
    act(() => host.querySelector('button')?.focus());
    act(() => jest.advanceTimersByTime(20_000));
    expect(text()).toContain('There is no text in this box');
    // The pointer passes by, and the keyboard is still there.
    act(() => {
        for (const name of ['pointerover', 'pointerout'])
            host.querySelector('button')?.dispatchEvent(new MouseEvent(name, { bubbles: true }));
    });
    act(() => jest.advanceTimersByTime(20_000));
    expect(text()).toContain('There is no text in this box');
    act(() => host.querySelector('button')?.blur());
    act(() => jest.advanceTimersByTime(8_000));
    expect(text()).toContain('Draw a box over a passage');
});

test('one that has to wait is shown, stays after the marker is off, and goes away when it is through', async () => {
    fetchMock.mockRejectedValueOnce({ code: 'fetch_error' });
    act(() => marker.toggle());
    await save('/6/2');
    expect(text()).toContain('1 highlight is not saved yet');
    await press('Turn the marker off');
    expect(marker.trouble).toBeNull();
    act(() => marker.toggle());
    await act(async () => {
        window.dispatchEvent(new Event('online'));
        await jest.advanceTimersByTimeAsync(1);
    });
    expect(rows).toHaveLength(1);
    expect(text()).toContain('Highlighted');
});

test('a refusal gives its reason, and is given up with the marker', async () => {
    fetchMock.mockRejectedValueOnce({ message: 'There are too many.', data: { status: 409 } });
    act(() => marker.toggle());
    await save('/6/2');
    expect(text()).toContain('There are too many.');
    await press('Turn the marker off');
    act(() => marker.toggle());
    expect(text()).toContain('Draw a box over a passage');
    await save('/6/2');
    expect(rows).toHaveLength(1);
});

test('nobody can draw while nothing can be saved', () => {
    act(() => marker.toggle());
    render({ enabled: false });
    expect(marker.marker).toBeNull();
    render({ enabled: true, owner: { isCurrent: () => true } });
    // Another book, and the marker is off again.
    expect(marker.isOn).toBe(false);
});

test('nothing more is offered for a highlight that was deleted elsewhere', async () => {
    act(() => marker.toggle());
    await save('/6/2');
    act(() => marker.drop(4711));
    expect(text()).toContain('Highlighted');
    act(() => marker.drop(rows[0]!.id));
    expect(text()).toContain('Draw a box over a passage');
});
