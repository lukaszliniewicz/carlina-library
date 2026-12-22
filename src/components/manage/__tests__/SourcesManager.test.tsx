import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { MemoryRouter } from 'react-router-dom';
import SourcesManager from '../SourcesManager';
import type { FolderAnswer, Source, SourcesAnswer } from '../sources/sourcesClient';
import {
    blockedSentence,
    foundSentence,
    refusedSentence,
    stateSentence,
} from '../sources/sourceWords';

interface Call {
    method: string;
    path: string;
    data?: unknown;
}
type Answer = { status?: number; data: unknown } | Error;

const mockSettings = { rest_url: 'https://library.test/wp-json/fl/v1/', rest_nonce: 'nonce' };
const mockNotify = jest.fn();
const mockConfirm = jest.fn<(options: unknown) => Promise<boolean>>();
const mockCalls: Call[] = [];
let mockAnswer: (call: Call) => Answer;
let mockSlow: (() => Promise<Answer>) | null = null;

jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../contexts/NotificationsContext', () => {
    const value = {
        notify: (...values: unknown[]) => mockNotify(...values),
        confirm: (options: unknown) => mockConfirm(options),
    };
    return { useNotifications: () => value };
});
jest.mock('../../../utils/libraryRestTransport', () => ({
    libraryRestTransport: async ({ method, path, data }: Call) => {
        const call = { method, path, ...(data === undefined ? {} : { data }) };
        mockCalls.push(call);
        const answer = mockSlow ? await mockSlow() : mockAnswer(call);
        if (answer instanceof Error) throw answer;
        const status = answer.status ?? 200;
        return { ok: status < 400, status, data: answer.data, headers: { get: () => null } };
    },
}));

const source = (changes: Partial<Source> = {}): Source => ({
    source_id: 'one',
    label: 'Books',
    kind: 'local_mount',
    place: { alias: 'books', folder: 'fiction' },
    enabled: true,
    reachable: true,
    activity: { state: 'idle', found: null, reason: null },
    last_scan: {
        scan_ref: 'scan_one',
        finished_at: '2026-12-22T06:15:00Z',
        files: 2593,
        problems: 56,
    },
    files: { waiting: 0, analysed: 2404, unsupported: 128, failed: 5 },
    proposals: {
        new_work: 1286,
        known_work: 113,
        new_version: 2,
        duplicate_file: 9,
        deferred: 0,
        accepted: 0,
        applied: 0,
        withdrawing: 0,
        folders_waiting: 0,
    },
    links: { gone: 0, changed: 0, unseen: 0 },
    ...changes,
});
const list = (changes: Partial<SourcesAnswer> = {}): SourcesAnswer => ({
    setup: 'ready',
    can_add: true,
    roots: [{ alias: 'books', ready: true }],
    refused: [],
    sources: [source()],
    ...changes,
});
const folder = (changes: Partial<FolderAnswer> = {}): FolderAnswer => ({
    alias: 'books',
    folder: null,
    blocked: null,
    parent: null,
    folders: [],
    more: false,
    ...changes,
});
const SOURCE = 'f897db75-380b-4be4-88fd-000000000001';
const activity = (state: Source['activity']['state'], more = {}) => ({
    activity: { state, found: null, reason: null, ...more },
});

const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
let host: HTMLDivElement;
let root: Root;

const settle = () =>
    act(async () => {
        for (let turn = 0; turn < 8; turn += 1) await Promise.resolve();
    });
const show = async () => {
    await act(async () =>
        root.render(
            <MemoryRouter initialEntries={['/manage?tab=sources']}>
                <SourcesManager />
            </MemoryRouter>,
        ),
    );
    await settle();
};
const button = (name: string) => {
    const found = [...host.querySelectorAll('button')].find(
        (each) => (each.getAttribute('aria-label') ?? each.textContent)?.trim() === name,
    );
    if (!found) throw new Error(`No button "${name}" in: ${host.textContent}`);
    return found;
};
const press = async (name: string) => {
    await act(async () => button(name).click());
    await settle();
};

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
    mockCalls.length = 0;
    mockNotify.mockReset();
    mockConfirm.mockReset().mockResolvedValue(true);
    mockAnswer = () => ({ data: list() });
    mockSlow = null;
});
afterEach(async () => {
    await act(async () => root.unmount());
    host.remove();
    jest.useRealTimers();
});

