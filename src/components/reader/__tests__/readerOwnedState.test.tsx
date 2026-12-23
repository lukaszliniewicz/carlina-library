import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act, StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import apiFetch from '@wordpress/api-fetch';
import { readReaderSession, useReaderPayload } from '../useReaderPayload';
import { useReaderSavedState } from '../useReaderSavedState';
import { useReaderAssetWindow } from '../useReaderAssetWindow';
import { readerProgressStorageKey } from '../readerProgressRecords';
import type { ReaderAnnotation } from '../readerAnnotations';
import { readerAnnotation, readerPayload, readerProgress } from '../__fixtures__/readerState';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing readerOwnedState fixture value.');
    return value;
}

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
type Props = Omit<Parameters<typeof useReaderPayload>[0], 'session'>;
interface Request {
    options: Parameters<typeof apiFetch>[0];
    resolve: (value: unknown) => void;
    reject: (reason: unknown) => void;
    completed: boolean;
}
const requests: Request[] = [];
const now = Date.parse('2026-10-16T12:00:00Z');
const initial: Props = { versionId: '8', shareToken: 'synthetic-token', retryAttempt: 0 };
const workingPayload = (courseId: number) => {
    const payload = readerPayload(8, 0);
    payload.item.visibility = 'private';
    payload.item.can_share = payload.item.can_edit = false;
    payload.reading_context = { type: 'lms_working', course_id: courseId };
    return payload;
};
const sortAnnotations = (rows: ReaderAnnotation[]) => [...rows].sort((a, b) => a.id - b.id);
const useReader = (props: Props) => {
    const session = readReaderSession();
    const loaded = useReaderPayload({ ...props, session });
    const saved = useReaderSavedState({
        ...loaded,
        session,
        shareToken: props.shareToken,
        sortAnnotations,
    });
    const asset = useReaderAssetWindow({
        ...loaded,
        nonce: session.nonce,
        shareToken: props.shareToken,
    });
    return { loaded, saved, asset };
};
let result: ReturnType<typeof useReader>;
const renders: Array<{ payload: number | null; bookmarks: number[]; progress: number | null }> = [];
const mounted: Array<{ root: ReturnType<typeof createRoot>; host: HTMLElement }> = [];
const mount = (props = initial, strict = false) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    const entry = { root, host };
    mounted.push(entry);
    const Harness = (values: Props) => {
        result = useReader(values);
        renders.push({
            payload: result.loaded.payload?.version.id || null,
            bookmarks: result.saved.bookmarks.map((row) => row.id),
            progress: result.saved.initialProgress?.version_id || null,
        });
        return null;
    };
    const render = (values: Props) =>
        act(() =>
            root.render(
                strict ? (
                    <StrictMode>
                        <Harness {...values} />
                    </StrictMode>
                ) : (
                    <Harness {...values} />
                ),
            ),
        );
    render(props);
    return {
        render,
        unmount: () => {
            act(() => root.unmount());
            mounted.splice(mounted.indexOf(entry), 1);
            host.remove();
        },
    };
};
const next = (prefix: string) => {
    const request = requests.find(
        (entry) =>
            !entry.completed &&
            !entry.options.signal?.aborted &&
            String(entry.options.path).startsWith(prefix),
    );
    if (!request) throw new Error(`Missing synthetic request: ${prefix}`);
    return request;
};
const finish = async (request: Request, value: unknown, fail = false) => {
    request.completed = true;
    await act(async () => {
        if (fail) request.reject(value);
        else request.resolve(value);
    });
};
const openReader = async (versionId = 8) => {
    await finish(next(`reader/versions/${versionId}`), readerPayload(versionId));
};
const savedRequests = () => ({
    progress: next('reader/progress?'),
    annotations: next('reader/annotations?'),
});
const restoreOpen = Object.getOwnPropertyDescriptor(window, 'open');
const fileWindow = () => {
    const file = {
        opener: window,
        closed: false,
        close: jest.fn(),
        location: { replace: jest.fn() },
    };
    const open = jest.fn<(url: string, target: string) => typeof file>(() => file);
    Object.defineProperty(window, 'open', { configurable: true, writable: true, value: open });
    return { file, open };
};

