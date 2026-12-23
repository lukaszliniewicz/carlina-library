import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { MemoryRouter } from 'react-router-dom';
import SourcesManager from '../SourcesManager';
import type { ImportField, Reading, Source, SourcesAnswer } from '../sources/sourcesClient';
import { stateSentence } from '../sources/sourceWords';
import { otherCredits } from '../sources/proposalWords';
import { detailParts } from '../sources/WorkDetails';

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
    ...jest.requireActual<object>('../../../utils/libraryRestTransport'),
    libraryRestTransport: async ({ method, path, data }: Call) => {
        const call = { method, path, ...(data === undefined ? {} : { data }) };
        mockCalls.push(call);
        const { status = 200, data: body } = await mockAnswer(call);
        return { ok: status < 400, status, data: body, headers: { get: () => null } };
    },
}));

const none = {
    new_work: 0,
    known_work: 0,
    new_version: 0,
    duplicate_file: 0,
    deferred: 0,
    accepted: 0,
    applied: 0,
    withdrawing: 0,
    folders_waiting: 0,
};
const imported = (changes: Partial<Source> = {}): Source => ({
    source_id: 'list',
    label: 'My books',
    kind: 'catalogue_file',
    place: null,
    enabled: true,
    reachable: true,
    service: null,
    answer: null,
    activity: { state: 'idle', found: null, reason: null },
    last_scan: null,
    files: { waiting: 0, analysed: 0, unsupported: 0, failed: 0 },
    proposals: { ...none, new_work: 1200, known_work: 88 },
    links: { gone: 0, changed: 0, unseen: 0 },
    lookups: null,
    every: 'off',
    next_scan: null,
    import: { name: 'books.csv', format: 'csv', records: 1288, read: 1288, left_out: 12 },
    ...changes,
});
const list = (sources: Source[] = [], changes: Partial<SourcesAnswer> = {}): SourcesAnswer => ({
    setup: 'ready',
    can_add: true,
    roots: [],
    refused: [],
    connect: { ready: false, reason: 'no_key' },
    sources,
    ...changes,
});
const reading = (changes: Partial<Reading> = {}): Reading => ({
    upload: 'abc',
    name: 'books.csv',
    size_bytes: 1000,
    before: null,
    format: 'csv',
    encoding: 'utf-8',
    layout: {
        delimiter: ',',
        has_heading: true,
        columns: [
            { heading: 'Book', field: 'title', samples: ['A garden of paths', 'Second'] },
            { heading: 'Who', field: 'nothing', samples: ['Roe, Jane'] },
            { heading: 'My Rating', field: 'personal', samples: ['5'] },
        ],
    },
    records: 1288,
    left_out: 12,
    examples: [{ title: 'A garden of paths', item_type: 'book', needs_check: true }],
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
const buttons = () =>
    [...host.querySelectorAll('button')].map((each) =>
        (each.getAttribute('aria-label') ?? each.textContent)?.trim(),
    );
const press = async (name: string) => {
    const found = [...host.querySelectorAll('button')].find(
        (each) => (each.getAttribute('aria-label') ?? each.textContent)?.trim() === name,
    );
    if (!found) throw new Error(`No button "${name}" in: ${host.textContent}`);
    await act(async () => found.click());
    await settle();
};
const set = async (selector: string, value: string) => {
    const field = host.querySelector<HTMLSelectElement | HTMLInputElement>(selector)!;
    const prototype = field instanceof HTMLSelectElement ? HTMLSelectElement : HTMLInputElement;
    await act(async () => {
        Object.getOwnPropertyDescriptor(prototype.prototype, 'value')!.set!.call(field, value);
        field.dispatchEvent(
            new Event(field instanceof HTMLSelectElement ? 'change' : 'input', { bubbles: true }),
        );
    });
    await settle();
};
const choose = async (name = 'books.csv') => {
    const field = host.querySelector<HTMLInputElement>('#fl-import-file')!;
    const file = new File(['Book\n'], name, { type: 'text/csv' });
    Object.defineProperty(field, 'files', { configurable: true, value: [file] });
    await act(async () => {
        field.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await settle();
};
/** Everything that was asked of the import, without the reading of the list. */
const asked = () => mockCalls.filter(({ path }) => path !== 'sources');

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
    mockCalls.length = 0;
    mockNotify.mockReset();
    mockConfirm.mockReset().mockResolvedValue(true);
    mockAnswer = ({ path }) => ({
        data: path === 'sources' ? list() : path === 'sources/imports' ? imported() : reading(),
    });
});
afterEach(async () => {
    await act(async () => root.unmount());
    host.remove();
});

test('a RIS or BibTeX file has no columns to correct', async () => {
    mockAnswer = ({ path }) => ({
        data:
            path === 'sources'
                ? list()
                : path === 'sources/imports'
                  ? imported()
                  : reading({
                        name: 'library.ris',
                        format: 'ris',
                        layout: null,
                        records: 2,
                        left_out: 0,
                    }),
    });
    await show();
    await press('Import a list of books');
    await choose('library.ris');
    expect(host.textContent).toContain('Letters look wrong?');
    expect(host.querySelectorAll('select')).toHaveLength(1);
    await press('Send 2 works to the review');
    expect(asked().at(-1)).toEqual({
        method: 'POST',
        path: 'sources/imports',
        data: { upload: 'abc', label: 'library', encoding: 'utf-8' },
    });
});

test('a choice that could not be tried is taken back', async () => {
    await show();
    await press('Import a list of books');
    await choose();
    mockAnswer = () => ({ status: 503, data: { code: 'source_busy', message: 'Try again.' } });
    await set('#fl-import-column-1', 'authors');
    expect(host.textContent).toContain('Try again.');
    expect(host.querySelector<HTMLSelectElement>('#fl-import-column-1')!.value).toBe('nothing');
});

test('columns of no use are folded away, and stay where they are when one is corrected', async () => {
    const more = ['Rating', 'Shelf', 'Read', 'Condition'].map((heading) => ({
        heading,
        field: 'nothing' as ImportField,
        samples: [],
    }));
    const wide = reading();
    wide.layout!.columns = [wide.layout!.columns[0]!, ...more];
    mockAnswer = ({ path }) => ({ data: path === 'sources' ? list() : wide });
    await show();
    await press('Import a list of books');
    await choose();
    const fold = () =>
        [...host.querySelectorAll('details')].find((each) =>
            each.textContent?.includes('4 more columns that are not used'),
        )!;
    expect(fold().querySelectorAll('select')).toHaveLength(4);
    expect(fold().contains(host.querySelector('#fl-import-column-0'))).toBe(false);
    wide.layout!.columns[2]!.field = 'tags';
    await set('#fl-import-column-2', 'tags');
    expect(fold().contains(host.querySelector('#fl-import-column-2'))).toBe(true);
    expect(host.querySelector<HTMLSelectElement>('#fl-import-column-2')!.value).toBe('tags');
});

test('a list is uploaded, corrected and sent to the review', async () => {
    await show();
    await press('Import a list of books');
    await choose();
    const form = asked()[0]!.data as FormData;
    expect((form.get('file') as File).name).toBe('books.csv');
    expect(host.textContent).toContain('1,288 works in this file.');
    expect(host.textContent).toContain('12 entries have no title and are left out.');
    expect(host.textContent).toContain('A garden of paths');
    expect(host.textContent).toContain('Ratings, reading dates, reviews and private notes');

    mockAnswer = ({ path }) => ({
        data:
            path === 'sources/imports'
                ? imported()
                : reading({
                      layout: {
                          ...reading().layout!,
                          columns: reading().layout!.columns.map((column, index) =>
                              index === 1 ? { ...column, field: 'authors' } : column,
                          ),
                      },
                      examples: [
                          {
                              title: 'A garden of paths',
                              item_type: 'book',
                              needs_check: false,
                              authors: [{ name: 'Jane Roe' }],
                              published: '1998',
                              publisher: 'Old Mill',
                          },
                      ],
                  }),
    });
    await set('#fl-import-column-1', 'authors');
    const choices = {
        encoding: 'utf-8',
        delimiter: ',',
        has_heading: true,
        fields: ['title', 'authors', 'personal'],
    };
    expect(asked()[1]).toEqual({
        method: 'POST',
        path: 'sources/imports/files/abc',
        data: choices,
    });
    expect(host.textContent).toContain('Jane Roe, 1998');
    expect(host.textContent).toContain('Old Mill');

    await set('#fl-import-name', ' Books at home ');
    await press('Send 1,288 works to the review');
    expect(asked()[2]).toEqual({
        method: 'POST',
        path: 'sources/imports',
        data: { upload: 'abc', label: 'Books at home', ...choices },
    });
    expect(host.querySelector('#fl-source-list')?.textContent).toBe('My books');
});

test('other separators or another first row make other columns, so those are guessed again', async () => {
    await show();
    await press('Import a list of books');
    await choose();
    await set('#fl-import-delimiter', ';');
    expect(asked()[1]!.data).toEqual({ encoding: 'utf-8', delimiter: ';' });
    await act(async () => host.querySelector<HTMLInputElement>('#fl-import-heading')!.click());
    await settle();
    expect(asked()[2]!.data).toEqual({ encoding: 'utf-8', delimiter: ',', has_heading: false });
    // Other letters stand in the same columns.
    await set('#fl-import-encoding', 'windows-1250');
    expect(asked()[3]!.data).toMatchObject({
        encoding: 'windows-1250',
        fields: ['title', 'nothing', 'personal'],
    });
});

test('a late answer to an earlier choice does not undo a later one', async () => {
    await show();
    await press('Import a list of books');
    await choose();
    const waiting: ((answer: Answer) => void)[] = [];
    mockAnswer = () => new Promise((resolve) => waiting.push(resolve));
    const withField = (field: ImportField) =>
        reading({
            layout: {
                ...reading().layout!,
                columns: [{ heading: 'Book', field, samples: [] }],
            },
        });
    await set('#fl-import-column-1', 'authors');
    await set('#fl-import-column-1', 'editors');
    await act(async () => waiting[1]!({ data: withField('subtitle') }));
    await act(async () => waiting[0]!({ data: withField('title') }));
    await settle();
    expect(host.querySelector<HTMLSelectElement>('#fl-import-column-0')!.value).toBe('subtitle');
});

test('without a title nothing can be sent, and a refusal is told in the words of the server', async () => {
    mockAnswer = ({ path }) => ({
        data: path === 'sources' ? list() : reading({ records: 0, left_out: 40, examples: [] }),
    });
    await show();
    await press('Import a list of books');
    await choose();
    expect(host.textContent).toContain('Choose the column that holds the titles.');
    expect(host.querySelector<HTMLButtonElement>('button[type="submit"]')!.disabled).toBe(true);

    await press('Cancel');
    expect(asked().at(-1)).toEqual({ method: 'DELETE', path: 'sources/imports/files/abc' });
    await press('Import a list of books');
    mockAnswer = () => ({
        status: 415,
        data: { code: 'source_spreadsheet_file', message: 'Save it as CSV first.' },
    });
    await choose('books.xlsx');
    expect(host.querySelector('[role="alert"]')?.textContent).toBe('Save it as CSV first.');
    expect(host.querySelector('#fl-import-file')).not.toBeNull();
});

test('a file that was here before says so', async () => {
    mockAnswer = ({ path }) => ({
        data:
            path === 'sources'
                ? list()
                : reading({
                      before: {
                          source_id: 'old',
                          label: 'First try',
                          added_at: '2026-12-01T10:00:00Z',
                      },
                  }),
    });
    await show();
    await press('Import a list of books');
    await choose();
    expect(host.textContent).toMatch(/imported this file before, as First try on .*2026/);
});

test('an import tells how far it is and what came of it', () => {
    const say = (changes: Partial<Source>) => stateSentence(imported(changes));
    const activity = (state: Source['activity']['state'], found: number | null = null) => ({
        activity: { state, found, reason: null },
    });
    const half = { ...imported().import!, read: 400 };
    expect(say(activity('importing', 400))).toBe('Reading the list: 400 of 1,288 works.');
    expect(say({ ...activity('failed'), import: half })).toBe('Stopped after 400 of 1,288 works.');
    expect(say(activity('failed'))).toBe('Stopped before all chosen works had arrived.');
    const leaving = { proposals: { ...none, applied: 2, withdrawing: 1 } };
    expect(say({ ...activity('failed'), ...leaving })).toBe(
        'Stopped before all works had been taken back.',
    );
    expect(say({})).toBe('1,288 works were read. 12 entries have no title and are left out.');
    expect(say(activity('creating', 30))).toBe('Adding works: 30 left.');
});

test('a stopped import goes on, and one is discarded only while nothing of it was added', async () => {
    const stopped = imported({
        activity: { state: 'failed', found: null, reason: 'import_stopped' },
        import: { ...imported().import!, read: 400 },
    });
    mockAnswer = ({ path }) => ({ data: path === 'sources' ? list([stopped]) : imported() });
    await show();
    // Nothing that is about files is offered.
    expect(host.textContent).not.toContain('Scan automatically');
    expect(host.textContent).not.toContain('Look up missing details online');
    await press('Carry on: My books');
    expect(asked()[0]).toEqual({ method: 'POST', path: 'sources/list/scan' });

    mockAnswer = ({ path }) => ({ data: path === 'sources' ? list() : { deleted: true } });
    await press('Discard: My books');
    expect(mockConfirm.mock.calls[0]![0].message).toBe(
        'Discard My books? Its 1,288 works leave the review. Nothing in the Library changes.',
    );
    expect(asked()[1]).toEqual({ method: 'DELETE', path: 'sources/list' });
    expect(host.querySelector('#fl-source-list')).toBeNull();
});

test('a discarded import leaves the list even when the list cannot be read again', async () => {
    mockAnswer = () => ({ data: list([imported()]) });
    await show();
    mockAnswer = ({ path }) =>
        path === 'sources'
            ? { status: 503, data: { code: 'source_list_unreadable', message: 'Try again.' } }
            : { data: { deleted: true } };
    await press('Discard: My books');
    expect(host.querySelector('#fl-source-list')).toBeNull();
});

test('an import with works in the Library, or seen by somebody who may not add sources, stays', async () => {
    // One of the three is being taken back, and two more are on their way.
    const added = imported({ proposals: { ...none, applied: 3, withdrawing: 1, accepted: 2 } });
    mockAnswer = () => ({ data: list([added]) });
    await show();
    expect(host.textContent).toContain('3 works were added to the Library.');
    expect(buttons()).not.toContain('Discard: My books');
    await act(async () => root.unmount());
    root = createRoot(host);
    mockAnswer = () => ({ data: list([imported({ proposals: { ...none, accepted: 1 } })]) });
    await show();
    expect(host.textContent).not.toContain('added to the Library');
    expect(buttons()).not.toContain('Discard: My books');
    await act(async () => root.unmount());
    root = createRoot(host);
    mockAnswer = () => ({ data: list([imported()], { can_add: false }) });
    await show();
    expect(buttons()).not.toContain('Discard: My books');
});

test('the details of a work stand in one line, each only where it is known', () => {
    expect(
        detailParts({
            container: 'Journal of Paths',
            volume: '12',
            issue: '3',
            pages: '45-67',
            tags: ['maps', 'walks'],
        }),
    ).toEqual(['In Journal of Paths 12/3, 45-67', 'Tags: maps, walks']);
    expect(
        detailParts({
            series: 'Old Mill Classics',
            series_index: '4',
            publisher: 'Old Mill',
            place: 'York',
            edition: '2nd',
            isbn: '9780000000002',
        }),
    ).toEqual(['Old Mill Classics, 4', 'Old Mill, York', 'Edition: 2nd', 'ISBN 9780000000002']);
    expect(detailParts({ series: null, series_index: '4' })).toEqual([]);
    expect(detailParts({ pages: 'xii, 310' })).toEqual(['Pages: xii, 310']);
});

test('people besides the author are named with what they did', () => {
    const translator = { name: 'Jane Roe', role: 'translator' } as const;
    const editor = { name: 'Ann Poe', role: 'editor' } as const;
    const other = { name: 'Bo Doe', role: 'contributor' } as const;
    expect(otherCredits({ authors: ['John Doe'], contributors: [translator, other] })).toEqual([
        'Translated by Jane Roe',
        'With Bo Doe',
    ]);
    // The credit line names the first of them when there is no author.
    expect(otherCredits({ authors: [], contributors: [translator, editor] })).toEqual([
        'Translated by Jane Roe',
    ]);
    expect(detailParts({ credits: ['Translated by Jane Roe'], isbn: '9780000000002' })).toEqual([
        'Translated by Jane Roe',
        'ISBN 9780000000002',
    ]);
});
