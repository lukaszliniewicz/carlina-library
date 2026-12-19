import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act, useState } from 'react';
import { createRoot } from 'react-dom/client';
import apiFetch from '@wordpress/api-fetch';
import { useReadingPagination } from '../useReadingPagination';
import { ReadingAnnotation, readReadingAnnotations } from '../workspaceRecords';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing useReadingPagination fixture value.');
    return value;
}

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
type Options = Omit<Parameters<typeof useReadingPagination<ReadingAnnotation>>[0], 'setRows'>;
const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
const onError = jest.fn();
let workspaceCurrent = true;
const captureReadGuard = () => () => workspaceCurrent;
const defaults: Options = {
    queryPath: 'reader/annotations?limit=100&offset=0',
    unfiltered: true,
    enabled: true,
    initialOffset: 100,
    initialTotal: null,
    captureReadGuard,
    readPage: readReadingAnnotations,
    onError,
};
const row = (id: number): ReadingAnnotation => ({
    id,
    item_id: id,
    version_id: id + 1000,
    format: 'pdf',
    annotation_type: 'note',
    locator: null,
    note: null,
    created_at: '2026-10-16 12:00:00',
    updated_at: '2026-10-16 12:00:00',
});
const mounted: Array<{ root: ReturnType<typeof createRoot>; host: HTMLElement }> = [];
const flush = async () =>
    act(async () => {
        for (let turn = 0; turn < 8; turn++) await Promise.resolve();
    });
const mount = (initial = defaults) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    const entry = { root, host };
    mounted.push(entry);
    let latest:
        (ReturnType<typeof useReadingPagination> & { rows: ReadingAnnotation[] }) | undefined;
    const Harness = (options: Options) => {
        const [rows, setRows] = useState(Array.from({ length: 100 }, (_, index) => row(index + 1)));
        latest = { ...useReadingPagination({ ...options, setRows }), rows };
        return <p>{rows.length}</p>;
    };
    const render = (options: Options) => act(() => root.render(<Harness {...options} />));
    render(initial);
    return {
        host,
        render,
        latest: () => required(latest),
        unmount: () => {
            act(() => root.unmount());
            mounted.splice(mounted.indexOf(entry), 1);
            host.remove();
        },
    };
};
const offsets = () =>
    fetchMock.mock.calls.map(([{ path }]) =>
        new URLSearchParams(String(path).split('?')[1]).get('offset'),
    );
beforeEach(() => {
    workspaceCurrent = true;
    fetchMock.mockReset().mockResolvedValue([]);
    onError.mockClear();
});
afterEach(() => {
    for (const { root, host } of mounted.splice(0)) {
        act(() => root.unmount());
        host.remove();
    }
});

