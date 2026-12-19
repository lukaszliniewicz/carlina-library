import { beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import {
    readReaderAnnotations,
    ReaderAnnotation,
    ReaderAnnotationsLimitError,
} from '../readerAnnotations';

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
const row = (id: number): ReaderAnnotation => ({
    id,
    user_id: 77,
    item_id: 7,
    version_id: 8,
    format: 'pdf',
    annotation_type: 'note',
    locator: { page: id },
    note: null,
    selected_text: null,
    citation_text: null,
    color: null,
    tags: ['review'],
    created_at: '2026-10-16 10:00:00',
    updated_at: '2026-10-16 10:00:00',
});
const page = (offset = 0) => Array.from({ length: 100 }, (_, index) => row(offset + index + 1));
const load = (signal = new AbortController().signal) =>
    readReaderAnnotations({
        userId: 77,
        itemId: 7,
        versionId: 8,
        shareToken: 'synthetic-token',
        nonce: 'synthetic-nonce',
        isCurrent: () => true,
        signal,
    });

beforeEach(() => {
    fetchMock.mockReset();
});

test('collects a complete snapshot in server order with the exact tuple, share header and signal', async () => {
    fetchMock.mockResolvedValueOnce(page()).mockResolvedValueOnce([row(101), row(102)]);
    const signal = new AbortController().signal;
    const result = await load(signal);
    expect(result.map((annotation) => annotation.id)).toEqual(
        Array.from({ length: 102 }, (_, index) => index + 1),
    );
    expect(fetchMock.mock.calls.map(([options]) => options.path)).toEqual([
        'reader/annotations?item_id=7&version_id=8&limit=100&offset=0',
        'reader/annotations?item_id=7&version_id=8&limit=100&offset=100',
    ]);
    for (const [options] of fetchMock.mock.calls) {
        expect(options.signal).toBe(signal);
        expect(options.headers).toEqual({
            'X-Free-Library-Share-Token': 'synthetic-token',
            'X-WP-Nonce': 'synthetic-nonce',
        });
        expect(options.path).not.toContain('synthetic-token');
    }
    expect(result[0]).toMatchObject({
        note: null,
        color: null,
        selected_text: null,
        citation_text: null,
    });
});

test('preserves admitted opaque locator roots without parsing or mutating them', async () => {
    const locators = [null, false, 0, 'opaque text', [1, 2], { nested: { marker: true } }];
    fetchMock.mockResolvedValue(locators.map((locator, index) => ({ ...row(index + 1), locator })));
    const result = await load();
    result.forEach((annotation, index) => expect(annotation.locator).toBe(locators[index]));
});

test.each([
    ['wrong principal', { ...row(1), user_id: 78 }],
    ['missing principal', { ...row(1), user_id: undefined }],
    ['string principal', { ...row(1), user_id: '77' }],
    ['wrong item', { ...row(1), item_id: 9 }],
    ['wrong version', { ...row(1), version_id: 9 }],
    ['item-only version', { ...row(1), version_id: 0 }],
    ['missing item', { ...row(1), item_id: undefined }],
    ['invalid native identity', { ...row(1), id: '1' }],
    ['invalid color', { ...row(1), color: {} }],
    ['invalid note', { ...row(1), note: false }],
    ['invalid tags', { ...row(1), tags: [1] }],
    ['invalid format', { ...row(1), format: 'unknown' }],
])('rejects %s without exposing a result', async (_label, annotation) => {
    fetchMock.mockResolvedValue([annotation]);
    await expect(load()).rejects.toThrow();
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

test.each([
    ['duplicate rows', [row(1), row(1)]],
    ['oversized page', Array.from({ length: 101 }, (_, index) => row(index + 1))],
    ['wrong envelope', { annotations: [] }],
])('rejects %s', async (_label, response) => {
    fetchMock.mockResolvedValue(response);
    await expect(load()).rejects.toThrow();
});

test.each([
    ['repeated page', page()],
    ['overlapping final page', [row(100), row(101)]],
])('stops after %s rather than exposing a partial snapshot', async (_label, secondPage) => {
    fetchMock.mockResolvedValueOnce(page()).mockResolvedValue(secondPage);
    await expect(load()).rejects.toThrow('Incoherent reader annotation page.');
    expect(fetchMock).toHaveBeenCalledTimes(2);
});

test('later transport failure never returns the admitted prefix', async () => {
    fetchMock.mockResolvedValueOnce(page()).mockRejectedValueOnce(new Error('Synthetic failure'));
    await expect(load()).rejects.toThrow('Synthetic failure');
    expect(fetchMock).toHaveBeenCalledTimes(2);
});

test('admits exactly 5000 rows with the final empty request and never requests a 52nd page', async () => {
    fetchMock.mockImplementation(async ({ path }) => {
        const offset = Number(
            new URL(String(path), 'https://example.test/').searchParams.get('offset'),
        );
        return offset < 5000 ? page(offset) : [];
    });
    expect(await load()).toHaveLength(5000);
    expect(fetchMock).toHaveBeenCalledTimes(51);
});

test('refuses the first row beyond the bound without a partial result', async () => {
    fetchMock.mockImplementation(async ({ path }) => {
        const offset = Number(
            new URL(String(path), 'https://example.test/').searchParams.get('offset'),
        );
        return offset < 5000 ? page(offset) : [row(5001)];
    });
    await expect(load()).rejects.toBeInstanceOf(ReaderAnnotationsLimitError);
    expect(fetchMock).toHaveBeenCalledTimes(51);
});

test('a pre-aborted request never reaches the transport', async () => {
    const controller = new AbortController();
    controller.abort();
    await expect(load(controller.signal)).rejects.toMatchObject({ name: 'AbortError' });
    expect(fetchMock).not.toHaveBeenCalled();
});

test('ignores a late page even when the transport ignores cancellation', async () => {
    let complete: (response: unknown) => void = () => undefined;
    fetchMock.mockImplementationOnce(
        () =>
            new Promise((resolve) => {
                complete = resolve;
            }),
    );
    const controller = new AbortController();
    const result = load(controller.signal);
    await Promise.all([
        expect(result).rejects.toMatchObject({ name: 'AbortError' }),
        controller.abort(),
        complete([row(1)]),
    ]);
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

test.each([0, -1, 1.5, NaN, Infinity])(
    'rejects an invalid version context %s before transport',
    async (versionId) => {
        await expect(
            readReaderAnnotations({
                userId: 77,
                itemId: 7,
                versionId,
                shareToken: '',
                nonce: 'synthetic-nonce',
                isCurrent: () => true,
                signal: new AbortController().signal,
            }),
        ).rejects.toThrow('Invalid reader annotation context.');
        expect(fetchMock).not.toHaveBeenCalled();
    },
);
