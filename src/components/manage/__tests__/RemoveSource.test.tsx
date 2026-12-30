import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { MemoryRouter } from 'react-router-dom';
import SourcesManager from '../SourcesManager';
import type { Removal, Source, SourcesAnswer } from '../sources/sourcesClient';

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
const nextcloud: Partial<Source> = {
    kind: 'webdav',
    service: 'nextcloud',
    place: { server: 'https://cloud.test', account: 'jane', folder: null },
};
const imported: Partial<Source> = {
    kind: 'catalogue_file',
    place: null,
    import: { name: 'books.csv', format: 'csv', records: 9, read: 9, left_out: 0 },
};
const leaving = (changes: Partial<Source['activity']> = {}): Partial<Source> => ({
    activity: { state: 'removing', found: null, reason: null, ...changes },
});
const list = (sources: Source[], changes: Partial<SourcesAnswer> = {}): SourcesAnswer => ({
    setup: 'ready',
    can_add: true,
    roots: [],
    refused: [],
    connect: { ready: true, reason: null },
    sources,
    without_source: 0,
    ...changes,
});
const removal = (changes: Partial<Removal> = {}): Removal => ({
    waiting: 0,
    drafts: 0,
    published: 0,
    others: 0,
    ...changes,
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
const field = () => host.querySelector<HTMLInputElement>('#fl-remove-source-name');
const type = (value: string) =>
    act(async () => {
        const input = field()!;
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input,
            value,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
const facts = () => [...host.querySelectorAll('section li')].map((each) => each.textContent);
const removed = () => mockCalls.filter(({ method }) => method === 'DELETE');
/** Answers for one source: the list, its numbers, and what DELETE says. */
const answering =
    (shown: Source, numbers: Removal, deleted: Answer = { data: null }) =>
    ({ method, path }: Call): Answer =>
        method === 'DELETE'
            ? deleted
            : { data: path.endsWith('/removal') ? numbers : list([shown]) };

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
    mockCalls.length = 0;
    mockNotify.mockReset();
});
afterEach(async () => {
    jest.useRealTimers();
    await act(async () => root.unmount());
    host.remove();
});

test('what goes and what stays is said in numbers, and the name is typed when items lose their files', async () => {
    const now = source(leaving());
    mockAnswer = answering(
        source(nextcloud),
        removal({ waiting: 1200, drafts: 1, published: 12, others: 3 }),
        { data: { source: now, app_password: 'withdrawn' } },
    );
    await show();
    await press('Remove: Fiction shelf');
    expect(host.ownerDocument.activeElement?.textContent).toBe('Remove Fiction shelf?');
    expect(host.textContent).toContain('The files stay where they are.');
    expect(facts()).toEqual([
        '1,200 works that have not been added leave the review.',
        '1 draft from here that nobody has edited is deleted.',
        '12 published items read their files from here. They stay in the Library, without their files.',
        '3 private items or edited drafts read their files from here. They stay, without their files.',
        'The app password that https://cloud.test gave the Library is withdrawn, unless another source uses it.',
    ]);

    await press('Remove this source');
    expect(host.querySelector('[role=alert]')?.textContent).toContain(
        'This is not the name of the source.',
    );
    expect(host.ownerDocument.activeElement).toBe(field());
    expect(removed()).toEqual([]);

    await type(' fiction  Shelf ');
    await press('Remove this source');
    expect(removed()).toEqual([{ method: 'DELETE', path: 'sources/one?stay=15' }]);
    expect(host.textContent).toContain('Being removed.');
    expect(mockNotify).not.toHaveBeenCalled();
});

test('a source of which nothing was added goes without its name', async () => {
    mockAnswer = answering(source(), removal({ waiting: 2 }), {
        data: { source: source(leaving()), app_password: null },
    });
    await show();
    await press('Remove: Fiction shelf');
    expect(field()).toBeNull();
    expect(facts()).toEqual(['2 works that have not been added leave the review.']);
    await press('Remove this source');
    expect(removed()).toEqual([{ method: 'DELETE', path: 'sources/one?stay=0' }]);
});

test('a list of books leaves its works in the Library and asks for no name', async () => {
    mockAnswer = answering(source(imported), removal({ waiting: 1, published: 4, others: 4 }), {
        data: { source: source({ ...imported, ...leaving() }), app_password: null },
    });
    await show();
    await press('Remove: Fiction shelf');
    expect(host.textContent).toContain('Nothing in the catalogue changes.');
    expect(facts()).toEqual([
        '1 work that has not been added leaves the review.',
        '8 works that were added stay as they are. They can no longer be taken back from the review.',
    ]);
    expect(field()).toBeNull();
    await press('Remove this list');
    expect(removed()).toEqual([{ method: 'DELETE', path: 'sources/one?stay=8' }]);
});

test('numbers that have changed are read again and asked about anew', async () => {
    let published = 1;
    mockAnswer = ({ method, path }) => {
        if (method === 'DELETE') {
            published = 2;
            return {
                status: 409,
                data: {
                    code: 'source_removal_changed',
                    message: 'What this source holds has changed.',
                },
            };
        }
        return { data: path.endsWith('/removal') ? removal({ published }) : list([source()]) };
    };
    await show();
    await press('Remove: Fiction shelf');
    await type('Fiction shelf');
    await press('Remove this source');
    expect(host.textContent).toContain('What this source holds has changed.');
    expect(facts()).toEqual([
        '2 published items read their files from here. They stay in the Library, without their files.',
    ]);
    expect(button('Remove this source')?.disabled).toBe(false);
});

test('numbers that cannot be read stop the removal and can be asked for again', async () => {
    let status = 503;
    mockAnswer = ({ path }) =>
        path.endsWith('/removal')
            ? { status, data: status === 200 ? removal() : { code: 'x', message: 'Not now.' } }
            : { data: list([source()]) };
    await show();
    await press('Remove: Fiction shelf');
    expect(host.textContent).toContain('Not now.');
    expect(button('Remove this source')?.disabled).toBe(true);
    status = 200;
    await press('Try again');
    expect(host.textContent).not.toContain('Not now.');
    expect(button('Remove this source')?.disabled).toBe(false);
    await press('Cancel');
    expect(host.ownerDocument.activeElement?.id).not.toBe('fl-remove-source');
    expect(removed()).toEqual([]);
});

test('numbers are read again when copying the files ends meanwhile', async () => {
    jest.useFakeTimers();
    const here = { open: false, files: 3, bytes: 9, here: null };
    let shown = source({
        upload: here,
        copying: { state: 'copying', files: 3, reason: null },
    });
    let numbers = removal({ published: 3 });
    mockAnswer = ({ path }) => ({ data: path.endsWith('/removal') ? numbers : list([shown]) });
    await show();
    await press('Remove: Fiction shelf');
    expect(button('Remove this source')?.disabled).toBe(true);
    shown = source({ upload: here });
    numbers = removal();
    await act(async () => {
        jest.advanceTimersByTime(5000);
    });
    await settle();
    expect(button('Remove this source')?.disabled).toBe(false);
});

test('a password that the Nextcloud did not take back is told', async () => {
    mockAnswer = answering(source(nextcloud), removal(), {
        data: { source: source({ ...nextcloud, ...leaving() }), app_password: 'left' },
    });
    await show();
    await press('Remove: Fiction shelf');
    await press('Remove this source');
    expect(mockNotify).toHaveBeenCalledWith(
        'https://cloud.test did not confirm that the app password is withdrawn. Delete it there, in the security settings of the account.',
        'error',
    );
});

test('a source that somebody else removed meanwhile is simply gone, also when the list cannot be read', async () => {
    let there = true;
    mockAnswer = ({ method, path }) => {
        if (method === 'DELETE') {
            there = false;
            return { status: 404, data: { code: 'source_not_found', message: 'Gone.' } };
        }
        if (path.endsWith('/removal')) return { data: removal() };
        return there
            ? { data: list([source()]) }
            : { status: 503, data: { code: 'x', message: 'Not now.' } };
    };
    await show();
    await press('Remove: Fiction shelf');
    await press('Remove this source');
    expect(host.querySelector('#fl-source-one')).toBeNull();
    expect(host.querySelector('#fl-remove-source')).toBeNull();
    // What had the focus is gone, so with the next frame it is at the first way to add a source.
    await act(async () => {
        await new Promise((next) => window.requestAnimationFrame(next));
    });
    expect(host.ownerDocument.activeElement?.hasAttribute('data-add')).toBe(true);
});

test('old numbers are not sent again when the new ones cannot be read', async () => {
    let known = true;
    mockAnswer = ({ method, path }) => {
        if (method === 'DELETE') {
            known = false;
            return { status: 409, data: { code: 'source_removal_changed', message: 'Changed.' } };
        }
        if (!path.endsWith('/removal')) return { data: list([source()]) };
        return known
            ? { data: removal({ published: 1 }) }
            : { status: 503, data: { code: 'source_sources_unreadable', message: 'Not now.' } };
    };
    await show();
    await press('Remove: Fiction shelf');
    await type('Fiction shelf');
    await press('Remove this source');
    expect(button('Remove this source')?.disabled).toBe(true);
    // What failed last is said: there are no new numbers to look at.
    expect(host.textContent).toContain('Not now.');
    expect(host.textContent).not.toContain('Changed.');
    known = true;
    await press('Try again');
    expect(button('Remove this source')?.disabled).toBe(false);
});

test('a source on its way out offers nothing else, is watched, and says when it is gone', async () => {
    jest.useFakeTimers();
    let sources = [source(leaving())];
    mockAnswer = () => ({ data: list(sources) });
    await show();
    expect(host.textContent).toContain('Being removed. This goes on when you leave the page.');
    for (const action of ['Scan now', 'Pause', 'Remove', 'Review'])
        expect(button(`${action}: Fiction shelf`)).toBeUndefined();
    sources = [];
    await act(async () => {
        jest.advanceTimersByTime(5000);
    });
    await settle();
    expect(host.querySelector('#fl-source-one')).toBeNull();
    expect(mockNotify).toHaveBeenCalledWith('Fiction shelf was removed.', 'success');
});

test('a removal that stopped goes on, for whoever may remove sources', async () => {
    const stopped = source(leaving({ state: 'failed', reason: 'removal_stopped' }));
    mockAnswer = ({ method }) => ({
        data:
            method === 'DELETE'
                ? { source: source(leaving()), app_password: null }
                : list([stopped]),
    });
    await show();
    expect(host.textContent).toContain('Stopped before everything was removed.');
    await press('Carry on: Fiction shelf');
    expect(removed()).toEqual([{ method: 'DELETE', path: 'sources/one' }]);
    expect(host.textContent).toContain('Being removed.');

    await act(async () => root.unmount());
    root = createRoot(host);
    mockAnswer = () => ({
        data: list([stopped, source({ source_id: 'two', label: 'Poems' })], { can_add: false }),
    });
    await show();
    expect(button('Carry on: Fiction shelf')).toBeUndefined();
    expect(button('Remove: Poems')).toBeUndefined();
});

test('items that lost their files lead to a list of their own', async () => {
    mockAnswer = () => ({ data: list([], { without_source: 12 }) });
    await show();
    expect(host.textContent).toContain(
        '12 items in the Library lost a file when their source was removed.',
    );
    const link = [...host.querySelectorAll('a')].find(
        ({ textContent }) => textContent === 'See these items',
    );
    mockAnswer = ({ path }) => ({
        data: path.startsWith('source-links')
            ? { total: 0, rows: [], counts: { gone: 0, changed: 0 } }
            : list([], { without_source: 12 }),
    });
    await act(async () => link!.click());
    await settle();
    expect(mockCalls.map(({ path }) => path)).toContain(
        'source-links?source=removed&page=1&per_page=50',
    );
    expect(host.querySelector('h2')?.textContent).toBe('Items whose source was removed');
    expect(host.textContent).toContain('No item is without its file.');
    const back = [...host.querySelectorAll('a')].find(
        ({ textContent }) => textContent === 'All sources',
    );
    await act(async () => back!.click());
    await settle();
    expect(host.ownerDocument.activeElement?.textContent).toBe('See these items');
});