test('the state of a source is told in a sentence', () => {
    const say = (changes: Partial<Source>) => stateSentence(source(changes));
    expect(say({})).toMatch(/^Last scanned on .*2026.*: 2,593 files\. 61 could not be read\.$/);
    expect(
        say({
            last_scan: { ...source().last_scan!, files: 1, problems: 0 },
            files: { waiting: 0, analysed: 1, unsupported: 0, failed: 0 },
        }),
    ).toMatch(/: 1 file\.$/);
    expect(say({ last_scan: null, ...activity('never_scanned') })).toBe('Not scanned yet.');
    expect(say(activity('scanning'))).toBe('Looking for files…');
    expect(say(activity('scanning', { found: 1240 }))).toBe('Looking for files: 1,240 so far.');
    expect(
        say({
            ...activity('analysing'),
            files: { waiting: 2283, analysed: 300, unsupported: 8, failed: 2 },
        }),
    ).toBe('Reading files: 310 of 2,593.');
    expect(
        say({
            ...activity('failed', { reason: 'stalled' }),
            files: { waiting: 1, analysed: 0, unsupported: 0, failed: 0 },
        }),
    ).toBe('Stopped with 1 file still to read. Scan again to carry on.');
    expect(say(activity('failed', { reason: 'attempts_exhausted' }))).toMatch(/ended before/);
    expect(
        say({
            ...activity('failed', { reason: 'stalled' }),
        }),
    ).toMatch(/ended before/);
    expect(say(activity('grouping'))).toMatch(/Sorting them into works/);
    expect(say({ enabled: false, ...activity('scanning') })).toMatch(/^Paused\./);
    expect(say({ enabled: false, ...activity('failed', { reason: 'stalled' }) })).toBe(
        'Paused, with works still on their way. Resume to carry on with them.',
    );
    // Works that were added go on being added in a source that is paused.
    expect(say({ enabled: false, ...activity('creating', { found: 1200 }) })).toBe(
        'Adding works: 1,200 left.',
    );
    expect(
        say({
            ...activity('failed', { reason: 'stalled' }),
            proposals: { ...source().proposals, accepted: 2 },
        }),
    ).toBe('Stopped with 2 works still to add. Scan again to carry on.');
    expect(say(activity('taking_back', { found: 7 }))).toBe('Taking works back: 7 left.');
    expect(
        say({
            ...activity('failed', { reason: 'stalled' }),
            proposals: { ...source().proposals, withdrawing: 1 },
        }),
    ).toBe('Stopped with 1 work still to take back. Scan again to carry on.');
    expect(say({ reachable: false, enabled: false })).toMatch(/cannot be opened/);
});

test('what a scan found is told once the source is at rest', () => {
    expect(foundSentence(source())).toBe(
        'Found: 1,288 works to add, 113 that the Library may already have, and 9 copies of other files.',
    );
    const none = {
        new_work: 0,
        known_work: 0,
        new_version: 0,
        duplicate_file: 0,
        deferred: 3,
        accepted: 0,
        applied: 0,
        withdrawing: 0,
        folders_waiting: 0,
    };
    expect(foundSentence(source({ proposals: { ...none, new_work: 1 } }))).toBe(
        'Found: 1 work to add.',
    );
    expect(foundSentence(source({ proposals: none }))).toBe('');
    expect(foundSentence(source(activity('grouping')))).toBe('');
});

test('reading files can be paused but not stopped', async () => {
    mockAnswer = () => ({ data: list({ sources: [source(activity('analysing'))] }) });
    await show();
    expect([...host.querySelectorAll('li button')].map((each) => each.textContent)).toEqual([
        'Pause',
    ]);
});

