import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { MemoryRouter, useLocation, useNavigate } from 'react-router-dom';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import SourcesManager from '../SourcesManager';
import { createProposalsClient, type Proposal } from '../sources/proposalsClient';
import { doneSentence, filterLabel, isDraft } from '../sources/proposalWords';
import { placeParams, readPlace } from '../sources/reviewPlace';

interface Call {
    method: string;
    path: string;
    data?: any;
}

const SOURCE = '11111111-1111-4111-8111-111111111111';
// The first test loads the whole screen, which takes a while on a busy machine.
jest.setTimeout(30_000);

const mockSettings: Record<string, unknown> = {
    rest_url: 'https://library.test/wp-json/fl/v1/',
    rest_nonce: 'nonce',
    catalogue_visibility: 'members_only',
};
const mockConfirm = jest.fn<(options: unknown) => Promise<boolean>>();
const mockCalls: Call[] = [];
type Answer = { status?: number; data: unknown };
let mockAnswer: (call: Call) => Answer | Promise<Answer>;

jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../contexts/NotificationsContext', () => {
    const value = { notify: () => undefined, confirm: (options: unknown) => mockConfirm(options) };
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

const copy = <T,>(value: T): T => JSON.parse(JSON.stringify(value));
const uuid = (number: number) => `${String(number).padStart(8, '0')}-0000-4000-8000-000000000000`;
const ALLOWED_FORMATS = ['epub', 'pdf', 'mp3', 'm4b'];
const inOtherFormat = (each: Proposal) =>
    ['new_work', 'new_version'].includes(each.kind) &&
    each.files.length > 0 &&
    each.files.every((file) => !ALLOWED_FORMATS.includes(file.format));
const work = (number: number, changes: Partial<Proposal> = {}): Proposal => ({
    id: uuid(number),
    revision: 1,
    state: 'open',
    kind: 'new_work',
    source: { id: SOURCE, label: 'Books' },
    folder: 'Science fiction',
    title: `Work ${number}`,
    title_from_file_name: false,
    looked_up: [],
    file_title: `Work ${number}`,
    imported: false,
    publisher: null,
    place: null,
    edition: null,
    series: null,
    series_index: null,
    container: null,
    volume: null,
    issue: null,
    pages: null,
    authors: [],
    contributors: [],
    tags: [],
    published: null,
    language: null,
    isbn: null,
    doi: null,
    item_type: null,
    edited: [],
    checked: null,
    files: [{ name: `work-${number}.epub`, format: 'epub', size_bytes: 1_240_000, problem: null }],
    cover: false,
    needs_check: false,
    ignored: false,
    matches: [],
    version_of: null,
    copy_of: null,
    draft: null,
    returned: null,
    ...changes,
});

/** A server in small: it keeps the works, and takes a decision only about what it holds. */
class Server {
    works: Proposal[];
    /** How many works one request about "all of them" gets through. */
    pace = 200;
    /** Whether the works come from a list of books in a file. */
    list = false;
    owner: { id: number; name: string } | null = null;
    constructor(works: Proposal[]) {
        this.works = works;
    }
    private undone = 0;
    /** How many works a publication reaches only once they have been added. */
    waiting = 0;
    /** Whether taking a check back fails after its first request. */
    stuck = false;
    /** What one request about taking a check back gets through. */
    private checks(method: string): { status?: number; data: unknown } {
        const standing = this.works.filter((each) => each.checked);
        if (method === 'GET') {
            const counts = {
                checked: 9,
                changed: 3,
                unsure: 1,
                waiting: 0,
                to_undo: standing.length,
            };
            const state = standing.length && !this.undone ? 'done' : 'undone';
            const run = {
                run: uuid(900),
                date: '2026-12-27T08:00:00Z',
                by: 'Ada',
                source: null,
                counts,
            };
            return { data: { runs: [{ ...run, state }] } };
        }
        if (this.stuck && this.undone)
            return { status: 503, data: { code: 'unavailable', message: 'Not just now.' } };
        const now = standing.slice(0, 2);
        for (const each of now) each.checked = null;
        this.undone += now.length;
        const more = standing.length > now.length;
        const left = standing.length - now.length;
        const done = { undone: this.undone, left_added: 1, left_as_edited: 0 };
        return { data: { ...done, to_undo: left, more } };
    }
    private under(filter: string, search: string) {
        const words = search.toLowerCase().split(' ').filter(Boolean);
        return this.works.filter((each) => {
            const open = each.state === 'open';
            const kinds: Record<string, boolean> = {
                to_review:
                    open && ['new_work', 'new_version'].includes(each.kind) && !inOtherFormat(each),
                other_format: open && inOtherFormat(each),
                in_library: open && each.kind === 'known_work',
                copies: open && each.kind === 'duplicate_file',
                check: open && each.needs_check,
                by_agent: open && each.checked !== null,
                skipped: each.state === 'deferred',
                added: each.draft !== null,
                drafts: each.draft !== null && isDraft(each),
            };
            return kinds[filter] && words.every((word) => each.title.toLowerCase().includes(word));
        });
    }
    private decide(action: string, each: Proposal) {
        each.revision += 1;
        if (action === 'accept' || action === 'attach') {
            Object.assign(each, {
                state: 'accepted',
                draft: { state: 'creating', item: null, attached: false },
            });
            return;
        }
        if (action === 'take_back') {
            each.draft = { state: 'taking_back', item: null, attached: false };
            return;
        }
        each.state = action === 'restore' ? 'open' : 'deferred';
        each.ignored = action === 'ignore';
    }
    answer = ({ method, path, data }: Call): { status?: number; data: unknown } => {
        if (path === 'sources') return { data: sourcesAnswer(this) };
        if (path.startsWith('source-checks')) return this.checks(method);
        if (method === 'GET') {
            const query = new URLSearchParams(path.split('?')[1]);
            const search = query.get('search') ?? '';
            const found = this.under(query.get('filter')!, search);
            const start = (Number(query.get('page')) - 1) * 50;
            const names =
                'to_review other_format in_library copies check by_agent skipped drafts added'.split(
                    ' ',
                );
            return {
                data: {
                    total: found.length,
                    rows: copy(found.slice(start, start + 50)),
                    counts: Object.fromEntries(
                        names.map((name) => [name, this.under(name, search).length]),
                    ),
                    adding: this.works.filter((each) => each.draft?.state === 'creating').length,
                    up_to_id: String(this.works.length),
                },
            };
        }
        if (path === 'source-proposals/decide') {
            if (data.all) {
                const last = Number(data.all.up_to_id);
                const all = this.under(data.all.filter, data.all.search).filter(
                    (each) => this.works.indexOf(each) < last,
                );
                const now = all.slice(0, this.pace);
                now.forEach((each) => this.decide(data.action, each));
                return {
                    data: {
                        done: now.length,
                        changed_count: 0,
                        more: all.length > now.length,
                        waiting: this.waiting,
                    },
                };
            }
            const taken = data.rows.filter(({ id, revision }: Proposal) =>
                this.works.some((each) => each.id === id && each.revision === revision),
            );
            taken.forEach(({ id }: Proposal) =>
                this.decide(
                    data.action,
                    this.works.find((each) => each.id === id)!,
                ),
            );
            const changed = data.rows.length - taken.length;
            return {
                data: { done: taken.length, changed_count: changed, more: false, waiting: 0 },
            };
        }
        const row = this.works.find((each) => path.includes(each.id));
        if (row && path.endsWith(row.id)) {
            if (data.revision !== row.revision)
                return { status: 409, data: { code: 'changed', message: 'It has changed.' } };
            const edits = Object.entries(data.edits).filter(([, value]) => value !== null);
            Object.assign(row, Object.fromEntries(edits), {
                revision: row.revision + 1,
                edited: edits.map(([name]) => name),
                checked: null,
            });
            return { data: { rows: [copy(row)] } };
        }
        return { data: { rows: [] } };
    };
}

