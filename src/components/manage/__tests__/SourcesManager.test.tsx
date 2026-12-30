import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { MemoryRouter } from 'react-router-dom';
import SourcesManager from '../SourcesManager';
import { filterLabel } from '../sources/proposalWords';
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

const mockSettings = {
    rest_url: 'https://library.test/wp-json/fl/v1/',
    rest_nonce: 'nonce',
    user_id: 1,
};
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
    owner: null,
    kind: 'local_mount',
    place: { alias: 'books', folder: 'fiction' },
    enabled: true,
    reachable: true,
    service: null,
    answer: 'ready',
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
    ...changes,
});
const list = (changes: Partial<SourcesAnswer> = {}): SourcesAnswer => ({
    setup: 'ready',
    can_add: true,
    roots: [{ alias: 'books', ready: true }],
    refused: [],
    connect: { ready: true, reason: null },
    sources: [source()],
    without_source: 0,
    ...changes,
});
const folder = (changes: Partial<FolderAnswer> = {}): FolderAnswer => ({
    folder: null,
    blocked: null,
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
        other_format: 0,
        deferred: 3,
        accepted: 0,
        applied: 0,
        withdrawing: 0,
        folders_waiting: 0,
    };
    expect(foundSentence(source({ proposals: { ...none, new_work: 1 } }))).toBe(
        'Found: 1 work to add.',
    );
    expect(foundSentence(source({ proposals: { ...none, other_format: 1 } }))).toBe(
        'Found: 1 in a format that the Library does not take.',
    );
    expect(foundSentence(source({ proposals: { ...none, known_work: 2, other_format: 4 } }))).toBe(
        'Found: 2 that the Library may already have and 4 in formats that the Library does not take.',
    );
    expect(foundSentence(source({ proposals: none }))).toBe('');
    expect(foundSentence(source(activity('grouping')))).toBe('');
    expect(filterLabel('other_format')).toBe('In another format');
});

test('reading files can be paused but not stopped', async () => {
    mockAnswer = () => ({ data: list({ sources: [source(activity('analysing'))] }) });
    await show();
    expect([...host.querySelectorAll('li button')].map((each) => each.textContent)).toEqual([
        'Pause',
        'Remove',
    ]);
});

test('details are looked up online only once somebody turns it on', async () => {
    mockAnswer = (call) =>
        call.method === 'GET'
            ? { data: list() }
            : { data: source({ lookups: (call.data as { enabled: boolean }).enabled }) };
    await show();
    const box = () => host.querySelector<HTMLInputElement>('li input[type="checkbox"]')!;
    expect(box().checked).toBe(false);
    expect(box().getAttribute('aria-label')).toBe('Look up missing details online: Books');
    expect(host.querySelector(`#${box().getAttribute('aria-describedby')}`)?.textContent).toMatch(
        /^Only the DOI or ISBN of a work is sent/,
    );
    for (const enabled of [true, false]) {
        await act(async () => box().click());
        expect(mockCalls.at(-1)).toEqual({
            method: 'POST',
            path: 'sources/one/lookups',
            data: { enabled },
        });
        expect(box().checked).toBe(enabled);
    }
});

test('a switch that cannot be read is not shown as one that can be turned', async () => {
    mockAnswer = () => ({ data: list({ sources: [source({ lookups: null })] }) });
    await show();
    expect(host.querySelector<HTMLInputElement>('li input[type="checkbox"]')?.disabled).toBe(true);
});

