import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { MemoryRouter } from 'react-router-dom';
import FilesManager from '../FilesManager';
import type { FilesPage, FilesSummary, StoredFile } from '../files/filesClient';

interface Call {
    method: string;
    path: string;
    data?: Record<string, unknown>;
}
type Answer = { status?: number; data: unknown; after?: Promise<void> };

const mockSettings = { rest_url: 'https://library.test/wp-json/fl/v1/', rest_nonce: 'nonce' };
const mockNotify = jest.fn();
const mockCalls: Call[] = [];
let mockAnswer: (call: Call) => Answer;

jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => mockSettings,
    useChangeSettings: () => () => undefined,
}));
jest.mock('../../../contexts/NotificationsContext', () => {
    const value = { notify: (...values: unknown[]) => mockNotify(...values) };
    return { useNotifications: () => value };
});
jest.mock('../../../utils/libraryRestTransport', () => ({
    libraryRestTransport: async ({ method, path, data: sent }: Call) => {
        const call = { method, path, ...(sent ? { data: sent } : {}) };
        mockCalls.push(call);
        const { status = 200, data, after } = mockAnswer(call);
        await after;
        return { ok: status < 400, status, data, headers: { get: () => null } };
    },
}));

const idle: FilesSummary['deletion'] = { state: 'idle', files: 0, deleted: 0, kept: [] };
const some = { files: 3, bytes: 3_000_000 };
const none = { files: 0, bytes: 0 };
const summary = (deletion: Partial<FilesSummary['deletion']> = {}): FilesSummary => ({
    look: {
        state: 'done',
        started_at: '2026-12-24T10:00:00Z',
        finished_at: '2026-12-24T10:01:00Z',
        files: 3,
        problems: [],
    },
    places: [
        {
            place: 'server_public',
            files: 3,
            bytes: 3_000_000,
            unsized: 0,
            movable: { files: 0, bytes: 0 },
        },
    ],
    lists: {
        used: none,
        unused: some,
        trash: some,
        missing: none,
        working: none,
        aside: none,
        deleted: none,
    },
    linked: 0,
    deletion: { ...idle, ...deletion },
    moving: { state: 'idle', to: null, files: 0, moved: 0, kept: [] },
});
const file = (id: number, changes: Partial<StoredFile> = {}): StoredFile => ({
    id,
    name: `file-${id}.pdf`,
    place: 'server_private',
    folder: 'items/7',
    drive_url: null,
    size: 1_000_000,
    modified_at: '2026-12-01T10:00:00Z',
    visibility: 'private',
    state: 'present',
    standing: 'unused',
    uses_total: 0,
    uses: [],
    can_delete: true,
    why_not: null,
    kept: null,
    can_move: false,
    moving: false,
    moved: false,
    deleted_at: null,
    deleted_by: null,
    ...changes,
});
const page = (rows: StoredFile[], total = rows.length): FilesPage => ({
    total,
    bytes: 1_000_000 * total,
    rows,
});

const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
let host: HTMLDivElement;
let root: Root;

const settle = () =>
    act(async () => {
        for (let turn = 0; turn < 12; turn += 1) await Promise.resolve();
    });
const show = async (search: string) => {
    await act(async () =>
        root.render(
            <MemoryRouter initialEntries={[`/manage?tab=files${search}`]}>
                <FilesManager />
            </MemoryRouter>,
        ),
    );
    await settle();
};
const button = (name: string) =>
    [...host.querySelectorAll('button')].find((each) => each.textContent?.trim() === name);
const press = async (name: string) => {
    const found = button(name);
    if (!found) throw new Error(`No button "${name}" in: ${host.textContent}`);
    await act(async () => found.click());
    await settle();
};
const box = (id: string) => host.querySelector<HTMLInputElement>(`#${id}`);
const tick = async (id: string) => {
    await act(async () => box(id)!.click());
    await settle();
};
const said = () => host.textContent ?? '';
const posts = () => mockCalls.filter(({ method }) => method === 'POST');
const listed = () => mockCalls.filter(({ path }) => path.startsWith('stored-files?')).length;

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    mockCalls.length = 0;
    mockNotify.mockClear();
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(async () => {
    await act(async () => root.unmount());
    host.remove();
    jest.useRealTimers();
});

