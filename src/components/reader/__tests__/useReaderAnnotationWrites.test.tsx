import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act, StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import apiFetch from '@wordpress/api-fetch';
import { useReaderAnnotationWrites } from '../useReaderAnnotationWrites';
import { readReaderSession } from '../useReaderPayload';
import { readerAnnotation, readerPayload } from '../__fixtures__/readerState';
import type { ReaderAnnotation } from '../readerAnnotations';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing useReaderAnnotationWrites fixture value.');
    return value;
}

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
type Options = Parameters<typeof useReaderAnnotationWrites>[0];
type Outcome = { ok: true; value: boolean } | { ok: false; error: unknown };
interface Request {
    options: Parameters<typeof apiFetch>[0];
    resolve: (value: unknown) => void;
    reject: (error: unknown) => void;
}
const requests: Request[] = [];
const mounted: Array<{ root: ReturnType<typeof createRoot>; host: HTMLElement }> = [];
let result: ReturnType<typeof useReaderAnnotationWrites>;
const accepted = jest.fn<(annotation: ReaderAnnotation) => boolean>(() => true);
const defaultOptions = (): Options => ({
    owner: { isCurrent: () => true },
    payload: readerPayload(),
    session: readReaderSession(),
    shareToken: 'captured-token',
    annotationsLoading: false,
});
const mount = (options = defaultOptions(), strict = false) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    const entry = { root, host };
    mounted.push(entry);
    const Harness = (props: Options) => {
        result = useReaderAnnotationWrites(props);
        return null;
    };
    const render = (props: Options) =>
        act(() =>
            root.render(
                strict ? (
                    <StrictMode>
                        <Harness {...props} />
                    </StrictMode>
                ) : (
                    <Harness {...props} />
                ),
            ),
        );
    render(options);
    return {
        render,
        unmount: () => {
            act(() => root.unmount());
            mounted.splice(mounted.indexOf(entry), 1);
            host.remove();
        },
    };
};
const start = (run: () => Promise<boolean>): Promise<Outcome> => {
    let outcome: Promise<Outcome> = Promise.resolve({ ok: true, value: false });
    act(() => {
        outcome = run().then<Outcome, Outcome>(
            (value) => ({ ok: true, value }),
            (error: unknown) => ({ ok: false, error }),
        );
    });
    return outcome;
};
const finish = async (index: number, value: unknown, fail = false) => {
    await act(async () => {
        if (fail) required(requests[index]).reject(value);
        else required(requests[index]).resolve(value);
    });
};
const createNote = () =>
    result.create(
        { annotation_type: 'note', locator: false, note: 'Submitted note' },
        accepted,
        'Save failed.',
    );

beforeEach(() => {
    requests.length = 0;
    accepted.mockReset().mockReturnValue(true);
    window.freeLibrarySettings = {
        ...window.freeLibrarySettings,
        user_id: 77,
        is_logged_in: true,
        rest_nonce: 'captured-nonce',
    };
    fetchMock.mockReset().mockImplementation(
        (options) =>
            new Promise((resolve, reject) => {
                requests.push({ options, resolve, reject });
            }),
    );
});
afterEach(() => {
    act(() => {
        for (const { root, host } of mounted.splice(0)) {
            root.unmount();
            host.remove();
        }
    });
});

test.each(['POST', 'PUT', 'DELETE'] as const)(
    '%s captures principal, nonce and token and admits the exact acknowledgement',
    async (method) => {
        mount();
        const row = readerAnnotation();
        const outcome = start(() =>
            method === 'POST'
                ? createNote()
                : method === 'PUT'
                  ? result.update(row, { note: 'Edited' }, accepted, 'Edit failed.')
                  : result.remove(row, accepted, 'Delete failed.'),
        );
        expect(requests).toHaveLength(1);
        expect(required(requests[0]).options).toMatchObject({
            method,
            path: method === 'POST' ? 'reader/annotations' : 'reader/annotations/1',
            headers: {
                'X-WP-Nonce': 'captured-nonce',
                'X-Free-Library-Share-Token': 'captured-token',
            },
            data: {
                expected_user_id: 77,
                ...(method === 'POST'
                    ? { item_id: 7, version_id: 8, format: 'pdf', locator: false }
                    : {}),
            },
        });
        expect(
            method === 'POST' ? result.isSavingLocationNote : result.busyAnnotationIds.includes(1),
        ).toBe(true);
        await finish(0, method === 'DELETE' ? { deleted: true, annotation: row } : row);
        await expect(outcome).resolves.toEqual({ ok: true, value: true });
        expect(accepted).toHaveBeenCalledWith(row);
        expect(result.busyAnnotationIds).toEqual([]);
        expect(result.isSavingLocationNote).toBe(false);
        expect(result.error).toBe('');
    },
);

