import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import { MemoryRouter } from 'react-router-dom';
import SourcesManager from '../SourcesManager';
import { pickFolder, sendFolder, type PickedFile } from '../sources/folderUpload';
import type { Source, SourcesAnswer, SourcesClient } from '../sources/sourcesClient';
import { SourcesError } from '../sources/sourcesTransport';

interface Call {
    method: string;
    path: string;
    data?: unknown;
}
type Answer = { status?: number; data: unknown };

const mockSettings = { rest_url: 'https://library.test/wp-json/fl/v1/', rest_nonce: 'nonce' };
const mockNotify = jest.fn();
const mockConfirm = jest.fn<(options: { message: string }) => Promise<boolean>>();
const mockCalls: Call[] = [];
let mockAnswer: (call: Call) => Answer | Promise<Answer>;

jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../contexts/NotificationsContext', () => {
    const value = {
        notify: (...values: unknown[]) => mockNotify(...values),
        confirm: (options: { message: string }) => mockConfirm(options),
    };
    return { useNotifications: () => value };
});
jest.mock('../../../utils/libraryRestTransport', () => ({
    libraryRestTransport: async ({ method, path, data }: Call) => {
        const call = {
            method,
            path: path.replace(/&sender=[0-9a-f]{32}$/, ''),
            ...(data === undefined ? {} : { data }),
        };
        mockCalls.push(call);
        const { status = 200, data: answered } = await mockAnswer(call);
        return { ok: status < 400, status, data: answered, headers: { get: () => null } };
    },
}));

const file = (path: string, size = 4): PickedFile => ({
    path,
    file: new File(['x'.repeat(size)], path.split('/').pop()!),
});
const source = (changes: Partial<Source> = {}): Source => ({
    source_id: 'one',
    label: 'Sagas',
    owner: null,
    kind: 'local_mount',
    place: { alias: 'carlina-uploaded-folders', folder: 'a'.repeat(32) },
    enabled: true,
    reachable: true,
    service: null,
    answer: 'ready',
    activity: { state: 'never_scanned', found: null, reason: null },
    last_scan: null,
    files: { waiting: 0, analysed: 0, unsupported: 0, failed: 0 },
    proposals: {
        new_work: 0,
        known_work: 0,
        new_version: 0,
        duplicate_file: 0,
        other_format: 0,
        deferred: 0,
        accepted: 0,
        applied: 0,
        withdrawing: 0,
        folders_waiting: 0,
    },
    links: { gone: 0, changed: 0, unseen: 0 },
    copying: null,
    lookups: false,
    every: 'off',
    next_scan: null,
    import: null,
    upload: { open: true, files: 3, bytes: 12, here: { files: 1, bytes: 4 } },
    ...changes,
});
const list = (sources: Source[]): SourcesAnswer => ({
    setup: 'ready',
    can_add: true,
    roots: [],
    refused: [],
    connect: { ready: true, reason: null },
    sources,
    without_source: 0,
});

describe('what of a folder is sent', () => {
    test('books and what describes them, by their place in the folder', () => {
        const picked = pickFolder([
            file('Shelf/Sagas/one.EPUB'),
            file('Shelf/Sagas/metadata.opf'),
            file('Shelf/Sagas/cover.jpg'),
            file('Shelf/Photos/holiday.jpg'),
            file('Shelf/Photos/metadata.opf'),
            file('Shelf/._one.epub'),
            file('Shelf/__MACOSX/two.epub'),
            file('Shelf/empty.pdf', 0),
            file('Shelf/Übersicht.pdf'.normalize('NFD')),
        ]);
        expect(picked.name).toBe('Shelf');
        expect(picked.files.map(({ path }) => path)).toEqual([
            'Sagas/one.EPUB',
            'Sagas/metadata.opf',
            'Sagas/cover.jpg',
            'Übersicht.pdf'.normalize('NFC'),
        ]);
        expect(picked).toMatchObject({ bytes: 16, leftOut: 5 });
    });

    test('several folders dropped at once stay apart', () => {
        const picked = pickFolder([file('/Sagas/one.epub'), file('/Maps/one.epub')]);
        expect(picked.name).toBe('');
        expect(picked.files.map(({ path }) => path)).toEqual(['Sagas/one.epub', 'Maps/one.epub']);
    });

    test('two files of one name are both kept', () => {
        const picked = pickFolder([file('/one.epub'), file('/one.epub'), file('/one (2).epub')]);
        expect(picked.files.map(({ path }) => path)).toEqual([
            'one.epub',
            'one (2).epub',
            'one (2) (2).epub',
        ]);
    });
});

