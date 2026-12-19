import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import { useCollectionCreation } from '../useCollectionCreation';
import { CollectionCreationReceipt } from '../../services/collectionCreation';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing collection creation fixture value.');
    return value;
}

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
type Options = Parameters<typeof useCollectionCreation>[0];
const onCreated = jest.fn<(receipt: CollectionCreationReceipt) => void>();
const onRefused = jest.fn<() => void>();
const onReviewRequired = jest.fn<() => void>();
const onRefreshFailure = jest.fn<() => void>();
const onContextChange = jest.fn<() => void>();
const reload = jest.fn<() => Promise<void>>();
const defaults: Options = {
    contextKey: 'principal7/nonce1',
    enabled: true,
    input: {
        title: ' A collection ',
        description: 'Description',
        parent_id: 3,
        visibility: 'private',
        display_mode: 'items',
    },
    onCreated,
    onRefused,
    onReviewRequired,
    onRefreshFailure,
    onContextChange,
    reload,
};
let pending: Array<{
    resolve: (value: unknown) => void;
    reject: (error: unknown) => void;
    signal: AbortSignal | null | undefined;
}>;
const mounted: Array<{ root: ReturnType<typeof createRoot>; host: HTMLElement }> = [];
const mount = () => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    mounted.push({ root, host });
    let latest: ReturnType<typeof useCollectionCreation> | undefined;
    const Harness = (options: Options) => {
        latest = useCollectionCreation(options);
        return null;
    };
    const render = (options: Options) => act(() => root.render(<Harness {...options} />));
    render(defaults);
    return { render, latest: () => required(latest), unmount: () => act(() => root.unmount()) };
};
const flush = () =>
    act(async () => {
        for (let n = 0; n < 12; n++) await Promise.resolve();
    });
beforeEach(() => {
    pending = [];
    for (const callback of [
        onCreated,
        onRefused,
        onReviewRequired,
        onRefreshFailure,
        onContextChange,
    ])
        callback.mockReset();
    reload.mockReset().mockResolvedValue(undefined);
    fetchMock
        .mockReset()
        .mockImplementation(
            ({ signal }) =>
                new Promise((resolve, reject) => pending.push({ resolve, reject, signal })),
        );
});
afterEach(() => {
    for (const { root, host } of mounted.splice(0)) {
        act(() => root.unmount());
        host.remove();
    }
});

test('reserves synchronously and submits only canonical fields, then acknowledges a native identity', async () => {
    const view = mount();
    view.render({
        ...defaults,
        input: { ...defaults.input, ...{ status: 'publish', item_ids: [2] } },
    });
    act(() => {
        void view.latest().create();
        void view.latest().create();
    });
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(required(fetchMock.mock.calls[0])[0]).toMatchObject({
        path: 'collections',
        method: 'POST',
        data: {
            title: 'A collection',
            description: 'Description',
            parent_id: 3,
            visibility: 'private',
            display_mode: 'items',
        },
    });
    expect(required(fetchMock.mock.calls[0])[0].data).not.toHaveProperty('status');
    expect(required(fetchMock.mock.calls[0])[0].data).not.toHaveProperty('item_ids');
    expect(view.latest().isCreating).toBe(true);
    required(pending[0]).resolve({ id: '42' });
    await flush();
    expect(onCreated).toHaveBeenCalledWith({ kind: 'committed', id: 42, followup: 'complete' });
    expect(reload).toHaveBeenCalledTimes(1);
    expect(view.latest().isCreating).toBe(false);
});

test.each(['cache', 'read'] as const)(
    'a checked committed %s failure is acknowledged once instead of retried',
    async (followup) => {
        const view = mount();
        act(() => {
            void view.latest().create();
        });
        required(pending[0]).reject({
            code: `collection_creation_committed_${followup}_failed`,
            data: { status: 500, creation_committed: true, id: 42 },
        });
        await flush();
        expect(onCreated).toHaveBeenCalledWith({ kind: 'committed', id: 42, followup });
        expect(onReviewRequired).not.toHaveBeenCalled();
        expect(onRefused).not.toHaveBeenCalled();
        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(reload).toHaveBeenCalledTimes(1);
    },
);

test.each([
    { code: 'bad_request', data: { status: 400 } },
    { code: 'forbidden', data: { status: 403 } },
    {
        code: 'rest_parent_collection_forbidden',
        data: { status: 403, transaction_outcome: 'rolled_back' },
    },
    { code: 'collection_storage_unavailable', data: { status: 503 } },
    { code: 'db_error', data: { status: 500, transaction_outcome: 'rolled_back' } },
])(
    'a finite refusal permits a deliberate new attempt without refreshing or claiming creation: %j',
    async (error) => {
        const view = mount();
        act(() => {
            void view.latest().create();
        });
        required(pending[0]).reject(error);
        await flush();
        expect(onRefused).toHaveBeenCalledTimes(1);
        expect(onCreated).not.toHaveBeenCalled();
        expect(reload).not.toHaveBeenCalled();
        act(() => {
            void view.latest().create();
        });
        expect(fetchMock).toHaveBeenCalledTimes(2);
    },
);