const sourcesAnswer = (server: Server) => ({
    setup: 'ready',
    can_add: true,
    roots: [{ alias: 'books', ready: true }],
    refused: [],
    connect: { ready: true, reason: null },
    sources: [
        {
            source_id: SOURCE,
            label: 'Books',
            owner: server.owner,
            kind: 'local_mount',
            place: { alias: 'books', folder: null },
            enabled: true,
            reachable: true,
            answer: 'ready',
            service: null,
            activity: { state: 'idle', found: null, reason: null },
            last_scan: { finished_at: '2026-12-22T06:15:00Z', files: 3, problems: 0 },
            files: { waiting: 0, analysed: 3, unsupported: 0, failed: 0 },
            proposals: {
                new_work: server.works.filter((each) => each.state === 'open').length,
                known_work: 0,
                new_version: 0,
                duplicate_file: 0,
                other_format: server.works.filter(
                    (each) => each.state === 'open' && inOtherFormat(each),
                ).length,
                deferred: server.works.filter((each) => each.state === 'deferred').length,
                accepted: 0,
                applied: 0,
                folders_waiting: 0,
            },
            links: { gone: 0, changed: 0, unseen: 0 },
            import: server.list
                ? { name: 'books.csv', format: 'csv', records: 2, read: 2, left_out: 0 }
                : null,
        },
    ],
});

const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
let host: HTMLDivElement;
let root: Root;
let address = '';
let goTo: (to: string) => void;

function Address() {
    const { search } = useLocation();
    address = search;
    goTo = useNavigate();
    return null;
}
const settle = () =>
    act(async () => {
        for (let turn = 0; turn < 12; turn += 1) await Promise.resolve();
        // The focus moves in the next frame.
        await new Promise((resolve) => requestAnimationFrame(resolve));
    });
const show = async (server: Server, search = `&review=${SOURCE}`) => {
    mockAnswer = server.answer;
    await act(async () =>
        root.render(
            <MemoryRouter initialEntries={[`/manage?tab=sources${search}`]}>
                <SourcesManager />
                <Address />
            </MemoryRouter>,
        ),
    );
    await settle();
};
const named = (each: Element) => (each.getAttribute('aria-label') ?? each.textContent)?.trim();
const control = <T extends HTMLElement>(selector: string, name: string): T => {
    const found = [...host.querySelectorAll<T>(selector)].find((each) => named(each) === name);
    if (!found) throw new Error(`No ${selector} "${name}" in: ${host.textContent}`);
    return found;
};
const press = async (name: string, selector = 'button') => {
    await act(async () => control(selector, name).click());
    await settle();
};
const tick = async (id: string) => {
    await act(async () => host.querySelector<HTMLInputElement>(`#${id}`)!.click());
};
const type = async (field: HTMLInputElement | HTMLTextAreaElement, value: string) => {
    const owner =
        field instanceof HTMLTextAreaElement
            ? HTMLTextAreaElement.prototype
            : HTMLInputElement.prototype;
    await act(async () => {
        Object.getOwnPropertyDescriptor(owner, 'value')!.set!.call(field, value);
        field.dispatchEvent(new Event('input', { bubbles: true }));
    });
};
const titles = () => [...host.querySelectorAll('li h3')].map((each) => each.textContent);
const said = () => host.querySelector('p[role="status"]')?.textContent;
const sent = () => mockCalls.filter(({ method }) => method === 'POST');

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
    mockCalls.length = 0;
    mockConfirm.mockReset().mockResolvedValue(true);
});
afterEach(async () => {
    await act(async () => root.unmount());
    host.remove();
});

test('the address keeps what is shown, and nothing malformed gets in', () => {
    const place = { source: SOURCE, filter: 'copies' as const, q: 'le guin', page: 3 };
    const params = placeParams(new URLSearchParams('tab=sources&page=9'), place);
    expect(params.toString()).toBe(`tab=sources&review=${SOURCE}&filter=copies&q=le+guin&page=3`);
    expect(readPlace(params)).toEqual(place);
    expect(placeParams(params, null).toString()).toBe('tab=sources');
    expect(readPlace(new URLSearchParams('review=../x'))).toBeNull();
    expect(readPlace(new URLSearchParams(`review=${SOURCE}&filter=all&page=-1`))).toEqual({
        source: SOURCE,
        filter: 'to_review',
        q: '',
        page: 1,
    });
});

test('a row tells what is known and what to be careful about', async () => {
    const server = new Server([
        work(1, {
            title: 'The Dispossessed',
            authors: ['Ursula K. Le Guin'],
            published: '1974',
            language: 'en',
            isbn: '9780061054884',
            files: [
                { name: 'a.epub', format: 'epub', size_bytes: 1_240_000, problem: null },
                { name: 'a.pdf', format: 'pdf', size_bytes: 8_400_000, problem: 'encrypted' },
            ],
            matches: [
                { item_id: 7, title: 'The Dispossessed', url: '/item/7', reason: 'isbn' },
                { hidden: true, reason: 'title' },
            ],
        }),
        work(2, { title_from_file_name: true, looked_up: ['published', 'language'] }),
        work(3, { copy_of: { name: 'b.epub', folder: 'Old', source: 'Disk' } }),
        work(4, { copy_of: { item: { hidden: true } }, version_of: { hidden: true } }),
        work(5, { folder: null, copy_of: { name: 'b.epub', folder: null } }),
    ]);
    await show(server);
    const [first, second, third, fourth, fifth] = [...host.querySelectorAll('li')].map(
        (each) => each.textContent,
    );
    expect(first).toContain('Ursula K. Le Guin, 1974, English');
    expect(first).toContain('ISBN 9780061054884');
    expect(first).toMatch(/EPUB 1\.2 MB and PDF 8\.4 MB in Science fiction/);
    expect(first).toContain('Perhaps in the Library, same ISBN: The Dispossessed');
    expect(first).toContain('Something in the Library has this title: an item you may not open');
    expect(first).toContain('The PDF could not be read in full');
    expect(first).not.toContain('No author found');
    expect(second).toContain('No author found');
    expect(second).toContain('Title taken from the file name');
    expect(second).toContain('Looked up online: year, language');
    expect(first).not.toContain('Looked up online');
    expect(third).toContain('The same file as b.epub in Disk/Old');
    expect(fourth).toContain('The same file belongs to an item you may not open');
    expect(fifth).toContain('EPUB 1.2 MB in Books');
    expect(fifth).toContain('The same file as b.epub in Books');
    expect(host.querySelector('a[href="/item/7"]')?.getAttribute('target')).toBe('_blank');
});