describe('sending', () => {
    /** Keeps what it is sent, and refuses or stumbles where it is told to. */
    const server = (there: Record<string, number> = {}) => {
        const held = new Map<string, number>();
        const stumbles: string[] = [];
        return {
            held,
            stumbles,
            uploaded: jest.fn(async () => ({
                open: true,
                files: Object.entries(there).map(([path, size]) => ({ path, size })),
                maximum_piece_bytes: 3,
            })),
            sendPiece: jest.fn(async (...sent: Parameters<SourcesClient['sendPiece']>) => {
                const [, { path, size, from }, piece] = sent;
                const stumble = stumbles.shift();
                if (stumble) throw new SourcesError(stumble);
                const has = held.get(path) ?? 0;
                if (from !== has) return { received: has, complete: false };
                held.set(path, has + piece.size);
                return { received: has + piece.size, complete: has + piece.size === size };
            }),
        };
    };
    const send = (client: ReturnType<typeof server>, files: PickedFile[]) => {
        const seen: { files: number; bytes: number }[] = [];
        const stop = new AbortController();
        const wait = jest.fn<(milliseconds: number) => Promise<void>>(async () => undefined);
        return {
            seen,
            stop,
            wait,
            sent: sendFolder({
                client,
                sourceId: 'one',
                files,
                signal: stop.signal,
                onProgress: (progress) => seen.push(progress),
                wait,
            }),
        };
    };

    test('goes in pieces, and says how far it is', async () => {
        const client = server();
        const { sent, seen } = send(client, [file('one.epub', 7), file('two.pdf', 2)]);
        expect(await sent).toEqual([]);
        expect([...client.held]).toEqual([
            ['one.epub', 7],
            ['two.pdf', 2],
        ]);
        expect(client.sendPiece).toHaveBeenCalledTimes(4);
        // One name for all of it, and another the next time.
        const names = new Set(client.sendPiece.mock.calls.map(([, { sender }]) => sender));
        expect([...names]).toEqual([expect.stringMatching(/^[0-9a-f]{32}$/)]);
        expect(seen.at(-1)).toEqual({ files: 2, bytes: 9 });
    });

    test('leaves out what is there, and goes on in the middle of a file', async () => {
        const client = server({ 'one.epub': 7 });
        client.held.set('two.pdf', 3);
        const { sent, seen } = send(client, [file('one.epub', 7), file('two.pdf', 5)]);
        await sent;
        expect(seen[0]).toEqual({ files: 1, bytes: 7 });
        expect(client.sendPiece.mock.calls.map(([, at]) => [at.path, at.from])).toEqual([
            ['two.pdf', 0],
            ['two.pdf', 3],
        ]);
        expect(seen.at(-1)).toEqual({ files: 2, bytes: 12 });
    });

    test('another folder is not mixed with the first', async () => {
        const client = server({ 'one.epub': 7 });
        await expect(send(client, [file('three.epub', 7)]).sent).rejects.toMatchObject({
            code: 'other_folder',
        });
        expect(client.sendPiece).not.toHaveBeenCalled();

        // One cover of the same size does not make it the same folder.
        const covers = server({ 'cover.jpg': 9, 'one.epub': 7, 'two.epub': 8 });
        await expect(
            send(covers, [file('cover.jpg', 9), file('three.epub', 7)]).sent,
        ).rejects.toMatchObject({ code: 'other_folder' });
        expect(covers.sendPiece).not.toHaveBeenCalled();
    });

    test('a connection that comes back is waited for, and one that does not ends it', async () => {
        const client = server();
        client.stumbles.push('offline', 'source_busy');
        const { sent, wait } = send(client, [file('one.epub', 2)]);
        await sent;
        expect(wait.mock.calls).toEqual([[1000], [4000]]);

        const away = server();
        away.stumbles.push('offline', 'offline', 'offline', 'offline');
        await expect(send(away, [file('one.epub', 2)]).sent).rejects.toMatchObject({
            code: 'offline',
        });

        const full = server();
        full.stumbles.push('source_upload_no_room');
        const refused = send(full, [file('one.epub', 2)]);
        await expect(refused.sent).rejects.toMatchObject({ code: 'source_upload_no_room' });
        expect(refused.wait).not.toHaveBeenCalled();
    });

    test('a file whose name is refused does not hold up the others', async () => {
        const client = server();
        client.stumbles.push('source_upload_name');
        const { sent, seen } = send(client, [file('odd.epub', 2), file('two.pdf', 2)]);
        expect(await sent).toEqual(['odd.epub']);
        expect(seen.at(-1)).toEqual({ files: 1, bytes: 2 });
    });

    test('stops when it is told to', async () => {
        const client = server();
        const { sent, stop } = send(client, [file('one.epub', 7)]);
        stop.abort();
        await expect(sent).rejects.toBeDefined();
        expect(client.held.size).toBe(0);
    });
});