test.each([
    new Error('Transport interrupted'),
    { code: 'db_error', data: { status: 500, transaction_outcome: 'unverified' } },
    {
        code: 'collection_creation_committed_cache_failed',
        data: { status: 500, creation_committed: 'true', id: 42 },
    },
    {
        code: 'collection_creation_committed_read_failed',
        data: { status: 500, creation_committed: true, id: 0 },
    },
    {
        code: 'collection_creation_committed_cache_failed',
        data: { status: 500, creation_committed: true, id: '42' },
    },
    {
        code: 'collection_creation_committed_cache_failed',
        data: { status: 500, creation_committed: true, id: 42, transaction_outcome: 'unverified' },
    },
    { code: 'forbidden', data: { status: 403, creation_committed: true } },
])('uncertain or malformed failures hold the form until explicit discard: %j', async (error) => {
    const view = mount();
    act(() => {
        void view.latest().create();
    });
    required(pending[0]).reject(error);
    await flush();
    expect(onCreated).not.toHaveBeenCalled();
    expect(onRefused).not.toHaveBeenCalled();
    expect(view.latest().needsReview).toBe(true);
    act(() => {
        void view.latest().create();
    });
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(reload).toHaveBeenCalledTimes(1);
    act(() => {
        expect(view.latest().reset()).toBe(true);
    });
    act(() => {
        void view.latest().create();
    });
    expect(fetchMock).toHaveBeenCalledTimes(2);
});

test.each([
    {},
    { id: 0 },
    { id: true },
    { id: '042' },
    { id: '9007199254740992' },
    { id: 42, code: 'db_error' },
])('a malformed successful response cannot clear or retry the draft: %j', async (response) => {
    const view = mount();
    act(() => {
        void view.latest().create();
    });
    required(pending[0]).resolve(response);
    await flush();
    expect(onCreated).not.toHaveBeenCalled();
    expect(view.latest().needsReview).toBe(true);
});

test('a replacement draft keeps its values and cannot inherit an earlier submission acknowledgement', async () => {
    const view = mount();
    act(() => {
        void view.latest().create();
        expect(view.latest().reset()).toBe(false);
    });
    view.render({ ...defaults, input: { ...defaults.input, title: 'Replacement draft' } });
    expect(required(pending[0]).signal?.aborted).toBe(true);
    required(pending[0]).resolve({ id: 42 });
    await flush();
    expect(onCreated).not.toHaveBeenCalled();
    expect(onContextChange).toHaveBeenCalledTimes(1);
    expect(view.latest().needsReview).toBe(true);
    act(() => {
        void view.latest().create();
    });
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

test.each(['principal8/nonce1', 'principal7/nonce2'])(
    'stale completion cannot clear a replacement operation in %s',
    async (contextKey) => {
        const view = mount();
        act(() => {
            void view.latest().create();
        });
        view.render({ ...defaults, contextKey });
        expect(required(pending[0]).signal?.aborted).toBe(true);
        act(() => {
            void view.latest().create();
        });
        required(pending[0]).resolve({ id: 42 });
        await flush();
        expect(onCreated).not.toHaveBeenCalled();
        expect(reload).not.toHaveBeenCalled();
        expect(view.latest().isCreating).toBe(true);
        required(pending[1]).resolve({ id: 43 });
        await flush();
        expect(onCreated).toHaveBeenCalledWith({ kind: 'committed', id: 43, followup: 'complete' });
    },
);

test('a hidden form retains its review requirement when reopened', async () => {
    const view = mount();
    act(() => {
        void view.latest().create();
    });
    view.render({ ...defaults, enabled: false });
    required(pending[0]).resolve({ id: 42 });
    await flush();
    expect(onCreated).not.toHaveBeenCalled();
    expect(onReviewRequired).not.toHaveBeenCalled();
    expect(reload).not.toHaveBeenCalled();
    view.render(defaults);
    expect(view.latest().needsReview).toBe(true);
    act(() => {
        void view.latest().create();
    });
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

test('unmount aborts delivery without reporting success or refreshing a replacement view', async () => {
    const view = mount();
    act(() => {
        void view.latest().create();
    });
    view.unmount();
    expect(required(pending[0]).signal?.aborted).toBe(true);
    required(pending[0]).resolve({ id: 42 });
    await flush();
    expect(onCreated).not.toHaveBeenCalled();
    expect(onReviewRequired).not.toHaveBeenCalled();
    expect(reload).not.toHaveBeenCalled();
});

test('failed list refresh follows confirmed creation without turning it into a failed save', async () => {
    reload.mockRejectedValueOnce(new Error('Read unavailable'));
    const view = mount();
    act(() => {
        void view.latest().create();
    });
    required(pending[0]).resolve({ id: 42 });
    await flush();
    expect(onCreated).toHaveBeenCalledTimes(1);
    expect(onRefreshFailure).toHaveBeenCalledTimes(1);
    expect(onRefused).not.toHaveBeenCalled();
    expect(view.latest().needsReview).toBe(false);
});

test('a newer submission suppresses an older list-refresh error', async () => {
    let rejectRead!: (error: unknown) => void;
    reload.mockImplementationOnce(
        () =>
            new Promise((resolve, reject) => {
                void resolve;
                rejectRead = reject;
            }),
    );
    const view = mount();
    act(() => {
        void view.latest().create();
    });
    required(pending[0]).resolve({ id: 42 });
    await flush();
    act(() => {
        void view.latest().create();
    });
    rejectRead(new Error('Old read failed'));
    await flush();
    expect(onRefreshFailure).not.toHaveBeenCalled();
    expect(view.latest().isCreating).toBe(true);
});