test('a work from a list shows its details, and nothing about files', async () => {
    const listed = { imported: true, files: [], folder: '', file_title: 'As it was written' };
    const server = new Server([
        work(1, {
            ...listed,
            isbn: '9780000000002',
            publisher: 'Old Mill',
            place: 'York',
            series: 'Old Mill Classics',
            series_index: '4',
            edited: ['authors'],
        }),
        work(2, listed),
    ]);
    server.list = true;
    await show(server);
    const row = host.querySelector('ul li')!.textContent;
    expect(row).toContain('ISBN 9780000000002');
    expect(row).toContain('Old Mill, York');
    expect(row).toContain('Old Mill Classics, 4');
    expect(row!.match(/ISBN/g)).toHaveLength(1);
    expect(host.textContent).not.toContain('Copies');

    await tick('fl-tick-page');
    const offered = [...host.querySelectorAll('[role="region"] button')].map(named);
    expect(offered).toEqual(['Add as drafts', 'Add to the catalogue', 'Skip', 'Clear']);
    await press('Edit: Work 1');
    expect(host.textContent).not.toContain('Use the file name');
    expect(host.textContent).toContain('Go back to what the list says');
});

test('in a library of one’s own, going straight into the catalogue comes first', async () => {
    mockSettings.own_use = true;
    try {
        await show(new Server([work(1, {}), work(2, {})]));
        const all = [...host.querySelectorAll('button')].map(named);
        expect(all.indexOf('Add all 2 to the catalogue')).toBeGreaterThan(-1);
        expect(all.indexOf('Add all 2 to the catalogue')).toBeLessThan(
            all.indexOf('Add all 2 as drafts'),
        );
        await tick('fl-tick-page');
        const offered = [...host.querySelectorAll('[role="region"] button')].map(named);
        expect(offered.slice(0, 2)).toEqual(['Add to the catalogue', 'Add as drafts']);
    } finally {
        delete mockSettings.own_use;
    }
});

test('books of one person are said to become theirs, and need nobody to look them over', async () => {
    const server = new Server([work(1, {}), work(2, {})]);
    server.owner = { id: 7, name: 'Ben' };
    await show(server);
    const theirs = 'They become private books of Ben.';
    expect(host.textContent).toContain(theirs);
    const all = [...host.querySelectorAll('button')].map(named);
    expect(all.indexOf('Add all 2 to the catalogue')).toBeLessThan(
        all.indexOf('Add all 2 as drafts'),
    );
    mockConfirm.mockResolvedValue(false);
    for (const [name, asked] of [
        ['Add all 2 as drafts', 'Add 2 works as drafts? You can take them back.'],
        ['Add all 2 to the catalogue', 'Add 2 works to the catalogue?'],
    ] as const) {
        await press(name);
        const { message } = mockConfirm.mock.lastCall![0] as { message: string };
        expect(message).toContain(asked);
        expect(message).toContain(theirs);
        expect(message).not.toMatch(/look after the Library|Everybody/);
    }
});

test('works in another format have their own filter and stay out of to review', async () => {
    const comic = (name: string) => ({ name, format: 'cbz', size_bytes: 1000, problem: null });
    const server = new Server([
        work(1, { title: 'Only a comic', files: [comic('only.cbz')] }),
        work(2, {
            title: 'Mixed Book',
            files: [
                comic('mixed.cbz'),
                { name: 'mixed.pdf', format: 'pdf', size_bytes: 1000, problem: null },
            ],
        }),
        work(3),
        work(4),
        work(5, { title: 'Known comic', kind: 'known_work', files: [comic('known.cbz')] }),
    ]);
    await show(server);
    expect(titles()).toEqual(['Mixed Book', 'Work 3', 'Work 4']);
    expect(control('button', 'To review 3')).toBeTruthy();
    expect(control('button', 'In another format 1')).toBeTruthy();
    await press('In another format 1');
    expect(address).toContain('filter=other_format');
    expect(titles()).toEqual(['Only a comic']);
    await press('To review 3');
    await press('Add all 3 as drafts');
    expect(server.works.find((each) => each.id === uuid(1))?.state).toBe('open');
    expect(server.works.find((each) => each.id === uuid(2))?.state).toBe('accepted');
    await press('In another format 1');
    expect(titles()).toEqual(['Only a comic']);
});

test('the filter for another format shows only when it has works or is chosen', async () => {
    const server = new Server([work(1)]);
    await show(server);
    expect(
        [...host.querySelectorAll('button')]
            .map(named)
            .some((name) => name.startsWith('In another format')),
    ).toBe(false);
    await act(async () => goTo(`/manage?tab=sources&review=${SOURCE}&filter=other_format`));
    await settle();
    expect(control('button', 'In another format 0')).toBeTruthy();
    expect(host.textContent).toContain('Nothing here.');
});

test('the review filter names another format', () => {
    expect(filterLabel('other_format')).toBe('In another format');
    expect(readPlace(new URLSearchParams(`review=${SOURCE}&filter=other_format`))?.filter).toBe(
        'other_format',
    );
});

test('the credit names the authors, else the editors or translators, and the others follow', async () => {
    const editor = (name: string) => ({ name, role: 'editor' as const });
    const translator = { name: 'Tom Turner', role: 'translator' as const };
    await show(
        new Server([
            work(1, { contributors: [translator, editor('Eda Editor'), editor('Ed Two')] }),
            work(2, { contributors: [translator], tags: ['Peace', 'War'], publisher: 'Old Mill' }),
            work(3, { contributors: [{ name: 'Ilo Draws', role: 'contributor' }] }),
            work(4, { authors: ['A. Writer'], contributors: [editor('Eda Editor')] }),
        ]),
    );
    const [first, second, third, fourth] = [...host.querySelectorAll('li')].map(
        (each) => each.textContent,
    );
    expect(first).toContain('Edited by Eda Editor and Ed Two');
    expect(first).toContain('Translated by Tom Turner');
    expect(first).not.toContain('No author found');
    expect(second).toContain('Translated by Tom Turner');
    expect(second).toContain('Tags: Peace, War');
    expect(second).not.toContain('Old Mill');
    expect(second).toContain('No author found');
    expect(third).toContain('Ilo Draws');
    expect(fourth).toContain('A. Writer');
    expect(fourth).toContain('Edited by Eda Editor');
});

