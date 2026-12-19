import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import apiFetch from '@wordpress/api-fetch';
import { useReadingAnnotationDeletion } from '../useReadingAnnotationDeletion';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing useReadingAnnotationDeletion fixture value.');
    return value;
}

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
type Options = Parameters<typeof useReadingAnnotationDeletion>[0];
const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
const confirm = jest.fn<() => Promise<boolean>>();
const onDeleted = jest.fn<(ids: number[]) => void>();
const onFailure = jest.fn<() => void>();
const reload = jest.fn<() => Promise<void>>();
let workspaceCurrent = true;
const captureReadGuard = () => () => workspaceCurrent;
const defaults: Options = {
    contextKey: 'annotations/all/recent',
    annotationIds: [1, 2],
    enabled: true,
    captureReadGuard,
    confirm,
    onDeleted,
    onFailure,
    reload,
};
const deleted = (id: number): unknown => ({
    deleted: true,
    annotation: {
        id,
        item_id: id,
        version_id: id + 1000,
        format: 'pdf',
        annotation_type: 'note',
        locator: null,
        note: null,
        created_at: '2026-10-16 12:00:00',
        updated_at: '2026-10-16 12:00:00',
    },
});
type Pending = {
    id: number;
    resolve: (value: unknown) => void;
    reject: (error: unknown) => void;
    signal: AbortSignal | null | undefined;
};
let pending: Pending[];
const flush = async () =>
    act(async () => {
        for (let turn = 0; turn < 10; turn++) await Promise.resolve();
    });
const mounted: Array<{ root: ReturnType<typeof createRoot>; host: HTMLElement }> = [];
const mount = (initial = defaults) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    const entry = { root, host };
    mounted.push(entry);
    let latest: ReturnType<typeof useReadingAnnotationDeletion> | undefined;
    const Harness = (options: Options) => {
        latest = useReadingAnnotationDeletion(options);
        return <p>{latest.phase || 'ready'}</p>;
    };
    const render = (options: Options) => act(() => root.render(<Harness {...options} />));
    render(initial);
    return {
        render,
        latest: () => required(latest),
        unmount: () => {
            act(() => root.unmount());
            mounted.splice(mounted.indexOf(entry), 1);
            host.remove();
        },
    };
};
beforeEach(() => {
    workspaceCurrent = true;
    pending = [];
    confirm.mockReset().mockResolvedValue(true);
    onDeleted.mockReset();
    onFailure.mockReset();
    reload.mockReset().mockResolvedValue(undefined);
    fetchMock.mockReset().mockImplementation(
        ({ path, signal }) =>
            new Promise((resolve, reject) =>
                pending.push({
                    id: Number(String(path).split('/').at(-1)),
                    signal,
                    resolve,
                    reject,
                }),
            ),
    );
});
afterEach(() => {
    for (const { root, host } of mounted.splice(0)) {
        act(() => root.unmount());
        host.remove();
    }
});

test.each(['rejected', 'wrong identity', 'malformed', 'not deleted'])(
    'a %s response waits for all started writes and recovers once with only proved successes',
    async (failure) => {
        const view = mount({ ...defaults, annotationIds: [1, 2, 3, 4, 5, 6] });
        act(() => {
            void view.latest().removeSelected();
            void view.latest().removeSelected();
        });
        await flush();
        expect(confirm).toHaveBeenCalledTimes(1);
        expect(pending.map(({ id }) => id)).toEqual([1, 2, 3, 4]);
        expect(view.latest().phase).toBe('deleting');
        await act(async () => {
            if (failure === 'rejected')
                required(pending[0]).reject(new Error('Private diagnostic.'));
            else if (failure === 'wrong identity') required(pending[0]).resolve(deleted(99));
            else if (failure === 'malformed')
                required(pending[0]).resolve({ deleted: true, annotation: {} });
            else required(pending[0]).resolve({ deleted: false });
            required(pending[1]).resolve(deleted(2));
        });
        await flush();
        expect(pending.map(({ id }) => id)).toEqual([1, 2, 3, 4, 5, 6]);
        expect(reload).not.toHaveBeenCalled();
        expect(onDeleted).not.toHaveBeenCalled();
        await act(async () =>
            pending.slice(2, 5).forEach(({ id, resolve }) => resolve(deleted(id))),
        );
        expect(reload).not.toHaveBeenCalled();
        await act(async () => required(pending[5]).resolve(deleted(6)));
        await flush();
        expect(onDeleted).toHaveBeenCalledWith([2, 3, 4, 5, 6]);
        expect(onFailure).toHaveBeenCalledTimes(1);
        expect(reload).toHaveBeenCalledTimes(1);
        expect(required(onDeleted.mock.invocationCallOrder[0])).toBeLessThan(
            required(reload.mock.invocationCallOrder[0]),
        );
        expect(view.latest().phase).toBeNull();
    },
);