test('a source is scanned automatically as often as somebody chose', async () => {
    mockAnswer = (call) => {
        if (call.method === 'GET') return { data: list() };
        const { every } = call.data as { every: Source['every'] };
        return {
            data: source({ every, next_scan: every === 'off' ? null : '2026-12-24T03:17:00Z' }),
        };
    };
    await show();
    const choice = () => host.querySelector<HTMLSelectElement>('li select')!;
    expect(choice().getAttribute('aria-label')).toBe('Scan automatically: Books');
    expect(choice().value).toBe('off');
    expect(host.textContent).not.toContain('Next on');
    for (const every of ['weekly', 'daily', 'off'] as const) {
        await act(async () => {
            choice().value = every;
            choice().dispatchEvent(new Event('change', { bubbles: true }));
        });
        expect(mockCalls.at(-1)).toEqual({
            method: 'POST',
            path: 'sources/one/schedule',
            data: { every },
        });
        expect(choice().value).toBe(every);
        expect(host.textContent!.includes('Next on')).toBe(every !== 'off');
    }
});

test('a paused source names no next scan', async () => {
    mockAnswer = () => ({
        data: list({
            sources: [
                source({ enabled: false, every: 'daily', next_scan: '2026-12-24T03:17:00Z' }),
            ],
        }),
    });
    await show();
    expect(host.querySelector<HTMLSelectElement>('li select')?.value).toBe('daily');
    expect(host.textContent).not.toContain('Next on');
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

test('when copying ends while removing is asked about, the files can be copied from there', async () => {
    jest.useFakeTimers();
    let now = source({ copying: { state: 'copying', files: 2, reason: null } });
    mockAnswer = ({ path }) =>
        path === 'sources/one/removal'
            ? { data: { waiting: 0, drafts: 0, published: 2, others: 0 } }
            : { data: list({ sources: [now] }) };
    await show();
    await press('Remove: Books');
    expect(host.textContent).toContain('being copied into the Library now');
    expect(host.textContent).not.toContain('Copy the files first');

    now = source({ copying: { state: 'stopped', files: 1, reason: null } });
    await act(async () => jest.advanceTimersByTime(5000));
    await settle();
    expect(button('Copy the files first').disabled).toBe(false);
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
        'Remove',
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
                    folders: [{ name: 'Fiction', folder: 'Fiction', blocked: null }],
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
                            blocked: { reason: 'is_source', label: 'Le Guin' },
                        },
                    ],
                }),
            };
        if (path.startsWith('sources/folders'))
            return {
                data: folder({
                    folder: 'Fiction/Le Guin & others',
                    blocked: { reason: 'is_source', label: 'Le Guin' },
                }),
            };
        return { data: list() };
    };
    await show();
    await press('Add a folder on the server');
    const name = () => host.querySelector<HTMLInputElement>('#fl-source-name')!.value;
    expect(host.ownerDocument.activeElement?.textContent).toBe('Add a folder on the server');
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
    await press('Add a folder on the server');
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
    await press('Add a folder on the server');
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
    await press('Add a folder on the server');
    expect(host.querySelector('[role="alert"]')?.textContent).toMatch(/did not answer/);
    broken = false;
    await press('Try again');
    expect(host.textContent).toContain('No folders inside this one.');
    expect(button('Add this folder and scan it').disabled).toBe(false);
});

test('without allowed folders the line for wp-config.php is shown to whoever adds one', async () => {
    mockAnswer = () => ({
        data: list({
            roots: [],
            sources: [],
            refused: [{ alias: 'films', reason: 'invalid_path' }],
        }),
    });
    await show();
    expect(host.textContent).toContain('films is left out: its path is not a full path.');
    await press('Add a folder on the server');
    expect(host.querySelector('code')?.textContent).toContain('CARLINA_LIBRARY_SOURCE_ROOTS');
    await press('Back');
    expect(host.querySelector('code')).toBeNull();
});

