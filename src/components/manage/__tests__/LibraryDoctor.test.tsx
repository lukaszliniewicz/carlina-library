import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { MemoryRouter, useLocation } from 'react-router-dom';
import LibraryDoctor from '../LibraryDoctor';
import type { Findings, ItemRow, Overview, PeopleRow } from '../doctor/doctorClient';

type Answer = { status?: number; data: unknown };
const mockSettings = {
    rest_url: 'https://library.test/wp-json/fl/v1/',
    rest_nonce: 'nonce',
    library_page_url: 'https://library.test/library/',
};
const mockCalls: string[] = [];
let mockAnswer: (path: string) => Answer;

jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../utils/libraryRestTransport', () => ({
    libraryRestTransport: async ({ path }: { path: string }) => {
        mockCalls.push(path);
        const { status = 200, data } = mockAnswer(path);
        return { ok: status < 400, status, data, headers: { get: () => null } };
    },
}));

const overview = (
    found: Partial<Record<string, number>> = { contents_outdated: 3, same_person: 1, no_cover: 60 },
    changes: Partial<Overview> = {},
): Overview => ({
    looked_at: { items: 12, people: 5 },
    complete: true,
    files_as_of: '2026-12-24T10:01:00Z',
    checks: [
        { check: 'file_gone', group: 'broken', found: found.file_gone ?? 0 },
        { check: 'contents_outdated', group: 'broken', found: found.contents_outdated ?? 0 },
        { check: 'same_person', group: 'odd', found: found.same_person ?? 0 },
        { check: 'no_cover', group: 'missing', found: found.no_cover ?? 0 },
    ],
    ...changes,
});
const item = (
    detail: Record<string, unknown> = {},
    changes: Partial<ItemRow['item']> = {},
): ItemRow => ({
    item: {
        id: 7,
        title: 'Number 1',
        type_label: 'Periodical issue',
        status: 'publish',
        parent: { id: 3, title: 'The Open Door' },
        url: 'https://library.test/library/item/number-1/',
        edit_url: 'https://library.test/library/edit-item/7/?step=content',
        ...changes,
    },
    detail,
});
const findings = (
    check: Findings['check'],
    rows: Findings['rows'],
    changes: Partial<Findings> = {},
): Findings => ({
    check,
    total: rows.length,
    page: 1,
    pages: rows.length ? 1 : 0,
    complete: true,
    files_as_of: '2026-12-24T10:01:00Z',
    rows,
    ...changes,
});

const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
let host: HTMLDivElement;
let root: Root;
let address = '';
const Address = () => {
    address = useLocation().search;
    return null;
};
const settle = () => act(async () => void (await new Promise((resolve) => setTimeout(resolve))));
const show = async (at = '/manage?tab=doctor') => {
    act(() =>
        root.render(
            <MemoryRouter initialEntries={[at]}>
                <LibraryDoctor />
                <Address />
            </MemoryRouter>,
        ),
    );
    await settle();
};
const link = (text: string) => {
    const found = [...host.querySelectorAll('a')].find((each) => each.textContent?.includes(text));
    if (!found) throw new Error(`Missing link: ${text}`);
    return found;
};
const press = async (element: HTMLElement) => {
    act(() => element.click());
    await settle();
};

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    mockCalls.length = 0;
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    mockAnswer = () => ({ data: overview() });
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test('groups what was found, and keeps the checks that found nothing apart', async () => {
    await show();
    expect(mockCalls).toEqual(['doctor']);
    expect([...host.querySelectorAll('h3')].map((each) => each.textContent)).toEqual([
        'What readers run into',
        'What does not seem to fit',
        'What is missing',
    ]);
    expect(link('Tables of contents that no longer fit').textContent).toContain('3 findings');
    expect(host.querySelector('details')?.textContent).toContain('1 check found nothing');
    expect(host.querySelector('details')?.textContent).toContain('Files that are gone');
    expect(host.textContent).toContain('Looked at: 12 items and 5 people.');
});

test('says so when nothing is wrong, and when it did not see everything', async () => {
    mockAnswer = () => ({ data: overview({}) });
    await show();
    expect(host.textContent).toContain('Nothing found. All is in order here.');
    expect(host.textContent).not.toContain('There may be more.');
    expect(host.querySelector('h3')).toBeNull();
    act(() => root.unmount());
    root = createRoot(host);
    mockAnswer = () => ({ data: overview({}, { complete: false }) });
    await show();
    expect(host.textContent).not.toContain('All is in order here.');
    expect(host.textContent).toContain('There may be more.');
});

test('leads from a check to its items, and from an item to the place in the editor', async () => {
    await show();
    mockAnswer = () => ({ data: findings('no_cover', [item()], { total: 60, pages: 2 }) });
    await press(link('Items without a cover'));
    expect(mockCalls.at(-1)).toBe('doctor?check=no_cover&page=1');
    expect(address).toBe('?tab=doctor&check=no_cover');
    expect(host.querySelector('h2')?.textContent).toBe('Items without a cover 60');
    expect(host.ownerDocument.activeElement).toBe(host.querySelector('h2'));
    expect(link('Number 1').getAttribute('href')).toBe(
        'https://library.test/library/edit-item/7/?step=content',
    );
    expect(link('Number 1').target).toBe('_blank');
    await press(link('Next'));
    expect(mockCalls.at(-1)).toBe('doctor?check=no_cover&page=2');
    mockAnswer = () => ({ data: overview() });
    await press(link('All findings'));
    expect(address).toBe('?tab=doctor');
});