test('a cover lies over the drawn one, which stays when the image fails', async () => {
    await show(new Server([work(1, { cover: true, revision: 4 }), work(2)]));
    const [covered, bare] = [...host.querySelectorAll('li')];
    const image = covered!.querySelector('img')!;
    expect(image.getAttribute('src')).toBe(
        `${mockSettings.rest_url}source-proposals/${uuid(1)}/cover?revision=4&_wpnonce=nonce`,
    );
    expect(['alt', 'loading', 'decoding'].map((name) => image.getAttribute(name))).toEqual([
        '',
        'lazy',
        'async',
    ]);
    expect(covered!.querySelector('.fl-faux-cover')).not.toBeNull();
    expect(bare!.querySelector('img')).toBeNull();
    await act(async () => void image.dispatchEvent(new Event('error')));
    expect(covered!.querySelector('img')).toBeNull();
    expect(covered!.querySelector('.fl-faux-cover')).not.toBeNull();
});

test('a cover address joins a REST address that already has a query', () => {
    const client = createProposalsClient({
        rest_url: 'https://library.test/?rest_route=/fl/v1/&site=7',
        rest_nonce: 'a b',
    });
    const cover = new URL(client.coverUrl(work(1)));
    expect(Object.fromEntries(cover.searchParams)).toEqual({
        rest_route: `/fl/v1/source-proposals/${uuid(1)}/cover`,
        site: '7',
        revision: '1',
        _wpnonce: 'a b',
    });
});

test('from the sources to the works and back', async () => {
    await show(new Server([work(1), work(2)]), '');
    await press('Review: Books', 'a');
    expect(titles()).toEqual(['Work 1', 'Work 2']);
    expect(address).toContain(`review=${SOURCE}`);
    expect(host.ownerDocument.activeElement?.textContent).toBe('Books');
    await press('All sources', 'a');
    expect(address).toBe('?tab=sources');
    expect(host.textContent).toContain('Add a folder');
    expect(host.ownerDocument.activeElement?.tagName).toBe('H3');
    expect(host.ownerDocument.activeElement?.textContent).toBe('Books');
});

test('filters and the search go into the address and to the server', async () => {
    const server = new Server([work(1), work(2, { kind: 'known_work' }), work(12)]);
    await show(server);
    await press('Perhaps in the Library 1');
    expect(titles()).toEqual(['Work 2']);
    expect(address).toContain('filter=in_library');
    await press('To review 2');
    await type(control('input', 'Search titles, authors and files'), 'work 12');
    await press('Search');
    expect(titles()).toEqual(['Work 12']);
    expect(address).toContain('q=work+12');
    await type(control('input', 'Search titles, authors and files'), 'nothing');
    await press('Search');
    expect(host.textContent).toContain('Nothing here matches your search.');
});

test('ticked works are skipped, one that changed is left, and the message has the focus', async () => {
    const server = new Server([work(1), work(2), work(3)]);
    await show(server);
    await tick(`fl-tick-${uuid(1)}`);
    await tick(`fl-tick-${uuid(3)}`);
    expect(host.textContent).toContain('2 selected');
    server.works[2]!.revision = 5;
    await press('Skip');
    expect(sent()[0]?.data).toEqual({
        action: 'skip',
        rows: [
            { id: uuid(1), revision: 1 },
            { id: uuid(3), revision: 1 },
        ],
    });
    expect(said()).toBe('1 work skipped. 1 had changed in the meantime and was left as it is.');
    expect(host.ownerDocument.activeElement?.textContent).toBe(said());
    expect(titles()).toEqual(['Work 2', 'Work 3']);
    expect(host.textContent).not.toContain('selected');
});

test('all of them are decided in as many requests as it takes, without what came later', async () => {
    const server = new Server(Array.from({ length: 512 }, (_each, index) => work(index + 1)));
    await show(server);
    expect(host.textContent).not.toContain('Select all 512');
    await tick('fl-tick-page');
    await press('Select all 512 in this list');
    expect(host.textContent).toContain('512 selected');
    server.works.push(work(513));
    await press('Always ignore');
    expect(sent()).toHaveLength(3);
    expect(sent()[0]?.data).toEqual({
        action: 'ignore',
        all: { source: SOURCE, filter: 'to_review', search: '', up_to_id: '512' },
    });
    expect(said()).toBe('512 works will be ignored from now on.');
    expect(titles()).toEqual(['Work 513']);
});

test('everything that was found can be added with one button, after a question', async () => {
    const server = new Server(Array.from({ length: 512 }, (_each, index) => work(index + 1)));
    await show(server);
    mockConfirm.mockResolvedValueOnce(false);
    await press('Add all 512 as drafts');
    expect(sent()).toHaveLength(0);
    mockConfirm.mockResolvedValueOnce(true);
    await press('Add all 512 as drafts');
    expect(mockConfirm).toHaveBeenLastCalledWith(
        expect.objectContaining({ message: expect.stringContaining('Add 512 works as drafts?') }),
    );
    expect(sent()[0]?.data).toEqual({
        action: 'accept',
        all: { source: SOURCE, filter: 'to_review', search: '', up_to_id: '512' },
    });
});

test('everything that was found can go straight into the catalogue', async () => {
    const server = new Server(Array.from({ length: 512 }, (_each, index) => work(index + 1)));
    await show(server);
    await press('Add all 512 to the catalogue');
    expect(mockConfirm).toHaveBeenLastCalledWith(
        expect.objectContaining({
            message: expect.stringContaining(
                'Add 512 works to the catalogue? They are then in the catalogue, for everybody',
            ),
        }),
    );
    expect(sent()[0]?.data).toEqual({
        action: 'accept',
        publish: true,
        all: { source: SOURCE, filter: 'to_review', search: '', up_to_id: '512' },
    });
    expect(said()).toBe('512 works are being added to the catalogue.');
    expect(host.textContent).toContain(
        '512 works are still on their way. You can leave this page.',
    );
});

test('every draft can be published with one button, also those still to come', async () => {
    const server = new Server([
        ...Array.from({ length: 58 }, (_each, index) =>
            work(index + 1, { state: 'applied', draft: made(index + 1) }),
        ),
        work(59, { state: 'applied', draft: made(59, { status: 'publish' }) }),
        work(60, {
            state: 'accepted',
            draft: { state: 'creating', item: null, attached: false },
        }),
    ]);
    server.waiting = 1;
    await show(server, `&review=${SOURCE}&filter=added`);
    expect(control('button', 'Drafts 59')).toBeTruthy();
    await press('Publish all 59 drafts');
    expect(mockConfirm).toHaveBeenLastCalledWith(
        expect.objectContaining({
            message:
                'Publish 59 works? They are then in the catalogue, for everybody with an account here.',
        }),
    );
    expect(sent()[0]?.data).toMatchObject({ action: 'publish', all: { filter: 'added' } });
    expect(said()).toContain('1 work follows as soon as it is added.');
});