describe('the screen', () => {
    const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
    let host: HTMLDivElement;
    let root: Root;
    const leaveGuard: { current: (() => Promise<boolean>) | null } = { current: null };
    const settle = () =>
        act(async () => {
            for (let turn = 0; turn < 40; turn += 1) await Promise.resolve();
        });
    const show = async () => {
        await act(async () =>
            root.render(
                <MemoryRouter initialEntries={['/manage?tab=sources']}>
                    <SourcesManager leaveGuard={leaveGuard} />
                </MemoryRouter>,
            ),
        );
        await settle();
    };
    const button = (name: string) => {
        const found = [...host.querySelectorAll('button')].find(
            (each) => (each.getAttribute('aria-label') ?? each.textContent) === name,
        );
        if (!found) throw new Error(`No button "${name}" in: ${host.textContent}`);
        return found;
    };
    const press = async (name: string) => {
        await act(async () => button(name).click());
        await settle();
    };
    const choose = async (files: PickedFile[]) => {
        const input = host.querySelector<HTMLInputElement>('[data-testid="fl-folder-input"]')!;
        Object.defineProperty(input, 'files', {
            configurable: true,
            value: files.map(({ path, file: each }) =>
                Object.defineProperty(each, 'webkitRelativePath', { value: path }),
            ),
        });
        await act(async () => input.dispatchEvent(new Event('change', { bubbles: true })));
    };

    beforeEach(() => {
        controls.IS_REACT_ACT_ENVIRONMENT = true;
        Object.defineProperty(HTMLInputElement.prototype, 'webkitdirectory', {
            configurable: true,
            value: false,
            writable: true,
        });
        host = document.body.appendChild(document.createElement('div'));
        root = createRoot(host);
        mockCalls.length = 0;
        mockNotify.mockReset();
        mockConfirm.mockReset().mockResolvedValue(true);
    });
    afterEach(async () => {
        await act(async () => root.unmount());
        host.remove();
    });

    /** A server that takes everything, and has the files that are named already. */
    const takes =
        (sources: Source[], there: { path: string; size: number }[] = []) =>
        ({ method, path }: Call): Answer => {
            if (path === 'sources') return { data: list(sources) };
            if (path === 'sources/uploads') return { status: 201, data: source() };
            if (method === 'GET')
                return { data: { open: true, files: there, maximum_piece_bytes: 1000 } };
            if (method === 'PUT')
                return {
                    data: {
                        received: Number(new URLSearchParams(path.split('?')[1]).get('size')),
                        complete: true,
                    },
                };
            return {
                data: source({
                    activity: { state: 'scanning', found: null, reason: null },
                    upload: { open: false, files: 2, bytes: 8, here: null },
                }),
            };
        };

    test('a folder is chosen, named, sent and scanned', async () => {
        mockAnswer = takes([]);
        await show();
        await press('Upload a folder');
        await choose([
            file('Sagas/one.epub'),
            file('Sagas/North/two & three.pdf'),
            file('Sagas/notes.txt'),
        ]);
        expect(host.textContent).toContain('2 files, 1 kB');
        expect(host.textContent).toContain('1 other file is left out.');
        expect(host.querySelector<HTMLInputElement>('#fl-upload-folder-name')?.value).toBe('Sagas');

        await press('Upload 2 files');
        const [, made, , ...rest] = mockCalls;
        expect(made).toEqual({
            method: 'POST',
            path: 'sources/uploads',
            data: { label: 'Sagas', files: 2, bytes: 8 },
        });
        expect(rest.map(({ method, path }) => `${method} ${path}`)).toEqual([
            'PUT sources/one/upload?path=one.epub&size=4&from=0',
            'PUT sources/one/upload?path=North%2Ftwo+%26+three.pdf&size=4&from=0',
            'POST sources/one/upload',
        ]);
        expect(rest[0]!.data).toBeInstanceOf(Blob);
        // Back in the list, where nothing asks for a timetable or a copy of what comes in by itself.
        expect(host.querySelector('h2')).toBeNull();
        expect(host.textContent).toContain('Uploaded from a computer');
        expect(host.textContent).toContain('Looking for files');
        expect(host.querySelector('select')).toBeNull();
        expect(leaveGuard.current).toBeNull();
    });

    test('a folder without books says so', async () => {
        mockAnswer = takes([]);
        await show();
        await press('Upload a folder');
        await choose([file('Music/song.mp3')]);
        expect(host.textContent).toContain('Nothing in it is a book that the Library can use.');
        expect(host.querySelector('button[type="submit"]')).toBeNull();
    });

    test('an upload that broke off goes on with what is missing', async () => {
        mockAnswer = takes([source()], [{ path: 'one.epub', size: 4 }]);
        await show();
        expect(host.textContent).toContain('1 of 3 files have arrived.');
        await press('Go on with the upload: Sagas');
        expect(host.querySelector('h2')?.textContent).toBe('Go on uploading Sagas');
        expect(host.querySelector('#fl-upload-folder-name')).toBeNull();

        await choose([file('Maps/seven.epub')]);
        await press('Go on');
        expect(host.querySelector('[role="alert"]')?.textContent).toContain(
            'Choose the folder that the upload was begun with.',
        );
        await choose([file('Sagas/one.epub'), file('Sagas/two.pdf')]);
        await press('Go on');
        expect(mockCalls.filter(({ method }) => method === 'PUT').map(({ path }) => path)).toEqual([
            'sources/one/upload?path=two.pdf&size=4&from=0',
        ]);
        expect(host.querySelector('h2')).toBeNull();
    });

    test('what has arrived can be used as it is', async () => {
        mockAnswer = takes([source()]);
        await show();
        await press('Use what is there: Sagas');
        expect(mockCalls.at(-1)).toEqual({ method: 'POST', path: 'sources/one/upload' });
        expect(host.textContent).toContain('Looking for files');
    });

    test('whoever leaves while files are sent is asked, and can stop', async () => {
        const answer = takes([]);
        mockAnswer = (call) =>
            call.method === 'PUT' ? new Promise<Answer>(() => undefined) : answer(call);
        await show();
        await press('Upload a folder');
        await choose([file('Sagas/one.epub')]);
        await press('Upload 1 file');
        expect(host.querySelector('[role="progressbar"]')).not.toBeNull();
        expect(await leaveGuard.current?.()).toBe(true);
        expect(mockConfirm.mock.lastCall![0].message).toContain('The upload stops');
        await press('Stop');
        expect(host.querySelector('h2')).toBeNull();
        expect(leaveGuard.current).toBeNull();
    });

    test('whoever stops at the last file does not finish the upload', async () => {
        const calls: string[] = [];
        const answer = takes([]);
        let arrive: ((answer: Answer) => void) | undefined;
        mockAnswer = (call) => {
            calls.push(`${call.method} ${call.path}`);
            return call.method === 'PUT'
                ? new Promise<Answer>((resolve) => {
                      arrive = resolve;
                  })
                : answer(call);
        };
        await show();
        await press('Upload a folder');
        await choose([file('Sagas/one.epub')]);
        await press('Upload 1 file');
        await press('Stop');
        const before = calls.length;
        await act(async () => arrive?.({ data: { received: 4, complete: true } }));
        await settle();
        expect(calls.slice(before).filter((call) => call.startsWith('POST'))).toEqual([]);
    });

    test('a refusal is told, and trying again does not begin a second source', async () => {
        const answer = takes([]);
        let isFull = true;
        mockAnswer = (call) =>
            call.method === 'PUT' && isFull
                ? {
                      status: 507,
                      data: { code: 'source_upload_no_room', message: 'There is no room.' },
                  }
                : answer(call);
        await show();
        await press('Upload a folder');
        await choose([file('Sagas/one.epub')]);
        await press('Upload 1 file');
        expect(host.querySelector('[role="alert"]')?.textContent).toBe('There is no room.');
        isFull = false;
        await press('Go on');
        expect(mockCalls.filter(({ path }) => path === 'sources/uploads')).toHaveLength(1);
        expect(host.querySelector('h2')).toBeNull();
    });

    test('another folder after a refusal is a source of its own', async () => {
        const answer = takes([]);
        let isFull = true;
        mockAnswer = (call) =>
            call.method === 'PUT' && isFull
                ? {
                      status: 507,
                      data: { code: 'source_upload_no_room', message: 'There is no room.' },
                  }
                : answer(call);
        await show();
        await press('Upload a folder');
        await choose([file('Sagas/one.epub')]);
        await press('Upload 1 file');
        isFull = false;
        await choose([file('Maps/two.epub')]);
        expect(host.querySelector<HTMLInputElement>('#fl-upload-folder-name')?.value).toBe('Maps');
        await press('Upload 1 file');
        expect(
            mockCalls
                .filter(({ path }) => path === 'sources/uploads')
                .map(({ data }) => (data as { label: string }).label),
        ).toEqual(['Sagas', 'Maps']);
    });

    test('files whose names are refused are named at the end', async () => {
        const answer = takes([]);
        mockAnswer = (call) =>
            call.path.includes('odd')
                ? { status: 400, data: { code: 'source_upload_name', message: 'No.' } }
                : answer(call);
        await show();
        await press('Upload a folder');
        await choose([file('Sagas/one.epub'), file('Sagas/odd.epub')]);
        await press('Upload 2 files');
        expect(mockNotify).toHaveBeenCalledWith(
            'The server did not take this file, because of its name: odd.epub',
            'error',
        );
    });

    test('while works read files there the source stays, and the files are copied first', async () => {
        const settled = source({ upload: { open: false, files: 2, bytes: 8, here: null } });
        mockAnswer = ({ path }) => {
            if (path.endsWith('/removal'))
                return { data: { waiting: 0, drafts: 0, published: 2, others: 1 } };
            if (path.endsWith('/copying')) return { status: 500, data: {} };
            return { data: list([settled]) };
        };
        await show();
        await press('Remove: Sagas');
        expect(host.textContent).toContain(
            '3 works in the Library still read their files in this folder.',
        );
        expect(button('Remove this source').disabled).toBe(true);
        await press('Copy the files');
        expect(host.querySelector('h2')?.textContent).toContain('Copy the files of Sagas');
    });
});
