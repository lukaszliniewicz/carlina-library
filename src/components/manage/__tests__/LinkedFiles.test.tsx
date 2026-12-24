import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { MemoryRouter } from 'react-router-dom';
import { LinkedFiles } from '../sources/LinkedFiles';
import type { LinkedFile, LinkedFilesPage, LinksClient } from '../sources/linksClient';
import { createLinksClient } from '../sources/linksClient';
import { SourcesError } from '../sources/sourcesTransport';

const mockConfirm = jest.fn<(options: { message: string }) => Promise<boolean>>();
const mockCalls: { method: string; path: string; data?: unknown }[] = [];
let mockAnswer: (path: string) => unknown;

jest.mock('../../../contexts/NotificationsContext', () => {
    const value = { confirm: (options: { message: string }) => mockConfirm(options) };
    return { useNotifications: () => value };
});
jest.mock('../../../utils/libraryRestTransport', () => ({
    libraryRestTransport: async ({ method, path, data }: (typeof mockCalls)[number]) => {
        mockCalls.push({ method, path, data });
        return { ok: true, status: 200, data: mockAnswer(path), headers: { get: () => null } };
    },
}));

const file = (id: string, changes: Partial<LinkedFile> = {}): LinkedFile => ({
    id,
    revision: 3,
    state: 'changed',
    source: { id: 'one', label: 'Books' },
    folder: 'fiction',
    file: `${id}.pdf`,
    item: {
        item_id: 7,
        title: `Title ${id}`,
        status: 'publish',
        url: 'https://library.test/item/7',
        edit_url: 'https://library.test/edit/7',
    },
    since: '2026-12-22T10:00:00Z',
    doubt: null,
    may_accept: true,
    ...changes,
});
const page = (rows: LinkedFile[], total = rows.length): LinkedFilesPage => ({
    total,
    rows,
    counts: {
        gone: rows.filter(({ state }) => state === 'gone').length,
        changed: rows.filter(({ state }) => state === 'changed').length,
    },
});

const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
let host: HTMLDivElement;
let root: Root;
const client = {
    page: jest.fn<LinksClient['page']>(),
    acceptable: jest.fn<LinksClient['acceptable']>(),
    accept: jest.fn<LinksClient['accept']>(),
};

const settle = () =>
    act(async () => {
        for (let turn = 0; turn < 8; turn += 1) await Promise.resolve();
    });
const show = async (number = 1, label: string | null = 'Books') => {
    await act(async () =>
        root.render(
            <MemoryRouter>
                <LinkedFiles
                    client={client}
                    place={{ source: 'one', filter: 'files', q: '', page: number }}
                    label={label}
                    addressOf={(place) => (place ? `?page=${place.page}` : '?')}
                />
            </MemoryRouter>,
        ),
    );
    await settle();
};
const press = async (name: string) => {
    const found = [...host.querySelectorAll('button')].find(
        (each) => (each.getAttribute('aria-label') ?? each.textContent)?.trim() === name,
    );
    if (!found) throw new Error(`No button "${name}" in: ${host.textContent}`);
    await act(async () => found.click());
    await settle();
};

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
    mockCalls.length = 0;
    mockConfirm.mockReset().mockResolvedValue(true);
    client.page.mockReset();
    client.acceptable.mockReset();
    client.accept.mockReset().mockResolvedValue({ done: 1, failed: [] });
});
afterEach(async () => {
    await act(async () => root.unmount());
    host.remove();
});

test('each file says what happened to it, and only a changed one can be accepted', async () => {
    client.page.mockResolvedValue(
        page([
            file('a', { state: 'gone', may_accept: false }),
            file('b'),
            file('c', { doubt: 'format' }),
            file('d', { doubt: 'identifiers', folder: '' }),
            file('e', { item: { hidden: true }, may_accept: false }),
        ]),
    );
    await show();
    const rows = [...host.querySelectorAll('li')].map((each) => each.textContent ?? '');
    expect(rows[0]).toContain('a.pdf in fiction');
    expect(rows[0]).toMatch(/The file is gone\. Put it back/);
    expect(rows[0]).not.toContain('Accept');
    expect(rows[1]).toMatch(/Nobody can read it here until/);
    expect(rows[2]).toMatch(/of another kind now/);
    expect(rows[3]).toContain('d.pdf in Books');
    expect(rows[3]).toMatch(/another ISBN or DOI/);
    expect(rows[4]).toContain('an item you may not open');
    expect(host.querySelector('li a')?.getAttribute('href')).toBe('https://library.test/edit/7');
});

test('an item whose source was removed says what can be done, and there is nothing to accept', async () => {
    client.page.mockResolvedValue(
        page([
            file('a', {
                state: 'gone',
                source: { id: '', label: '' },
                folder: '',
                may_accept: false,
            }),
        ]),
    );
    await show(1, null);
    expect(host.querySelector('h2')?.textContent).toBe('Items whose source was removed');
    const row = host.querySelector('li')?.textContent ?? '';
    expect(row).toContain('a.pdf');
    expect(row).not.toContain('a.pdf in');
    // They are all gone for one reason, so it is said once.
    expect(row).not.toContain('Readers');
    expect(host.textContent).toContain('Add another file to an item, or remove the old one.');
    expect(row).not.toContain('Accept');
});