test('each reason against a folder has its own sentence', () => {
    expect(blockedSentence({ reason: 'is_source', label: 'Books' })).toBe(
        'Already added as Books.',
    );
    expect(blockedSentence({ reason: 'contains_source', label: 'Books' })).toMatch(/^Contains/);
    expect(blockedSentence({ reason: 'inside_source', label: null })).toMatch(/another source/);
    expect(blockedSentence({ reason: 'nextcloud_data', label: null })).toMatch(/Nextcloud/);
    expect(refusedSentence('', 'invalid_roots')).toMatch(/list of folders/);
    expect(refusedSentence('films', 'root_unavailable')).toMatch(/^films is left out: it does not/);
    expect(refusedSentence('films', 'wp_content')).toMatch(/overlaps/);
});

test('a scan starts, is watched while the page is visible, and ends', async () => {
    jest.useFakeTimers();
    let now = source();
    mockAnswer = ({ path }) => {
        if (path === 'sources/one/scan') {
            now = source(activity('scanning', { found: 3 }));
            return { data: now };
        }
        return { data: list({ sources: [now] }) };
    };
    await show();
    expect(host.textContent).toContain('books/fiction on this server');
    await press('Scan now: Books');
    expect(host.textContent).toContain('Looking for files: 3 so far.');
    expect(button('Stop: Books').disabled).toBe(false);

    const reads = () => mockCalls.filter(({ path }) => path === 'sources').length;
    const before = reads();
    const visibility = jest.spyOn(document, 'visibilityState', 'get').mockReturnValue('hidden');
    await act(async () => jest.advanceTimersByTime(20000));
    expect(reads()).toBe(before);
    visibility.mockRestore();

    now = source();
    await act(async () => jest.advanceTimersByTime(5000));
    await settle();
    expect(host.textContent).toContain('Last scanned on');
    const after = reads();
    await act(async () => jest.advanceTimersByTime(20000));
    expect(reads()).toBe(after);
});

test('files that a scan did not find are only gone once a person says so', async () => {
    let now = source({ links: { gone: 0, changed: 0, unseen: 312 } });
    mockAnswer = ({ path }) => {
        if (path === 'sources/one/confirm-absent') {
            now = source({
                ...activity('grouping'),
                links: { gone: 0, changed: 0, unseen: 0 },
            });
            return { data: now };
        }
        return { data: list({ sources: [now] }) };
    };
    await show();
    expect(host.textContent).toContain('did not find 312 files that were there before.');
    mockConfirm.mockResolvedValueOnce(false);
    await press('They are gone: Books');
    expect(mockCalls).toHaveLength(1);
    await press('They are gone: Books');
    expect(mockCalls.at(-1)).toEqual({
        method: 'POST',
        path: 'sources/one/confirm-absent',
        data: { scan_ref: 'scan_one' },
    });
    expect(host.textContent).not.toContain('did not find');
});

test('nothing is said about missing files while a source works or cannot be opened', async () => {
    const links = { gone: 0, changed: 0, unseen: 312 };
    for (const changes of [activity('analysing'), { reachable: false }]) {
        mockAnswer = () => ({ data: list({ sources: [source({ ...changes, links })] }) });
        await show();
        expect(host.textContent).not.toContain('did not find');
        await act(async () => root.unmount());
        root = createRoot(host);
    }
});

test('files that are gone or changed lead to a list of their own', async () => {
    mockAnswer = () => ({
        data: list({
            sources: [source({ source_id: SOURCE, links: { gone: 1, changed: 2, unseen: 0 } })],
        }),
    });
    await show();
    expect(host.textContent).toContain(
        '1 file that the Library uses is gone. 2 files that the Library uses have changed and wait to be accepted.',
    );
    mockAnswer = () => ({ data: { total: 0, rows: [], counts: { gone: 0, changed: 0 } } });
    const link = [...host.querySelectorAll('a')].find(
        (each) => each.textContent === 'See these files',
    )!;
    await act(async () => link.click());
    await settle();
    expect(host.querySelector('h2')?.textContent).toBe('Files gone or changed in Books');
    expect(host.textContent).toContain('No file is gone or changed.');
});