test('without a draft nothing speaks of drafts', async () => {
    await show(
        new Server([work(1, { state: 'applied', draft: made(1, { status: 'publish' }) })]),
        `&review=${SOURCE}&filter=added`,
    );
    expect(host.textContent).not.toMatch(/Drafts|Publish all/);
});

test('the button for all of them steps back while single works are chosen', async () => {
    await show(new Server([work(1), work(2)]));
    expect(host.textContent).toContain('Add all 2 as drafts');
    await tick('fl-tick-page');
    expect(host.textContent).not.toContain('Add all 2 as drafts');
});

test('what was done before a request failed is told with the failure', async () => {
    const server = new Server(Array.from({ length: 512 }, (_each, index) => work(index + 1)));
    await show(server);
    await tick('fl-tick-page');
    await press('Select all 512 in this list');
    const usual = server.answer;
    mockAnswer = (call) =>
        call.path.endsWith('decide') && sent().length > 1
            ? { status: 503, data: { code: 'source_transient_failure', message: 'Not now.' } }
            : usual(call);
    await press('Skip');
    expect(sent()).toHaveLength(2);
    expect(said()).toBe('200 works skipped. Not now.');
    expect(host.textContent).toContain('To review 312');
});

test('a server that takes nothing is not asked for ever', async () => {
    const server = new Server(Array.from({ length: 60 }, (_each, index) => work(index + 1)));
    await show(server);
    await tick('fl-tick-page');
    await press('Select all 60 in this list');
    const usual = server.answer;
    mockAnswer = (call) =>
        call.path.endsWith('decide')
            ? { data: { done: 0, changed_count: 60, more: true, waiting: 0 } }
            : usual(call);
    await press('Skip');
    expect(sent()).toHaveLength(1);
    expect(said()).toBe('60 had changed in the meantime and were left as they are.');
});

test('skipped works are put back, and an emptied last page leads to the one before', async () => {
    const server = new Server(
        Array.from({ length: 51 }, (_each, index) =>
            work(index + 1, { state: 'deferred', ignored: index === 50 }),
        ),
    );
    await show(server, `&review=${SOURCE}&filter=skipped&page=2`);
    expect(titles()).toEqual(['Work 51']);
    expect(host.textContent).toContain('Always ignored');
    expect([...host.querySelectorAll('button')].map(named)).not.toContain('Edit: Work 51');
    await tick(`fl-tick-${uuid(51)}`);
    await press('Put back');
    expect(sent()[0]?.data.action).toBe('restore');
    expect(address).not.toContain('page=2');
    expect(titles()).toHaveLength(50);
    expect(said()).toBe('1 work put back.');
    await press('Copies 0');
    expect(said()).toBe('');
});

test('a far page is not judged by the list that was shown before it', async () => {
    const works = Array.from({ length: 120 }, (_each, index) => work(index + 1));
    const server = new Server([...works, work(200, { kind: 'duplicate_file' })]);
    await show(server, `&review=${SOURCE}&filter=copies`);
    expect(titles()).toEqual(['Work 200']);
    await act(async () => goTo(`/manage?tab=sources&review=${SOURCE}&page=3`));
    await settle();
    expect(address).toContain('page=3');
    expect(titles()).toHaveLength(20);
});

test('a turned page starts at its heading, a filter leaves the focus where it was', async () => {
    const works = Array.from({ length: 60 }, (_each, index) => work(index + 1));
    await show(new Server([...works, work(200, { kind: 'duplicate_file' })]));
    const heading = host.querySelector('#fl-review-works');
    const next = [...host.querySelectorAll('a')].find((link) => link.textContent === 'Next')!;
    await act(async () => next.click());
    await settle();
    expect(address).toContain('page=2');
    expect(host.ownerDocument.activeElement).toBe(heading);
    const chip = [...host.querySelectorAll('button')].find((each) =>
        each.textContent?.startsWith('Copies'),
    )!;
    chip.focus();
    await act(async () => chip.click());
    await settle();
    expect(titles()).toEqual(['Work 200']);
    expect(host.ownerDocument.activeElement).toBe(chip);
});

test('works of one folder can be put together, works of two cannot', async () => {
    await show(new Server([work(1), work(2), work(3, { folder: 'Other' })]));
    await tick(`fl-tick-${uuid(1)}`);
    expect(host.textContent).not.toContain('Put together');
    await tick(`fl-tick-${uuid(3)}`);
    expect(host.textContent).not.toContain('Put together');
    await tick(`fl-tick-${uuid(3)}`);
    await tick(`fl-tick-${uuid(2)}`);
    await press('Put together');
    expect(sent()[0]).toEqual({
        method: 'POST',
        path: 'source-proposals/merge',
        data: {
            rows: [
                { id: uuid(1), revision: 1 },
                { id: uuid(2), revision: 1 },
            ],
        },
    });
});

test('a recording of many files is told in short', async () => {
    const part = (number: number, seconds: number | null = 1200) => ({
        name: `${number}.mp3`,
        format: 'mp3',
        size_bytes: 9_000_000,
        problem: seconds ? null : 'invalid_file',
        seconds,
    });
    const parts = Array.from({ length: 44 }, (_, index) => part(index));
    await show(
        new Server([
            work(1, {
                title: 'The Long Walk',
                authors: ['Ann Author'],
                contributors: [{ name: 'Rita Reader', role: 'narrator' }],
                item_type: 'audiobook',
                files: [
                    { ...work(1).files[0]!, name: 'a.epub' },
                    ...parts,
                    ...[90, 91, 92, 93].map((number) => part(number, null)),
                ],
            }),
            work(2, { files: [{ ...part(1, 43_500), format: 'm4b', size_bytes: 320_000_000 }] }),
            work(3, { files: [part(1, null)] }),
        ]),
    );
    const [first, second, third] = [...host.querySelectorAll('li')].map((each) => each.textContent);
    expect(first).toContain('EPUB 1.2 MB and 44 MP3 files (14 h 40 min) in Science fiction');
    expect(first).toContain('Read by Rita Reader');
    expect(first).toContain('the Library cannot play them: 90.mp3, 91.mp3, 92.mp3 …');
    expect(first).not.toContain('could not be read in full');
    expect(second).toContain('M4B 320 MB (12 h 5 min)');
    expect(third).toContain('MP3 9 MB in');
    await act(async () => {
        host.querySelector<HTMLButtonElement>(`#fl-edit-${uuid(1)}`)?.click();
    });
    const names = host.querySelector('details');
    expect(names?.querySelector('summary')?.textContent).toBe(
        'EPUB 1.2 MB, 44 MP3 files (14 h 40 min)',
    );
    expect(names?.querySelectorAll('summary ~ span')).toHaveLength(49);
});