test('only the lists of unused files and of the trash let somebody choose', async () => {
    mockAnswer = ({ path }) => ({
        data: path.startsWith('stored-files?') ? page([file(1)]) : summary(),
    });
    await show('');
    expect(host.querySelectorAll('input[type="checkbox"]')).toHaveLength(0);
    await press('Not used 3');
    expect(box('fl-file-1')).not.toBeNull();
    await press('In the trash 3');
    expect(box('fl-file-1')).not.toBeNull();
    expect(button('Delete for good…')).toBeUndefined();
});

test('what cannot be deleted says why and is left out of the whole page', async () => {
    mockAnswer = ({ path }) => ({
        data: path.startsWith('stored-files?')
            ? page([
                  file(1, { kept: 'A table names it.' }),
                  file(2, { can_delete: false, why_not: 'Its time in the trash is not over.' }),
                  file(3, { can_delete: false, why_not: 'Something.', state: 'going' }),
              ])
            : summary(),
    });
    await show('&list=trash');
    expect(said()).toContain('Its time in the trash is not over.');
    expect(said()).toContain('This file is being deleted.');
    expect(said()).toContain('It was to be deleted and stayed. A table names it.');
    expect(said()).not.toContain('Something.');
    expect(box('fl-file-2')?.disabled).toBe(true);
    expect(said()).toContain('Select the 1 file on this page that can be deleted');
    await tick('fl-files-page');
    expect(box('fl-file-1')?.checked).toBe(true);
    expect(box('fl-file-2')?.checked).toBe(false);
    expect(said()).toContain('1 selected, 1 MB');
    await tick('fl-files-page');
    expect(button('Delete for good…')).toBeUndefined();
});

test('files stay chosen over pages, and another list starts afresh', async () => {
    mockAnswer = ({ path }) => ({
        data: path.startsWith('stored-files?')
            ? page([file(path.includes('page=2') ? 2 : 1)], 60)
            : summary(),
    });
    await show('&list=unused');
    await tick('fl-file-1');
    const next = [...host.querySelectorAll('a')].find((each) => each.textContent === 'Next')!;
    await act(async () => next.click());
    await settle();
    await tick('fl-file-2');
    expect(said()).toContain('2 selected, 2 MB');
    await press('In the trash 3');
    expect(said()).not.toContain('selected');
});

test('the question says how many, how large, and which can come back', async () => {
    mockAnswer = ({ path }) => ({
        data: path.startsWith('stored-files?')
            ? page([
                  file(1),
                  file(2, { standing: 'trash', size: null }),
                  file(3, { place: 'google_drive', size: 2_000_000 }),
              ])
            : summary(),
    });
    await show('&list=unused');
    await tick('fl-files-page');
    await press('Delete for good…');
    expect(host.ownerDocument.activeElement?.textContent).toBe('Delete 3 files for good?');
    expect(said()).toContain(
        '2 files on the server, 1 MB, are deleted at once and cannot be brought back.',
    );
    expect(said()).toContain('1 file in Google Drive, 2 MB, goes to the bin there.');
    expect(said()).toContain('1 of them was removed from an item.');
    expect(said()).toContain('file-3.pdf');
    expect(posts()).toEqual([]);
    await press('Cancel');
    expect(host.ownerDocument.activeElement).toBe(button('Delete for good…'));
    expect(said()).toContain('3 selected');
    expect(posts()).toEqual([]);
});

