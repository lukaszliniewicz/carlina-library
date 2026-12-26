import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import type { WaitingRow } from '../editionsClient';
import WaitingEditions from '../WaitingEditions';

type Call = { method: string; path: string; data?: Record<string, unknown> };
const mockSettings = {
    rest_url: 'https://library.test/wp-json/fl/v1/',
    rest_nonce: 'nonce',
    library_page_url: 'https://library.test/library/',
};
const mockCalls: Call[] = [];
let mockAnswer: (call: Call) => { status?: number; data: unknown };

jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../utils/libraryRestTransport', () => ({
    libraryRestTransport: async ({ method, path, data }: Call) => {
        const call = { method, path, ...(data ? { data } : {}) };
        mockCalls.push(call);
        const { status = 200, data: answer } = mockAnswer(call);
        return { ok: status < 400, status, data: answer, headers: { get: () => null } };
    },
}));

const edition = (version: number, state = 'waiting') => ({
    version_id: version,
    item_id: 7,
    state,
    file: { name: 'book.epub', format: 'epub', language_code: 'en', label: '' },
    kind: 'text',
    source_format: 'pdf',
    source_version_id: 12,
    made_with: { tool: 'Some Program', version: '1.2', model: 'a-model', voice: '' },
    brought: { at: '2026-12-26T10:00:00Z', by: { id: 3, name: 'Alex' }, through: 'agent' },
    published: null,
    source: { version_id: 12, name: 'scan.pdf', there: true },
});
const row = (changes: Partial<WaitingRow['item']> = {}, version = 34): WaitingRow => ({
    item: {
        id: 7,
        title: 'The Open Door',
        type_label: 'Book',
        status: 'publish',
        parent: null,
        url: 'https://library.test/library/item/the-open-door/',
        edit_url: 'https://library.test/library/edit-item/7/',
        content_revision: 8,
        rights: null,
        ...changes,
    },
    edition: edition(version),
});
const list = (rows: WaitingRow[]) => ({
    total: rows.length,
    page: 1,
    pages: rows.length ? 1 : 0,
    rows,
});

const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
let host: HTMLDivElement;
let root: Root;
const settle = () => act(async () => void (await new Promise((resolve) => setTimeout(resolve))));
const show = async () => {
    act(() => root.render(<WaitingEditions />));
    await settle();
};
const button = (text: string) => {
    const found = [...host.querySelectorAll('button')].find((each) => each.textContent === text);
    if (!found) throw new Error(`Missing button: ${text}`);
    return found;
};
const press = async (element: HTMLElement) => {
    act(() => element.click());
    await settle();
};
const choose = (label: string) =>
    press(
        [...host.querySelectorAll('label')].find((each) => each.textContent === label) ??
            host.appendChild(document.createElement('label')),
    );
const writes = () => mockCalls.filter(({ method }) => method !== 'GET');

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    mockCalls.length = 0;
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test('says nothing when nothing waits', async () => {
    mockAnswer = () => ({ data: list([]) });
    await show();
    expect(mockCalls).toEqual([{ method: 'GET', path: 'editions?page=1' }]);
    expect(host.textContent).toBe('');
});

test('says what each one is, and opens the book, the original and it', async () => {
    mockAnswer = () => ({ data: list([row()]) });
    await show();
    expect(host.textContent).toContain('Readers do not see it before you publish it.');
    expect(host.textContent).toContain('E-book made from the PDF “scan.pdf”');
    expect(host.textContent).toContain('Made with Some Program 1.2, model a-model.');
    expect(host.textContent).toContain('Added by an agent for Alex on');
    expect([...host.querySelectorAll('a')].map((each) => each.href)).toEqual([
        'https://library.test/library/item/the-open-door/',
        'https://library.test/library/reader/12',
        'https://library.test/library/reader/34',
    ]);
});

test('asks for the rights once, and publishes only with a complete answer', async () => {
    let waiting = [row()];
    mockAnswer = ({ method }) => {
        if (method === 'GET') return { data: list(waiting) };
        waiting = [];
        return { data: { edition: edition(34, 'published'), changed: true, content_revision: 9 } };
    };
    await show();
    await press(button('Publish'));
    expect(writes()).toEqual([]);
    expect(button('Publish').disabled).toBe(true);

    await choose('We have permission');
    expect(button('Publish').disabled).toBe(true);
    await choose('It is in the public domain');
    await press(button('Publish'));
    expect(writes()).toEqual([
        {
            method: 'POST',
            path: 'items/7/editions/34/publish',
            data: { rights: { basis: 'public_domain', from: '', date: '', note: '' } },
        },
    ]);
    expect(host.querySelector('[role="status"]')?.textContent).toContain(
        '“The Open Door” is published.',
    );
    expect(host.ownerDocument.activeElement).toBe(host.querySelector('[role="status"]'));
});