test('a new version of an item is neither put together nor separated', async () => {
    const files = ['epub', 'pdf'].map((format) => ({ ...work(1).files[0]!, format }));
    await show(new Server([work(1, { files }), work(2, { files, kind: 'new_version' })]));
    expect(titles()).toEqual(['Work 1', 'Work 2']);
    expect(host.textContent?.match(/Separate the files/g)).toHaveLength(1);
    await tick(`fl-tick-${uuid(1)}`);
    await tick(`fl-tick-${uuid(2)}`);
    expect(host.textContent).toContain('2 selected');
    expect(host.textContent).not.toContain('Put together');
});

test('a correction answers the row as it was when it was opened', async () => {
    const server = new Server([work(1, { authors: ['A. Writer'] }), work(2)]);
    await show(server);
    const usual = server.answer;
    let release = () => {};
    mockAnswer = (call) => {
        if (call.method !== 'GET') return usual(call);
        const late = new Promise<void>((resolve) => (release = resolve));
        return late.then(() => usual(call));
    };
    await tick(`fl-tick-${uuid(2)}`);
    await press('Skip');
    // The list is still being read again when the editor opens, and brings a changed row.
    await press('Edit: Work 1');
    Object.assign(server.works[0]!, { authors: ['Somebody Else'], revision: 2 });
    await act(async () => release());
    await settle();
    await type(host.querySelector<HTMLInputElement>(`#fl-work-${uuid(1)}-title`)!, 'Better');
    await press('Save');
    expect(sent()[1]?.data).toEqual({ revision: 1, edits: { title: 'Better' } });
    expect(host.querySelector('[role="alert"]')?.textContent).toBe('It has changed.');
});

test('a correction that was saved but cannot be shown closes the editor and says so', async () => {
    const server = new Server([work(1)]);
    await show(server);
    const usual = server.answer;
    mockAnswer = (call) => {
        const answer = usual(call);
        return call.method === 'POST'
            ? { status: 503, data: { code: 'source_saved_not_read', message: 'It is saved.' } }
            : answer;
    };
    await press('Edit: Work 1');
    await type(host.querySelector<HTMLInputElement>('form.grid input')!, 'Better');
    await press('Save');
    expect(titles()).toEqual(['Better']);
    expect(said()).toBe('It is saved.');
    expect(host.querySelector('form.grid')).toBeNull();
});

test('an edit sends only what changed, and focus returns to the row', async () => {
    const server = new Server([
        work(1, { authors: ['A. Writer'], isbn: '9780061054884', file_title: 'work-1' }),
    ]);
    await show(server);
    await press('Edit: Work 1');
    const field = (name: string) =>
        host.querySelector<HTMLInputElement>(`#fl-work-${uuid(1)}-${name}`)!;
    expect(host.ownerDocument.activeElement).toBe(field('title'));
    await press('Use the file name: work-1');
    expect(field('title').value).toBe('work-1');
    await type(field('authors'), 'A. Writer\n  B. Other \n\n');
    await type(field('isbn'), '');
    await press('Save');
    expect(sent()[0]?.data).toEqual({
        revision: 1,
        edits: { title: 'work-1', authors: ['A. Writer', 'B. Other'], isbn: '' },
    });
    expect(titles()).toEqual(['work-1']);
    expect(host.textContent).toContain('A. Writer and B. Other');
    expect(named(host.ownerDocument.activeElement!)).toBe('Edit: work-1');

    await press('Edit: work-1');
    await press('Go back to what the files say');
    expect(sent()[1]?.data.edits).toEqual({ title: null, authors: null, isbn: null });
});

test('a refused edit keeps what was typed and says why', async () => {
    const server = new Server([work(1)]);
    await show(server);
    await press('Edit: Work 1');
    server.works[0]!.revision = 4;
    const title = host.querySelector<HTMLInputElement>('form.grid input')!;
    await type(title, 'Better');
    await press('Save');
    expect(host.querySelector('[role="alert"]')?.textContent).toBe('It has changed.');
    expect(host.querySelector<HTMLInputElement>('form.grid input')!.value).toBe('Better');
});

test('unsaved corrections are left only after a yes', async () => {
    await show(new Server([work(1), work(2)]));
    await press('Edit: Work 1');
    await press('Cancel');
    expect(mockConfirm).not.toHaveBeenCalled();
    await press('Edit: Work 1');
    await type(host.querySelector<HTMLInputElement>('form.grid input')!, 'Better');
    mockConfirm.mockResolvedValueOnce(false);
    await press('Copies 0');
    expect(address).not.toContain('copies');
    expect(host.querySelector('form.grid')).not.toBeNull();
    await act(async () => {
        host.querySelector('form.grid input')!.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
        );
    });
    await settle();
    expect(mockConfirm).toHaveBeenCalledTimes(2);
    expect(host.querySelector('form.grid')).toBeNull();
});

test('a decision asks first when a work is being corrected', async () => {
    await show(new Server([work(1), work(2)]));
    await tick('fl-tick-page');
    await press('Edit: Work 1');
    await type(host.querySelector<HTMLInputElement>('form.grid input')!, 'Better');
    mockConfirm.mockResolvedValueOnce(false);
    await press('Skip');
    expect(sent()).toHaveLength(0);
    expect(host.querySelector<HTMLInputElement>('form.grid input')!.value).toBe('Better');
    await press('Skip');
    expect(sent()).toHaveLength(1);
    expect(host.textContent).toContain('Nothing left to review.');
});

test('a list that cannot be read offers another try', async () => {
    const server = new Server([work(1)]);
    let broken = true;
    const usual = server.answer;
    server.answer = (call) =>
        broken && call.path.startsWith('source-proposals')
            ? { status: 503, data: { code: 'x', message: 'Not just now.' } }
            : usual(call);
    await show(server);
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('Not just now.');
    broken = false;
    await press('Try again');
    expect(titles()).toEqual(['Work 1']);
});

test('a decision is told in numbers', () => {
    expect(doneSentence('restore', 1, 0)).toBe('1 work put back.');
    expect(doneSentence('skip', 1200, 0)).toBe('1,200 works skipped.');
    expect(doneSentence('skip', 0, 0)).toBe('0 works skipped.');
    expect(doneSentence('publish', 2, 1)).toBe(
        '2 works are in the catalogue now. 1 work could not be published now and was left as it is.',
    );
    expect(doneSentence('publish', 116, 0, 1538)).toBe(
        '116 works are in the catalogue now. 1,538 works follow as soon as they are added.',
    );
    expect(doneSentence('publish', 0, 0, 2)).toBe('2 works follow as soon as they are added.');
});

const made = (number: number, changes: Record<string, unknown> = {}) => ({
    state: 'made' as const,
    item: {
        item_id: number,
        title: `Item ${number}`,
        status: 'draft',
        url: `/item/${number}`,
        edit_url: `/edit/${number}`,
        ...changes,
    },
    attached: false,
});

