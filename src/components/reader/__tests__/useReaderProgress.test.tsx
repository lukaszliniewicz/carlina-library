import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import apiFetch from '@wordpress/api-fetch';
import { useReaderProgress } from '../readerProgress';
import { readerProgressStorageKey } from '../readerProgressRecords';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing useReaderProgress fixture value.');
    return value;
}

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
type Options = Parameters<typeof useReaderProgress>[0];
const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
const onError = jest.fn<(failed: boolean) => void>();
const now = Date.parse('2026-10-16T12:00:00Z');
let principal = 100;
let options: Options;
const key = () => readerProgressStorageKey({ userId: options.userId, itemId: 1, versionId: 2 });
const location = (page: number) => ({
    format: 'pdf' as const,
    locator: { page },
    progress_percent: page,
    observed_at: Date.now(),
    key: `pdf:${page}`,
});
const response = (data: unknown) => ({
    id: 5,
    user_id: options.userId,
    ...(typeof data === 'object' && data !== null ? data : {}),
    created_at: '2026-10-16 12:00:00',
    updated_at: '2026-10-16 12:00:00',
    last_read_at: '2026-10-16 12:00:00',
    updated_at_epoch: now / 1000,
});
const mounted: Array<{ root: ReturnType<typeof createRoot>; host: HTMLElement }> = [];
const mount = (initial = options) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    const entry = { root, host };
    mounted.push(entry);
    const Harness = (props: Options) => {
        useReaderProgress(props);
        return null;
    };
    const render = (props: Options) => act(() => root.render(<Harness {...props} />));
    render(initial);
    return {
        render,
        unmount: () => {
            act(() => root.unmount());
            mounted.splice(mounted.indexOf(entry), 1);
            host.remove();
        },
    };
};
const tick = async () => {
    await act(async () => {
        jest.advanceTimersByTime(2500);
    });
};
const online = async () => {
    await act(async () => {
        window.dispatchEvent(new Event('online'));
    });
};
beforeEach(() => {
    jest.useFakeTimers().setSystemTime(now);
    principal++;
    options = {
        payload: { item: { id: 1 }, version: { id: 2 } },
        location: location(8),
        enabled: true,
        loading: false,
        readyAt: { current: now - 1 },
        shareToken: 'synthetic-token',
        userId: principal,
        nonce: 'synthetic-nonce',
        onError,
    };
    window.freeLibrarySettings = {
        ...window.freeLibrarySettings,
        user_id: principal,
        rest_nonce: options.nonce,
        is_logged_in: true,
    };
    sessionStorage.clear();
    onError.mockReset();
    fetchMock.mockReset().mockImplementation(async ({ data }) => response(data));
});
afterEach(async () => {
    await act(async () => {
        for (const { root, host } of mounted.splice(0)) {
            root.unmount();
            host.remove();
        }
    });
    jest.clearAllTimers();
    jest.useRealTimers();
    jest.restoreAllMocks();
});

test('sends captured principal credentials and clears recovery only after a matching response', async () => {
    mount();
    expect(sessionStorage.getItem(key())).not.toBeNull();
    await tick();
    expect(fetchMock).toHaveBeenCalledWith(
        expect.objectContaining({
            path: 'reader/progress',
            method: 'PUT',
            keepalive: true,
            headers: {
                'X-WP-Nonce': 'synthetic-nonce',
                'X-Free-Library-Share-Token': 'synthetic-token',
            },
            data: {
                expected_user_id: options.userId,
                item_id: 1,
                version_id: 2,
                format: 'pdf',
                locator: { page: 8 },
                progress_percent: 8,
            },
        }),
    );
    expect(sessionStorage.getItem(key())).toBeNull();
    expect(onError).toHaveBeenLastCalledWith(false);
});

test('unconfirmed responses retain recovery and retry on reconnect', async () => {
    fetchMock.mockResolvedValueOnce({});
    mount();
    await tick();
    expect(sessionStorage.getItem(key())).not.toBeNull();
    expect(onError).toHaveBeenLastCalledWith(true);
    await online();
    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(sessionStorage.getItem(key())).toBeNull();
    expect(onError).toHaveBeenLastCalledWith(false);
});

test.each(['principal', 'nonce', 'logout'])(
    'a changed %s prevents a queued write even before React rerenders',
    async (change) => {
        mount();
        if (change === 'principal') window.freeLibrarySettings.user_id++;
        if (change === 'nonce') window.freeLibrarySettings.rest_nonce = 'replacement-nonce';
        if (change === 'logout') window.freeLibrarySettings.is_logged_in = false;
        await tick();
        await online();
        expect(fetchMock).not.toHaveBeenCalled();
        expect(sessionStorage.getItem(key())).not.toBeNull();
        expect(onError).not.toHaveBeenCalled();
    },
);

