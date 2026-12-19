import { act, StrictMode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { libraryReadRequest, type LibraryReadOptions } from '../../../utils/libraryReadRequest';
import { editionDescriptor } from '../../../translation/relatedEditionTestFixture';
import { commentSettingsFixture } from '../../comments/commentTestFixture';
import type { FreeLibrarySettings } from '../../../types';
import { useRelatedEditionsRead } from '../useRelatedEditionsRead';

let mockSettings: FreeLibrarySettings;
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../../utils/libraryReadRequest')>(
        '../../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
type Read = ReturnType<typeof useRelatedEditionsRead>;
type Pending = {
    options: LibraryReadOptions;
    resolve: (value: unknown) => void;
    reject: (value: unknown) => void;
};
const readMock = jest.mocked(libraryReadRequest);
let pending: Pending[];
let root: Root;
let host: HTMLDivElement;
let latest: Read;
let observations: Read[];
const priorSettings = window.freeLibrarySettings;
const required = <T,>(value: T | undefined): T => {
    if (value === undefined) throw new Error('Missing related-edition fixture.');
    return value;
};
const Harness = ({ itemId, token }: { itemId: number | string; token: string }) => {
    latest = useRelatedEditionsRead(itemId, token);
    observations.push(latest);
    return <p>{latest.model?.sources[0]?.title ?? latest.status}</p>;
};
const render = (itemId: number | string = 10, token = 'synthetic-share', strict = false) => {
    window.freeLibrarySettings = mockSettings;
    act(() =>
        root.render(
            strict ? (
                <StrictMode>
                    <Harness itemId={itemId} token={token} />
                </StrictMode>
            ) : (
                <Harness itemId={itemId} token={token} />
            ),
        ),
    );
};
const settle = async (operation: () => void) => {
    await act(async () => {
        operation();
        await Promise.resolve();
    });
};
beforeEach(() => {
    mockSettings = commentSettingsFixture();
    pending = [];
    observations = [];
    readMock
        .mockReset()
        .mockImplementation(
            (options) =>
                new Promise((resolve, reject) => pending.push({ options, resolve, reject })),
        );
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    window.freeLibrarySettings = priorSettings;
});

test('captures the endpoint and anonymous sharing without a cookie nonce', async () => {
    mockSettings = commentSettingsFixture({ is_logged_in: false, user_id: 0, rest_nonce: '' });
    render();
    const first = required(pending[0]);
    expect(first.options).toMatchObject({
        path: 'items/10/document-resource',
        restUrl: mockSettings.rest_url,
    });
    expect(first.options.headers).toEqual({ 'X-Free-Library-Share-Token': 'synthetic-share' });
    expect(first.options.path).not.toContain('synthetic-share');
    await settle(() => first.resolve(editionDescriptor()));
    expect(latest.status).toBe('ready');
    expect(latest.model?.sources[0]?.path).toBe('/item/source-edition');
});
test('ignores late success and late failure when transport ignores cancellation', async () => {
    render();
    const first = required(pending[0]);
    render(11);
    const second = required(pending[1]);
    expect(first.options.signal.aborted).toBe(true);
    await settle(() => second.resolve(editionDescriptor(11)));
    await settle(() => first.resolve(editionDescriptor()));
    expect(latest.model?.itemId).toBe(11);
    render(12);
    const third = required(pending[2]);
    render(13);
    await settle(() => required(pending[3]).resolve(editionDescriptor(13)));
    await settle(() => third.reject(new Error('obsolete failure')));
    expect(latest.status).toBe('ready');
    expect(latest.model?.itemId).toBe(13);
});
test.each([
    { label: 'item', itemId: 11, token: 'synthetic-share', settings: {} },
    { label: 'share token', itemId: 10, token: 'synthetic-new-share', settings: {} },
    { label: 'account', itemId: 10, token: 'synthetic-share', settings: { user_id: 8 } },
    {
        label: 'nonce',
        itemId: 10,
        token: 'synthetic-share',
        settings: { rest_nonce: 'synthetic-next-nonce' },
    },
    {
        label: 'endpoint',
        itemId: 10,
        token: 'synthetic-share',
        settings: { rest_url: '/synthetic-next-rest/' },
    },
    {
        label: 'logout',
        itemId: 10,
        token: 'synthetic-share',
        settings: { user_id: 0, is_logged_in: false, rest_nonce: '' },
    },
])('clears the ready model synchronously on $label change', async ({ itemId, token, settings }) => {
    render();
    await settle(() => required(pending[0]).resolve(editionDescriptor()));
    expect(latest.model).not.toBeNull();
    const start = observations.length;
    const previous = latest;
    mockSettings = { ...mockSettings, ...settings };
    render(itemId, token);
    expect(observations.slice(start).every((read) => read.model === null)).toBe(true);
    expect(previous.current()).toBe(false);
    expect(latest.status).toBe('loading');
    await settle(() => required(pending[1]).resolve(editionDescriptor(itemId)));
    expect(latest.status).toBe('ready');
});
test('contains malformed required data, retries explicitly and ignores an obsolete retry callback', async () => {
    render();
    await settle(() => required(pending[0]).resolve({ item_id: 10, related_items: [] }));
    expect(latest.status).toBe('error');
    expect(latest.model).toBeNull();
    const oldRetry = latest.retry;
    act(() => latest.retry());
    expect(pending).toHaveLength(2);
    await settle(() =>
        required(pending[1]).resolve(
            editionDescriptor(10, { related_items: [], language_codes: [] }),
        ),
    );
    expect(latest.status).toBe('ready');
    expect(latest.model?.languages).toEqual([]);
    act(() => oldRetry());
    expect(pending).toHaveLength(2);
});
test('refuses same-scope retry after invalid nonce and resumes only with fresh settings', async () => {
    render();
    await settle(() =>
        required(pending[0]).reject({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } }),
    );
    expect(latest.status).toBe('session');
    expect(latest.current()).toBe(false);
    act(() => latest.retry());
    expect(pending).toHaveLength(1);
    mockSettings = { ...mockSettings, rest_nonce: 'synthetic-refreshed' };
    render();
    expect(required(pending[1]).options.headers['X-WP-Nonce']).toBe('synthetic-refreshed');
    await settle(() => required(pending[1]).resolve(editionDescriptor()));
    expect(latest.status).toBe('ready');
});
test('rechecks global session/endpoint before admitting a pending response', async () => {
    render();
    window.freeLibrarySettings = {
        ...mockSettings,
        user_id: 999,
        rest_url: '/different-endpoint/',
    };
    await settle(() => required(pending[0]).resolve(editionDescriptor()));
    expect(latest.current()).toBe(false);
    expect(latest.model).toBeNull();
});
test('retains only the current StrictMode request and aborts the owned request on unmount', async () => {
    render(10, 'synthetic-share', true);
    expect(pending).toHaveLength(2);
    expect(required(pending[0]).options.signal.aborted).toBe(true);
    await settle(() => required(pending[1]).resolve(editionDescriptor()));
    await settle(() => required(pending[0]).resolve(editionDescriptor(11)));
    expect(latest.model?.itemId).toBe(10);
    const current = latest.current;
    act(() => root.render(null));
    expect(required(pending[1]).options.signal.aborted).toBe(true);
    expect(current()).toBe(false);
});
test.each([0, -1, '0010', '10x', Number.NaN])(
    'does not issue a request for invalid item identity %s',
    (itemId) => {
        render(itemId);
        expect(pending).toHaveLength(0);
        expect(latest.status).toBe('error');
    },
);