test('a slow answer is waited for, not overtaken by the next refresh', async () => {
    jest.useFakeTimers();
    let answerSlowly: ((answer: Answer) => void) | null = null;
    let sent = 0;
    mockAnswer = () => ({ data: list({ sources: [source(activity('scanning', { found: 3 }))] }) });
    await show();
    mockSlow = () => {
        sent += 1;
        return new Promise((resolve) => {
            answerSlowly = resolve;
        });
    };
    await act(async () => jest.advanceTimersByTime(20000));
    expect(sent).toBe(1);
    await act(async () => answerSlowly!({ data: list() }));
    await settle();
    expect(host.textContent).toContain('Last scanned on');
});

test('a refused action is told in the words of the server, and the list is read again', async () => {
    mockAnswer = ({ path }) =>
        path === 'sources/one/pause'
            ? {
                  status: 409,
                  data: { code: 'source_busy', message: 'Someone else is changing it.' },
              }
            : { data: list() };
    await show();
    await press('Pause: Books');
    expect(mockNotify).toHaveBeenCalledWith('Someone else is changing it.', 'error');
    expect(mockCalls.map(({ path }) => path)).toEqual(['sources', 'sources/one/pause', 'sources']);
});

test('a paused source can only be resumed, and an unreachable one not scanned', async () => {
    mockAnswer = () => ({ data: list({ sources: [source({ enabled: false })] }) });
    await show();
    expect([...host.querySelectorAll('li button')].map((each) => each.textContent)).toEqual([
        'Resume',
    ]);
    await act(async () => root.unmount());
    root = createRoot(host);
    mockAnswer = () => ({ data: list({ sources: [source({ reachable: false })] }) });
    await show();
    expect(button('Scan now: Books').disabled).toBe(true);
});

test('a source whose settings cannot be read does not hide the others', async () => {
    const broken = source({ source_id: 'two', label: 'Old', place: null, reachable: false });
    mockAnswer = () => ({ data: list({ sources: [source(), broken] }) });
    await show();
    expect([...host.querySelectorAll('h3')].map((each) => each.textContent)).toEqual([
        'Books',
        'Old',
    ]);
    expect(host.textContent).toContain('Its settings cannot be read.');
});

test('a folder is opened level by level, named after itself, added and scanned', async () => {
    mockAnswer = ({ method, path, data }) => {
        if (method === 'POST' && path === 'sources')
            return { data: source({ source_id: 'two', label: String((data as Source).label) }) };
        if (path === 'sources/two/scan') return { data: source({ source_id: 'two' }) };
        if (path === 'sources/folders?alias=books')
            return {
                data: folder({
                    folders: [
                        { name: 'Fiction', folder: 'Fiction', has_children: true, blocked: null },
                    ],
                }),
            };
        if (path === 'sources/folders?alias=books&folder=Fiction')
            return {
                data: folder({
                    folder: 'Fiction',
                    folders: [
                        {
                            name: 'Le Guin & others',
                            folder: 'Fiction/Le Guin & others',
                            has_children: false,
                            blocked: { reason: 'is_source', label: 'Le Guin' },
                        },
                    ],
                }),
            };
        if (path.startsWith('sources/folders'))
            return {
                data: folder({
                    folder: 'Fiction/Le Guin & others',
                    parent: 'Fiction',
                    blocked: { reason: 'is_source', label: 'Le Guin' },
                }),
            };
        return { data: list() };
    };
    await show();
    await press('Add a folder');
    const name = () => host.querySelector<HTMLInputElement>('#fl-source-name')!.value;
    expect(host.ownerDocument.activeElement?.textContent).toBe('Add a folder');
    expect(name()).toBe('books');
    await press('Fiction');
    expect(name()).toBe('Fiction');
    expect(host.ownerDocument.activeElement?.textContent).toBe('Fiction');

    // A folder that is a source already can be looked into but not added.
    await press('Le Guin & othersAlready added as Le Guin.');
    expect(mockCalls.at(-1)?.path).toBe(
        'sources/folders?alias=books&folder=Fiction%2FLe+Guin+%26+others',
    );
    expect(host.textContent).toContain('Le Guin & others cannot be added. Already added as');
    expect(button('Add this folder and scan it').disabled).toBe(true);

    await press('Fiction');
    await press('Add this folder and scan it');
    expect(mockCalls.filter(({ method }) => method === 'POST')).toEqual([
        {
            method: 'POST',
            path: 'sources',
            data: { alias: 'books', folder: 'Fiction', label: 'Fiction' },
        },
        { method: 'POST', path: 'sources/two/scan' },
    ]);
    expect(host.querySelector('h2')).toBeNull();
});

