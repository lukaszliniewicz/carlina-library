import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { MemoryRouter, useLocation } from 'react-router-dom';
import FilesManager from '../FilesManager';
import type { FilesPage, FilesSummary, FileUse, StoredFile } from '../files/filesClient';

interface Call {
    method: string;
    path: string;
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
    libraryRestTransport: async ({ method, path }: Call) => {
        mockCalls.push({ method, path });
        const { status = 200, data } = mockAnswer({ method, path });
        return { ok: status < 400, status, data, headers: { get: () => null } };
    },
}));

const summary = (
    look: Partial<FilesSummary['look']> = {},
    changes: Partial<FilesSummary> = {},
): FilesSummary => ({
    look: {
        state: 'done',
        started_at: '2026-12-24T10:00:00Z',
        finished_at: '2026-12-24T10:01:00Z',
        files: 3,
        problems: [],
        ...look,
    },
    places: [
        {
            place: 'server_public',
            files: 2,
            bytes: 1_500_000,
            unsized: 0,
            movable: { files: 0, bytes: 0 },
        },
        {
            place: 'google_drive',
            files: 2,
            bytes: 2_500_000_000,
            unsized: 1,
            movable: { files: 0, bytes: 0 },
        },
        { place: 'media_library', files: 1, bytes: 0, unsized: 1, movable: { files: 0, bytes: 0 } },
    ],
    lists: {
        used: { files: 2, bytes: 1_500_000 },
        unused: { files: 1, bytes: 2_500_000_000 },
        trash: { files: 0, bytes: 0 },
        missing: { files: 0, bytes: 0 },
        working: { files: 0, bytes: 0 },
        aside: { files: 0, bytes: 0 },
        deleted: { files: 0, bytes: 0 },
    },
    linked: 0,
    deletion: { state: 'idle', files: 0, deleted: 0, kept: [] },
    moving: { state: 'idle', to: null, files: 0, moved: 0, kept: [] },
    ...changes,
});
const usedBy = (changes: Partial<FileUse> = {}): FileUse => ({
    role: 'file',
    owner: 'item',
    title: 'A Room',
    url: 'https://library.test/library/a-room/',
    edit_url: null,
    ...changes,
});
const file = (changes: Partial<StoredFile> = {}): StoredFile => ({
    id: 1,
    name: 'room.pdf',
    place: 'server_private',
    folder: 'items/7',
    drive_url: null,
    size: 1_500_000,
    modified_at: '2026-12-01T10:00:00Z',
    visibility: 'private',
    state: 'present',
    standing: 'used',
    uses_total: 1,
    uses: [usedBy()],
    can_delete: false,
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
    bytes: 1_500_000,
    rows,
});
const answers =
    (look: FilesSummary, files: FilesPage = page([file()])) =>
    ({ path }: Call): Answer => ({ data: path.startsWith('stored-files?') ? files : look });

const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
let host: HTMLDivElement;
let root: Root;
let address = '';

const Address = () => {
    address = useLocation().search;
    return null;
};
const settle = () =>
    act(async () => {
        for (let turn = 0; turn < 8; turn += 1) await Promise.resolve();
    });