test('a confirmed batch retains its exact IDs when filters or selection change during its writes', async () => {
    const view = mount();
    act(() => void view.latest().removeSelected());
    await flush();
    view.render({ ...defaults, contextKey: 'annotations/new-filter', annotationIds: [7] });
    act(() => void view.latest().removeSelected());
    expect(confirm).toHaveBeenCalledTimes(1);
    await act(async () => pending.forEach(({ id, resolve }) => resolve(deleted(id))));
    await flush();
    expect(pending.map(({ id }) => id)).toEqual([1, 2]);
    expect(onDeleted).toHaveBeenCalledWith([1, 2]);
    expect(onFailure).not.toHaveBeenCalled();
    expect(reload).toHaveBeenCalledTimes(1);
    act(() => void view.latest().removeSelected());
    await flush();
    expect(pending.map(({ id }) => id)).toEqual([1, 2, 7]);
    await act(async () => required(pending[2]).resolve(deleted(7)));
});

test('workspace replacement cancels queued writes and old completions cannot finish a new batch', async () => {
    const view = mount({ ...defaults, annotationIds: [1, 2, 3, 4, 5, 6] });
    const oldAction = view.latest().removeSelected;
    act(() => void oldAction());
    await flush();
    view.render({ ...defaults, annotationIds: [7], captureReadGuard: () => () => true });
    expect(pending.every(({ signal }) => signal?.aborted)).toBe(true);
    act(() => {
        void oldAction();
        void view.latest().removeSelected();
    });
    await flush();
    expect(pending.map(({ id }) => id)).toEqual([1, 2, 3, 4, 7]);
    await act(async () => pending.slice(0, 4).forEach(({ id, resolve }) => resolve(deleted(id))));
    await flush();
    expect(view.latest().phase).toBe('deleting');
    expect(onDeleted).not.toHaveBeenCalled();
    expect(onFailure).not.toHaveBeenCalled();
    expect(reload).not.toHaveBeenCalled();
    await act(async () => required(pending[4]).resolve(deleted(7)));
    expect(onDeleted).toHaveBeenCalledWith([7]);
    expect(view.latest().phase).toBeNull();
});

test('a changed-and-restored selection cannot reuse an older confirmation', async () => {
    let resolveConfirmation: (value: boolean) => void = () => undefined;
    confirm.mockImplementationOnce(() => new Promise((resolve) => (resolveConfirmation = resolve)));
    const view = mount();
    act(() => void view.latest().removeSelected());
    view.render({ ...defaults, annotationIds: [2] });
    view.render(defaults);
    await act(async () => resolveConfirmation(true));
    expect(fetchMock).not.toHaveBeenCalled();
    expect(view.latest().phase).toBeNull();
});

test.each(['denied', 'throws'])(
    'a confirmation that %s does not write or reload',
    async (result) => {
        if (result === 'denied') confirm.mockResolvedValueOnce(false);
        else confirm.mockRejectedValueOnce(new Error('Private dialog diagnostic.'));
        const view = mount();
        await act(async () => view.latest().removeSelected());
        expect(fetchMock).not.toHaveBeenCalled();
        expect(reload).not.toHaveBeenCalled();
        expect(onDeleted).not.toHaveBeenCalled();
        expect(view.latest().phase).toBeNull();
        expect(onFailure).toHaveBeenCalledTimes(result === 'throws' ? 1 : 0);
    },
);

test('disabled or revoked authority cannot start and unmount refuses delayed confirmation', async () => {
    const view = mount({ ...defaults, enabled: false });
    await act(async () => view.latest().removeSelected());
    view.render(defaults);
    workspaceCurrent = false;
    await act(async () => view.latest().removeSelected());
    expect(confirm).not.toHaveBeenCalled();
    workspaceCurrent = true;
    let resolveConfirmation: (value: boolean) => void = () => undefined;
    confirm.mockImplementationOnce(() => new Promise((resolve) => (resolveConfirmation = resolve)));
    act(() => void view.latest().removeSelected());
    view.unmount();
    await act(async () => resolveConfirmation(true));
    expect(fetchMock).not.toHaveBeenCalled();
    expect(onFailure).not.toHaveBeenCalled();
});

test('a revoked read guard still releases the delete slot when its writes settle', async () => {
    const view = mount();
    act(() => void view.latest().removeSelected());
    await flush();
    expect(view.latest().phase).toBe('deleting');
    workspaceCurrent = false;
    await act(async () => pending.forEach(({ id, resolve }) => resolve(deleted(id))));
    await flush();
    // The revoked guard stops the effects, not the release of the phase.
    expect(view.latest().phase).toBeNull();
    expect(onDeleted).not.toHaveBeenCalled();
    expect(onFailure).not.toHaveBeenCalled();
    expect(reload).not.toHaveBeenCalled();
});
