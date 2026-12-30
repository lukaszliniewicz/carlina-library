import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { MemoryRouter } from 'react-router-dom';
import SourcesManager from '../SourcesManager';
import type { Copying, Source, SourcesAnswer } from '../sources/sourcesClient';

interface Call {
    method: string;
    path: string;
}
type Answer = { status?: number; data: unknown };

const mockSettings = { rest_url: 'https://library.test/wp-json/fl/v1/', rest_nonce: 'nonce' };
const mockNotify = jest.fn();
const mockCalls: Call[] = [];
let mockAnswer: (call: Call) => Answer;

jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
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

const source = (changes: Partial<Source> = {}): Source => ({
    source_id: 'one',
    label: 'Fiction shelf',
    owner: null,
    kind: 'local_mount',
    place: { alias: 'books', folder: 'fiction' },
    enabled: true,
    reachable: true,
    service: null,
    answer: 'ready',
    activity: { state: 'idle', found: null, reason: null },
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
        applied: 4,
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
const list = (changes: Partial<Source> = {}, more: Partial<SourcesAnswer> = {}): SourcesAnswer => ({
    setup: 'ready',
    can_add: true,
    roots: [],
    refused: [],
    connect: { ready: true, reason: null },
    sources: [source(changes)],
    without_source: 0,
    ...more,
});
const copying = (changes: Partial<Copying> = {}): Copying => ({
    state: 'idle',
    reason: null,
    files: 3,
    bytes: 4_200_000_000,
    unsized: 0,
    copied: 0,
    left_out: 0,
    waiting: 0,
    to: 'server',
    free: 75_000_000_000,
    failed: [],
    ...changes,
});
/** The list of sources, and one answer for what is asked about copying. */
const answers = (listed: SourcesAnswer, asked: Answer | Copying) => (call: Call) =>
    call.path.endsWith('/copying') ? ('data' in asked ? asked : { data: asked }) : { data: listed };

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
const button = (name: string) =>
    [...host.querySelectorAll('button')].find(
        (each) => (each.getAttribute('aria-label') ?? each.textContent)?.trim() === name,
    );
const press = async (name: string) => {
    const found = button(name);
    if (!found) throw new Error(`No button "${name}" in: ${host.textContent}`);
    await act(async () => found.click());
    await settle();
};
const sentences = () => [...host.querySelectorAll('li')].map((each) => each.textContent);

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
    mockCalls.length = 0;
    mockNotify.mockReset();
});
afterEach(async () => {
    await act(async () => root.unmount());
    host.remove();
    jest.useRealTimers();
});

test('the numbers are said before anything is copied', async () => {
    mockAnswer = answers(
        list(),
        copying({
            unsized: 1,
            copied: 2,
            left_out: 9950,
            waiting: 1,
            failed: [{ reason: 'The file is gone.', files: 1 }],
        }),
    );
    await show();
    await press('Copy the files: Fiction shelf');
    expect(host.querySelector('h2')?.textContent).toBe(
        'Copy the files of Fiction shelf into the Library?',
    );
    expect(host.ownerDocument.activeElement).toBe(host.querySelector('h2'));
    expect(sentences()).toEqual([
        '3 files are copied, 4.2 GB together.',
        'The size of 1 of them is not known.',
        'The copies go to the server of this site, where 75 GB are free.',
        '2 files from here are in the Library already.',
        '9,950 drafts that nobody has edited are left out, and so can still be taken back.',
        '1 file has changed and is left out until somebody accepts it.',
        '1 file could not be copied last time. The file is gone.',
    ]);
    expect(mockCalls.map(({ method }) => method)).toEqual(['GET', 'GET']);
});

test('copies can go to Google Drive, and a size that nobody knows is not said', async () => {
    mockAnswer = answers(list(), copying({ to: 'google_drive', free: null, unsized: 3, bytes: 0 }));
    await show();
    await press('Copy the files: Fiction shelf');
    expect(sentences()).toEqual([
        '3 files are copied.',
        'The copies go to Google Drive, as uploads do.',
    ]);
});

test('copies can go to the bucket', async () => {
    mockAnswer = answers(list(), copying({ to: 'bucket', free: null }));
    await show();
    await press('Copy the files: Fiction shelf');
    expect(sentences()).toContain('The copies go to the S3 bucket, as uploads do.');
});