beforeEach(() => {
    requests.length = renders.length = 0;
    window.freeLibrarySettings = {
        ...window.freeLibrarySettings,
        user_id: 77,
        is_logged_in: true,
        rest_nonce: 'synthetic-nonce',
    };
    sessionStorage.clear();
    jest.spyOn(Date, 'now').mockReturnValue(now);
    fetchMock
        .mockReset()
        .mockImplementation(
            (options) =>
                new Promise((resolve, reject) =>
                    requests.push({ options, resolve, reject, completed: false }),
                ),
        );
});
afterEach(async () => {
    await act(async () => {
        for (const { root, host } of mounted.splice(0)) {
            root.unmount();
            host.remove();
        }
    });
    if (restoreOpen) Object.defineProperty(window, 'open', restoreOpen);
    jest.restoreAllMocks();
});

test('loads exact scoped records with independent progress readiness and opaque locator roots', async () => {
    mount();
    expect(result.loaded.isLoading).toBe(true);
    await openReader();
    const pending = savedRequests();
    for (const request of requests)
        expect(request.options.headers).toEqual({
            'X-Free-Library-Share-Token': 'synthetic-token',
            'X-WP-Nonce': 'synthetic-nonce',
        });
    expect(pending.progress.options.path).toBe(
        'reader/progress?item_id=7&version_id=8&with_app_position=1',
    );
    expect(pending.annotations.options.path).toBe(
        'reader/annotations?item_id=7&version_id=8&limit=100&offset=0',
    );
    expect(result.saved.isProgressStateLoading).toBe(true);
    expect(result.saved.isAnnotationsLoading).toBe(true);
    expect(result.saved.readyAt.current).toBe(0);
    await finish(pending.progress, readerProgress());
    expect(result.saved.initialProgress?.locator).toBe(false);
    expect(result.saved.isProgressStateLoading).toBe(false);
    expect(result.saved.isAnnotationsLoading).toBe(true);
    expect(result.saved.readyAt.current).toBe(now);
    await finish(pending.annotations, [
        { ...readerAnnotation(3), annotation_type: 'bookmark' },
        readerAnnotation(2),
        readerAnnotation(1),
    ]);
    expect(result.saved.bookmarks.map((row) => row.id)).toEqual([3]);
    expect(result.saved.selectionAnnotations.map((row) => row.id)).toEqual([1, 2]);
    expect(result.saved.isAnnotationsLoading).toBe(false);
    expect(result.saved.readingStateError).toBe('');
});

test.each(['route', 'principal', 'logout', 'nonce', 'share token', 'retry'])(
    'a committed %s change aborts the old payload and refuses a late completion',
    async (change) => {
        const view = mount();
        const old = next('reader/versions/8');
        const props = { ...initial };
        if (change === 'route') props.versionId = '9';
        if (change === 'principal') window.freeLibrarySettings.user_id = 78;
        if (change === 'logout') window.freeLibrarySettings.is_logged_in = false;
        if (change === 'nonce') window.freeLibrarySettings.rest_nonce = 'replacement-nonce';
        if (change === 'share token') props.shareToken = 'replacement-token';
        if (change === 'retry') props.retryAttempt = 1;
        const renderStart = renders.length;
        view.render(props);
        expect(old.options.signal?.aborted).toBe(true);
        expect(renders[renderStart]).toEqual({ payload: null, bookmarks: [], progress: null });
        await finish(old, readerPayload());
        expect(result.loaded.payload).toBeNull();
        expect(result.loaded.error).toBe('');
        await openReader(change === 'route' ? 9 : 8);
        expect(result.loaded.payload?.version.id).toBe(change === 'route' ? 9 : 8);
        expect(required(requests[1]).options.path).toBe(
            change === 'retry'
                ? 'reader/versions/8?_reader_retry=1'
                : `reader/versions/${change === 'route' ? 9 : 8}`,
        );
        expect(required(requests[1]).options.headers).toMatchObject({
            'X-WP-Nonce': change === 'nonce' ? 'replacement-nonce' : 'synthetic-nonce',
        });
    },
);

