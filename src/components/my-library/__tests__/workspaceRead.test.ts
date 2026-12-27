import { beforeEach, describe, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import { loadWorkspaceSnapshot } from '../workspaceRead';
import { readWorkspaceProfileSettings } from '../workspaceRecords';
import { collectionFixture } from '../collectionTestFixture';
import { itemFixture } from '../itemTestFixture';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing workspaceRead fixture value.');
    return value;
}

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));

const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
const request = { targetUserId: 7, isOwner: true, shareToken: 'synthetic-profile-token' };
const annotation = {
    id: 9,
    item_id: 0,
    version_id: 20,
    format: 'pdf',
    annotation_type: 'note',
    locator: { page: 3 },
    selected_text: null,
    note: null,
    citation_text: null,
    tags: ['saved'],
    created_at: '2026-10-15 12:00:00',
    updated_at: '2026-10-15 12:00:00',
    item: { id: 0, title: '', slug: '' },
};
const progress = {
    id: 8,
    item_id: 0,
    version_id: 20,
    format: 'pdf',
    locator: null,
    progress_percent: 10,
    last_read_at: '2026-10-15 12:00:00',
    created_at: '2026-10-15 12:00:00',
    updated_at: '2026-10-15 12:00:00',
};
const healthy = (path: string): unknown => {
    if (path.startsWith('users/') && path.endsWith('/bookmarks')) return [1];
    if (path.startsWith('items?include=')) return [itemFixture()];
    if (path === 'users/me/settings')
        return { profile_visibility: 'public', profile_sharing_token: '' };
    if (path.startsWith('collections?')) return [collectionFixture({ id: '3', item_ids: [1] })];
    if (path.startsWith('reader/annotations?')) return [annotation];
    if (path.startsWith('reader/progress?')) return [progress];
    return [];
};

beforeEach(() => {
    fetchMock.mockReset();
    fetchMock.mockImplementation(async ({ path }) => healthy(String(path)));
});

const flush = async () => {
    for (let turn = 0; turn < 8; turn++) await Promise.resolve();
};

test('a profile answer without an earlier token, or with an empty one, is read', () => {
    for (const earlier of [undefined, ''])
        expect(
            readWorkspaceProfileSettings({
                profile_visibility: 'private',
                profile_sharing_token: earlier,
            }).profile_sharing_token,
        ).toBe('');
});

