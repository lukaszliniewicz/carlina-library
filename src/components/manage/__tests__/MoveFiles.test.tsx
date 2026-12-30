import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { MemoryRouter } from 'react-router-dom';
import FilesManager from '../FilesManager';
import type { FilesPage, FilesSummary, StoredFile } from '../files/filesClient';
import type { StorageAnswer } from '../files/storageClient';

interface Call {
    method: string;
    path: string;
    data?: Record<string, unknown>;
}
type Answer = { status?: number; data: unknown };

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
        const { status = 200, data } = mockAnswer(call);
        return { ok: status < 400, status, data, headers: { get: () => null } };
    },
}));

const some = { files: 3, bytes: 3_000_000 };
const none = { files: 0, bytes: 0 };
const summary = (moving: Partial<FilesSummary['moving']> = {}): FilesSummary => ({
    look: {
        state: 'done',
        started_at: '2026-12-24T10:00:00Z',
        finished_at: '2026-12-24T10:01:00Z',
        files: 3,
        problems: [],
    },
    places: [
        { place: 'server_public', files: 1, bytes: 1_000_000, unsized: 0, movable: none },
        {
            place: 'server_private',
            files: 4,
            bytes: 4_000_000,
            unsized: 0,
            movable: { files: 3, bytes: 3_000_000 },
        },
        {
            place: 'bucket',
            files: 2,
            bytes: 9_000_000,
            unsized: 0,
            movable: { files: 2, bytes: 9_000_000 },
        },
    ],
    lists: {
        used: some,
        unused: some,
        trash: none,
        missing: none,
        working: none,
        aside: none,
        deleted: none,
    },
    linked: 0,
    deletion: { state: 'idle', files: 0, deleted: 0, kept: [] },
    moving: { state: 'idle', to: null, files: 0, moved: 0, kept: [], ...moving },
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
    standing: 'used',
    uses_total: 0,
    uses: [],
    can_delete: false,
    why_not: null,
    kept: null,
    can_move: true,
    moving: false,
    moved: false,
    deleted_at: null,
    deleted_by: null,
    ...changes,
});
const page = (rows: StoredFile[]): FilesPage => ({
    total: rows.length,
    bytes: 1_000_000 * rows.length,
    rows,
});

