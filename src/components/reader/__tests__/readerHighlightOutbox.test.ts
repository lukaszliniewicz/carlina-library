import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import { readerAnnotation } from '../__fixtures__/readerState';
import { type HighlightOutbox, highlightOutbox, isSamePassage } from '../readerHighlightOutbox';

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));

type Request = Parameters<typeof apiFetch>[0] & { data?: Record<string, unknown> };
const fetchMock = jest.mocked<(options: Request) => Promise<unknown>>(apiFetch);

/** What the server holds, and what it does with the next requests: an error is thrown, `lost` is saved without an answer. */
let rows: Record<string, unknown>[] = [];
let troubles: unknown[] = [];
let version = 8;
let leave = () => {};
const states: unknown[] = [];
const saved = jest.fn();
const offline = { code: 'fetch_error', message: 'You are probably offline.' };
const refusal = { code: 'limit', message: 'There are too many.', data: { status: 409 } };

const settings = (nonce = 'one', user = 77) =>
    Reflect.set(window, 'freeLibrarySettings', {
        is_logged_in: true,
        user_id: user,
        rest_nonce: nonce,
    });
const open = (nonce = 'one') => {
    const outbox: HighlightOutbox = highlightOutbox({
        userId: 77,
        itemId: 7,
        versionId: version,
        format: 'epub',
        nonce,
        shareToken: '',
    });
    leave = outbox.listen({ saved, changed: (state) => states.push(state) });
    return outbox;
};
const words = (cfi: string, text = 'Some words') => ({
    locator: { format: 'epub', cfi: `epubcfi(${cfi})` },
    selected_text: text,
    color: '#fef08a',
});
const settled = async () => {
    for (let turn = 0; turn < 40; turn++) await Promise.resolve();
};
const posts = () => fetchMock.mock.calls.filter(([{ method }]) => method === 'POST');
const stored = () => sessionStorage.getItem(`free-library-reader-highlights:77:7:${version}`);

beforeEach(() => {
    jest.clearAllMocks();
    version += 1;
    rows = [];
    troubles = [];
    states.length = 0;
    settings();
    fetchMock.mockImplementation(async ({ method, data }) => {
        if (method !== 'POST') return rows;
        const trouble = troubles.shift();
        if (trouble && trouble !== 'lost') throw trouble;
        const row = {
            ...readerAnnotation(rows.length + 1, version),
            ...data,
            annotation_type: 'highlight',
        };
        rows.push(row);
        if (trouble) throw offline;
        return row;
    });
});
afterEach(() => {
    leave();
    sessionStorage.clear();
});

test('a highlight goes out at once and outlives its page', async () => {
    const arrival = open().add(words('/6/2'));
    expect(posts()).toHaveLength(1);
    expect(posts()[0]?.[0]).toMatchObject({
        path: 'reader/annotations',
        keepalive: true,
        headers: { 'X-WP-Nonce': 'one' },
        data: {
            selected_text: 'Some words',
            annotation_type: 'highlight',
            item_id: 7,
            version_id: version,
            expected_user_id: 77,
            locator: { cfi: 'epubcfi(/6/2)', made: 'box', mark: expect.any(String) },
        },
    });
    await arrival;
    expect(saved).toHaveBeenCalledTimes(1);
    expect(stored()).toBeNull();
});

test('nothing is left of an outbox whose reader closed before the last answer', async () => {
    const listens = jest.spyOn(window, 'removeEventListener');
    const outbox = open();
    void outbox.add(words('/6/2'));
    leave();
    expect(listens).not.toHaveBeenCalledWith('online', expect.anything());
    await settled();
    expect(rows).toHaveLength(1);
    expect(listens).toHaveBeenCalledWith('online', expect.anything());
    listens.mockRestore();
    expect(open()).not.toBe(outbox);
});

test('a very long one is sent without the promise that the browser would refuse', () => {
    open().add(words('/6/2', 'long '.repeat(6000)));
    expect(posts()[0]?.[0].keepalive).toBe(false);
});