test('does not ask again for a work whose rights are stated', async () => {
    const rights = { basis: 'own' as const, from: '', date: '', note: '' };
    mockAnswer = ({ method }) =>
        method === 'GET'
            ? { data: list([row({ rights })]) }
            : { data: { edition: edition(34, 'published'), changed: true, content_revision: 9 } };
    await show();
    expect(host.textContent).toContain('Rights: Held by this library');
    await press(button('Publish'));
    expect(writes()).toEqual([{ method: 'POST', path: 'items/7/editions/34/publish', data: {} }]);
});

test('discards one, and brings it back with the revision that followed', async () => {
    let waiting = [row()];
    mockAnswer = ({ method, path }) => {
        if (method === 'GET') return { data: list(waiting) };
        waiting = path.endsWith('trash') ? [] : [row({ content_revision: 10 })];
        return { data: { version_id: 34, expected_revision: path.endsWith('trash') ? 9 : 10 } };
    };
    await show();
    await press(button('Discard'));
    expect(host.textContent).toContain('Its file is kept for 30 days.');
    await press(button('Bring it back'));
    expect(
        writes().map(({ path, data }) => [path, data?.version_id, data?.expected_revision]),
    ).toEqual([
        ['items/7/files/trash', 34, 8],
        ['items/7/files/restore', 34, 9],
    ]);
    expect(host.textContent).toContain('The edition of “The Open Door” waits again.');
    expect(button('Discard')).toBeTruthy();
});

test('shows why something was refused and reads the list again', async () => {
    mockAnswer = ({ method }) =>
        method === 'GET'
            ? { data: list([row()]) }
            : { status: 409, data: { code: 'x', message: 'The item changed. Try again.' } };
    await show();
    await press(button('Discard'));
    expect(host.querySelector('[role="alert"]')?.textContent).toBe('The item changed. Try again.');
    expect(mockCalls.filter(({ method }) => method === 'GET')).toHaveLength(2);
    expect(button('Discard').disabled).toBe(false);
});

test('says why something was refused also when nothing waits any more', async () => {
    let waiting = [row()];
    mockAnswer = ({ method }) => {
        if (method === 'GET') return { data: list(waiting) };
        waiting = [];
        return { status: 409, data: { code: 'x', message: 'Somebody discarded it.' } };
    };
    await show();
    await press(button('Discard'));
    expect(host.querySelector('[role="alert"]')?.textContent).toBe('Somebody discarded it.');
});

test('gives the keyboard back to the button when the question is cancelled', async () => {
    mockAnswer = () => ({ data: list([row(), row({}, 35)]) });
    await show();
    await press(button('Publish'));
    await press(button('Cancel'));
    expect(host.ownerDocument.activeElement).toBe(button('Publish'));
    expect(writes()).toEqual([]);
});

test('says when the list cannot be read, and tries again', async () => {
    mockAnswer = () => ({ status: 503, data: { code: 'editions_unavailable', message: '' } });
    await show();
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('could not be read');
    mockAnswer = () => ({ data: list([row()]) });
    await press(button('Try again'));
    expect(host.querySelector('[role="alert"]')).toBeNull();
    expect(host.textContent).toContain('The Open Door');
});

test('an audiobook is listened to before it is published', async () => {
    const recording = row();
    Object.assign(recording.edition, {
        kind: 'audio',
        source_format: 'epub',
        made_with: { tool: 'Some Program', version: '1.2', model: 'a-model', voice: 'Ada' },
    });
    mockAnswer = () => ({ data: list([recording]) });
    await show();
    expect(host.textContent).toContain('Audiobook made from the EPUB “scan.pdf”');
    expect(host.textContent).toContain('Made with Some Program 1.2, model a-model. Voice: Ada.');
    const open = [...host.querySelectorAll('a')].find((each) =>
        each.textContent?.startsWith('Listen to it'),
    );
    expect(open?.href).toBe('https://library.test/library/listen/34');
});