describe('workspace snapshot reads', () => {
    test('preserves canonical nullable notes, orphan reading identities and database collection IDs', async () => {
        const result = await loadWorkspaceSnapshot(request, new AbortController().signal);
        expect(required(result.collections[0]).id).toBe('3');
        expect(result.annotations[0]).toBe(annotation);
        expect(result.progress[0]).toBe(progress);
        expect(result.profileSettings).toEqual({
            profile_visibility: 'public',
            profile_sharing_token: '',
        });
        expect(fetchMock.mock.calls).toHaveLength(9);
    });

    test('keeps supported item-only reading records and zero-version list metadata', async () => {
        const item = { id: 5, title: 'Item-only reading', slug: 'item-only-reading' };
        const note = { ...annotation, item_id: 5, version_id: 0, format: '', item };
        const itemProgress = {
            ...progress,
            item_id: 5,
            version_id: 0,
            format: '',
            item,
            version: {
                id: 0,
                original_filename: '',
                variant_label: '',
                file_type: '',
                language_code: '',
            },
        };
        fetchMock.mockImplementation(async ({ path }) => {
            if (String(path).startsWith('reader/annotations?')) return [note];
            if (String(path).startsWith('reader/progress?')) return [itemProgress];
            return healthy(String(path));
        });
        const snapshot = await loadWorkspaceSnapshot(request, new AbortController().signal);
        expect(snapshot.annotations[0]).toBe(note);
        expect(snapshot.progress[0]).toBe(itemProgress);
    });

    test('all four item families use the canonical card projection with explicit hierarchy omission', async () => {
        const familyOf = (path: string): number => {
            if (path.startsWith('items?include=')) return 1;
            if (path.includes('status=publish')) return 2;
            if (path.startsWith('items/shared-with-me')) return 3;
            if (path.includes('status=draft')) return 4;
            return 0;
        };
        fetchMock.mockImplementation(async ({ path }) => {
            const index = familyOf(String(path));
            return index === 0
                ? healthy(String(path))
                : [
                      {
                          ...itemFixture({ id: index }),
                          hierarchy_included: false,
                          private_detail: 'synthetic-private',
                      },
                  ];
        });
        const snapshot = await loadWorkspaceSnapshot(request, new AbortController().signal);
        expect(
            [snapshot.bookmarks, snapshot.authoredItems, snapshot.sharedItems, snapshot.drafts].map(
                (rows) => required(rows[0]).id,
            ),
        ).toEqual([1, 2, 3, 4]);
        expect(JSON.stringify(snapshot)).not.toContain('synthetic-private');
        expect(fetchMock.mock.calls.every(([options]) => !options.method)).toBe(true);
        const pagedPaths = fetchMock.mock.calls
            .map(([options]) => String(options.path))
            .filter((path) => path.includes('&page='));
        expect(pagedPaths).toHaveLength(4);
        expect(pagedPaths.every((path) => path.endsWith('page=1'))).toBe(true);
    });

    test('sends a profile token only to the bookmark ID endpoint and skips owner families for visitors', async () => {
        const result = await loadWorkspaceSnapshot(
            { ...request, isOwner: false },
            new AbortController().signal,
        );
        const options = fetchMock.mock.calls.map(([option]) => option);
        expect(options.map(({ path }) => path)).toEqual([
            'users/7/bookmarks',
            'items?submitter=7&per_page=100&status=publish&hierarchy=omit&page=1',
            'items?include=1&per_page=100&hierarchy=omit',
        ]);
        expect(required(options[0]).headers).toEqual({
            'X-Free-Library-Share-Token': request.shareToken,
        });
        expect(options.slice(1).every(({ headers }) => headers === undefined)).toBe(true);
        expect(options.every(({ path }) => !String(path).includes(request.shareToken))).toBe(true);
        expect(result).toMatchObject({
            sharedItems: [],
            collections: [],
            profileSettings: null,
            drafts: [],
            annotations: [],
            progress: [],
        });
    });

    test.each([
        ['users/7/bookmarks', ['1'], 'bookmarks'],
        ['items?include=1&per_page=100&hierarchy=omit', [{ id: 2 }], 'bookmarks'],
        [
            'items?submitter=7&per_page=100&status=publish&hierarchy=omit&page=1',
            {},
            'authoredItems',
        ],
        ['items/shared-with-me?per_page=100&hierarchy=omit&page=1', [{ id: '1' }], 'sharedItems'],
        [
            'collections?submitter=7&per_page=100&include_item_ids=1&include_reading_summary=1&page=1',
            [{ id: '3', item_ids: ['1'] }],
            'collections',
        ],
        [
            'users/me/settings',
            { profile_visibility: 'private', profile_sharing_token: [] },
            'profileSettings',
        ],
        [
            'items?status=draft&submitter=7&per_page=100&hierarchy=omit&page=1',
            [{ id: 1 }, { id: 1 }],
            'drafts',
        ],
        ['reader/annotations?limit=100', [{ ...annotation, note: {} }], 'annotations'],
        ['reader/annotations?limit=100', [{ ...annotation, version_id: -1 }], 'annotations'],
        ['reader/annotations?limit=100', [{ ...annotation, version_id: '0' }], 'annotations'],
        [
            'reader/progress?limit=100&offset=0&with_recordings=1',
            [{ ...progress, progress_percent: '10' }],
            'progress',
        ],
        [
            'reader/progress?limit=100&offset=0&with_recordings=1',
            [{ ...progress, version_id: -1 }],
            'progress',
        ],
        [
            'reader/progress?limit=100&offset=0&with_recordings=1',
            [{ ...progress, version: { id: '0' } }],
            'progress',
        ],
    ])(
        'malformed %s fails only its own family and keeps the siblings',
        async (path, value, family) => {
            fetchMock.mockImplementation(async (options) =>
                options.path === path ? value : healthy(String(options.path)),
            );
            const snapshot = await loadWorkspaceSnapshot(request, new AbortController().signal);
            expect(snapshot.failedFamilies).toEqual([family]);
            const failedValue =
                family === 'bookmarks'
                    ? snapshot.bookmarks
                    : family === 'authoredItems'
                      ? snapshot.authoredItems
                      : family === 'sharedItems'
                        ? snapshot.sharedItems
                        : family === 'collections'
                          ? snapshot.collections
                          : family === 'drafts'
                            ? snapshot.drafts
                            : family === 'annotations'
                              ? snapshot.annotations
                              : family === 'progress'
                                ? snapshot.progress
                                : snapshot.profileSettings;
            expect(failedValue).toEqual(family === 'profileSettings' ? null : []);
        },
    );

    const pagedReply = (data: unknown, total: number, totalPages: number) => ({
        ok: true,
        status: 200,
        headers: {
            get: (name: string) =>
                name === 'X-WP-Total'
                    ? String(total)
                    : name === 'X-WP-TotalPages'
                      ? String(totalPages)
                      : null,
        },
        json: async () => data,
    });
    const pageOf = (path: string) =>
        Number(new URLSearchParams(String(path).split('?')[1]).get('page')) || 1;

    test('reads authored items past the first page by their totals', async () => {
        fetchMock.mockImplementation(async ({ path }) => {
            const text = String(path);
            if (text.includes('status=publish')) {
                const page = pageOf(text);
                return pagedReply([itemFixture({ id: page })], 2, 2);
            }
            return healthy(text);
        });
        const snapshot = await loadWorkspaceSnapshot(request, new AbortController().signal);
        expect(snapshot.authoredItems.map((item) => item.id)).toEqual([1, 2]);
        expect(snapshot.truncatedFamilies).toEqual([]);
        expect(snapshot.failedFamilies).toEqual([]);
    });

    test('reads shared-with-me and drafts past the first page', async () => {
        fetchMock.mockImplementation(async ({ path }) => {
            const text = String(path);
            if (text.startsWith('items/shared-with-me'))
                return pagedReply([itemFixture({ id: 40 + pageOf(text) })], 2, 2);
            if (text.includes('status=draft'))
                return pagedReply([itemFixture({ id: 50 + pageOf(text) })], 2, 2);
            return healthy(text);
        });
        const snapshot = await loadWorkspaceSnapshot(request, new AbortController().signal);
        expect(snapshot.sharedItems.map((item) => item.id)).toEqual([41, 42]);
        expect(snapshot.drafts.map((item) => item.id)).toEqual([51, 52]);
    });

    test('reads collections past the first page by their totals', async () => {
        fetchMock.mockImplementation(async ({ path }) => {
            const text = String(path);
            if (text.startsWith('collections?'))
                return pagedReply(
                    [collectionFixture({ id: String(pageOf(text)), item_ids: [] })],
                    2,
                    2,
                );
            return healthy(text);
        });
        const snapshot = await loadWorkspaceSnapshot(request, new AbortController().signal);
        expect(snapshot.collections.map((collection) => collection.id)).toEqual(['1', '2']);
        expect(snapshot.truncatedFamilies).toEqual([]);
    });

    test('stops at twenty pages and marks the family truncated', async () => {
        fetchMock.mockImplementation(async ({ path }) => {
            const text = String(path);
            if (text.includes('status=publish'))
                return pagedReply([itemFixture({ id: pageOf(text) })], 2500, 25);
            return healthy(text);
        });
        const snapshot = await loadWorkspaceSnapshot(request, new AbortController().signal);
        expect(snapshot.authoredItems).toHaveLength(20);
        expect(snapshot.truncatedFamilies).toEqual(['authoredItems']);
        expect(
            fetchMock.mock.calls.filter(([options]) =>
                String(options.path).includes('status=publish'),
            ),
        ).toHaveLength(20);
    });

    test('carries the reading totals from the first-page replies', async () => {
        fetchMock.mockImplementation(async ({ path }) => {
            const text = String(path);
            if (text.startsWith('reader/annotations?')) return pagedReply([annotation], 137, 2);
            if (text.startsWith('reader/progress?')) return pagedReply([progress], 42, 1);
            return healthy(text);
        });
        const snapshot = await loadWorkspaceSnapshot(request, new AbortController().signal);
        expect(snapshot.annotationsTotal).toBe(137);
        expect(snapshot.progressTotal).toBe(42);
    });

    const totalOnlyReply = (data: unknown, total: number) => ({
        ok: true,
        status: 200,
        headers: {
            get: (name: string) => (name === 'X-WP-Total' ? String(total) : null),
        },
        json: async () => data,
    });

    test('reads notes up to the rows the workspace already shows', async () => {
        const rows = Array.from({ length: 150 }, (_, index) => ({
            ...annotation,
            id: index + 1,
        }));
        const paths: string[] = [];
        fetchMock.mockImplementation(async ({ path }) => {
            const text = String(path);
            if (text.startsWith('reader/annotations?')) {
                paths.push(text);
                const offset = Number(new URLSearchParams(text.split('?')[1]).get('offset') ?? '0');
                return totalOnlyReply(rows.slice(offset, offset + 100), rows.length);
            }
            return healthy(text);
        });
        const snapshot = await loadWorkspaceSnapshot(
            { ...request, annotationRows: 130 },
            new AbortController().signal,
        );
        // The second page covers the 130 already shown; it is read whole.
        expect(snapshot.annotations.map((row) => row.id)).toEqual(
            Array.from({ length: 150 }, (_, index) => index + 1),
        );
        expect(snapshot.annotationsTotal).toBe(150);
        expect(paths).toEqual([
            'reader/annotations?limit=100',
            'reader/annotations?limit=100&offset=100',
        ]);
        paths.length = 0;
        // Without a loaded count the first page is enough, as before.
        await loadWorkspaceSnapshot(request, new AbortController().signal);
        expect(paths).toEqual(['reader/annotations?limit=100']);
    });

    test('pages reading progress by offset until its total and keeps every row', async () => {
        const rows = Array.from({ length: 150 }, (_, index) => ({
            ...progress,
            id: index + 1,
            item_id: index + 1,
            version_id: index + 1,
        }));
        const offsets: number[] = [];
        fetchMock.mockImplementation(async ({ path }) => {
            const text = String(path);
            if (text.startsWith('reader/progress?')) {
                const offset = Number(new URLSearchParams(text.split('?')[1]).get('offset') ?? '0');
                offsets.push(offset);
                return totalOnlyReply(rows.slice(offset, offset + 100), rows.length);
            }
            return healthy(text);
        });
        const snapshot = await loadWorkspaceSnapshot(request, new AbortController().signal);
        expect(snapshot.progress.map((row) => row.id)).toEqual(rows.map((row) => row.id));
        expect(snapshot.progressTotal).toBe(150);
        expect(snapshot.truncatedFamilies).toEqual([]);
        expect(offsets).toEqual([0, 100]);
    });

    test('stops progress paging at the bounded page limit and marks it cut short', async () => {
        const rows = Array.from({ length: 2100 }, (_, index) => ({
            ...progress,
            id: index + 1,
            item_id: index + 1,
            version_id: index + 1,
        }));
        const offsets: number[] = [];
        fetchMock.mockImplementation(async ({ path }) => {
            const text = String(path);
            if (text.startsWith('reader/progress?')) {
                const offset = Number(new URLSearchParams(text.split('?')[1]).get('offset') ?? '0');
                offsets.push(offset);
                return totalOnlyReply(rows.slice(offset, offset + 100), rows.length);
            }
            return healthy(text);
        });
        const snapshot = await loadWorkspaceSnapshot(request, new AbortController().signal);
        expect(snapshot.progress).toHaveLength(2000);
        expect(snapshot.progressTotal).toBe(2100);
        expect(snapshot.truncatedFamilies).toEqual(['progress']);
        expect(offsets).toHaveLength(20);
        expect(offsets.at(-1)).toBe(1900);
    });

    test('bounds bookmark requests to four and preserves chunk order after out-of-order completions', async () => {
        const ids = Array.from({ length: 301 }, (_, index) => index + 1);
        const pending: Array<{
            options: Parameters<typeof apiFetch>[0];
            finish: () => void;
            done: boolean;
        }> = [];
        let active = 0;
        let peak = 0;
        fetchMock.mockImplementation((options) => {
            if (options.path === 'users/7/bookmarks') return Promise.resolve(ids);
            if (!String(options.path).startsWith('items?include=')) return Promise.resolve([]);
            active++;
            peak = Math.max(peak, active);
            return new Promise((resolve) => {
                const entry = {
                    options,
                    done: false,
                    finish: () => {
                        entry.done = true;
                        active--;
                        const id = Number(
                            new URLSearchParams(String(options.path).split('?')[1])
                                .get('include')
                                ?.split(',')[0],
                        );
                        resolve([itemFixture({ id })]);
                    },
                };
                pending.push(entry);
            });
        });
        const loading = loadWorkspaceSnapshot(
            { ...request, isOwner: false },
            new AbortController().signal,
        );
        await flush();
        expect(pending).toHaveLength(4);
        for (let completed = 0; completed < 7; completed++) {
            [...pending]
                .reverse()
                .find(({ done }) => !done)
                ?.finish();
            await flush();
        }
        const snapshot = await loading;
        expect(peak).toBe(4);
        expect(pending).toHaveLength(7);
        expect(snapshot.bookmarks.map(({ id }) => id)).toEqual([1, 51, 101, 151, 201, 251, 301]);
    });

    test('a failed bookmark batch fails only bookmarks; siblings are not aborted', async () => {
        const ids = Array.from({ length: 301 }, (_, index) => index + 1);
        const pending: Array<{
            options: Parameters<typeof apiFetch>[0];
            reject: (reason: unknown) => void;
            resolve: (value: unknown) => void;
        }> = [];
        fetchMock.mockImplementation((options) => {
            if (options.path === 'users/7/bookmarks') return Promise.resolve(ids);
            if (!String(options.path).startsWith('items?include=')) return Promise.resolve([]);
            return new Promise((resolve, reject) => pending.push({ options, resolve, reject }));
        });
        const loading = loadWorkspaceSnapshot(
            { ...request, isOwner: false },
            new AbortController().signal,
        );
        await flush();
        required(pending[0]).reject({ code: 'catalogue_unavailable' });
        const snapshot = await loading;
        expect(snapshot.failedFamilies).toEqual(['bookmarks']);
        expect(snapshot.bookmarks).toEqual([]);
        expect(pending.every(({ options }) => options.signal?.aborted !== true)).toBe(true);
        pending.slice(1).forEach(({ resolve }) => resolve([]));
        await flush();
    });

    test('does not start bookmark chunks after external cancellation even when transport ignores it', async () => {
        let finishIds: (value: unknown) => void = () => undefined;
        fetchMock.mockImplementation((options) =>
            options.path === 'users/7/bookmarks'
                ? new Promise((resolve) => {
                      finishIds = resolve;
                  })
                : Promise.resolve([]),
        );
        const controller = new AbortController();
        const loading = loadWorkspaceSnapshot({ ...request, isOwner: false }, controller.signal);
        await Promise.all([
            expect(loading).rejects.toMatchObject({ name: 'AbortError' }),
            controller.abort(),
            finishIds([1]),
        ]);
        expect(fetchMock.mock.calls).toHaveLength(2);
    });

    test('refuses invalid target identities and already-aborted requests before any HTTP call', async () => {
        const controller = new AbortController();
        await expect(
            loadWorkspaceSnapshot({ ...request, targetUserId: 0 }, controller.signal),
        ).rejects.toThrow();
        controller.abort();
        await expect(loadWorkspaceSnapshot(request, controller.signal)).rejects.toMatchObject({
            name: 'AbortError',
        });
        expect(fetchMock).not.toHaveBeenCalled();
    });
});