test('without a connection it waits, and goes out when the connection is back', async () => {
    troubles = [offline];
    const outbox = open();
    void outbox.add(words('/6/2'));
    await settled();
    expect(states.at(-1)).toEqual({ waiting: 1, refused: { count: 0, reason: '' } });
    expect(outbox.holds(words('/6/2').locator)).toBe(true);
    expect(stored()).toContain('Some words');
    window.dispatchEvent(new Event('online'));
    await settled();
    expect(rows).toHaveLength(1);
    expect(saved).toHaveBeenCalledTimes(1);
    expect(states.at(-1)).toEqual({ waiting: 0, refused: { count: 0, reason: '' } });
});

test('a connection that comes back while one is on its way in vain is not missed', async () => {
    let fail: (reason: unknown) => void = () => undefined;
    fetchMock.mockImplementationOnce(() => new Promise((_, reject) => (fail = reject)));
    void open().add(words('/6/2'));
    window.dispatchEvent(new Event('online'));
    await settled();
    expect(rows).toHaveLength(0);
    fail(offline);
    await settled();
    expect(rows).toHaveLength(1);
    expect(posts()).toHaveLength(2);
});

test('one that arrived without an answer is not saved twice', async () => {
    troubles = ['lost'];
    const outbox = open();
    void outbox.add(words('/6/2'));
    await settled();
    outbox.retry();
    await settled();
    expect(posts()).toHaveLength(1);
    expect(rows).toHaveLength(1);
    expect(saved).toHaveBeenCalledTimes(1);
});

test('the next one that gets through takes along those that wait', async () => {
    troubles = [offline];
    const outbox = open();
    void outbox.add(words('/6/2'));
    await settled();
    void outbox.add(words('/6/4'));
    await settled();
    expect(rows).toHaveLength(2);
    expect(stored()).toBeNull();
});

test('a refusal is told with its reason, and can be tried again or given up', async () => {
    troubles = [refusal, refusal];
    const outbox = open();
    const arrival = outbox.add(words('/6/2'));
    await settled();
    expect(states.at(-1)).toEqual({
        waiting: 0,
        refused: { count: 1, reason: 'There are too many.' },
    });
    window.dispatchEvent(new Event('online'));
    await settled();
    expect(posts()).toHaveLength(1);
    outbox.retry();
    await settled();
    expect(posts()).toHaveLength(2);
    outbox.dismiss();
    await arrival;
    expect(stored()).toBeNull();
    expect(outbox.holds(words('/6/2').locator)).toBe(false);
});

test('one that is refused stands in nobody’s way', async () => {
    const left = (mark: string) => ({
        ...words(`/6/${mark}`),
        locator: { ...words(`/6/${mark}`).locator, mark },
    });
    sessionStorage.setItem(
        `free-library-reader-highlights:77:7:${version}`,
        JSON.stringify([left('2'), left('4'), left('6')]),
    );
    troubles = [refusal];
    open();
    await settled();
    expect(rows).toHaveLength(2);
    expect(states.at(-1)).toMatchObject({ waiting: 0, refused: { count: 1 } });
});

test('giving up what was refused sends what waits', async () => {
    troubles = [refusal, offline];
    const outbox = open();
    void outbox.add(words('/6/2'));
    await settled();
    void outbox.add(words('/6/4'));
    await settled();
    expect(rows).toHaveLength(0);
    outbox.dismiss();
    await settled();
    expect(rows).toHaveLength(1);
});

test('a refused look at the list does not end the doubt', async () => {
    troubles = ['lost'];
    const outbox = open();
    void outbox.add(words('/6/2'));
    await settled();
    fetchMock.mockRejectedValueOnce({ message: 'Not now', data: { status: 403 } });
    outbox.retry();
    await settled();
    outbox.retry();
    await settled();
    expect(posts()).toHaveLength(1);
    expect(rows).toHaveLength(1);
});

test('a page that was open for too long keeps it for the next visit', async () => {
    troubles = [{ code: 'rest_cookie_invalid_nonce', message: 'No', data: { status: 403 } }];
    void open().add(words('/6/2'));
    await settled();
    expect(states.at(-1)).toMatchObject({ waiting: 1 });
    leave();
    settings('two');
    open('two');
    await settled();
    expect(rows).toHaveLength(1);
    expect(posts().at(-1)?.[0].headers).toMatchObject({ 'X-WP-Nonce': 'two' });
});