test('a deletion is asked for once, followed to its end, and says what stayed', async () => {
    jest.useFakeTimers();
    let deletion: Partial<FilesSummary['deletion']> = {};
    mockAnswer = ({ method, path }) => {
        if (method === 'POST') {
            deletion = { state: 'searching', files: 1 };
            return {
                status: 202,
                data: {
                    accepted: 1,
                    refused: [{ reason: 'It is used now.', files: 1 }],
                    summary: summary(deletion),
                },
            };
        }
        return {
            data: path.startsWith('stored-files?') ? page([file(1), file(2)]) : summary(deletion),
        };
    };
    await show('&list=unused');
    await tick('fl-files-page');
    await press('Delete for good…');
    await press('Delete 2 files');
    expect(posts()).toEqual([
        { method: 'POST', path: 'stored-files/delete', data: { ids: [1, 2] } },
    ]);
    expect(said()).toContain('Looking whether anything uses the file: 1 to delete.');
    expect(host.ownerDocument.activeElement?.textContent).toBe(
        'Looking whether anything uses the file: 1 to delete.1 file stayed. It is used now.',
    );
    expect(said()).not.toContain('selected');
    deletion = { state: 'deleting', files: 1 };
    await act(async () => jest.advanceTimersByTime(4000));
    await settle();
    expect(said()).toContain('Deleting files, 1 to go.');
    const before = listed();
    deletion = { deleted: 1, kept: [{ reason: 'A page names it.', files: 2 }] };
    await act(async () => jest.advanceTimersByTime(4000));
    await settle();
    expect(said()).toContain('1 file was deleted.');
    expect(said()).toContain('2 files stayed. A page names it.');
    expect(listed()).toBe(before + 1);
});

test('an answer that was overtaken on its way does not replace a newer one', async () => {
    let arrive = () => {};
    const late = new Promise<void>((resolve) => {
        arrive = resolve;
    });
    let deletion: Partial<FilesSummary['deletion']> = {};
    mockAnswer = ({ path }) => {
        if (path === 'stored-files/look') return { data: summary(), after: late };
        if (path === 'stored-files/delete') {
            deletion = { state: 'searching', files: 1 };
            return { data: { accepted: 1, refused: [], summary: summary(deletion) } };
        }
        return { data: path.startsWith('stored-files?') ? page([file(1)]) : summary(deletion) };
    };
    await show('&list=unused');
    await press('Look again');
    await tick('fl-file-1');
    await press('Delete for good…');
    await press('Delete 1 file');
    expect(said()).toContain('Looking whether anything uses the file: 1 to delete.');
    arrive();
    await settle();
    expect(said()).toContain('Looking whether anything uses the file: 1 to delete.');
});

test('what is chosen is as the list shows it after a new look', async () => {
    let rows = [file(1), file(2), file(3)];
    let finished = '2026-12-24T10:01:00Z';
    mockAnswer = ({ path }) => {
        if (path === 'stored-files/look') {
            rows = [
                file(1, { size: 5_000_000 }),
                file(2, { can_delete: false, why_not: 'Something uses it.' }),
                file(3),
            ];
            finished = '2026-12-24T11:00:00Z';
        }
        const now = summary();
        return {
            data: path.startsWith('stored-files?')
                ? page(rows)
                : { ...now, look: { ...now.look, finished_at: finished } },
        };
    };
    await show('&list=unused');
    await tick('fl-files-page');
    expect(said()).toContain('3 selected, 3 MB');
    await press('Look again');
    expect(said()).toContain('2 selected, 6 MB');
});

test('the outcome of an earlier deletion is not told again', async () => {
    mockAnswer = ({ path }) => ({
        data: path.startsWith('stored-files?') ? page([]) : summary({ deleted: 9 }),
    });
    await show('&list=unused');
    expect(said()).not.toContain('9 files were deleted.');
});

test('a refusal leaves the question open', async () => {
    mockAnswer = ({ method, path }) =>
        method === 'POST'
            ? { status: 503, data: { code: 'busy', message: 'Not now.' } }
            : { data: path.startsWith('stored-files?') ? page([file(1)]) : summary() };
    await show('&list=unused');
    await tick('fl-file-1');
    await press('Delete for good…');
    await press('Delete 1 file');
    expect(host.querySelector('[role="alert"]')?.textContent).toBe('Not now.');
    expect(button('Delete 1 file')?.disabled).toBe(false);
});