const show = async (search = '') => {
    await act(async () =>
        root.render(
            <MemoryRouter initialEntries={[`/manage?tab=files${search}`]}>
                <FilesManager />
                <Address />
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
const asked = () =>
    mockCalls.filter(({ path }) => path.startsWith('stored-files?')).map(({ path }) => path);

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

test('before the first look there is only the button that starts it', async () => {
    mockAnswer = ({ method }) => ({
        data: summary({ state: method === 'POST' ? 'looking' : 'never', finished_at: null }),
    });
    await show();
    expect(host.textContent).toContain('The files have not been looked through yet.');
    expect(host.querySelector('table')).toBeNull();
    expect(asked()).toEqual([]);
    await press('Look through the files');
    expect(mockCalls.at(-1)).toEqual({ method: 'POST', path: 'stored-files/look' });
    expect(host.textContent).toContain('Looking through the files: 3 so far.');
    expect(button('Look again')?.disabled).toBe(true);
});

test('a look that runs is followed, and the list is read again when it is finished', async () => {
    jest.useFakeTimers();
    let state: 'looking' | 'done' = 'looking';
    mockAnswer = (call) =>
        answers(
            summary({
                state,
                finished_at: state === 'done' ? '2026-12-24T12:00:00Z' : '2026-12-23T12:00:00Z',
            }),
        )(call);
    await show();
    expect(asked()).toHaveLength(1);
    state = 'done';
    await act(async () => jest.advanceTimersByTime(4000));
    await settle();
    expect(asked()).toHaveLength(2);
    expect(button('Look again')?.disabled).toBe(false);
    const calls = mockCalls.length;
    await act(async () => jest.advanceTimersByTime(20000));
    expect(mockCalls).toHaveLength(calls);
});

test('the totals name each place, what is not known and what is read from sources', async () => {
    mockAnswer = answers(summary({}, { linked: 4 }));
    await show();
    const rows = [...host.querySelectorAll('tbody tr')].map((row) =>
        [...row.children].map((cell) => cell.textContent),
    );
    expect(rows).toEqual([
        ['On the server, open folder', '2 files', '1.5 MB'],
        ['Google Drive', '2 files', '2.5 GB'],
        ['Media library of the site', '1 file', 'not known'],
        ['Together', '5 files', '2.5 GB'],
    ]);
    expect(host.textContent).toContain('The sizes of 2 files are not known and not counted.');
    expect(host.textContent).toContain('4 more files are read from sources.');
});

test('a row says what uses the file, where it is and what is wrong with it', async () => {
    mockAnswer = answers(
        summary(),
        page([
            file({
                uses_total: 7,
                uses: [
                    usedBy(),
                    usedBy({ role: 'cover', title: 'Another Room', url: '', edit_url: '/edit/9' }),
                    usedBy({ role: 'upload', owner: 'library', title: null, url: null }),
                ],
            }),
            file({
                id: 2,
                name: 'gone.epub',
                place: 'google_drive',
                folder: null,
                drive_url: 'https://drive.google.com/file/d/x/view',
                size: null,
                visibility: 'public',
                state: 'missing',
            }),
        ]),
    );
    await show();
    const [first, second] = [...host.querySelectorAll('section > div:last-child > ul > li')];
    expect(first?.textContent).toContain('A Room');
    expect(first?.textContent).toContain('Another Room (opens in a new tab), cover');
    expect(first?.textContent).toContain('The Library, uploaded and never saved');
    expect(first?.textContent).toContain('and 4 more');
    expect(first?.textContent).toContain('On the server, private folder · items/7 · ');
    expect(first?.textContent).toContain('1.5 MB');
    expect([...first!.querySelectorAll('a')].at(-1)?.getAttribute('href')).toBe('/edit/9');
    expect(second?.querySelector('a')?.getAttribute('href')).toBe(
        'https://drive.google.com/file/d/x/view',
    );
    expect(second?.textContent).toContain('This file is gone.');
    expect(second?.textContent).toContain('size unknown');
    expect(second?.textContent).toContain('anyone with the link can open it');
});

test('a file that nothing uses says so, except in the list of such files', async () => {
    const alone = file({ uses_total: 0, uses: [], standing: 'unused' });
    mockAnswer = answers(summary(), page([alone, { ...alone, id: 2, standing: 'new' }]));
    await show();
    expect(host.textContent).toContain('Nothing uses it.');
    expect(host.textContent).toContain('Too new to say whether it is used.');
    await press('Not used 1');
    expect(host.textContent).not.toContain('Nothing uses it.');
});

test('list, place, order and search stand in the address and start at the first page', async () => {
    mockAnswer = answers(summary(), page([file()], 120));
    await show('&page=2');
    expect(asked().at(-1)).toBe('stored-files?list=all&sort=size&order=desc&page=2&per_page=50');
    expect(host.textContent).toContain('Page 2 of 3');
    await press('Not used 1');
    expect(address).toBe('?tab=files&list=unused');
    const [place, order] = [...host.querySelectorAll('select')];
    const choose = async (field: HTMLSelectElement | undefined, value: string) => {
        await act(async () => {
            field!.value = value;
            field!.dispatchEvent(new Event('change', { bubbles: true }));
        });
        await settle();
    };
    await choose(place, 'google_drive');
    await choose(order, 'name');
    expect(address).toBe('?tab=files&list=unused&place=google_drive&sort=name');
    expect(asked().at(-1)).toBe(
        'stored-files?list=unused&sort=name&order=asc&page=1&per_page=50&place=google_drive',
    );
    await act(async () => {
        const input = host.querySelector<HTMLInputElement>('input[type="search"]')!;
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input,
            ' room ',
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    await press('Search');
    expect(address).toContain('q=room');
});

test('an address that names a page beyond the end leads to the last one', async () => {
    mockAnswer = answers(summary(), page([file()], 60));
    await show('&page=9');
    expect(address).toBe('?tab=files&page=2');
});

test('unknown words in the address are left aside', async () => {
    mockAnswer = answers(summary());
    await show('&list=everything&place=moon&sort=colour&page=-1');
    expect(asked()).toEqual(['stored-files?list=all&sort=size&order=desc&page=1&per_page=50']);
});

test('working files are offered only when there are any', async () => {
    mockAnswer = answers(summary());
    await show();
    expect(button('Working files 0')).toBeUndefined();
    expect(host.textContent).not.toContain('Working files');
});

test('an empty list says what that means, and an empty search says so', async () => {
    mockAnswer = answers(summary(), page([]));
    await show('&list=unused');
    expect(host.textContent).toContain('Every file is used.');
    await act(async () => root.unmount());
    root = createRoot(host);
    await show('&list=unused&q=room');
    expect(host.textContent).toContain('Nothing here matches.');
});

test('whatever could not be read is said, each thing once', async () => {
    mockAnswer = answers(
        summary({
            problems: [
                { storage: 'server', reason: 'A folder could not be read.' },
                { storage: 'server', reason: 'A name is not valid text.' },
            ],
        }),
    );
    await show();
    expect(host.textContent).toContain('A folder could not be read.');
    expect(host.textContent).toContain('A name is not valid text.');
});

test('a refusal is shown with a way to try again, and a malformed answer is refused', async () => {
    mockAnswer = () => ({ status: 403, data: { code: 'rest_forbidden', message: 'Not you.' } });
    await show();
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('Not you.');
    mockAnswer = () => ({ data: { look: {} } });
    await press('Try again');
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('Something went wrong.');
    mockAnswer = answers(summary());
    await press('Try again');
    expect(host.querySelector('[role="alert"]')).toBeNull();
    expect(host.textContent).toContain('room.pdf');
});

test('a look that cannot start says why', async () => {
    mockAnswer = (call) =>
        call.method === 'POST'
            ? { status: 500, data: { code: 'x', message: 'The look could not start.' } }
            : answers(summary())(call);
    await show();
    await press('Look again');
    expect(mockNotify).toHaveBeenCalledWith('The look could not start.', 'error');
    expect(button('Look again')?.disabled).toBe(false);
});