test('same-turn double starts share one request and a short final page ends paging', async () => {
    let resolvePage: (value: unknown) => void = () => undefined;
    fetchMock.mockImplementation(() => new Promise((resolve) => (resolvePage = resolve)));
    const view = mount();
    act(() => {
        void view.latest().loadMore();
        void view.latest().loadMore();
    });
    expect(offsets()).toEqual(['100']);
    expect(view.latest().isLoadingMore).toBe(true);
    await act(async () => resolvePage([row(101)]));
    await flush();
    expect(view.latest().rows).toHaveLength(101);
    expect(view.latest().isLoadingMore).toBe(false);
    expect(view.latest().hasMore).toBe(false);
    await act(async () => view.latest().loadMore());
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

test.each(['rejected', 'malformed', 'oversized'])(
    'a %s page preserves the cursor and rows for an explicit retry',
    async (failure) => {
        if (failure === 'rejected') fetchMock.mockRejectedValueOnce(new Error('Private detail.'));
        else
            fetchMock.mockResolvedValueOnce(
                failure === 'malformed'
                    ? [{}]
                    : Array.from({ length: 101 }, (_, index) => row(index + 101)),
            );
        fetchMock.mockResolvedValueOnce([row(101)]);
        const view = mount();
        await act(async () => view.latest().loadMore());
        expect(view.latest().rows).toHaveLength(100);
        expect(view.latest().hasMore).toBe(true);
        expect(view.latest().isLoadingMore).toBe(false);
        expect(onError).toHaveBeenCalledTimes(1);
        await act(async () => view.latest().loadMore());
        expect(offsets()).toEqual(['100', '100']);
        expect(view.latest().rows.at(-1)?.id).toBe(101);
    },
);

test('overlapping pages advance by server row count while displayed identities remain unique', async () => {
    fetchMock.mockResolvedValueOnce(Array.from({ length: 100 }, (_, index) => row(index + 51)));
    const view = mount();
    await act(async () => view.latest().loadMore());
    expect(view.latest().rows).toHaveLength(150);
    expect(view.latest().hasMore).toBe(true);
    await act(async () => view.latest().loadMore());
    expect(offsets()).toEqual(['100', '200']);
    expect(view.latest().rows).toHaveLength(150);
    expect(view.latest().hasMore).toBe(false);
});

test.each<Partial<Options>>([
    { queryPath: 'reader/annotations?limit=100&offset=0&tag=new', unfiltered: false },
    { enabled: false },
    { captureReadGuard: () => () => true },
    { initialOffset: 99 },
])('context replacement aborts and refuses late pages and old callbacks', async (change) => {
    let resolvePage: (value: unknown) => void = () => undefined;
    fetchMock.mockImplementationOnce(() => new Promise((resolve) => (resolvePage = resolve)));
    const view = mount();
    const oldLoadMore = view.latest().loadMore;
    act(() => void oldLoadMore());
    const signal = required(fetchMock.mock.calls[0])[0].signal;
    view.render({ ...defaults, ...change });
    expect(signal?.aborted).toBe(true);
    await act(async () => resolvePage([row(999)]));
    await act(async () => oldLoadMore());
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(view.latest().rows).toHaveLength(100);
    expect(view.latest().isLoadingMore).toBe(false);
    expect(onError).not.toHaveBeenCalled();
});

test('a late rejected filter cannot report an error or finish a newer page', async () => {
    let rejectOld: (reason: unknown) => void = () => undefined;
    let resolveNew: (value: unknown) => void = () => undefined;
    fetchMock
        .mockImplementationOnce(() => new Promise((_, reject) => (rejectOld = reject)))
        .mockImplementationOnce(() => new Promise((resolve) => (resolveNew = resolve)));
    const view = mount();
    act(() => void view.latest().loadMore());
    view.render({ ...defaults, queryPath: `${defaults.queryPath}&search=new`, unfiltered: false });
    act(() => void view.latest().loadMore());
    await act(async () => rejectOld(new Error('Old private detail.')));
    expect(view.latest().isLoadingMore).toBe(true);
    expect(onError).not.toHaveBeenCalled();
    await act(async () => resolveNew([]));
    expect(view.latest().isLoadingMore).toBe(false);
    expect(offsets()).toEqual(['100', '0']);
});

test('returning to a filter restarts it; refreshing resets the base even at the same initial size', async () => {
    fetchMock.mockResolvedValue(Array.from({ length: 100 }, (_, index) => row(index + 101)));
    const view = mount();
    await act(async () => view.latest().loadMore());
    const filter = { ...defaults, queryPath: `${defaults.queryPath}&tag=one`, unfiltered: false };
    view.render(filter);
    await act(async () => view.latest().loadMore());
    view.render({ ...filter, queryPath: `${defaults.queryPath}&tag=two` });
    await act(async () => view.latest().loadMore());
    view.render(filter);
    await act(async () => view.latest().loadMore());
    view.render(defaults);
    await act(async () => view.latest().loadMore());
    view.render({ ...defaults, enabled: false });
    view.render(defaults);
    await act(async () => view.latest().loadMore());
    expect(offsets()).toEqual(['100', '0', '0', '0', '200', '100']);
});

test('disabled and revoked workspaces cannot start; unmount cancels ignored-abort transport', async () => {
    const view = mount({ ...defaults, enabled: false });
    await act(async () => view.latest().loadMore());
    view.render(defaults);
    workspaceCurrent = false;
    await act(async () => view.latest().loadMore());
    expect(fetchMock).not.toHaveBeenCalled();
    workspaceCurrent = true;
    let resolvePage: (value: unknown) => void = () => undefined;
    fetchMock.mockImplementationOnce(() => new Promise((resolve) => (resolvePage = resolve)));
    act(() => void view.latest().loadMore());
    const signal = required(fetchMock.mock.calls[0])[0].signal;
    view.unmount();
    expect(signal?.aborted).toBe(true);
    await act(async () => resolvePage({ malformed: true }));
    expect(onError).not.toHaveBeenCalled();
});

const pagedReply = (data: unknown, total: number) => ({
    ok: true,
    status: 200,
    headers: { get: (name: string) => (name === 'X-WP-Total' ? String(total) : null) },
    json: async () => data,
});

test('the server total ends paging when loaded reaches it, even on a full page', async () => {
    fetchMock.mockResolvedValueOnce(
        pagedReply(
            Array.from({ length: 100 }, (_, index) => row(index + 101)),
            200,
        ),
    );
    const view = mount({ ...defaults, initialTotal: 200 });
    await act(async () => view.latest().loadMore());
    expect(view.latest().rows).toHaveLength(200);
    expect(view.latest().hasMore).toBe(false);
    await act(async () => view.latest().loadMore());
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

test('a short page keeps paging while loaded is below the server total', async () => {
    const onTotal = jest.fn<(total: number) => void>();
    fetchMock.mockResolvedValueOnce(pagedReply([row(101)], 500));
    const view = mount({ ...defaults, initialTotal: 500, onTotal });
    expect(view.latest().hasMore).toBe(true);
    await act(async () => view.latest().loadMore());
    expect(view.latest().rows).toHaveLength(101);
    expect(view.latest().hasMore).toBe(true);
    expect(onTotal).toHaveBeenCalledWith(500);
});

test('a page row excluded locally is not appended again', async () => {
    const excluded = new Set([101]);
    const onTotal = jest.fn<(total: number) => void>();
    fetchMock.mockResolvedValueOnce(pagedReply([row(101), row(102)], 150));
    const view = mount({ ...defaults, excludedIds: () => excluded, onTotal });
    await act(async () => view.latest().loadMore());
    expect(view.latest().rows.map(({ id }) => id)).not.toContain(101);
    expect(view.latest().rows.at(-1)?.id).toBe(102);
    expect(onTotal).toHaveBeenCalledWith(150);
});

test('a satisfied initial total shows no Load more', async () => {
    const view = mount({ ...defaults, initialTotal: 100 });
    expect(view.latest().hasMore).toBe(false);
    await act(async () => view.latest().loadMore());
    expect(fetchMock).not.toHaveBeenCalled();
});

test('X-WP-Type-Counts reports every type, and a malformed answer is ignored', async () => {
    const onTypeCounts = jest.fn();
    const view = mount({ ...defaults, onTypeCounts });
    fetchMock.mockResolvedValueOnce({
        ok: true,
        headers: {
            get: (name: string) =>
                name === 'X-WP-Total'
                    ? '8'
                    : name === 'X-WP-Type-Counts'
                      ? '{"bookmark":1,"citation":1,"highlight":1,"note":5}'
                      : null,
        },
        json: async () => [row(101)],
    });
    await act(async () => view.latest().loadMore());
    await flush();
    expect(onTypeCounts).toHaveBeenCalledWith({
        bookmark: 1,
        citation: 1,
        highlight: 1,
        note: 5,
    });

    fetchMock.mockResolvedValueOnce({
        ok: true,
        headers: {
            get: (name: string) =>
                name === 'X-WP-Type-Counts' ? '{"note":-1,"highlight":1}' : null,
        },
        json: async () => [row(102)],
    });
    await act(async () => view.latest().loadMore());
    await flush();
    expect(onTypeCounts).toHaveBeenCalledTimes(1);
});

test('a page reports X-WP-Type-Counts and ignores a malformed one', async () => {
    const onTypeCounts = jest.fn();
    const view = mount({ ...defaults, onTypeCounts });
    fetchMock.mockResolvedValueOnce({
        ok: true,
        headers: {
            get: (name: string) =>
                name === 'X-WP-Total'
                    ? '8'
                    : name === 'X-WP-Type-Counts'
                      ? '{"bookmark":1,"citation":1,"highlight":1,"note":5}'
                      : null,
        },
        json: async () => [row(101)],
    });
    await act(async () => view.latest().loadMore());
    expect(onTypeCounts).toHaveBeenCalledWith({
        bookmark: 1,
        citation: 1,
        highlight: 1,
        note: 5,
    });

    fetchMock.mockResolvedValueOnce({
        ok: true,
        headers: {
            get: (name: string) => (name === 'X-WP-Type-Counts' ? '{"note":-1}' : null),
        },
        json: async () => [row(102)],
    });
    await act(async () => view.latest().loadMore());
    expect(onTypeCounts).toHaveBeenCalledTimes(1);
});
