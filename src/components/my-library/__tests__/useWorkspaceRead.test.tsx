import { act, StrictMode, useCallback, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import { loadWorkspaceSnapshot, WorkspaceSnapshot } from '../workspaceRead';
import { useWorkspaceRead } from '../useWorkspaceRead';
import { itemFixture } from '../itemTestFixture';

jest.mock('../workspaceRead', () => ({ loadWorkspaceSnapshot: jest.fn() }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

type Request = Omit<Parameters<typeof useWorkspaceRead>[0], 'onLoaded'>;
type Result = ReturnType<typeof useWorkspaceRead>;
type Pending = {
    signal: AbortSignal;
    resolve: (snapshot: WorkspaceSnapshot) => void;
    reject: (error: unknown) => void;
};
const defaultRequest: Request = {
    targetUserId: 7,
    userId: 7,
    restNonce: 'synthetic-nonce',
    isOwner: true,
    shareToken: '',
};
const snapshot = (id: number): WorkspaceSnapshot => ({
    bookmarks: [itemFixture({ id })],
    authoredItems: [],
    sharedItems: [],
    collections: [],
    profileSettings: null,
    drafts: [],
    annotations: [],
    progress: [],
    annotationsTotal: null,
    progressTotal: null,
    failedFamilies: [],
    truncatedFamilies: [],
});
const loadMock = jest.mocked(loadWorkspaceSnapshot);
const loaded = jest.fn<(snapshot: WorkspaceSnapshot) => void>();
const refreshFailures = jest.fn<() => void>();
let pending: Pending[];
const mounted: Array<{ host: HTMLElement; root: ReturnType<typeof createRoot> }> = [];

beforeEach(() => {
    pending = [];
    loadMock.mockReset();
    loaded.mockClear();
    refreshFailures.mockClear();
    loadMock.mockImplementation(
        (_request, signal) =>
            new Promise((resolve, reject) => pending.push({ signal, resolve, reject })),
    );
});
afterEach(() => {
    for (const { host, root } of mounted.splice(0)) {
        act(() => root.unmount());
        host.remove();
    }
});
const mount = (initial = defaultRequest, strict = false) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    mounted.push({ host, root });
    const observations: Result[] = [];
    const Harness = (request: Request) => {
        const [data, setData] = useState('');
        const onLoaded = useCallback((value: WorkspaceSnapshot) => {
            loaded(value);
            setData(String(value.bookmarks[0]?.id));
        }, []);
        const result = useWorkspaceRead({
            ...request,
            onLoaded,
            onRefreshFailure: refreshFailures,
        });
        observations.push(result);
        return <p>{result.isLoading ? 'Loading' : result.error || data}</p>;
    };
    const render = (request: Request) =>
        act(() =>
            root.render(
                strict ? (
                    <StrictMode>
                        <Harness {...request} />
                    </StrictMode>
                ) : (
                    <Harness {...request} />
                ),
            ),
        );
    render(initial);
    return { host, render, observations, latest: () => required(observations.at(-1)) };
};
function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing workspace-read fixture value.');
    return value;
}

const readAt = (index: number): Pending => required(pending[index]);

const settle = async (operation: () => void) =>
    act(async () => {
        operation();
        await Promise.resolve();
    });

describe('workspace read lifetimes', () => {
    test.each<[string, Partial<Request>]>([
        ['target', { targetUserId: 8, isOwner: false }],
        ['principal', { userId: 8 }],
        ['nonce', { restNonce: 'another-synthetic-nonce' }],
        ['token', { shareToken: 'synthetic-profile-token' }],
        ['owner context', { isOwner: false }],
    ])('hides previous data on the first render after changing %s', async (_name, change) => {
        const view = mount();
        await settle(() => readAt(0).resolve(snapshot(1)));
        const oldReload = view.latest().reload;
        const oldGuard = view.latest().captureReadGuard();
        const before = view.observations.length;
        view.render({ ...defaultRequest, ...change });
        expect(required(view.observations[before]).isLoading).toBe(true);
        expect(view.host.textContent).toBe('Loading');
        expect(readAt(0).signal.aborted).toBe(true);
        expect(oldGuard()).toBe(false);
        await settle(() => {
            void oldReload();
        });
        expect(pending).toHaveLength(2);
        expect(readAt(1).signal.aborted).toBe(false);
        await settle(() => readAt(1).resolve(snapshot(2)));
        expect(view.host.textContent).toBe('2');
    });

    test('ignores late success and failure when a replaced transport ignores abort', async () => {
        const view = mount();
        view.render({ ...defaultRequest, targetUserId: 8 });
        await settle(() => readAt(1).resolve(snapshot(2)));
        await settle(() => readAt(0).resolve(snapshot(1)));
        expect(loaded).toHaveBeenCalledTimes(1);
        view.render({ ...defaultRequest, targetUserId: 9 });
        view.render({ ...defaultRequest, targetUserId: 10 });
        await settle(() => readAt(3).resolve(snapshot(4)));
        await settle(() => readAt(2).reject({ message: 'synthetic private error detail' }));
        expect(view.host.textContent).toBe('4');
        expect(view.latest().error).toBeNull();
    });

    test('a refresh invalidates captured auxiliary reads and supersedes a previous refresh', async () => {
        const view = mount();
        await settle(() => readAt(0).resolve(snapshot(1)));
        const guard = view.latest().captureReadGuard();
        expect(guard()).toBe(true);
        await settle(() => {
            void view.latest().reload();
        });
        expect(guard()).toBe(false);
        await settle(() => {
            void view.latest().reload();
        });
        expect(readAt(1).signal.aborted).toBe(true);
        await settle(() => readAt(2).resolve(snapshot(3)));
        await settle(() => readAt(1).resolve(snapshot(2)));
        expect(view.host.textContent).toBe('3');
        expect(loaded).toHaveBeenCalledTimes(2);
    });

    test('displays a generic error and clears it after a successful retry', async () => {
        const view = mount();
        await settle(() => readAt(0).reject({ message: 'synthetic private error detail' }));
        expect(view.latest().isLoading).toBe(false);
        expect(view.host.textContent).toBe('The library could not be loaded. Please try again.');
        expect(view.latest().captureReadGuard()()).toBe(false);
        await settle(() => {
            void view.latest().reload();
        });
        expect(view.latest().error).toBeNull();
        await settle(() => readAt(1).resolve(snapshot(2)));
        expect(view.host.textContent).toBe('2');
    });

    test('a fast same-scope refresh replaces the auxiliary-read factory even when loading is batched', async () => {
        const view = mount();
        await settle(() => readAt(0).resolve(snapshot(1)));
        const oldFactory = view.latest().captureReadGuard;
        loadMock.mockResolvedValueOnce(snapshot(2));
        await act(async () => view.latest().reload());
        expect(view.host.textContent).toBe('2');
        expect(view.latest().captureReadGuard).not.toBe(oldFactory);
        expect(oldFactory()()).toBe(false);
        expect(view.latest().captureReadGuard()()).toBe(true);
    });

    test('StrictMode and unmount cancel active reads without committing their later completions', async () => {
        const view = mount(defaultRequest, true);
        expect(pending).toHaveLength(2);
        expect(readAt(0).signal.aborted).toBe(true);
        const entry = required(mounted.pop());
        act(() => entry.root.unmount());
        entry.host.remove();
        await settle(() => pending.forEach(({ resolve }) => resolve(snapshot(1))));
        expect(pending.every(({ signal }) => signal.aborted)).toBe(true);
        expect(loaded).not.toHaveBeenCalled();
        expect(view.host.textContent).toBe('');
    });
    test('a quiet refresh keeps the ready page mounted until its replacement lands', async () => {
        const view = mount();
        await settle(() => readAt(0).resolve(snapshot(1)));
        expect(view.host.textContent).toBe('1');
        await settle(() => {
            void view.latest().refreshQuietly();
        });
        expect(view.latest().isLoading).toBe(false);
        expect(view.host.textContent).toBe('1');
        await settle(() => readAt(1).resolve(snapshot(2)));
        expect(view.host.textContent).toBe('2');
        expect(refreshFailures).not.toHaveBeenCalled();
    });

    test('a failed quiet refresh keeps the old snapshot and reports once', async () => {
        const view = mount();
        await settle(() => readAt(0).resolve(snapshot(1)));
        await settle(() => {
            void view.latest().refreshQuietly();
        });
        await settle(() => readAt(1).reject({ message: 'synthetic private error detail' }));
        expect(view.host.textContent).toBe('1');
        expect(view.latest().error).toBeNull();
        expect(view.latest().isLoading).toBe(false);
        expect(refreshFailures).toHaveBeenCalledTimes(1);
        // The aborted generation stays revoked: a failed refresh does not
        // revalidate writes that resolved while it was in flight.
        expect(view.latest().captureReadGuard()()).toBe(false);
    });

    test('a second quiet refresh while the first is in flight keeps the page mounted', async () => {
        const view = mount();
        await settle(() => readAt(0).resolve(snapshot(1)));
        await settle(() => {
            void view.latest().refreshQuietly();
        });
        await settle(() => {
            void view.latest().refreshQuietly();
        });
        expect(view.latest().isLoading).toBe(false);
        expect(view.host.textContent).toBe('1');
        await settle(() => readAt(2).reject({ message: 'synthetic private error detail' }));
        expect(view.host.textContent).toBe('1');
        expect(view.latest().error).toBeNull();
        expect(refreshFailures).toHaveBeenCalledTimes(1);
    });

    test('a write guard revoked by a quiet refresh stays revoked after its failure', async () => {
        const view = mount();
        await settle(() => readAt(0).resolve(snapshot(1)));
        const guard = view.latest().captureReadGuard();
        expect(guard()).toBe(true);
        await settle(() => {
            void view.latest().refreshQuietly();
        });
        expect(guard()).toBe(false);
        await settle(() => readAt(1).reject({ message: 'synthetic private error detail' }));
        expect(guard()).toBe(false);
        expect(view.host.textContent).toBe('1');
    });

    test('a quiet refresh before the first ready read behaves as a reload', async () => {
        const view = mount();
        await settle(() => {
            void view.latest().refreshQuietly();
        });
        expect(view.latest().isLoading).toBe(true);
        await settle(() => readAt(1).resolve(snapshot(2)));
        expect(view.host.textContent).toBe('2');
    });
});