test('a late response from the old credentials cannot clear newer recovery or notify the new reader', async () => {
    let complete: (value: unknown) => void = () => undefined;
    let completeNew: (value: unknown) => void = () => undefined;
    fetchMock.mockImplementationOnce(
        () =>
            new Promise((resolve) => {
                complete = resolve;
            }),
    );
    fetchMock.mockImplementationOnce(
        () =>
            new Promise((resolve) => {
                completeNew = resolve;
            }),
    );
    const view = mount();
    await tick();
    const oldRequest = required(fetchMock.mock.calls[0])[0];
    window.freeLibrarySettings.rest_nonce = 'replacement-nonce';
    const newer = { ...options, nonce: 'replacement-nonce', location: location(9) };
    view.render(newer);
    const retained = sessionStorage.getItem(key());
    await tick();
    expect(fetchMock).toHaveBeenCalledTimes(1);
    await act(async () => complete(response(oldRequest.data)));
    expect(sessionStorage.getItem(key())).toBe(retained);
    expect(onError).not.toHaveBeenCalled();
    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(required(fetchMock.mock.calls[1])[0].headers).toMatchObject({
        'X-WP-Nonce': 'replacement-nonce',
    });
    await act(async () => completeNew(response(required(fetchMock.mock.calls[1])[0].data)));
    expect(sessionStorage.getItem(key())).toBeNull();
});

test('queued observations keep their original credential proof after a session change', async () => {
    const view = mount();
    window.freeLibrarySettings.rest_nonce = 'replacement-nonce';
    view.render({ ...options, nonce: 'replacement-nonce', loading: true, location: null });
    await tick();
    await online();
    expect(fetchMock).not.toHaveBeenCalled();
    expect(sessionStorage.getItem(key())).not.toBeNull();
    view.render({ ...options, nonce: 'replacement-nonce', location: location(9) });
    await tick();
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(required(fetchMock.mock.calls[0])[0].data).toMatchObject({ locator: { page: 9 } });
    expect(sessionStorage.getItem(key())).toBeNull();
});

test('departure and immediate reopen share the serial writer within the same session', async () => {
    let complete: (value: unknown) => void = () => undefined;
    fetchMock.mockImplementationOnce(
        () =>
            new Promise((resolve) => {
                complete = resolve;
            }),
    );
    const first = mount();
    await tick();
    const oldData = required(fetchMock.mock.calls[0])[0].data;
    first.unmount();
    mount({ ...options, location: location(9) });
    await tick();
    expect(fetchMock).toHaveBeenCalledTimes(1);
    await act(async () => complete(response(oldData)));
    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(required(fetchMock.mock.calls[1])[0].data).toMatchObject({ locator: { page: 9 } });
    expect(sessionStorage.getItem(key())).toBeNull();
});

test('loading, zero readiness and old observations cannot enqueue a location', async () => {
    const view = mount({ ...options, loading: true });
    await tick();
    view.render({ ...options, readyAt: { current: 0 } });
    await tick();
    view.render({ ...options, readyAt: { current: now + 1 } });
    await tick();
    expect(fetchMock).not.toHaveBeenCalled();
    expect(sessionStorage.getItem(key())).toBeNull();
});

test('a member page turn made while progress loads is saved once ready, an opening place is not', async () => {
    const view = mount({ ...options, loading: true, location: location(1) });
    await tick();
    expect(fetchMock).not.toHaveBeenCalled();
    view.render({
        ...options,
        loading: true,
        location: { ...location(9), user_initiated: true },
    });
    await tick();
    expect(fetchMock).not.toHaveBeenCalled();
    view.render({
        ...options,
        loading: false,
        location: { ...location(9), user_initiated: true },
        readyAt: { current: now + 10000 },
    });
    await tick();
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(required(fetchMock.mock.calls[0])[0].data).toMatchObject({ locator: { page: 9 } });
});

test('engine location keys emitted before progress is ready are not a member turn and never overwrite the saved place', async () => {
    const view = mount({ ...options, loading: true, location: location(1) });
    await tick();
    // A chapter start followed by an engine re-layout key, neither user-initiated.
    view.render({ ...options, loading: true, location: location(2) });
    await tick();
    view.render({
        ...options,
        loading: false,
        location: location(2),
        readyAt: { current: now + 10000 },
    });
    await tick();
    expect(fetchMock).not.toHaveBeenCalled();
    expect(sessionStorage.getItem(key())).toBeNull();
});

test('a failed saved-progress read lets only a member turn overwrite the saved place', async () => {
    const view = mount({ ...options, savedProgressUnavailable: true, location: location(1) });
    await tick();
    // The engine's opening location is not a turn: the saved place may still arrive.
    expect(fetchMock).not.toHaveBeenCalled();
    expect(sessionStorage.getItem(key())).toBeNull();
    view.render({
        ...options,
        savedProgressUnavailable: true,
        location: { ...location(3), user_initiated: true },
    });
    await tick();
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(required(fetchMock.mock.calls[0])[0].data).toMatchObject({ locator: { page: 3 } });
});

test('unavailable optional storage does not prevent a confirmed save', async () => {
    jest.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
        throw new Error('synthetic blocked storage');
    });
    mount();
    await tick();
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(onError).toHaveBeenLastCalledWith(false);
});