test('what an earlier page left in this tab is sent, when it is not there yet', async () => {
    const left = (mark: string) => ({
        ...words(`/6/${mark}`),
        locator: { ...words(`/6/${mark}`).locator, mark },
    });
    rows = [
        {
            ...readerAnnotation(1, version),
            ...left('2'),
            format: 'epub',
            annotation_type: 'highlight',
        },
    ];
    sessionStorage.setItem(
        `free-library-reader-highlights:77:7:${version}`,
        JSON.stringify([left('2'), left('4'), { locator: 'broken' }]),
    );
    open();
    await settled();
    expect(posts()).toHaveLength(1);
    expect(rows).toHaveLength(2);
    expect(stored()).toBeNull();
});

test('nothing goes out in the name of somebody else', async () => {
    const outbox = open();
    settings('one', 78);
    void outbox.add(words('/6/2'));
    await settled();
    expect(fetchMock).not.toHaveBeenCalled();
    expect(stored()).toContain('Some words');
});

test('the same passage is the same place, or the same boxes on the same page', () => {
    const rects = [{ page: 3, x: 0.1, y: 0.2, width: 0.3, height: 0.02 }];
    expect(isSamePassage(words('/6/2').locator, words('/6/2').locator)).toBe(true);
    expect(isSamePassage(words('/6/2').locator, words('/6/4').locator)).toBe(false);
    const page = { format: 'pdf', page: 3, highlight_rects: rects };
    expect(isSamePassage(page, { ...page })).toBe(true);
    const moved = (by: Partial<(typeof rects)[number]>) => ({
        ...page,
        highlight_rects: rects.map((rect) => ({ ...rect, ...by })),
    });
    expect(isSamePassage(page, moved({ page: 4 }))).toBe(false);
    // Measured again at another zoom, and one word further on.
    expect(isSamePassage(page, moved({ x: 0.1003 }))).toBe(true);
    expect(isSamePassage(page, moved({ width: 0.35 }))).toBe(false);
    expect(isSamePassage(page, { ...page, highlight_rects: [...rects, ...rects] })).toBe(false);
    expect(isSamePassage({ format: 'pdf', page: 3 }, { format: 'pdf', page: 3 })).toBe(false);
    // A selection has an area for each run of a line, a box one for the line.
    const inRuns = {
        ...page,
        highlight_rects: [
            { page: 3, x: 0.1, y: 0.2, width: 0.12, height: 0.02 },
            { page: 3, x: 0.224, y: 0.201, width: 0.176, height: 0.018 },
        ],
    };
    expect(isSamePassage(page, inRuns)).toBe(true);
    expect(isSamePassage(inRuns, page)).toBe(true);
    expect(isSamePassage(moved({ width: 0.12 }), inRuns)).toBe(false);
    // Two cells of a table, and the same two with the one between them, which the file holds last.
    const cell = (x: number, width = 0.1) => ({ page: 3, x, y: 0.2, width, height: 0.02 });
    expect(
        isSamePassage(
            { ...page, highlight_rects: [cell(0.1), cell(0.7)] },
            { ...page, highlight_rects: [cell(0.1), cell(0.7), cell(0.4, 0.002)] },
        ),
    ).toBe(false);
    // Two figures side by side on a very wide sheet.
    const figure = moved({ x: 0.1188, width: 0.0024 });
    expect(isSamePassage(figure, moved({ x: 0.1223, width: 0.0024 }))).toBe(false);
    expect(isSamePassage(figure, moved({ x: 0.1191, width: 0.0024 }))).toBe(true);
    // A web page that was saved as one long sheet: the next line is hardly further down.
    const long = moved({ height: 0.0008 });
    expect(isSamePassage(long, moved({ height: 0.0008, y: 0.2001 }))).toBe(true);
    expect(isSamePassage(long, moved({ height: 0.0008, y: 0.2014 }))).toBe(false);
});