test('looks at one periodical only, and at everything again', async () => {
    mockAnswer = () => ({ data: findings('no_cover', [item()]) });
    await show('/manage?tab=doctor&check=no_cover&page=1');
    await press(link('The Open Door'));
    expect(mockCalls.at(-1)).toBe('doctor?check=no_cover&page=1&item=3');
    expect(host.textContent).toContain('Only one item and what is below it.');
    // The parent is what is looked at, so it is no way to anything else.
    expect(host.querySelectorAll('li a')).toHaveLength(2);
    await press(link('Look at everything'));
    expect(address).toBe('?tab=doctor&check=no_cover');
});

test('asks for drafts and reads again when the person comes back to the page', async () => {
    await show();
    await press(host.querySelector('input') as HTMLInputElement);
    expect(mockCalls.at(-1)).toBe('doctor?drafts=1');
    expect(address).toBe('?tab=doctor&drafts=1');
    const before = mockCalls.length;
    mockAnswer = () => ({ data: overview({ no_cover: 59 }) });
    act(() => void document.dispatchEvent(new Event('visibilitychange')));
    await settle();
    expect(mockCalls).toHaveLength(before + 1);
    expect(link('Items without a cover').textContent).toContain('59 findings');
});

test('goes back to the last page when the one it stands on has emptied', async () => {
    mockAnswer = (path) => ({
        data: findings('no_date', path.includes('page=2') ? [] : [item()], { total: 1, pages: 1 }),
    });
    await show('/manage?tab=doctor&check=no_date&page=2');
    expect(address).toBe('?tab=doctor&check=no_date');
    expect(host.textContent).toContain('Number 1');
});

test.each<[Findings['check'], Record<string, unknown>, string]>([
    [
        'file_gone',
        { files: [{ name: 'one.pdf', where: 'google_drive' }], count: 3 },
        'one.pdf (in Google Drive) and 2 more',
    ],
    [
        'file_year',
        { file: 'scan 1949.pdf', file_years: [1949], item_years: [1910, 1911] },
        'scan 1949.pdf says 1949, the item says 1910 and 1911',
    ],
    [
        'same_number',
        { number: 'No. 3', others: [{ id: 8, title: 'Number 3 again' }] },
        'No. 3, as Number 3 again',
    ],
    ['contents_names', { names: ['A. Elm', 'B. Oak'], count: 2 }, 'A. Elm and B. Oak'],
])('says what was found by %s', async (check, detail, note) => {
    mockAnswer = () => ({ data: findings(check, [item(detail)]) });
    await show(`/manage?tab=doctor&check=${check}`);
    expect(host.querySelector('li')?.textContent).toContain(note);
});

test('tells how old the knowledge about missing files is', async () => {
    mockAnswer = () => ({ data: findings('file_gone', []) });
    await show('/manage?tab=doctor&check=file_gone');
    expect(host.textContent).toContain('last looked through on December 24, 2026');
    expect(host.textContent).toContain('Nothing found.');
});

test('says so while the files have never been looked through', async () => {
    mockAnswer = () => ({ data: overview({}, { files_as_of: null }) });
    await show();
    expect(host.textContent).toContain('have not been looked through yet');
});

test('does not keep an earlier all-clear when it could not look again', async () => {
    mockAnswer = () => ({ data: overview({}) });
    await show();
    mockAnswer = () => ({ status: 503, data: { code: 'doctor_unavailable', message: 'Busy.' } });
    act(() => void document.dispatchEvent(new Event('visibilitychange')));
    await settle();
    expect(host.querySelector('[role="alert"]')).not.toBeNull();
    expect(host.textContent).not.toContain('All is in order here.');
});

test('puts people side by side and opens the authors with the name they share', async () => {
    const row: PeopleRow = {
        people: [
            { id: 4, name: 'J. Carter', slug: 'j-carter', network: false, items: 0, entries: 1 },
            {
                id: 5,
                name: 'Josiah Elm Carter',
                slug: 'josiah-elm-carter',
                network: true,
                items: 2,
                entries: 0,
            },
        ],
        detail: { reason: 'initials' },
    };
    mockAnswer = () => ({ data: findings('same_person', [row]) });
    await show('/manage?tab=doctor&check=same_person');
    const text = host.querySelector('li')?.textContent;
    expect(text).toContain('J. Carter · 1 paper or chapter');
    expect(text).toContain('Josiah Elm Carter · 2 items · has an account here');
    expect(text).toContain('The initials fit the longer name');
    expect(link('Compare them under Authors').getAttribute('href')).toBe(
        'https://library.test/library/manage?tab=authors&q=carter',
    );
});

test('shows the refusal of the server and tries again', async () => {
    mockAnswer = () => ({
        status: 404,
        data: { code: 'doctor_item_not_found', message: 'This item is not there.' },
    });
    await show('/manage?tab=doctor&item=9');
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('This item is not there.');
    mockAnswer = () => ({ data: overview() });
    await press(host.querySelector('[role="alert"] button') as HTMLButtonElement);
    expect(host.querySelector('[role="alert"]')).toBeNull();
    expect(link('Items without a cover')).toBeTruthy();
});