test('more files than one request may name go in several, and reasons are added up', async () => {
    const many = Array.from({ length: 250 }, (_, index) => file(index + 1));
    mockAnswer = ({ method, path }) =>
        method === 'POST'
            ? {
                  data: {
                      accepted: 1,
                      refused: [{ reason: 'Used.', files: 2 }],
                      summary: summary(),
                  },
              }
            : { data: path.startsWith('stored-files?') ? page(many) : summary() };
    await show('&list=unused');
    await tick('fl-files-page');
    await press('Delete for good…');
    expect(said()).toContain('and 240 more');
    await press('Delete 250 files');
    expect(posts().map(({ data }) => (data?.ids as number[]).length)).toEqual([200, 50]);
    expect(said()).toContain('4 files stayed. Used.');
});

test('when a later request fails, what was accepted is told, and why the rest stayed', async () => {
    const many = Array.from({ length: 250 }, (_, index) => file(index + 1));
    mockAnswer = ({ method, path }) => {
        if (method === 'POST')
            return posts().length > 1
                ? { status: 503, data: { code: 'busy', message: 'Not now.' } }
                : { data: { accepted: 200, refused: [], summary: summary() } };
        return { data: path.startsWith('stored-files?') ? page(many) : summary() };
    };
    await show('&list=unused');
    await tick('fl-files-page');
    await press('Delete for good…');
    await press('Delete 250 files');
    expect(posts()).toHaveLength(2);
    expect(said()).toContain('50 files stayed. Not now.');
    expect(button('Delete 250 files')).toBeUndefined();
});

test('a Drive file that the Library may not delete can be taken off the list and put back', async () => {
    const theirs = file(5, {
        place: 'google_drive',
        can_delete: false,
        why_not: 'Somebody may have put it there.',
    });
    let changed = 1;
    mockAnswer = ({ method, path }) => {
        if (method === 'POST') return { data: { changed, summary: summary() } };
        return {
            data: path.startsWith('stored-files?')
                ? page([path.includes('list=aside') ? { ...theirs, standing: 'aside' } : theirs])
                : { ...summary(), lists: { ...summary().lists, aside: some } },
        };
    };
    await show('&list=unused');
    changed = 0;
    await press('Take it off the list: file-5.pdf');
    expect(mockNotify).not.toHaveBeenCalled();
    changed = 1;
    await press('Take it off the list: file-5.pdf');
    expect(posts().at(-1)?.data).toEqual({ ids: [5], aside: true });
    expect(mockNotify).toHaveBeenCalledWith(
        'The file is off the list. It stays in Google Drive.',
        'success',
    );
    await act(async () => root.unmount());
    root = createRoot(host);
    await show('&list=aside');
    expect(host.querySelectorAll('input[type="checkbox"]')).toHaveLength(0);
    await press('Put it back on the list: file-5.pdf');
    expect(posts().at(-1)?.data).toEqual({ ids: [5], aside: false });
});

test('a deleted file says when it went and who did it', async () => {
    const gone = { can_delete: false, state: 'gone', standing: 'deleted' } as const;
    mockAnswer = ({ path }) => ({
        data: path.startsWith('stored-files?')
            ? page([
                  file(1, { ...gone, deleted_at: '2026-12-24T18:00:00Z', deleted_by: 'Ada' }),
                  file(2, { ...gone, deleted_at: '2026-12-23T18:00:00Z' }),
              ])
            : { ...summary(), lists: { ...summary().lists, deleted: some } },
    });
    await show('&list=deleted');
    expect(said()).toContain('Deleted on Dec 24, 2026 by Ada.');
    expect(said()).toContain('Deleted on Dec 23, 2026.');
});