test('someone who may not add folders sees the sources only', async () => {
    mockAnswer = () => ({ data: list({ can_add: false, roots: [] }) });
    await show();
    expect(host.querySelector('code')).toBeNull();
    expect(host.textContent).not.toContain('Add a folder on the server');
    expect(host.textContent).not.toContain('Connect a Nextcloud');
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

const cloud = (changes: Partial<Source> = {}): Source =>
    source({
        source_id: 'cloud',
        label: 'Cloud',
        kind: 'webdav',
        service: 'nextcloud',
        place: { server: 'cloud.test', account: 'reader', folder: 'Books' },
        ...changes,
    });
const type = async (id: string, value: string) => {
    const input = host.querySelector<HTMLInputElement>(`#${id}`)!;
    await act(async () => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input,
            value,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
};
const later = async (milliseconds: number) => {
    await act(async () => jest.advanceTimersByTime(milliseconds));
    await settle();
};

test('a site without a key is told to make one, another with every visit', async () => {
    mockAnswer = () => ({ data: list({ connect: { ready: false, reason: 'no_key' } }) });
    await show();
    await press('Connect a Nextcloud');
    const line = host.querySelector('code')!.textContent!;
    const key = /^define\( 'CARLINA_LIBRARY_SECRETS_KEY', '([A-Za-z0-9+/]{43}=)' \);$/.exec(line);
    expect(atob(key![1]!)).toHaveLength(32);
    await press('Back');
    await press('Connect a Nextcloud');
    expect(host.querySelector('code')!.textContent).not.toBe(line);
    expect(mockCalls).toHaveLength(1);
});

test('a site without cURL gets no line to copy', async () => {
    mockAnswer = () => ({ data: list({ connect: { ready: false, reason: 'no_curl' } }) });
    await show();
    await press('Connect a Nextcloud');
    expect(host.textContent).toContain('has no cURL');
    expect(host.querySelector('code')).toBeNull();
});

test('a Nextcloud is connected on its own page, then a folder is chosen, added and scanned', async () => {
    jest.useFakeTimers();
    let allowed = false;
    mockAnswer = ({ method, path }) => {
        if (path === 'sources/connections')
            return {
                data: { id: 'c1', state: 'waiting', login_url: 'https://cloud.test/login/flow' },
            };
        if (path === 'sources/connections/c1')
            return {
                data: allowed
                    ? { id: 'c1', state: 'connected', server: 'cloud.test' }
                    : { id: 'c1', state: 'waiting' },
            };
        if (path === 'sources/connections/c1/folders')
            return {
                data: folder({
                    folders: [{ name: 'Books & more', folder: 'Books & more', blocked: null }],
                }),
            };
        if (path.startsWith('sources/connections/c1/folders?'))
            return { data: folder({ folder: 'Books & more' }) };
        return { data: method === 'POST' ? cloud() : list() };
    };
    await show();
    await press('Connect a Nextcloud');
    await type('fl-connect-address', ' cloud.test ');
    await press('Connect');
    expect(mockCalls.at(-1)).toEqual({
        method: 'POST',
        path: 'sources/connections',
        data: { url: 'cloud.test' },
    });
    const link = [...host.querySelectorAll('a')].find((each) => each.target === '_blank')!;
    expect(link.href).toBe('https://cloud.test/login/flow');
    expect(link.rel).toContain('noopener');
    await later(3000);
    expect(host.textContent).toContain('Waiting for access to be allowed');
    allowed = true;
    await later(3000);
    expect(host.querySelector('h2')?.textContent).toBe('Choose a folder on cloud.test');
    await press('Books & more');
    expect(mockCalls.at(-1)?.path).toBe('sources/connections/c1/folders?folder=Books%20%26%20more');
    await press('Add this folder and scan it');
    expect(mockCalls.slice(-2)).toEqual([
        {
            method: 'POST',
            path: 'sources',
            data: { connection: 'c1', folder: 'Books & more', label: 'Books & more' },
        },
        { method: 'POST', path: 'sources/cloud/scan' },
    ]);
    expect(host.textContent).toContain('Books on cloud.test, as reader');
    // What was used is not given up.
    expect(mockCalls.some(({ method }) => method === 'DELETE')).toBe(false);
});

test('a connection that is not used is given up', async () => {
    jest.useFakeTimers();
    mockAnswer = ({ path }) => ({
        data: path.startsWith('sources/connections')
            ? { id: 'c1', state: 'waiting', login_url: 'https://cloud.test/login' }
            : list(),
    });
    await show();
    await press('Connect a Nextcloud');
    await type('fl-connect-address', 'cloud.test');
    await press('Connect');
    await press('Cancel');
    expect(mockCalls.at(-1)).toEqual({ method: 'DELETE', path: 'sources/connections/c1' });
    const asked = mockCalls.length;
    await later(10000);
    expect(mockCalls).toHaveLength(asked);
});

test('leaving gives a connection up when it arrives late, and not while it is taken into use', async () => {
    const connected = { data: { id: 'c1', state: 'connected', server: 'cloud.test' } };
    let arrive: (answer: Answer) => void = () => undefined;
    mockAnswer = ({ path }) => (path.endsWith('/folders') ? { data: folder() } : { data: list() });
    const waitFor = () => {
        mockSlow = () => new Promise((resolve) => (arrive = resolve));
    };
    await show();
    await press('Connect a Nextcloud');
    await type('fl-connect-address', 'cloud.test');
    waitFor();
    await press('Connect');
    await press('Cancel');
    mockSlow = null;
    await act(async () => arrive(connected));
    expect(mockCalls.at(-1)).toEqual({ method: 'DELETE', path: 'sources/connections/c1' });

    await press('Connect a Nextcloud');
    await type('fl-connect-address', 'cloud.test');
    waitFor();
    await press('Connect');
    mockSlow = null;
    await act(async () => arrive(connected));
    waitFor();
    await press('Add this folder and scan it');
    expect(mockCalls.at(-1)).toMatchObject({ method: 'POST', path: 'sources' });
    const asked = mockCalls.length;
    await act(async () => root.unmount());
    expect(mockCalls).toHaveLength(asked);
});

test('a connection that a source did not take is given up when the next one is made, or when the person has left', async () => {
    const lost = cloud({ reachable: false, answer: 'refused' });
    let made = 0;
    let arrive: (answer: Answer) => void = () => undefined;
    const refusal = {
        status: 409,
        data: { code: 'source_connection_other_account', message: 'Another account.' },
    };
    mockAnswer = ({ path }) => {
        if (path === 'sources/connections')
            return { data: { id: `c${++made}`, state: 'connected', server: 'cloud.test' } };
        return path.endsWith('/reconnect') ? refusal : { data: list({ sources: [lost] }) };
    };
    const given = () =>
        mockCalls.filter(({ method }) => method === 'DELETE').map(({ path }) => path);
    await show();
    await press('Connect again: Cloud');
    await press('Connect');
    expect(host.querySelector('[role="alert"]')?.textContent).toBe('Another account.');
    expect(given()).toEqual([]);
    mockSlow = () => {
        const call = mockCalls.at(-1)!;
        return call.path.endsWith('/reconnect')
            ? new Promise((resolve) => (arrive = resolve))
            : Promise.resolve(mockAnswer(call));
    };
    await press('Connect');
    expect(given()).toEqual(['sources/connections/c1']);
    await press('Cancel');
    expect(given()).toHaveLength(1);
    await act(async () => arrive(refusal));
    expect(given()).toEqual(['sources/connections/c1', 'sources/connections/c2']);
});

test('waiting outlasts a lost answer, and ends when time runs out or the server refuses', async () => {
    jest.useFakeTimers();
    let next: Answer = new Error('network');
    mockAnswer = ({ method, path }) => {
        if (path === 'sources') return { data: list() };
        return method === 'GET'
            ? next
            : { data: { id: 'c1', state: 'waiting', login_url: 'https://cloud.test/login' } };
    };
    await show();
    await press('Connect a Nextcloud');
    await type('fl-connect-address', 'cloud.test');
    await press('Connect');
    await later(3000);
    expect(host.querySelector('[role="alert"]')?.textContent).toMatch(/did not answer/);
    next = { status: 503, data: { code: 'source_connection_busy', message: 'It is busy.' } };
    await later(3000);
    expect(host.querySelector('[role="alert"]')?.textContent).toBe('It is busy.');
    expect(host.textContent).toContain('Waiting for access');
    next = { data: { id: 'c1', state: 'expired' } };
    await later(3000);
    expect(host.textContent).toContain('Access was not allowed in time.');
    await press('Connect');
    next = {
        status: 422,
        data: { code: 'source_connection_no_ranges', message: 'It cannot send parts.' },
    };
    await later(3000);
    expect(host.querySelector('[role="alert"]')?.textContent).toBe('It cannot send parts.');
    expect(host.querySelector<HTMLInputElement>('#fl-connect-address')!.value).toBe('cloud.test');
});

test('another WebDAV server is connected with a login', async () => {
    mockAnswer = ({ method, path }) => {
        if (method === 'POST')
            return {
                status: 403,
                data: { code: 'source_connection_login_refused', message: 'Not let in.' },
            };
        return { data: path === 'sources' ? list() : folder() };
    };
    await show();
    await press('Connect a Nextcloud');
    await press('Connect another WebDAV server instead');
    expect(host.querySelector('h2')?.textContent).toBe('Connect a WebDAV server');
    await type('fl-connect-address', 'https://files.test/dav');
    await type('fl-connect-login', 'reader');
    await type('fl-connect-password', 'secret');
    await press('Connect');
    expect(mockCalls.at(-1)?.data).toEqual({
        url: 'https://files.test/dav',
        login: 'reader',
        password: 'secret',
    });
    expect(host.querySelector('[role="alert"]')?.textContent).toBe('Not let in.');
});

test('a server says itself why its files cannot be reached', () => {
    const say = (changes: Partial<Source>) =>
        stateSentence(cloud({ reachable: false, ...changes }));
    expect(say({ answer: 'refused' })).toMatch(/^cloud\.test no longer lets the Library in/);
    expect(say({ answer: 'locked' })).toMatch(/can no longer read its password for cloud\.test/);
    expect(say({ answer: 'missing' })).toMatch(/^The folder is no longer on cloud\.test/);
    expect(say({ answer: 'unreachable' })).toMatch(/^cloud\.test did not answer/);
    // While it is asked again, what the last scan met no longer counts.
    expect(say({ answer: 'unreachable', ...activity('scanning') })).toMatch(/^Looking for files/);
});

test.each(['refused', 'locked'] as const)(
    'a source that is %s is connected again',
    async (answer) => {
        const lost = cloud({ reachable: false, answer });
        mockAnswer = ({ method, path }) => {
            if (path === 'sources/connections')
                return { data: { id: 'c1', state: 'connected', server: 'cloud.test' } };
            return { data: method === 'POST' ? cloud() : list({ sources: [lost] }) };
        };
        await show();
        expect(button('Scan now: Cloud').disabled).toBe(false);
        await press('Connect again: Cloud');
        expect(host.querySelector('h2')?.textContent).toBe('Connect Cloud again');
        expect(host.textContent).not.toContain('Connect another WebDAV server instead');
        await press('Connect');
        expect(mockCalls.slice(-3)).toEqual([
            { method: 'POST', path: 'sources/connections', data: { url: 'cloud.test' } },
            { method: 'POST', path: 'sources/cloud/reconnect', data: { connection: 'c1' } },
            { method: 'POST', path: 'sources/cloud/scan' },
        ]);
        expect(host.textContent).not.toContain('Connect again');
    },
);

const storage = (changes: Partial<Source> = {}): Source =>
    source({
        source_id: 'storage',
        label: 'Storage',
        kind: 's3',
        service: 's3',
        place: { server: 's3.test', bucket: 'my-books', folder: 'Fiction' },
        ...changes,
    });

const inDrive = (changes: Partial<Source> = {}): Source =>
    source({
        source_id: 'drive',
        label: 'Old books',
        kind: 'gdrive',
        service: 'gdrive',
        place: { server: 'drive.google.com', account: 'reader@example.org', folder: 'Books' },
        ...changes,
    });

test('a folder in the connected Google Drive is chosen without logging in anywhere', async () => {
    mockAnswer = ({ method, path }) => {
        if (method === 'POST' && path === 'sources/connections')
            return {
                data: {
                    id: 'd1',
                    state: 'connected',
                    server: 'drive.google.com',
                    service: 'gdrive',
                    account: 'reader@example.org',
                },
            };
        if (path === 'sources/connections/d1/folders?folder=Books')
            return { data: folder({ folder: 'Books', folders: [] }) };
        if (path.startsWith('sources/connections/d1/folders'))
            return {
                data: folder({
                    blocked: { reason: 'whole_drive', label: '' },
                    folders: [{ name: 'Books', folder: 'Books', blocked: null }],
                }),
            };
        if (method === 'POST') return { data: inDrive() };
        return { data: list() };
    };
    await show();
    await press('Use Google Drive');
    expect(mockCalls.at(-2)).toEqual({
        method: 'POST',
        path: 'sources/connections',
        data: { service: 'gdrive' },
    });
    expect(host.querySelector('h2')?.textContent).toBe(
        'Choose a folder in the Google Drive of reader@example.org',
    );
    // Of a Drive a folder has to be chosen, which is no fault that has to be pointed out.
    expect(host.textContent).not.toContain('cannot be added');
    const add = () =>
        [...host.querySelectorAll('button')].find(
            ({ textContent }) => textContent === 'Add this folder and scan it',
        );
    expect(add()?.disabled).toBe(true);
    await press('Books');
    expect(add()?.disabled).toBe(false);
    await press('Add this folder and scan it');
    expect(
        mockCalls.find(({ method, path }) => method === 'POST' && path === 'sources')?.data,
    ).toEqual({ connection: 'd1', folder: 'Books', label: 'Books' });
    expect(host.textContent).toContain('Books in the Google Drive of reader@example.org');
});

test('the connection to Google stays while the source is made from it, and goes when nobody uses it', async () => {
    let arrive: (answer: Answer) => void = () => undefined;
    mockAnswer = ({ method, path }) => {
        if (method === 'POST' && path === 'sources/connections')
            return {
                data: {
                    id: 'd1',
                    state: 'connected',
                    service: 'gdrive',
                    account: 'ann@example.org',
                },
            };
        if (path.startsWith('sources/connections/d1/folders'))
            return { data: folder({ folder: 'Books', folders: [] }) };
        return { data: list() };
    };
    const given = () => mockCalls.filter(({ method }) => method === 'DELETE').length;
    await show();
    await press('Use Google Drive');
    await press('Cancel');
    expect(given()).toBe(1);

    await press('Use Google Drive');
    mockSlow = () => new Promise((resolve) => (arrive = resolve));
    await press('Add this folder and scan it');
    expect(mockCalls.at(-1)).toMatchObject({ method: 'POST', path: 'sources' });
    await act(async () => root.unmount());
    expect(given()).toBe(1);
    mockSlow = null;
    await act(async () =>
        arrive({ status: 409, data: { code: 'source_folder_known', message: 'Known.' } }),
    );
    expect(given()).toBe(2);
});

test('without the connection to Google the screen leads to the settings', async () => {
    const refusal = {
        code: 'source_connection_drive_off',
        message: 'The library is not connected to Google Drive.',
    };
    mockAnswer = ({ path }) =>
        path === 'sources/connections'
            ? { status: 409, ok: false, data: refusal }
            : {
                  data: list({
                      sources: [inDrive({ reachable: false, answer: 'refused' })],
                  }),
              };
    await show();
    const leads = () => host.querySelector('a[href*="section=google"]')?.textContent;
    expect(host.textContent).toContain(
        'The Library cannot look into the Google Drive of reader@example.org.',
    );
    expect(host.textContent).not.toContain('Connect again');
    expect(leads()).toBe('Open the settings for Google');
    await press('Use Google Drive');
    expect(host.querySelector('[role="alert"]')?.textContent).toBe(refusal.message);
    expect(leads()).toBe('Open the settings for Google');
    await press('Cancel');
    expect(host.querySelector('h2')).toBeNull();
});

test('a bucket is connected with its key, and then its folder is chosen', async () => {
    let refused = true;
    mockAnswer = ({ method, path }) => {
        if (method === 'POST' && path === 'sources/connections') {
            if (refused)
                return Object.assign(new Error('refused'), {
                    code: 'source_connection_wrong_region',
                    message: 'The bucket is in another region.',
                    response: {
                        data: {
                            code: 'source_connection_wrong_region',
                            message: 'The bucket is in another region.',
                        },
                    },
                });
            return {
                data: { id: 'c1', state: 'connected', server: 's3.test', bucket: 'my-books' },
            };
        }
        if (path.startsWith('sources/connections/c1/folders')) return { data: folder() };
        if (method === 'POST') return { data: storage() };
        return { data: list() };
    };
    await show();
    await press('Connect S3 storage');
    expect(host.querySelector('h2')?.textContent).toBe('Connect S3 storage');
    // There is no other way to connect it.
    expect(host.textContent).not.toContain('instead');
    await type('fl-connect-address', ' s3.test ');
    await type('fl-connect-bucket', 'my-books');
    await type('fl-connect-access-key', 'AKEY');
    await type('fl-connect-secret', 'the secret ');
    await press('Connect');
    expect(host.querySelector('[role="alert"]')?.textContent).toBeTruthy();
    expect(mockCalls.at(-1)?.data).toEqual({
        url: 's3.test',
        bucket: 'my-books',
        access_key: 'AKEY',
        secret: 'the secret',
    });
    // What was typed is kept, so only the region has to be added.
    refused = false;
    await type('fl-connect-region', 'eu-test-1');
    await press('Connect');
    expect(mockCalls.find(({ data }) => (data as { region?: string })?.region)?.data).toMatchObject(
        {
            region: 'eu-test-1',
            secret: 'the secret',
        },
    );
    expect(host.querySelector('h2')?.textContent).toBe('Choose a folder in the bucket my-books');
    expect(host.querySelector<HTMLInputElement>('form input[type="text"], input')?.value).toBe(
        'my-books',
    );
    await press('Add this folder and scan it');
    expect(mockCalls.some(({ path }) => path === 'sources/storage/scan')).toBe(true);
    expect(host.innerHTML).not.toContain('the secret');
});

test('a bucket that no longer lets the Library in is connected again with a new key', async () => {
    mockAnswer = ({ method, path }) => {
        if (path === 'sources/connections')
            return { data: { id: 'c2', state: 'connected', server: 's3.test' } };
        if (method === 'POST') return { data: storage() };
        return { data: list({ sources: [storage({ reachable: false, answer: 'locked' })] }) };
    };
    await show();
    expect(host.textContent).toContain('Fiction in the bucket my-books on s3.test');
    expect(host.textContent).toContain('can no longer read its key for s3.test');
    await press('Connect again: Storage');
    expect(host.querySelector<HTMLInputElement>('#fl-connect-address')?.value).toBe('s3.test');
    expect(host.querySelector<HTMLInputElement>('#fl-connect-bucket')?.value).toBe('my-books');
    await type('fl-connect-access-key', 'NEW');
    await type('fl-connect-secret', 'other');
    await press('Connect');
    expect(mockCalls.find(({ path }) => path === 'sources/storage/reconnect')?.data).toEqual({
        connection: 'c2',
    });
});

test.each([
    ['http://my-books.s3.test', 'http://my-books.s3.test/my-books'],
    ['s3.test', 's3.test'],
])('the storage %s is connected again as itself', async (server, address) => {
    mockAnswer = () => ({
        data: list({
            sources: [
                storage({
                    answer: 'locked',
                    reachable: false,
                    place: { server, bucket: 'my-books', folder: null },
                }),
            ],
        }),
    });
    await show();
    await press('Connect again: Storage');
    expect(host.querySelector<HTMLInputElement>('#fl-connect-address')?.value).toBe(address);
});

test('the whole of a bucket is a source too', async () => {
    mockAnswer = () => ({
        data: list({
            sources: [storage({ place: { server: 's3.test', bucket: 'my-books', folder: null } })],
        }),
    });
    await show();
    expect(host.textContent).toContain('The whole bucket my-books on s3.test');
});

const owners = [
    { id: 1, name: 'Ann' },
    { id: 7, name: 'Ben' },
];
const pick = async (selector: string, value: string) => {
    const field = host.querySelector<HTMLSelectElement>(selector)!;
    await act(async () => {
        field.value = value;
        field.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await settle();
};

test('whoever adds a folder says whose books lie in it, where people keep their own', async () => {
    mockAnswer = ({ method, path }) => {
        if (method === 'POST') return { data: source({ source_id: 'two', owner: owners[1]! }) };
        return { data: path.startsWith('sources/folders') ? folder() : list({ owners }) };
    };
    await show();
    await press('Add a folder on the server');
    const field = host.querySelector<HTMLSelectElement>('#fl-source-owner')!;
    expect([...field.options].map(({ text }) => text)).toEqual(["Everybody's", 'Ann', 'Ben']);
    expect(host.textContent).toContain('the catalogue that everybody shares');
    await pick('#fl-source-owner', '1');
    expect(host.textContent).toContain('They become your private books');
    await pick('#fl-source-owner', '7');
    expect(host.textContent).toContain('They become private books of Ben.');
    await press('Add this folder and scan it');
    expect(mockCalls.find(({ method }) => method === 'POST')?.data).toEqual({
        alias: 'books',
        folder: null,
        label: 'books',
        owner: 7,
    });
});

test('nobody is asked whose books these are where people keep none of their own', async () => {
    mockAnswer = ({ path }) => ({
        data: path.startsWith('sources/folders') ? folder() : list(),
    });
    await show();
    expect(host.textContent).not.toContain('Whose books');
    await press('Add a folder on the server');
    expect(host.querySelector('#fl-source-owner')).toBeNull();
});

test('whose a source is can be changed until works came from it, or when the account is gone', async () => {
    const works = { ...source().proposals, applied: 3 };
    const field = () => host.querySelector<HTMLSelectElement>('#fl-owner-one');
    const listed = async (changes: Partial<Source>) => {
        mockAnswer = ({ method, data }) =>
            method === 'PUT'
                ? {
                      data: source({
                          owner: owners.find(({ id }) => id === (data as { owner: number }).owner)!,
                      }),
                  }
                : { data: list({ owners, sources: [source(changes)] }) };
        await act(async () => root.unmount());
        root = createRoot(host);
        await show();
    };
    await listed({ owner: owners[1]!, proposals: works });
    expect(host.textContent).toContain('Private books of Ben');
    expect(field()).toBeNull();
    await listed({ proposals: works });
    expect(field()).toBeNull();

    await listed({ owner: null });
    expect(field()?.getAttribute('aria-label')).toBe('Whose books: Books');
    await pick('#fl-owner-one', '7');
    expect(mockCalls.at(-1)).toEqual({
        method: 'PUT',
        path: 'sources/one/owner',
        data: { owner: 7 },
    });
    expect(field()?.value).toBe('7');

    await listed({ owner: { id: 9, name: '' }, proposals: works });
    expect(host.textContent).toContain('The account that these books belonged to is gone.');
    expect(field()?.value).toBe('');
    // Everybody's can be chosen too, since nobody is chosen yet.
    await pick('#fl-owner-one', '0');
    expect(mockCalls.at(-1)?.data).toEqual({ owner: 0 });
});