test('a credential change before any rerender prevents payload publication', async () => {
    const view = mount();
    window.freeLibrarySettings.rest_nonce = 'replacement-nonce';
    await openReader();
    expect(result.loaded.payload).toBeNull();
    expect(requests).toHaveLength(1);
    view.render(initial);
    await openReader();
    expect(result.loaded.payload?.version.id).toBe(8);
});

test.each(['0', '-1', '1.5', '9007199254740992', 'bad', undefined])(
    'invalid route %s fails finitely before transport',
    (versionId) => {
        mount({ ...initial, versionId });
        expect(requests).toHaveLength(0);
        expect(result.loaded.isLoading).toBe(false);
        expect(result.loaded.error).toBe('Unable to open this reader.');
    },
);

test('native route parsing retains valid leading-zero routes without accepting coercion', async () => {
    mount({ ...initial, versionId: '0008' });
    await openReader();
    expect(result.loaded.payload?.version.id).toBe(8);
});

test('malformed payloads give a finite failure and never start saved-state requests', async () => {
    mount();
    await finish(next('reader/versions/8'), {
        ...readerPayload(),
        version: { ...readerPayload().version, id: 9 },
    });
    expect(result.loaded.payload).toBeNull();
    expect(result.loaded.isLoading).toBe(false);
    expect(result.loaded.error).toBe('Unable to open this reader.');
    expect(requests).toHaveLength(1);
});

test.each([
    [{ message: 'Synthetic unavailable' }, 'Synthetic unavailable'],
    [{ message: { private: 'not copy' } }, 'Unable to open this reader.'],
])('only a string transport message is displayed', async (error, message) => {
    mount();
    await finish(next('reader/versions/8'), error, true);
    expect(result.loaded.error).toBe(message);
});

test('synchronous payload transport errors also settle loading', async () => {
    fetchMock.mockImplementationOnce(() => {
        throw new Error('Synthetic synchronous failure');
    });
    mount();
    expect(result.loaded.isLoading).toBe(false);
    expect(result.loaded.error).toBe('Synthetic synchronous failure');
});

test('StrictMode replay and unmount retire owners and abort every owned read', async () => {
    const view = mount(initial, true);
    const old = required(requests[0]);
    const current = required(requests[1]);
    expect(old.options.signal?.aborted).toBe(true);
    await finish(old, readerPayload());
    expect(result.loaded.payload).toBeNull();
    await finish(current, readerPayload());
    const owner = result.loaded.owner;
    const pending = savedRequests();
    expect(owner?.isCurrent()).toBe(true);
    view.unmount();
    expect(owner?.isCurrent()).toBe(false);
    expect(pending.progress.options.signal?.aborted).toBe(true);
    expect(pending.annotations.options.signal?.aborted).toBe(true);
    await finish(pending.progress, readerProgress());
    await finish(pending.annotations, [readerAnnotation()]);
});

test('a new reader hides old snapshots immediately and refuses old reads and mutation setters', async () => {
    const view = mount();
    await openReader();
    const pending = savedRequests();
    await finish(pending.progress, readerProgress());
    await finish(pending.annotations, [{ ...readerAnnotation(), annotation_type: 'bookmark' }]);
    const old = result;
    const renderStart = renders.length;
    view.render({ ...initial, versionId: '9' });
    expect(renders[renderStart]).toEqual({ payload: null, bookmarks: [], progress: null });
    expect(old.loaded.owner?.isCurrent()).toBe(false);
    expect(result.saved.readyAt.current).toBe(0);
    await openReader(9);
    act(() => {
        old.saved.setBookmarks([readerAnnotation(99)]);
        old.saved.setSelectionAnnotations([readerAnnotation(98)]);
        old.saved.setReadingStateError('Old error');
        old.loaded.updatePayload((value) => ({
            ...value,
            item: { ...value.item, title: 'Old callback' },
        }));
    });
    expect(result.saved.bookmarks).toEqual([]);
    expect(result.saved.selectionAnnotations).toEqual([]);
    expect(result.saved.readingStateError).toBe('');
    expect(result.loaded.payload?.item.title).toBe('Synthetic reader item');
    const fresh = savedRequests();
    await finish(fresh.progress, readerProgress(9));
    await finish(fresh.annotations, [readerAnnotation(2, 9)]);
    expect(result.saved.selectionAnnotations.map((row) => row.id)).toEqual([2]);
    act(() => result.saved.setReadingStateError((error) => error || 'Current error'));
    expect(result.saved.readingStateError).toBe('Current error');
});