test.each([
    ['null', null],
    ['empty', {}],
    ['array', []],
    ['numeric ID string', { ...readerAnnotation(), id: '1' }],
    ['wrong principal', { ...readerAnnotation(), user_id: 78 }],
    ['missing principal', { ...readerAnnotation(), user_id: undefined }],
    ['wrong item', { ...readerAnnotation(), item_id: 9 }],
    ['wrong version', { ...readerAnnotation(), version_id: 9 }],
    ['wrong format', { ...readerAnnotation(), format: 'epub' }],
    ['wrong type', { ...readerAnnotation(), annotation_type: 'bookmark' }],
    [
        'incoherent nested item',
        { ...readerAnnotation(), item: { id: 9, title: 'Other', slug: 'other' } },
    ],
    ['malformed tags', { ...readerAnnotation(), tags: [1] }],
])(
    'malformed create acknowledgement %s cannot run a successful editor completion',
    async (_name, value) => {
        mount();
        const outcome = start(createNote);
        await finish(0, value);
        expect((await outcome).ok).toBe(false);
        expect(accepted).not.toHaveBeenCalled();
        expect(result.error).toBe('Save failed.');
        expect(result.isSavingLocationNote).toBe(false);
    },
);

test.each(['PUT', 'DELETE'] as const)('%s refuses a different annotation ID', async (method) => {
    mount();
    const outcome = start(() =>
        method === 'PUT'
            ? result.update(readerAnnotation(), { tags: ['one'] }, accepted, 'Edit failed.')
            : result.remove(readerAnnotation(), accepted, 'Delete failed.'),
    );
    await finish(
        0,
        method === 'PUT' ? readerAnnotation(2) : { deleted: true, annotation: readerAnnotation(2) },
    );
    expect((await outcome).ok).toBe(false);
    expect(accepted).not.toHaveBeenCalled();
});

test.each([undefined, false, 1, 'true'])(
    'delete requires literal deleted:true, rejecting %s',
    async (deleted) => {
        mount();
        const outcome = start(() => result.remove(readerAnnotation(), accepted, 'Delete failed.'));
        await finish(0, { deleted, annotation: readerAnnotation() });
        expect((await outcome).ok).toBe(false);
        expect(accepted).not.toHaveBeenCalled();
        expect(result.error).toBe('Delete failed.');
    },
);

test('duplicate create and update/delete of the same row refuse before another request', async () => {
    mount();
    const first = start(createNote);
    const duplicate = start(createNote);
    expect((await duplicate).ok).toBe(false);
    expect(requests).toHaveLength(1);
    const edit = start(() =>
        result.update(readerAnnotation(), { note: 'Edit' }, accepted, 'Edit failed.'),
    );
    const remove = start(() => result.remove(readerAnnotation(), accepted, 'Delete failed.'));
    expect((await remove).ok).toBe(false);
    expect(requests).toHaveLength(2);
    expect(result.error).toBe('');
    await finish(0, readerAnnotation(3));
    await finish(1, readerAnnotation());
    expect((await first).ok && (await edit).ok).toBe(true);
});

test('independent row completion cannot clear another busy row or newer error', async () => {
    mount();
    const older = start(() =>
        result.update(readerAnnotation(1), { note: 'First' }, accepted, 'Older failure.'),
    );
    const newer = start(() =>
        result.update(readerAnnotation(2), { tags: ['second'] }, accepted, 'Newer failure.'),
    );
    expect(result.busyAnnotationIds).toEqual([1, 2]);
    await finish(1, new Error('Private server detail'), true);
    expect((await newer).ok).toBe(false);
    expect(result.busyAnnotationIds).toEqual([1]);
    expect(result.error).toBe('Newer failure.');
    await finish(0, readerAnnotation(1));
    expect((await older).ok).toBe(true);
    expect(result.busyAnnotationIds).toEqual([]);
    expect(result.error).toBe('Newer failure.');
});