test('works are added as drafts, and looked at again until they have arrived', async () => {
    const server = new Server([work(1), work(2), work(3, { kind: 'duplicate_file' })]);
    await show(server);
    await tick(`fl-tick-${uuid(1)}`);
    await press('Add as drafts');
    expect(sent()[0]!.data).toEqual({ action: 'accept', rows: [{ id: uuid(1), revision: 1 }] });
    expect(mockConfirm).not.toHaveBeenCalled();
    expect(said()).toBe(
        '1 work is being added as a draft. Look under Drafts to see it arrive, and publish it there.',
    );
    expect(titles()).toEqual(['Work 2']);

    jest.useFakeTimers();
    try {
        await act(async () => goTo(`/manage?tab=sources&review=${SOURCE}&filter=added`));
        await act(async () => jest.advanceTimersByTimeAsync(50));
        expect(host.querySelector('li')?.textContent).toContain('Being added…');
        Object.assign(server.works[0]!, { state: 'applied', draft: made(7) });
        await act(async () => jest.advanceTimersByTimeAsync(3100));
        expect(host.querySelector('li')?.textContent).toContain('Draft: Item 7');
        expect(host.querySelector('li a')?.getAttribute('href')).toBe('/edit/7');
        const asked = mockCalls.length;
        await act(async () => jest.advanceTimersByTimeAsync(9000));
        expect(mockCalls.length).toBe(asked);
    } finally {
        jest.useRealTimers();
    }
});

test('the sentence about works on their way goes when they have arrived', async () => {
    const server = new Server([work(1, { state: 'applied', draft: made(7) }), work(2)]);
    await show(server, `&review=${SOURCE}&filter=added`);
    await tick(`fl-tick-${uuid(1)}`);
    jest.useFakeTimers();
    try {
        const button = [...host.querySelectorAll('button')].find(
            (each) => each.textContent === 'Take back',
        )!;
        await act(async () => button.click());
        await act(async () => jest.advanceTimersByTimeAsync(3100));
        expect(host.querySelector('li')?.textContent).toContain('Being taken back…');
        expect(said()).toBe('1 work is being taken back.');
        Object.assign(server.works[0]!, { state: 'applied', draft: made(7), returned: 'touched' });
        await act(async () => jest.advanceTimersByTimeAsync(3100));
        expect(host.querySelector('li')?.textContent).toContain('Not taken back');
        expect(said()).toBe('');
    } finally {
        jest.useRealTimers();
    }
});

test('a copy is never added, and known works only when they are named', async () => {
    const many = Array.from({ length: 60 }, (_each, index) =>
        work(index + 1, { kind: 'known_work' }),
    );
    await show(
        new Server([...many, work(90, { kind: 'duplicate_file' })]),
        `&review=${SOURCE}&filter=in_library`,
    );
    await tick('fl-tick-page');
    expect(host.textContent).toContain('Add as drafts');
    await press('Select all 60 in this list');
    expect(host.textContent).not.toContain('Add as drafts');
    await act(async () => goTo(`/manage?tab=sources&review=${SOURCE}&filter=copies`));
    await settle();
    await tick(`fl-tick-${uuid(90)}`);
    expect(host.textContent).not.toContain('Add as drafts');
});

test('adding everything asks first', async () => {
    const server = new Server(Array.from({ length: 60 }, (_each, index) => work(index + 1)));
    await show(server);
    await tick('fl-tick-page');
    await press('Select all 60 in this list');
    mockConfirm.mockResolvedValue(false);
    await press('Add as drafts');
    expect(sent()).toEqual([]);
    mockConfirm.mockResolvedValue(true);
    await press('Add as drafts');
    expect(sent()[0]!.data.all).toMatchObject({ filter: 'to_review', up_to_id: '60' });
    expect(said()).toBe(
        '60 works are being added as drafts. Look under Drafts to see them arrive, and publish them there.',
    );
});

test('the files of a work go to an item it may belong to', async () => {
    const server = new Server([
        work(1, {
            kind: 'known_work',
            matches: [
                { item_id: 7, title: 'Seven', url: '/item/7', reason: 'isbn' },
                { hidden: true, reason: 'title' },
            ],
        }),
    ]);
    await show(server, `&review=${SOURCE}&filter=in_library`);
    expect(host.textContent!.split('Add the files to it')).toHaveLength(2);
    await press('Add the files of Work 1 to Seven');
    expect(sent()[0]!.data).toEqual({
        action: 'attach',
        item_id: 7,
        rows: [{ id: uuid(1), revision: 1 }],
    });
});

test('a file for an item that is known goes there and nowhere else', async () => {
    const matches = [{ item_id: 7, title: 'Seven', url: '/item/7', reason: 'isbn' as const }];
    await show(new Server([work(1, { kind: 'new_version', matches })]));
    expect(host.textContent).toContain('Seven');
    expect(host.textContent).not.toContain('Add the files to it');
});

test('what was added can be taken back, after a question', async () => {
    const server = new Server([
        work(1, { state: 'applied', draft: made(7, { status: 'publish' }) }),
        work(2, { state: 'applied', draft: made(8), returned: 'touched' }),
        work(3, { state: 'applied', draft: { state: 'gone', item: null, attached: false } }),
        work(4, {
            state: 'applied',
            draft: { state: 'made', item: { hidden: true }, attached: false },
            returned: 'failed',
        }),
        work(5, { returned: 'files_changed' }),
        work(6, { returned: 'something new' }),
    ]);
    await show(server);
    const lines = () => [...host.querySelectorAll('li')].map((each) => each.textContent);
    expect(lines()[0]).toContain('Not added: its files have changed since.');
    expect(lines()[1]).toContain('Not added: the Library did not accept its details.');
    await act(async () => goTo(`/manage?tab=sources&review=${SOURCE}&filter=added`));
    await settle();
    expect(lines()[0]).toContain('In the Library: Item 7');
    expect(host.querySelector('li a')?.getAttribute('href')).toBe('/item/7');
    expect(lines()[1]).toContain('Not taken back: somebody has worked on it.');
    expect(lines()[2]).toContain('Its item has been deleted.');
    expect(lines()[3]).toContain('an item you may not open');
    expect(lines()[3]).toContain('Not taken back: it failed several times.');
    await tick(`fl-tick-${uuid(1)}`);
    await tick(`fl-tick-${uuid(2)}`);
    expect(host.textContent).not.toContain('Always ignore');
    await press('Take back');
    expect(mockConfirm).toHaveBeenCalledTimes(1);
    expect(sent()[0]!.data.action).toBe('take_back');
    expect(said()).toBe('2 works are being taken back.');
});