test('late progress and a late full annotation page cannot populate a replacement reader', async () => {
    const view = mount();
    await openReader();
    const old = savedRequests();
    view.render({ ...initial, versionId: '9' });
    expect(old.progress.options.signal?.aborted).toBe(true);
    expect(old.annotations.options.signal?.aborted).toBe(true);
    await openReader(9);
    const fresh = savedRequests();
    await finish(fresh.progress, readerProgress(9));
    await finish(fresh.annotations, [readerAnnotation(2, 9)]);
    await finish(old.progress, readerProgress());
    await finish(
        old.annotations,
        Array.from({ length: 100 }, (_, index) => readerAnnotation(index + 1)),
    );
    expect(result.saved.initialProgress?.version_id).toBe(9);
    expect(result.saved.selectionAnnotations.map((row) => row.id)).toEqual([2]);
    expect(result.saved.readingStateError).toBe('');
    expect(requests).toHaveLength(6);
});

test('malformed progress is caught before state publication and optional local recovery remains available', async () => {
    const context = { userId: 77, itemId: 7, versionId: 8 };
    sessionStorage.setItem(
        readerProgressStorageKey(context),
        JSON.stringify({
            item_id: 7,
            version_id: 8,
            format: 'pdf',
            locator: 0,
            progress_percent: 30,
            observed_at: now - 1,
        }),
    );
    mount();
    await openReader();
    await finish(next('reader/progress?'), { ...readerProgress(), user_id: 78 });
    expect(result.saved.initialProgress?.locator).toBe(0);
    expect(result.saved.initialProgress?.progress_percent).toBe(30);
    expect(result.saved.readingStateError).toBe('Could not load saved reading progress.');
    expect(result.saved.isProgressStateLoading).toBe(false);
    expect(result.saved.isAnnotationsLoading).toBe(true);
    expect(result.saved.readyAt.current).toBe(now);
});

test('a reading app’s place is kept beside the saved one until it is answered', async () => {
    mount();
    await openReader();
    await finish(next('reader/progress?'), {
        ...readerProgress(),
        app_position: { kind: 'page', page: 84, percentage: 0.4, device: 'Kobo', at: '' },
    });
    expect(result.saved.initialProgress?.progress_percent).toBe(20);
    expect(result.saved.appPlace).toMatchObject({ kind: 'page', number: 84, device: 'Kobo' });
    expect(result.saved.appPlaceOffered).toBe(true);
    act(() => result.saved.clearAppPlace());
    expect(result.saved.appPlace).toBeNull();
    expect(result.saved.appPlaceOffered).toBe(true);
    expect(result.saved.initialProgress?.progress_percent).toBe(20);
});

test('a failed progress read is exposed for the writer guard', async () => {
    mount();
    await openReader();
    expect(result.saved.progressReadFailed).toBe(false);
    await finish(next('reader/progress?'), new Error('Synthetic transport failure'), true);
    expect(result.saved.progressReadFailed).toBe(true);
    expect(result.saved.readingStateError).toBe('Could not load saved reading progress.');
    expect(result.saved.isProgressStateLoading).toBe(false);
    expect(result.saved.readyAt.current).toBe(now);
});

test('blocked optional storage preserves the server row', async () => {
    jest.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
        throw new Error('Synthetic blocked storage');
    });
    mount();
    await openReader();
    await finish(next('reader/progress?'), readerProgress());
    expect(result.saved.initialProgress?.progress_percent).toBe(20);
    expect(result.saved.readingStateError).toBe('');
});