test.each(['route', 'retry', 'token', 'principal', 'nonce'] as const)(
    'retired %s ownership rejects an ignored-abort completion without touching the replacement operation',
    async (reason) => {
        const options = defaultOptions();
        const mountedReader = mount(options);
        const old = start(createNote);
        const oldRequest = required(requests[0]);
        const next = { ...options, owner: { isCurrent: () => true } };
        if (reason === 'route') next.payload = readerPayload(9);
        if (reason === 'token') next.shareToken = 'replacement-token';
        if (reason === 'principal') window.freeLibrarySettings.user_id = 78;
        if (reason === 'nonce') window.freeLibrarySettings.rest_nonce = 'replacement-nonce';
        next.session = readReaderSession();
        mountedReader.render(next);
        expect(oldRequest.options.signal?.aborted).toBe(true);
        expect(result.isSavingLocationNote).toBe(false);
        const replacement = start(createNote);
        await finish(0, readerAnnotation());
        expect((await old).ok).toBe(false);
        expect(accepted).not.toHaveBeenCalled();
        expect(result.isSavingLocationNote).toBe(true);
        expect(result.error).toBe('');
        await finish(1, {
            ...readerAnnotation(2, next.payload?.version.id),
            user_id: next.session.userId,
        });
        expect((await replacement).ok).toBe(true);
        expect(accepted).toHaveBeenCalledTimes(1);
    },
);

test.each(['principal', 'nonce', 'login'] as const)(
    'fresh %s drift refuses a write even before a rerender',
    async (field) => {
        mount();
        if (field === 'principal') window.freeLibrarySettings.user_id = 78;
        if (field === 'nonce') window.freeLibrarySettings.rest_nonce = 'rotated';
        if (field === 'login') window.freeLibrarySettings.is_logged_in = false;
        expect((await start(createNote)).ok).toBe(false);
        expect(requests).toHaveLength(0);
    },
);

test.each([
    'missing owner',
    'missing payload',
    'invalid version',
    'foreign row',
    'initial read pending',
] as const)('invalid context %s sends no request', async (kind) => {
    const options = defaultOptions();
    if (kind === 'missing owner') options.owner = null;
    if (kind === 'missing payload') options.payload = null;
    if (kind === 'invalid version') options.payload = readerPayload(0);
    if (kind === 'initial read pending') options.annotationsLoading = true;
    mount(options);
    const outcome = start(() =>
        kind === 'foreign row'
            ? result.update(
                  { ...readerAnnotation(), user_id: 78 },
                  { note: 'Edit' },
                  accepted,
                  'Edit failed.',
              )
            : createNote(),
    );
    expect((await outcome).ok).toBe(false);
    expect(requests).toHaveLength(0);
});

test.each(['PUT', 'DELETE'] as const)(
    '%s preserves an admitted legacy format instead of rewriting it',
    async (method) => {
        mount();
        const row: ReaderAnnotation = { ...readerAnnotation(), format: '' };
        const outcome = start(() =>
            method === 'PUT'
                ? result.update(row, { note: 'Edited' }, accepted, 'Edit failed.')
                : result.remove(row, accepted, 'Delete failed.'),
        );
        await finish(0, method === 'PUT' ? row : { deleted: true, annotation: row });
        expect((await outcome).ok).toBe(true);
        expect(accepted).toHaveBeenCalledWith(row);
    },
);

test('credential drift during a request suppresses its acknowledgement without needing a rerender', async () => {
    mount();
    const outcome = start(createNote);
    window.freeLibrarySettings.rest_nonce = 'rotated-after-send';
    await finish(0, readerAnnotation());
    expect((await outcome).ok).toBe(false);
    expect(accepted).not.toHaveBeenCalled();
});

test('a valid accepted callback may retain a replaced draft instead of claiming editor success', async () => {
    mount();
    accepted.mockReturnValue(false);
    const outcome = start(createNote);
    await finish(0, readerAnnotation());
    expect(await outcome).toEqual({ ok: true, value: false });
    expect(result.error).toBe('');
});

test('StrictMode cleanup aborts a write and a late rejection cannot affect a remount', async () => {
    const mountedReader = mount(defaultOptions(), true);
    const outcome = start(createNote);
    mountedReader.unmount();
    expect(required(requests[0]).options.signal?.aborted).toBe(true);
    mount(defaultOptions(), true);
    await finish(0, new Error('Late failure'), true);
    expect((await outcome).ok).toBe(false);
    expect(result.error).toBe('');
    expect(accepted).not.toHaveBeenCalled();
});