const storage = (drive = false): StorageAnswer => ({
    destination: 'server',
    choices: [
        { id: 'server', usable: true, why_not: null },
        {
            id: 'google_drive',
            usable: drive,
            why_not: drive ? null : 'Google Drive is not connected.',
        },
        { id: 'bucket', usable: true, why_not: null },
    ],
    bucket: null,
    nextcloud: null,
    connect: { ready: true, reason: null },
});
/** Answers for a page that only reads. */
const reading =
    (rows: StoredFile[], places = storage(), now = summary()) =>
    ({ path }: Call): Answer => ({
        data: path === 'storage' ? places : path.startsWith('stored-files?') ? page(rows) : now,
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

test('files are chosen for moving only when another place takes them', async () => {
    const alone = { ...storage(), choices: storage().choices.slice(0, 2) };
    mockAnswer = reading([file(1)], alone);
    await show('&list=used');
    expect(host.querySelectorAll('input[type="checkbox"]')).toHaveLength(0);
    await act(async () => root.unmount());
    root = createRoot(host);
    mockAnswer = reading([file(1), file(2, { can_move: false }), file(3, { moving: true })]);
    await show('&list=used');
    expect(box('fl-file-1')?.disabled).toBe(false);
    expect(box('fl-file-2')?.disabled).toBe(true);
    expect(said()).toContain('This file is being moved.');
    expect(said()).toContain('Select the 2 files on this page that can be moved');
});

test('when the places cannot be read, it is said and can be tried again', async () => {
    let down = true;
    mockAnswer = (call) =>
        call.path === 'storage' && down
            ? { status: 503, data: { code: 'busy', message: 'The places could not be read.' } }
            : reading([file(1)])(call);
    await show('&list=used');
    expect(host.querySelector('[role="alert"]')?.textContent).toContain(
        'The places could not be read.',
    );
    expect(host.querySelectorAll('input[type="checkbox"]')).toHaveLength(0);
    down = false;
    await press('Try again');
    expect(host.querySelector('[role="alert"]')).toBeNull();
    expect(box('fl-file-1')?.disabled).toBe(false);
});

test('the question offers the places that files are not in, and says why one is closed', async () => {
    mockAnswer = reading([file(1), file(2, { size: 2_000_000 })]);
    await show('&list=used');
    await tick('fl-files-page');
    await press('Move…');
    expect(host.ownerDocument.activeElement?.textContent).toBe('Move 2 files');
    expect(box('fl-store-server')).toBeNull();
    expect(box('fl-store-google_drive')?.disabled).toBe(true);
    expect(said()).toContain('Google Drive is not connected.');
    // The only place that is open is chosen already.
    expect(box('fl-store-bucket')?.checked).toBe(true);
    expect(said()).toContain('3 MB');
    expect(said()).toContain('file-2.pdf');
    await press('Cancel');
    expect(host.ownerDocument.activeElement).toBe(button('Move…'));
    expect(said()).toContain('2 selected');
    expect(mockCalls.some(({ method }) => method !== 'GET')).toBe(false);
});

test('files that are already there are not sent', async () => {
    let sent: unknown;
    mockAnswer = (call) => {
        if (call.method !== 'POST')
            return reading([file(1), file(2, { place: 'bucket' })], storage(true))(call);
        sent = call.data;
        return { status: 202, data: { accepted: 1, refused: [], summary: summary() } };
    };
    await show('&list=used');
    await tick('fl-files-page');
    await press('Move…');
    expect(button('Move 2 files')?.disabled).toBe(true);
    await tick('fl-store-bucket');
    expect(said()).toContain('1 selected file is already there.');
    await press('Move 1 file');
    expect(sent).toEqual({ ids: [1], to: 'bucket' });
});

test('moving is followed to its end, says what stayed, and can be stopped', async () => {
    jest.useFakeTimers();
    let moving: Partial<FilesSummary['moving']> = {};
    mockAnswer = (call) => {
        if (call.method === 'POST') {
            moving = { state: 'moving', to: 'bucket', files: 2 };
            return {
                status: 202,
                data: {
                    accepted: 2,
                    refused: [{ reason: 'It is being deleted.', files: 1 }],
                    summary: summary(moving),
                },
            };
        }
        if (call.method === 'DELETE') {
            moving = {
                to: 'bucket',
                moved: 1,
                kept: [{ reason: 'Somebody stopped it.', files: 1 }],
            };
            return { data: summary(moving) };
        }
        return reading([file(1), file(2), file(3)], storage(), summary(moving))(call);
    };
    await show('&list=used');
    await tick('fl-files-page');
    await press('Move…');
    await press('Move 3 files');
    expect(said()).toContain('Moving files to the S3 bucket, 2 to go.');
    expect(host.ownerDocument.activeElement?.textContent).toContain('2 to go.');
    expect(said()).toContain('1 file stayed. It is being deleted.');
    moving = { ...moving, files: 1, moved: 1 };
    await act(async () => jest.advanceTimersByTime(4000));
    await settle();
    expect(said()).toContain('Moving files to the S3 bucket, 1 to go.');
    const before = listed();
    button('Stop: Moving files to the S3 bucket, 1 to go.')!.focus();
    await press('Stop: Moving files to the S3 bucket, 1 to go.');
    expect(mockCalls.some(({ method }) => method === 'DELETE')).toBe(true);
    expect(said()).toContain('1 file was moved. The original is under “Not used”.');
    expect(said()).toContain('1 file stayed. Somebody stopped it.');
    expect(listed()).toBe(before + 1);
    // The keyboard is where the button was, and what stayed is read out.
    const active = host.ownerDocument.activeElement;
    expect(active?.getAttribute('tabindex')).toBe('-1');
    expect(active?.textContent).toContain('1 file was moved.');
    expect(
        [...host.querySelectorAll('[role="status"]')].some(({ textContent }) =>
            textContent?.includes('Somebody stopped it.'),
        ),
    ).toBe(true);
});

test('when nothing is accepted, an earlier run is not told again', async () => {
    const earlier = summary({ moved: 9, to: 'bucket' });
    mockAnswer = (call) =>
        call.method === 'POST'
            ? {
                  data: {
                      accepted: 0,
                      refused: [{ reason: 'It is private.', files: 1 }],
                      summary: earlier,
                  },
              }
            : reading([file(1)], storage(), earlier)(call);
    await show('&list=used');
    expect(said()).not.toContain('9 files were moved.');
    await tick('fl-file-1');
    await press('Move…');
    await press('Move 1 file');
    expect(said()).toContain('1 file stayed. It is private.');
    expect(said()).not.toContain('9 files were moved.');
});

test('a whole place is moved from the page on where files go', async () => {
    let sent: unknown;
    mockAnswer = (call) => {
        const started = summary({ state: 'moving', to: 'bucket', files: 3 });
        if (call.method !== 'POST')
            return reading([file(1)], storage(), sent ? started : summary())(call);
        sent = call.data;
        return { status: 202, data: { accepted: 3, refused: [], summary: started } };
    };
    await show('&storage=1');
    expect(said()).toContain('On the server, private folder: 3 files, 3 MB');
    expect(said()).not.toContain('On the server, open folder');
    await press('Move… On the server, private folder');
    expect(host.ownerDocument.activeElement?.textContent).toBe('Move 3 files');
    expect(said()).toContain('On the server, private folder, 3 MB');
    await press('Cancel');
    expect(host.ownerDocument.activeElement?.textContent).toBe('Where new files are stored');
    await press('Move… On the server, private folder');
    await press('Move 3 files');
    expect(sent).toEqual({ place: 'server_private', to: 'bucket' });
    expect(host.ownerDocument.activeElement?.textContent).toContain(
        'Moving files to the S3 bucket, 3 to go.',
    );
});

test('a refusal leaves the question open', async () => {
    mockAnswer = (call) =>
        call.method === 'POST'
            ? { status: 503, data: { code: 'busy', message: 'Not now.' } }
            : reading([file(1)])(call);
    await show('&list=used');
    await tick('fl-file-1');
    await press('Move…');
    await press('Move 1 file');
    expect(host.querySelector('[role="alert"]')?.textContent).toBe('Not now.');
    expect(button('Move 1 file')?.disabled).toBe(false);
});

test('the original of a moved file says what it is', async () => {
    mockAnswer = reading([file(1, { moved: true, can_delete: true, standing: 'unused' })]);
    await show('&list=unused');
    expect(said()).toContain('It was moved to another place. This is the original.');
    expect(said()).not.toContain('It was to be deleted and stayed.');
});