test('an added folder is shown even when the list cannot be read again', async () => {
    let added = false;
    mockAnswer = ({ method, path }) => {
        if (method === 'POST') {
            added = true;
            return { data: source({ source_id: 'two', label: 'Films' }) };
        }
        if (path.startsWith('sources/folders')) return { data: folder() };
        return added ? new Error('network') : { data: list() };
    };
    await show();
    await press('Add a folder');
    await press('Add this folder and scan it');
    expect([...host.querySelectorAll('h3')].map((each) => each.textContent)).toEqual([
        'Books',
        'Films',
    ]);
});

test('the fault of one folder is gone from the list of all of them', async () => {
    const roots = [
        { alias: 'books', ready: true },
        { alias: 'films', ready: true },
    ];
    mockAnswer = ({ path }) =>
        path.startsWith('sources/folders') ? new Error('network') : { data: list({ roots }) };
    await show();
    await press('Add a folder');
    await press('films');
    expect(host.querySelector('[role="alert"]')).not.toBeNull();
    await press('All folders');
    expect(host.querySelector('[role="alert"]')).toBeNull();
});

test('a folder that cannot be opened offers another try', async () => {
    let broken = true;
    mockAnswer = ({ path }) => {
        if (!path.startsWith('sources/folders')) return { data: list() };
        return broken ? new Error('network') : { data: folder() };
    };
    await show();
    await press('Add a folder');
    expect(host.querySelector('[role="alert"]')?.textContent).toMatch(/did not answer/);
    broken = false;
    await press('Try again');
    expect(host.textContent).toContain('No folders inside this one.');
    expect(button('Add this folder and scan it').disabled).toBe(false);
});

test('without allowed folders the line for wp-config.php is shown', async () => {
    mockAnswer = () => ({
        data: list({
            roots: [],
            sources: [],
            refused: [{ alias: 'films', reason: 'invalid_path' }],
        }),
    });
    await show();
    expect(host.querySelector('code')?.textContent).toContain('CARLINA_LIBRARY_SOURCE_ROOTS');
    expect(host.textContent).toContain('films is left out: its path is not a full path.');
    expect(host.textContent).not.toContain('Add a folder');
});

test('someone who may not add folders sees the sources only', async () => {
    mockAnswer = () => ({ data: list({ can_add: false, roots: [] }) });
    await show();
    expect(host.querySelector('code')).toBeNull();
    expect(host.textContent).not.toContain('Add a folder');
    expect(button('Scan now: Books')).toBeTruthy();
});

test('the tables are set up only after a yes, and only by an administrator', async () => {
    let setup: SourcesAnswer['setup'] = 'needs_setup';
    mockAnswer = ({ path }) => {
        if (path === 'sources/setup') setup = 'ready';
        return { data: path === 'sources/setup' ? {} : list({ setup }) };
    };
    mockConfirm.mockResolvedValueOnce(false);
    await show();
    await press('Set up sources');
    expect(mockCalls).toHaveLength(1);
    await press('Set up sources');
    expect(mockCalls[1]).toEqual({
        method: 'POST',
        path: 'sources/setup',
        data: { confirm: true },
    });
    expect(host.textContent).toContain('Last scanned on');

    await act(async () => root.unmount());
    root = createRoot(host);
    mockAnswer = () => ({ data: list({ setup: 'needs_upgrade', can_add: false }) });
    await show();
    expect(host.textContent).toContain('An administrator has to set up sources first.');
    expect(host.querySelector('button')).toBeNull();
});

test('an answer in another shape is an error, not an empty list', async () => {
    mockAnswer = () => ({ data: { sources: [{}] } });
    await show();
    expect(host.querySelector('[role="alert"]')?.textContent).toMatch(/went wrong/);
    mockAnswer = () => ({ data: list() });
    await press('Try again');
    expect(host.textContent).toContain('Books');
});