test('copying starts, is followed in the row and said to be done', async () => {
    jest.useFakeTimers();
    let listed = list();
    mockAnswer = ({ method, path }) =>
        path.endsWith('/copying')
            ? { data: copying(method === 'POST' ? { state: 'copying' } : {}) }
            : { data: listed };
    await show();
    await press('Copy the files: Fiction shelf');
    await press('Copy the files');
    expect(mockCalls.at(-1)).toEqual({ method: 'POST', path: 'sources/one/copying' });
    expect(host.querySelector('[role="status"]')?.textContent).toContain(
        'Copying files into the Library, 3 to go.',
    );
    expect(button('Copy the files: Fiction shelf')).toBeUndefined();
    expect(button('Stop copying: Fiction shelf')).toBeDefined();

    listed = list({ copying: { state: 'copying', files: 1, reason: null } });
    await act(async () => jest.advanceTimersByTime(5000));
    await settle();
    expect(host.textContent).toContain('Copying files into the Library, 1 to go.');
    expect(mockNotify).not.toHaveBeenCalled();

    listed = list();
    await act(async () => jest.advanceTimersByTime(5000));
    await settle();
    expect(mockNotify).toHaveBeenCalledWith(
        'The files of Fiction shelf are in the Library.',
        'success',
    );
    expect(host.textContent).not.toContain('Copying');
});

test('copying can be stopped, and what was left behind stays in the row', async () => {
    mockAnswer = answers(
        list({ copying: { state: 'copying', files: 2, reason: null } }),
        copying({ state: 'stopped', files: 2 }),
    );
    await show();
    await press('Stop copying: Fiction shelf');
    expect(mockCalls.at(-1)).toEqual({ method: 'DELETE', path: 'sources/one/copying' });
    expect(host.textContent).toContain('2 files were not copied into the Library.');
    expect(mockNotify).not.toHaveBeenCalled();
    expect(button('Copy the files: Fiction shelf')).toBeDefined();
});

test('a run that ended early says why, and a refusal stays beside the button', async () => {
    const reason = 'The disk is full.';
    let refuse = false;
    mockAnswer = ({ method, path }) =>
        !path.endsWith('/copying')
            ? { data: list({ copying: { state: 'stopped', files: 1, reason } }) }
            : refuse && method === 'POST'
              ? { status: 409, data: { code: 'source_copy_no_space', message: 'No room.' } }
              : { data: copying({ state: 'stopped', reason }) };
    await show();
    expect(host.textContent).toContain('1 file was not copied into the Library. The disk is full.');
    await press('Copy the files: Fiction shelf');
    expect(host.textContent).toContain(reason);
    refuse = true;
    await press('Copy the files');
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('No room.');
    expect(button('Copy the files')?.disabled).toBe(false);
    await press('Cancel');
    expect(host.querySelector('h2')).toBeNull();
});

test('nothing is offered where nothing was added, or to somebody who may not add sources', async () => {
    const { proposals } = source();
    mockAnswer = answers(list({ proposals: { ...proposals, applied: 0 } }), copying());
    await show();
    expect(button('Copy the files: Fiction shelf')).toBeUndefined();
    await act(async () => root.unmount());
    root = createRoot(host);
    mockAnswer = answers(list({}, { can_add: false }), copying());
    await show();
    expect(button('Copy the files: Fiction shelf')).toBeUndefined();
});

test('with nothing left there is only the way back', async () => {
    mockAnswer = answers(list(), copying({ files: 0, bytes: 0, copied: 4 }));
    await show();
    await press('Copy the files: Fiction shelf');
    expect(host.textContent).toContain('There is nothing to copy now.');
    expect(sentences()).toEqual(['4 files from here are in the Library already.']);
    expect(button('Copy the files')).toBeUndefined();
    await press('Back');
    expect(button('Copy the files: Fiction shelf')).toBeDefined();
});

test('removing a source offers to copy its files first', async () => {
    mockAnswer = ({ path }) =>
        path.endsWith('/removal')
            ? { data: { waiting: 0, drafts: 0, published: 2, others: 0 } }
            : answers(list(), copying())({ method: 'GET', path });
    await show();
    await press('Remove: Fiction shelf');
    expect(host.textContent).toContain('To keep the files, copy them into the Library first');
    await press('Copy the files first');
    expect(host.querySelector('h2')?.textContent).toContain('Copy the files of Fiction shelf');
    expect(mockCalls.some(({ method }) => method !== 'GET')).toBe(false);
});