test('annotation failure settles only its own readiness and preserves the existing finite message', async () => {
    mount();
    await openReader();
    await finish(next('reader/annotations?'), new Error('Synthetic transport failure'), true);
    expect(result.saved.isAnnotationsLoading).toBe(false);
    expect(result.saved.isProgressStateLoading).toBe(true);
    expect(result.saved.readyAt.current).toBe(0);
    expect(result.saved.readingStateError).toBe('Could not load saved annotations.');
    await finish(next('reader/progress?'), null);
    expect(result.saved.initialProgress).toBeNull();
    expect(result.saved.isProgressStateLoading).toBe(false);
    expect(result.saved.readyAt.current).toBe(now);
});

test('a session change without rerender stops annotation pagination before another request', async () => {
    mount();
    await openReader();
    const pending = savedRequests();
    window.freeLibrarySettings.user_id = 78;
    await finish(
        pending.annotations,
        Array.from({ length: 100 }, (_, index) => readerAnnotation(index + 1)),
    );
    await finish(pending.progress, readerProgress());
    expect(requests).toHaveLength(3);
    expect(result.saved.selectionAnnotations).toEqual([]);
    expect(result.saved.initialProgress).toBeNull();
    expect(result.saved.readingStateError).toBe('');
});

test('readonly readers do not request or enable persistent personal state', async () => {
    window.freeLibrarySettings.is_logged_in = false;
    window.freeLibrarySettings.user_id = 0;
    mount();
    await openReader();
    expect(requests).toHaveLength(1);
    expect(result.saved.canPersistReadingState).toBe(false);
    expect(result.saved.isProgressStateLoading).toBe(false);
    expect(result.saved.isAnnotationsLoading).toBe(false);
    expect(result.saved.readyAt.current).toBe(now);
});

test('owned payload hint updates preserve the saved-state lifetime and current setters', async () => {
    mount();
    await openReader();
    const owner = result.loaded.owner;
    const count = requests.length;
    act(() => {
        result.loaded.updatePayload((value) => ({
            ...value,
            item: { ...value.item, visibility: 'unlisted' },
        }));
        result.saved.setBookmarks((rows) => [
            ...rows,
            { ...readerAnnotation(), annotation_type: 'bookmark' },
        ]);
    });
    expect(result.loaded.payload?.item.visibility).toBe('unlisted');
    expect(result.loaded.owner).toBe(owner);
    expect(result.saved.bookmarks).toHaveLength(1);
    expect(requests).toHaveLength(count);
});

test('open-file refresh validates the exact payload and credentials and releases the delivered window', async () => {
    const { file, open } = fileWindow();
    const view = mount();
    await openReader();
    act(() => {
        result.asset.openAsset();
        result.asset.openAsset();
    });
    expect(open).toHaveBeenCalledTimes(1);
    expect(open).toHaveBeenCalledWith('about:blank', '_blank');
    expect(file.opener).toBeNull();
    const pending = next('reader/versions/8?_reader_asset_refresh=');
    expect(pending.options.headers).toMatchObject({ 'X-WP-Nonce': 'synthetic-nonce' });
    expect(result.asset.isOpeningAsset).toBe(true);
    const fresh = readerPayload();
    fresh.asset_url += '&signature=a%2Bb';
    await finish(pending, fresh);
    expect(file.location.replace).toHaveBeenCalledWith(fresh.asset_url);
    expect(file.close).not.toHaveBeenCalled();
    expect(result.asset.isOpeningAsset).toBe(false);
    view.unmount();
    expect(file.close).not.toHaveBeenCalled();
});

test.each([
    ['foreign item', readerPayload(8, 9)],
    ['foreign version', readerPayload(9)],
    ['unsafe URL', { ...readerPayload(), asset_url: 'javascript:alert(1)' }],
])(
    'open-file %s response closes the blank window with the existing finite error',
    async (_label, response) => {
        const { file } = fileWindow();
        mount();
        await openReader();
        act(() => result.asset.openAsset());
        await finish(next('reader/versions/8?_reader_asset_refresh='), response);
        expect(file.location.replace).not.toHaveBeenCalled();
        expect(file.close).toHaveBeenCalled();
        expect(result.asset.isOpeningAsset).toBe(false);
        expect(result.asset.assetOpenError).toBe(
            'The file could not be opened. Please allow pop-ups and try again.',
        );
    },
);

