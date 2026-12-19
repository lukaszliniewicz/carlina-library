import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import { useSavedBookCollection } from '../useSavedBookCollection';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing saved-book command fixture value.');
    return value;
}

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
type Options = Parameters<typeof useSavedBookCollection>[0];
const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
const onSaved = jest.fn<(added: number) => void>();
const onFailure = jest.fn<() => void>();
const onFollowupFailure = jest.fn<(added: number) => void>();
const reload = jest.fn<() => Promise<void>>();
let workspaceCurrent = true;
const captureReadGuard = () => () => workspaceCurrent;
const defaults: Options = {
    enabled: true,
    collectionId: 7,
    itemIds: [11, 12],
    captureReadGuard,
    onSaved,
    onFailure,
    onFollowupFailure,
    reload,
};
type Pending = {
    resolve: (value: unknown) => void;
    reject: (error: unknown) => void;
    signal: AbortSignal | undefined | null;
};
let pending: Pending[];
const receipt = (id = 7, add = [11, 12], count = 1) => ({
    id,
    add_item_ids: add,
    remove_item_ids: [],
    added_count: count,
    removed_count: 0,
    changed: count > 0,
});
const mounted: Array<{ root: ReturnType<typeof createRoot>; host: HTMLElement }> = [];
const mount = (initial: Options = defaults) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    mounted.push({ root, host });
    let latest: ReturnType<typeof useSavedBookCollection> | undefined;
    const Harness = (options: Options) => {
        latest = useSavedBookCollection(options);
        return <p>{latest.isAdding ? 'pending' : 'ready'}</p>;
    };
    const render = (options: Options) => act(() => root.render(<Harness {...options} />));
    render(initial);
    return { render, latest: () => required(latest) };
};
const flush = async () =>
    act(async () => {
        for (let turn = 0; turn < 10; turn++) await Promise.resolve();
    });
beforeEach(() => {
    workspaceCurrent = true;
    pending = [];
    onSaved.mockReset();
    onFailure.mockReset();
    onFollowupFailure.mockReset();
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

test('makes one additive request, reserves synchronously and reports the actual added count', async () => {
    const view = mount();
    act(() => {
        void view.latest().add();
        void view.latest().add();
    });
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(required(fetchMock.mock.calls[0])[0]).toMatchObject({
        path: 'collections/7/items',
        method: 'PATCH',
        data: { add_item_ids: [11, 12], remove_item_ids: [] },
    });
    expect(view.latest().isAdding).toBe(true);
    expect(reload).not.toHaveBeenCalled();
    required(pending[0]).resolve(receipt());
    await flush();
    expect(onSaved).toHaveBeenCalledWith(1);
    expect(reload).toHaveBeenCalledTimes(1);
    expect(view.latest().isAdding).toBe(false);
});

test.each(['selection', 'collection', 'principal'])(
    'an old completion cannot finish changed %s or clear its pending operation',
    async (change) => {
        const view = mount();
        act(() => {
            void view.latest().add();
        });
        const replacement = {
            ...defaults,
            ...(change === 'selection'
                ? { itemIds: [33] }
                : change === 'collection'
                  ? { collectionId: 8 }
                  : { captureReadGuard: () => () => true }),
        };
        view.render(replacement);
        expect(required(pending[0]).signal?.aborted).toBe(true);
        act(() => {
            void view.latest().add();
        });
        required(pending[0]).resolve(receipt());
        await flush();
        expect(onSaved).not.toHaveBeenCalled();
        expect(reload).not.toHaveBeenCalled();
        expect(view.latest().isAdding).toBe(true);
        required(pending[1]).resolve(receipt(replacement.collectionId, replacement.itemIds));
        await flush();
        expect(onSaved).toHaveBeenCalledTimes(1);
        expect(reload).toHaveBeenCalledTimes(1);
    },
);

test('a stale workspace read cannot authorize starting or finishing a write', async () => {
    const view = mount();
    workspaceCurrent = false;
    act(() => {
        void view.latest().add();
    });
    expect(fetchMock).not.toHaveBeenCalled();
    workspaceCurrent = true;
    act(() => {
        void view.latest().add();
    });
    workspaceCurrent = false;
    required(pending[0]).resolve(receipt());
    await flush();
    expect(onSaved).not.toHaveBeenCalled();
    expect(reload).not.toHaveBeenCalled();
    // The revoked guard stops the effects, not the release of the pending state.
    expect(view.latest().isAdding).toBe(false);
});

test.each([
    undefined,
    { ...receipt(), id: 8 },
    { ...receipt(), added_count: 3 },
    { ...receipt(), add_item_ids: [12, 11] },
    { ...receipt(), changed: false },
])(
    'unverified acknowledgements preserve selection and refresh only after the request settles',
    async (reply) => {
        const view = mount();
        act(() => {
            void view.latest().add();
        });
        expect(reload).not.toHaveBeenCalled();
        required(pending[0]).resolve(reply);
        await flush();
        expect(onSaved).not.toHaveBeenCalled();
        expect(onFailure).toHaveBeenCalledTimes(1);
        expect(reload).toHaveBeenCalledTimes(1);
    },
);

test('a transport failure triggers one fresh read without a rollback claim', async () => {
    const view = mount();
    act(() => {
        void view.latest().add();
    });
    required(pending[0]).reject(new Error('synthetic transport failure'));
    await flush();
    expect(onSaved).not.toHaveBeenCalled();
    expect(onFailure).toHaveBeenCalledTimes(1);
    expect(reload).toHaveBeenCalledTimes(1);
});

test('an exact committed cache failure is reported as saved with an unfinished follow-up', async () => {
    const view = mount();
    act(() => {
        void view.latest().add();
    });
    required(pending[0]).reject({
        code: 'collection_membership_committed_cache_failed',
        data: { membership_committed: true, receipt: receipt() },
    });
    await flush();
    expect(onSaved).not.toHaveBeenCalled();
    expect(onFailure).not.toHaveBeenCalled();
    expect(onFollowupFailure).toHaveBeenCalledWith(1);
    expect(reload).toHaveBeenCalledTimes(1);
});

test('a forged committed marker with a wrong receipt remains unconfirmed', async () => {
    const view = mount();
    act(() => {
        void view.latest().add();
    });
    required(pending[0]).reject({
        code: 'collection_membership_committed_cache_failed',
        data: { membership_committed: true, receipt: receipt(9) },
    });
    await flush();
    expect(onFollowupFailure).not.toHaveBeenCalled();
    expect(onFailure).toHaveBeenCalledTimes(1);
});

test.each([
    { enabled: false },
    { itemIds: [] },
    { itemIds: Array.from({ length: 201 }, (_, index) => index + 1) },
])('refuses an unavailable or oversized operation before transport', async (extra) => {
    const view = mount({ ...defaults, ...extra });
    act(() => {
        void view.latest().add();
    });
    await flush();
    expect(fetchMock).not.toHaveBeenCalled();
    expect(reload).not.toHaveBeenCalled();
});