test('drafts are published after a question that says who will find them', async () => {
    const server = new Server([
        work(1, { state: 'applied', draft: made(7, { status: 'publish' }) }),
        work(2, { state: 'applied', draft: made(8) }),
        work(3, { state: 'applied', draft: made(9) }),
        // Somebody's own draft that only got files from here.
        work(4, { state: 'applied', draft: { ...made(10), attached: true } }),
    ]);
    await show(server, `&review=${SOURCE}&filter=added`);
    await tick(`fl-tick-${uuid(1)}`);
    await tick(`fl-tick-${uuid(4)}`);
    expect(host.textContent).toContain('Take back');
    expect(host.textContent).not.toContain('Publish');
    await tick(`fl-tick-${uuid(2)}`);
    await tick(`fl-tick-${uuid(3)}`);
    await press('Publish');
    expect(mockConfirm).toHaveBeenCalledWith(
        expect.objectContaining({
            message:
                'Publish 2 works? They are then in the catalogue, for everybody with an account here.',
        }),
    );
    // The one that is published already and the one that was there before are not sent.
    expect(sent()[0]!.data).toEqual({
        action: 'publish',
        rows: [
            { id: uuid(2), revision: 1 },
            { id: uuid(3), revision: 1 },
        ],
    });
    expect(said()).toBe('2 works are in the catalogue now.');
});

test('every draft of a list is published, and nothing without a yes', async () => {
    const works = Array.from({ length: 60 }, (_each, index) =>
        work(index + 1, { state: 'applied', draft: made(index + 1) }),
    );
    mockSettings.catalogue_visibility = 'public';
    await show(new Server(works), `&review=${SOURCE}&filter=added`);
    await press('Select the 50 works on this page', 'label');
    await press('Select all 60 in this list');
    mockConfirm.mockResolvedValueOnce(false);
    await press('Publish');
    expect(sent()).toHaveLength(0);
    expect(mockConfirm).toHaveBeenCalledWith(
        expect.objectContaining({
            message: 'Publish 60 works? Everybody can then find them in the catalogue.',
        }),
    );
    await press('Publish');
    expect(sent()[0]!.data).toMatchObject({ action: 'publish', all: { filter: 'added' } });
    mockSettings.catalogue_visibility = 'members_only';
});

const checked = (was: NonNullable<Proposal['checked']>['was'], unsure = '') => ({
    checked: {
        was,
        back: Object.fromEntries(Object.keys(was).map((name) => [name, null])),
        why: Object.keys(was).length ? 'title page' : '',
        unsure,
    },
    edited: Object.keys(was) as Proposal['edited'],
});

test('a row tells what an agent corrected, what stood there, and what it could not settle', async () => {
    const server = new Server([
        work(1, {
            published: '1974',
            publisher: 'Harper',
            ...checked({ published: '2011', authors: ['A', 'B'], publisher: '' }, 'two editions'),
        }),
        work(2),
    ]);
    await show(server);
    const [first, second] = [...host.querySelectorAll('li')].filter((each) =>
        each.querySelector('h3'),
    );
    expect(first!.textContent).toContain(
        'An agent corrected: year (was 2011), authors (was A, B), publisher (was empty)',
    );
    expect(first!.textContent).toContain('According to: title page');
    expect(first!.textContent).toContain('An agent could not settle: two editions');
    expect(first!.textContent).toContain('Harper');
    expect(second!.textContent).not.toContain('agent');

    await press('Take back what the agent corrected: Work 1');
    expect(sent().at(-1)).toMatchObject({
        path: `source-proposals/${uuid(1)}`,
        data: { revision: 1, edits: { published: null, authors: null, publisher: null } },
    });
    expect(said()).toBe('The details are as they were.');
});

test('taking one work back brings the correction that stood there before', async () => {
    const one = work(1, { language: 'de', ...checked({ language: 'pl' }) });
    one.checked!.back = { language: 'pl' };
    await show(new Server([one]));
    await press('Take back what the agent corrected: Work 1');
    expect(sent().at(-1)!.data.edits).toEqual({ language: 'pl' });
});

test('a check that is taken back in part says so and can be taken back further', async () => {
    const server = new Server([1, 2, 3].map((number) => work(number, checked({ title: 'Old' }))));
    server.stuck = true;
    await show(server, `&review=${SOURCE}&filter=by_agent`);
    // The row that is being corrected is one of them: its old text must not be saved over the new.
    await press('Edit: Work 1');
    await press('Take back');
    expect(host.textContent).toContain('Not just now.');
    expect(host.textContent).toContain('Taken back in part, 1 work is left.');
    expect(host.querySelector(`#fl-work-${uuid(1)}-title`)).toBeNull();
    // The two that were taken back have left the list.
    expect(titles()).toHaveLength(1);

    server.stuck = false;
    await press('Take back');
    expect(host.textContent).toContain('Taken back.');
    expect(host.textContent).not.toContain('Not just now.');
});

test('what an agent checked has a list of its own, and a whole check can be taken back', async () => {
    const server = new Server([1, 2, 3].map((number) => work(number, checked({ title: 'Old' }))));
    await show(server, `&review=${SOURCE}&filter=by_agent`);
    expect(titles()).toHaveLength(3);
    expect(host.querySelector('#fl-check-runs')!.parentElement!.textContent).toMatch(
        /, for Ada: 9 checked, 3 corrected, 1 not settled/,
    );
    mockConfirm.mockResolvedValueOnce(false);
    await press('Take back');
    expect(sent()).toHaveLength(0);

    // Corrections that somebody is typing are not thrown away unasked.
    await press('Edit: Work 1');
    await type(host.querySelector<HTMLInputElement>(`#fl-work-${uuid(1)}-title`)!, 'Typing');
    mockConfirm.mockClear().mockResolvedValueOnce(true).mockResolvedValueOnce(false);
    await press('Take back');
    expect(mockConfirm.mock.calls[1]).toEqual([
        expect.objectContaining({ message: 'Leave without saving your corrections?' }),
    ]);
    expect(sent()).toHaveLength(0);

    await press('Take back');
    expect(sent().map(({ path }) => path)).toEqual(
        Array(2).fill(`source-checks/${uuid(900)}/undo`),
    );
    expect(said()).toBe(
        'The details of 3 works are as they were. 1 is in the Library already and stays as it is.',
    );
    expect(titles()).toEqual([]);
    expect(host.textContent).toContain('Taken back.');
});

test('without an agent nothing speaks of one', async () => {
    await show(new Server([work(1)]));
    expect(host.textContent).not.toContain('agent');
    expect(mockCalls.some(({ path }) => path.startsWith('source-checks'))).toBe(false);
});

test('publisher and series can be corrected', async () => {
    const server = new Server([work(1, { publisher: 'Harpr' })]);
    await show(server);
    await press('Edit: Work 1');
    const field = (name: string) =>
        host.querySelector<HTMLInputElement>(`#fl-work-${uuid(1)}-${name}`)!;
    await type(field('publisher'), 'Harper');
    await type(field('series'), 'Hainish Cycle');
    await type(field('series_index'), '6');
    await press('Save');
    expect(sent().at(-1)!.data.edits).toEqual({
        publisher: 'Harper',
        series: 'Hainish Cycle',
        series_index: '6',
    });
    expect(host.textContent).toContain('Hainish Cycle, 6');
});

test('a corrected number shows the series it belongs to', async () => {
    await show(
        new Server([
            work(1, { series: 'Hainish Cycle', series_index: '4', edited: ['series_index'] }),
        ]),
    );
    expect(host.textContent).toContain('Hainish Cycle, 4');
});