test('a retired open-file request cannot navigate a window or clear a newer pending operation', async () => {
    const oldWindow = fileWindow();
    const view = mount();
    await openReader();
    act(() => result.asset.openAsset());
    const old = next('reader/versions/8?_reader_asset_refresh=');
    view.render({ ...initial, versionId: '9' });
    expect(old.options.signal?.aborted).toBe(true);
    expect(oldWindow.file.close).toHaveBeenCalled();
    await openReader(9);
    const freshWindow = fileWindow();
    act(() => result.asset.openAsset());
    await finish(old, readerPayload());
    expect(oldWindow.file.location.replace).not.toHaveBeenCalled();
    expect(result.asset.isOpeningAsset).toBe(true);
    expect(result.asset.assetOpenError).toBe('');
    await finish(next('reader/versions/9?_reader_asset_refresh='), readerPayload(9));
    expect(freshWindow.file.location.replace).toHaveBeenCalledTimes(1);
});

test('blocked popup settles immediately without starting an unused refresh', async () => {
    Object.defineProperty(window, 'open', {
        configurable: true,
        writable: true,
        value: () => null,
    });
    mount();
    await openReader();
    const count = requests.length;
    act(() => result.asset.openAsset());
    expect(requests).toHaveLength(count);
    expect(result.asset.isOpeningAsset).toBe(false);
    expect(result.asset.assetOpenError).not.toBe('');
});

test('working preview changes own requests and never load saved annotations or progress', async () => {
    const mountedReader = mount({ ...initial, shareToken: '', previewCourseId: 63 });
    const oldRequest = next('reader/versions/8?lms_course_id=63');
    mountedReader.render({ ...initial, shareToken: '', previewCourseId: 64 });
    expect(oldRequest.options.signal?.aborted).toBe(true);
    await finish(next('reader/versions/8?lms_course_id=64'), workingPayload(64));
    expect(result.loaded.payload?.reading_context?.course_id).toBe(64);
    expect(result.saved.canPersistReadingState).toBe(false);
    expect(
        requests.some((request) => String(request.options.path).startsWith('reader/progress?')),
    ).toBe(false);
    expect(
        requests.some((request) => String(request.options.path).startsWith('reader/annotations?')),
    ).toBe(false);
});

test('working preview metadata refuses a reply from another course', async () => {
    mount({ ...initial, shareToken: '', previewCourseId: 63 });
    await finish(next('reader/versions/8?lms_course_id=63'), workingPayload(64));
    expect(result.loaded.payload).toBeNull();
    expect(result.loaded.error).not.toBe('');
    expect(result.loaded.isLoading).toBe(false);
    expect(requests).toHaveLength(1);
});

test.each([0, NaN])('invalid requested preview identity %s never starts HTTP', (courseId) => {
    mount({ ...initial, shareToken: '', previewCourseId: courseId });
    expect(requests).toHaveLength(0);
    expect(result.loaded.payload).toBeNull();
    expect(result.loaded.error).not.toBe('');
    expect(result.loaded.isLoading).toBe(false);
});

test.each([63, 64])(
    'working asset refresh stays bound to its requested course (%s)',
    async (courseId) => {
        mount({ ...initial, shareToken: '', previewCourseId: 63 });
        await finish(next('reader/versions/8?lms_course_id=63'), workingPayload(63));
        const file = fileWindow();
        act(() => result.asset.openAsset());
        const request = next('reader/versions/8?_reader_asset_refresh=');
        const params = new URLSearchParams(String(request.options.path).split('?')[1]);
        expect(params.get('lms_course_id')).toBe('63');
        expect(params.get('view')).toBe('working_draft');
        const refreshed = workingPayload(courseId);
        refreshed.asset_url = '/fresh-preview.pdf';
        await finish(request, refreshed);
        expect(jest.mocked(file.file.location.replace).mock.calls).toEqual(
            courseId === 63 ? [['/fresh-preview.pdf']] : [],
        );
        expect(file.file.close).toHaveBeenCalledTimes(courseId === 63 ? 0 : 1);
        expect(Boolean(result.asset.assetOpenError)).toBe(courseId !== 63);
    },
);
