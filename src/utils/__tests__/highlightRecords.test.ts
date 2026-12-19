import { beforeEach, expect, jest, test } from '@jest/globals';
import {
    getHighlights,
    saveHighlightSettings,
    setItemHighlighted,
} from '../../services/highlights';
import { libraryReadRequest } from '../libraryReadRequest';
import { libraryRestTransport } from '../libraryRestTransport';
import {
    readHighlightSearchResults,
    readHighlightSettings,
    readHighlightsResponse,
} from '../highlightRecords';

jest.mock('../libraryReadRequest', () => ({ libraryReadRequest: jest.fn() }));
jest.mock('../libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
const readMock = jest.mocked(libraryReadRequest);
const postMock = jest.mocked(libraryRestTransport);
const settings = { enabled: true, mode: 'carousel', limit: 8 };
const item = (patch: Record<string, unknown> = {}) => ({
    id: 17,
    title: 'Selected resource',
    thumbnail_url: '/thumbnail.jpg',
    item_author: 'Printed credit',
    is_highlighted: true,
    capabilities: { highlight: true, edit: false },
    ...patch,
});
const placeholder = () => ({
    id: 29,
    title: 'Unavailable selection',
    is_highlighted: true,
    highlight_unavailable: true,
    capabilities: { highlight: true },
});

beforeEach(() => {
    readMock.mockReset();
    postMock.mockReset();
});

test.each([1, 24])('admits finite highlight settings at limit %i', (limit) => {
    expect(readHighlightSettings({ enabled: false, mode: 'cards', limit })).toEqual({
        enabled: false,
        mode: 'cards',
        limit,
    });
});

test.each([
    null,
    [],
    {},
    { ...settings, enabled: 'false' },
    { ...settings, enabled: 1 },
    { ...settings, mode: 'unknown' },
    ...[0, 25, 1.5, NaN, Infinity, '8', {}].map((limit) => ({ ...settings, limit })),
])('refuses malformed settings without scalar coercion: %p', (value) => {
    expect(() => readHighlightSettings(value)).toThrow();
});

test('retains item order and opaque fields without mutating the received records', () => {
    const metadata = Object.freeze({ source: ['opaque', { retained: true }] });
    const first = Object.freeze(item({ extra_data: metadata }));
    const received = Object.freeze([first, Object.freeze(item({ id: 8 }))]);
    const result = readHighlightsResponse({ settings, items: received });
    expect(result.items.map((entry) => entry.id)).toEqual([17, 8]);
    expect(result.items[0]?.extra_data).toBe(metadata);
    expect(result.items[0]?.capabilities).toEqual({ highlight: true, edit: false });
    expect(first).not.toHaveProperty('highlight_unavailable');
    expect(result.items[0]?.thumbnail_url).toBe('/thumbnail.jpg');
});

test('preserves the minimal unavailable selection only for editing', () => {
    const value = { settings, items: [placeholder()] };
    expect(readHighlightsResponse(value, true).items[0]).toMatchObject({
        ...placeholder(),
        thumbnail_url: null,
        item_author: '',
    });
    expect(() => readHighlightsResponse(value)).toThrow();
    expect(() => readHighlightSearchResults(value.items)).toThrow();
    expect(() =>
        readHighlightsResponse(
            { settings, items: [{ ...placeholder(), is_highlighted: false }] },
            true,
        ),
    ).toThrow();
});

test.each([
    { id: '17' },
    { id: 0 },
    { id: Number.MAX_SAFE_INTEGER + 1 },
    { title: {} },
    { item_author: { text: 'Unsafe React child' } },
    { is_highlighted: 'false' },
    { highlight_unavailable: 'false' },
    { capabilities: [] },
    { capabilities: { highlight: 'false' } },
    { thumbnail_url: {} },
])('refuses malformed consumed manager fields: %p', (patch) => {
    expect(() => readHighlightsResponse({ settings, items: [item(patch)] }, true)).toThrow();
});

test('bounds complete pages, rejects duplicate identities and admits only exact search hints', () => {
    const rows = Array.from({ length: 100 }, (_, id) => item({ id: id + 1 }));
    expect(readHighlightsResponse({ settings, items: rows }).items).toHaveLength(100);
    expect(() =>
        readHighlightsResponse({ settings, items: [...rows, item({ id: 101 })] }),
    ).toThrow();
    expect(() => readHighlightsResponse({ settings, items: [item(), item()] })).toThrow();
    expect(() => readHighlightsResponse({ settings, items: null })).toThrow();
    expect(() => readHighlightsResponse({ settings, items: new Array(1) })).toThrow();
    expect(() => readHighlightsResponse([])).toThrow();
    expect(readHighlightSearchResults(rows.slice(0, 12))).toHaveLength(12);
    expect(() => readHighlightSearchResults(rows.slice(0, 13))).toThrow();
    expect(
        readHighlightSearchResults([
            item({ capabilities: undefined }),
            item({ id: 18, capabilities: { highlight: false } }),
            item({ id: 19 }),
        ]).map((entry) => entry.id),
    ).toEqual([19]);
});

test('keeps request scope and signal while admitting the actual REST response', async () => {
    const signal = new AbortController().signal;
    const request = {
        restUrl: '/wp-json/free-library/v1/',
        headers: { 'X-WP-Nonce': 'captured-synthetic' },
        signal,
    };
    readMock.mockResolvedValue({ settings, items: [placeholder()] });
    expect((await getHighlights(request, true, 'pt-BR')).items[0]?.id).toBe(29);
    expect(readMock).toHaveBeenCalledWith({
        ...request,
        path: 'highlights?context=edit&lang=pt-BR',
    });
    readMock.mockResolvedValue({ settings, items: [item({ item_author: {} })] });
    await expect(getHighlights(request)).rejects.toThrow();
    const unavailable = new Error('Synthetic transport unavailable');
    readMock.mockRejectedValue(unavailable);
    await expect(getHighlights(request)).rejects.toBe(unavailable);
});

const request = () => ({
    restUrl: '/wp-json/free-library/v1/',
    headers: { 'X-WP-Nonce': 'captured-synthetic' },
    signal: new AbortController().signal,
});
const reply = (data: unknown, ok = true, status = 200) => ({
    ok,
    status,
    data,
    headers: { get: () => null },
});

test('highlight commands require the exact native id and desired boolean acknowledgement', async () => {
    const options = request();
    postMock.mockResolvedValue(reply({ id: 17, is_highlighted: false }));
    await expect(setItemHighlighted(17, false, options)).resolves.toBeUndefined();
    expect(postMock).toHaveBeenCalledWith({
        ...options,
        path: 'items/17/highlight',
        method: 'POST',
        data: { highlighted: false },
    });
    for (const ack of [
        null,
        {},
        { id: '17', is_highlighted: false },
        { id: 18, is_highlighted: false },
        { id: 17, is_highlighted: 'false' },
        { id: 17, is_highlighted: true },
    ]) {
        postMock.mockResolvedValue(reply(ack));
        await expect(setItemHighlighted(17, false, options)).rejects.toThrow(
            'could not be confirmed',
        );
    }
    postMock.mockResolvedValue(reply({ message: 'May have committed' }, false, 500));
    await expect(setItemHighlighted(17, false, options)).rejects.toThrow('could not be confirmed');
});

test('settings acknowledgements match the captured desired settings', async () => {
    const options = request();
    const desired = { enabled: false, mode: 'cards' as const, limit: 12 };
    postMock.mockResolvedValue(reply({ settings: desired }));
    await expect(saveHighlightSettings(desired, options)).resolves.toBeUndefined();
    expect(postMock).toHaveBeenCalledWith({
        ...options,
        path: 'highlights/settings',
        method: 'POST',
        data: desired,
    });
    for (const ack of [
        null,
        { settings: {} },
        { settings: { ...desired, enabled: true } },
        { settings: { ...desired, limit: 8 } },
        { settings: { ...desired, mode: 'carousel' } },
    ]) {
        postMock.mockResolvedValue(reply(ack));
        await expect(saveHighlightSettings(desired, options)).rejects.toThrow(
            'could not be confirmed',
        );
    }
    postMock.mockRejectedValue(new Error('Synthetic connection interruption'));
    await expect(saveHighlightSettings(desired, options)).rejects.toThrow('could not be confirmed');
});

test('a structured nonce refusal keeps its identity without automatic retry', async () => {
    const data = {
        code: 'rest_cookie_invalid_nonce',
        message: 'Reload the session',
        data: { status: 403 },
    };
    postMock.mockResolvedValue(reply(data, false, 403));
    await expect(setItemHighlighted(17, true, request())).rejects.toMatchObject({
        code: data.code,
        data: data.data,
    });
    expect(postMock).toHaveBeenCalledTimes(1);
});
