import { afterEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import apiFetch from '@wordpress/api-fetch';
import { useReaderAssetSource, type ReaderAssetSource } from '../useReaderAssetSource';
import { readerPayload } from '../__fixtures__/readerState';
import { installBookCacheFakes } from '../__fixtures__/readerBookCacheFakes';
import { hasCachedBook, readCachedBook, storeCachedBook } from '../readerBookCache';
import type { ReaderPayload } from '../readerPayload';

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
const contentKey = 'b'.repeat(32);
const payload = (assetUrl = '/asset?cap=1', key = contentKey): ReaderPayload => {
    const value = readerPayload(8, 7);
    value.asset_url = assetUrl;
    value.version.content_key = key;
    value.version.file_size = 2048;
    return value;
};

let current = true;
const owner = { isCurrent: () => current };
let source: ReaderAssetSource | null = null;
const Harness = (props: { payload: ReaderPayload; shareToken: string }) => {
    source = useReaderAssetSource({ owner, nonce: 'nonce-17', ...props });
    return null;
};
const unmounts: Array<() => void> = [];
const mount = async (shareToken = 'share-secret') => {
    const root = createRoot(document.createElement('div'));
    const render = (props: { payload: ReaderPayload; shareToken: string }) =>
        act(async () => root.render(<Harness {...props} />));
    await render({ payload: payload(), shareToken });
    unmounts.push(() => act(() => root.unmount()));
    return render;
};
const required = () => {
    if (!source) throw new Error('Expected a reader asset source');
    return source;
};

afterEach(() => {
    for (const unmount of unmounts.splice(0)) unmount();
    fetchMock.mockReset();
    current = true;
    source = null;
});

test('a renewed link comes from the same version, with the share token', async () => {
    await mount();
    fetchMock.mockResolvedValue(payload('/asset?cap=2'));
    await expect(required().renewAssetUrl()).resolves.toBe('/asset?cap=2');
    const request = fetchMock.mock.calls[0]?.[0];
    expect(request?.path).toMatch(/^reader\/versions\/8\?_reader_asset_refresh=\d+$/);
    expect(request?.headers).toEqual({
        'X-Free-Library-Share-Token': 'share-secret',
        'X-WP-Nonce': 'nonce-17',
    });
});

test('renewal refuses other bytes and a retired reader', async () => {
    await mount();
    fetchMock.mockResolvedValue(payload('/asset?cap=2', 'c'.repeat(32)));
    await expect(required().renewAssetUrl()).rejects.toThrow('reader_asset_changed');
    current = false;
    fetchMock.mockClear();
    await expect(required().renewAssetUrl()).rejects.toThrow('reader_asset_retired');
    expect(fetchMock).not.toHaveBeenCalled();
});

test('the source survives an unrelated payload update and is never stored for a share read', async () => {
    const render = await mount();
    const first = required();
    expect(first).toMatchObject({ versionId: 8, contentKey, fileSize: 2048, storable: false });
    const updated = payload();
    updated.item.can_share = false;
    await render({ payload: updated, shareToken: 'share-secret' });
    expect(required()).toBe(first);
    await render({ payload: updated, shareToken: '' });
    expect(required().storable).toBe(true);
});

test('a private item is never stored; a members-only one is', async () => {
    const render = await mount('');
    const visible = (visibility: string) => {
        const value = payload();
        value.item.visibility = visibility;
        return value;
    };
    await render({ payload: visible('private'), shareToken: '' });
    expect(required().storable).toBe(false);
    await render({ payload: visible('members_only'), shareToken: '' });
    expect(required().storable).toBe(true);
});

test('a private item or a share read removes this person’s kept copies of the version', async () => {
    const { restore } = installBookCacheFakes(17);
    const flush = () => act(async () => new Promise((resolve) => setTimeout(resolve, 0)));
    const keep = async () => {
        for (const versionId of [8, 9])
            await storeCachedBook({ versionId, contentKey }, new Uint8Array(64).fill(1), {
                shareRead: false,
            });
    };
    try {
        await keep();
        const render = await mount('');
        await flush();
        expect(hasCachedBook({ versionId: 8, contentKey })).toBe(true);

        // Kept while public, then made private.
        const hidden = payload();
        hidden.item.visibility = 'private';
        await render({ payload: hidden, shareToken: '' });
        await flush();
        expect(hasCachedBook({ versionId: 8, contentKey })).toBe(false);
        expect(await readCachedBook({ versionId: 8, contentKey })).toBeNull();
        expect(await readCachedBook({ versionId: 9, contentKey })).not.toBeNull();

        await render({ payload: payload(), shareToken: '' });
        await keep();
        await render({ payload: payload(), shareToken: 'share-secret' });
        await flush();
        expect(hasCachedBook({ versionId: 8, contentKey })).toBe(false);
        expect(hasCachedBook({ versionId: 9, contentKey })).toBe(true);
    } finally {
        restore();
    }
});