test('one file is accepted and the list is read again', async () => {
    client.page.mockResolvedValueOnce(page([file('a')])).mockResolvedValue(page([]));
    await show();
    expect(host.textContent).not.toContain('Accept all changed files');
    await press('Accept the new file of Title a');
    expect(client.accept).toHaveBeenCalledWith([file('a')]);
    expect(host.querySelector('[role=status]')?.textContent).toBe('1 file accepted.');
    expect(host.textContent).toContain('No file is gone or changed.');
});

test('another page opened meanwhile is the one that is read again', async () => {
    client.page.mockImplementation(async (_source, number) => page([file(`on-${number}`)], 60));
    let answer = () => {};
    client.accept.mockImplementation(
        () => new Promise((resolve) => (answer = () => resolve({ done: 1, failed: [] }))),
    );
    await show();
    await press('Accept the new file of Title on-1');
    await show(2);
    await act(async () => answer());
    await settle();
    expect(client.page.mock.calls.map(([, number]) => number)).toEqual([1, 2, 2]);
    expect(host.textContent).toContain('on-2.pdf');
    expect(host.textContent).not.toContain('on-1.pdf');
});

test('all of them are accepted after a question that names their number, in parts', async () => {
    client.page.mockResolvedValue(page([file('a'), file('b')]));
    const many = Array.from({ length: 250 }, (_each, index) => file(String(index)));
    client.acceptable.mockResolvedValue(many);
    client.accept
        .mockResolvedValueOnce({ done: 200, failed: [] })
        .mockResolvedValueOnce({ done: 48, failed: [{ id: '249', reason: 'changed_since' }] });
    await show();
    mockConfirm.mockResolvedValueOnce(false);
    await press('Accept all changed files');
    expect(client.accept).not.toHaveBeenCalled();
    await press('Accept all changed files');
    expect(mockConfirm.mock.calls[1]?.[0].message).toContain('250 files');
    expect(client.accept.mock.calls.map(([rows]) => rows.length)).toEqual([200, 50]);
    expect(host.querySelector('[role=status]')?.textContent).toMatch(
        /^248 files accepted\. 1 was left out/,
    );
});

test('what was accepted before the site stopped answering is still told', async () => {
    client.page.mockResolvedValue(page([file('a'), file('b')]));
    client.acceptable.mockResolvedValue(Array.from({ length: 201 }, (_e, i) => file(String(i))));
    client.accept
        .mockResolvedValueOnce({ done: 200, failed: [] })
        .mockRejectedValueOnce(new SourcesError('offline'));
    await show();
    await press('Accept all changed files');
    expect(host.querySelector('[role=status]')?.textContent).toMatch(
        /^200 files accepted\. The site did not answer/,
    );
});

test('nothing is asked when each file needs a look of its own', async () => {
    client.page.mockResolvedValue(page([file('a', { doubt: 'format' }), file('b')]));
    client.acceptable.mockResolvedValue([]);
    await show();
    await press('Accept all changed files');
    expect(mockConfirm).not.toHaveBeenCalled();
    expect(host.textContent).toContain('Look at them one by one.');
});

test('a failed reading can be tried again, and a long list has pages', async () => {
    client.page.mockRejectedValueOnce(new SourcesError('offline'));
    await show();
    client.page.mockResolvedValue(page([file('a')], 120));
    await press('Try again');
    expect(host.querySelector('nav')?.textContent).toBe('Page 1 of 3Next');
    expect(host.querySelector('nav a')?.getAttribute('href')).toBe('/?page=2');
});

test('the client reads every changed file and leaves out those that need a look', async () => {
    const full = Array.from({ length: 200 }, (_each, index) => file(String(index)));
    mockAnswer = (path) =>
        path.includes('page=1&')
            ? page(full, 203)
            : page([file('x', { doubt: 'format' }), file('y', { may_accept: false }), file('z')]);
    const real = createLinksClient({ rest_url: 'https://library.test/', rest_nonce: 'n' });
    const found = await real.acceptable('one');
    expect(found).toHaveLength(201);
    expect(found.at(-1)?.id).toBe('z');
    expect(mockCalls.map(({ path }) => path)).toEqual([
        'source-links?source=one&state=changed&page=1&per_page=200',
        'source-links?source=one&state=changed&page=2&per_page=200',
    ]);
    mockAnswer = () => ({ done: 1, failed: [] });
    await real.accept([file('z')]);
    expect(mockCalls.at(-1)).toEqual({
        method: 'POST',
        path: 'source-links/accept',
        data: { rows: [{ id: 'z', revision: 3 }] },
    });
});
