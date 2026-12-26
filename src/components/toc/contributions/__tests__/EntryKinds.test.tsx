import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { MemoryRouter } from 'react-router-dom';
import { libraryReadResponse } from '../../../../utils/libraryReadRequest';
import { libraryRestTransport } from '../../../../utils/libraryRestTransport';
import { entryFixture, pageFixture } from '../../../contents-entries/entryTestFixture';
import { editorEntry } from '../../test-fixtures/editorTocFixtures';
import type { TocEntry } from '../../types';
import type { EntryFacts, FactChange } from '../contributions';
import EntryKinds from '../EntryKinds';

jest.mock('react-router-dom', () => {
    const { TextEncoder } = jest.requireActual<typeof import('node:util')>('node:util');
    Object.assign(globalThis, { TextEncoder });
    return jest.requireActual('react-router-dom');
});
const mockSettings = {
    is_logged_in: true,
    user_id: 17,
    rest_nonce: 'n',
    rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
};
jest.mock('../../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
jest.mock('../../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../../../utils/libraryReadRequest')>(
        '../../../../utils/libraryReadRequest',
    ),
    libraryReadResponse: jest.fn(),
}));
jest.mock('../../../Modal', () => ({
    __esModule: true,
    default: ({ children, title }: { children: ReactNode; title: string }) => (
        <section aria-label={title}>{children}</section>
    ),
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const transport = jest.mocked(libraryRestTransport);
const search = jest.mocked(libraryReadResponse);
const originalSettings = window.freeLibrarySettings;
const by = (name: string) => [{ name, role: 'author' as const }];
const [heading, paper, reply] = [1, 2, 3].map((index) => editorEntry(index)) as [
    TocEntry,
    TocEntry,
    TocEntry,
];
heading.label = 'First day';
heading.children = [
    { ...paper, label: 'On liberty', contributors: by('J. Carter') },
    { ...reply, label: 'A reply', contributors: by('M. Aro') },
];
const german = {
    version_id: 14,
    entry_id: 'toc_000000000000000000000008',
    label: 'Freiheit',
    item: { id: 10, title: 'Verhandlungen', date_display: '1911', language_code: 'de' },
};
let host: HTMLDivElement;
let root: Root;
let stored: Map<string, EntryFacts>;
let sent: FactChange[][];
let refuse: { status: number; data: unknown } | null;

const http = (data: unknown, status = 200) => ({
    ok: status < 300,
    status,
    data,
    headers: { get: () => null },
});
const settle = () =>
    act(async () => {
        await jest.advanceTimersByTimeAsync(400);
    });
const show = async () => {
    await act(async () =>
        root.render(
            <MemoryRouter>
                <EntryKinds versionId={11} revision={3} entries={[heading]} />
            </MemoryRouter>,
        ),
    );
};
const open = async () => {
    const details = host.querySelector('details');
    if (!details) throw new Error('Missing details');
    await act(async () => {
        details.open = true;
        details.dispatchEvent(new Event('toggle'));
    });
    await settle();
};
const control = <T extends HTMLElement>(label: string): T => {
    const found = [...host.querySelectorAll<T>('button, select, input')].find(
        (each) => each.getAttribute('aria-label') === label || each.textContent === label,
    );
    if (!found) throw new Error(`Missing ${label}`);
    return found;
};
const choose = async (label: string, value: string) => {
    const select = control<HTMLSelectElement>(label);
    await act(async () => {
        select.value = value;
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
};

beforeEach(async () => {
    jest.useFakeTimers();
    window.freeLibrarySettings = { ...originalSettings, ...mockSettings };
    stored = new Map();
    sent = [];
    refuse = null;
    transport.mockImplementation(async ({ method, path, data }) => {
        if (path !== 'tocs/versions/11/contributions') throw new Error(path);
        if (method === 'PUT') {
            const { entries } = data as { entries: FactChange[] };
            sent.push(entries);
            if (refuse) return http(refuse.data, refuse.status);
            for (const { id, genre, same_as: place } of entries) {
                const had = stored.get(id) ?? { id, genre: '', same_as: [], same_as_hidden: 0 };
                stored.set(id, {
                    ...had,
                    genre: genre ?? had.genre,
                    same_as: place === undefined ? had.same_as : place ? [german] : [],
                });
            }
        }
        return http({ version_id: 11, entries: [...stored.values()] });
    });
    search.mockResolvedValue({
        data: pageFixture([
            entryFixture(8, { version_id: 14, label: 'Freiheit' }),
            entryFixture(2, { version_id: 11, label: 'On liberty' }),
        ]),
        headers: { get: () => null },
    });
    host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
    await show();
});
afterEach(async () => {
    await act(async () => root.unmount());
    host.remove();
    window.freeLibrarySettings = originalSettings;
    jest.clearAllMocks();
    jest.useRealTimers();
});

test('asks nothing until somebody opens it, and then lists every entry', async () => {
    expect(transport).not.toHaveBeenCalled();
    await open();
    expect(transport).toHaveBeenCalledTimes(1);
    expect(
        [...host.querySelectorAll('select')].map((each) => each.getAttribute('aria-label')),
    ).toEqual([null, 'What “First day” is', 'What “On liberty” is', 'What “A reply” is']);
    // A heading that names nobody is not a work.
    expect(host.textContent?.match(/Also printed elsewhere\?/g)).toHaveLength(2);
});

test('saves each choice at once and keeps their order', async () => {
    await open();
    await choose('What “On liberty” is', 'address');
    await choose('What “On liberty” is', 'sermon');
    expect(control<HTMLSelectElement>('What “On liberty” is').value).toBe('sermon');
    await settle();
    expect(sent.flat().map(({ genre }) => genre)).toEqual(['address', 'sermon']);
    expect(control<HTMLSelectElement>('What “On liberty” is').value).toBe('sermon');
    expect(host.querySelector('[role=status]')?.textContent).toBe('Saved.');
});

test('sets one kind for all who are named and have none, not for headings', async () => {
    await open();
    expect(host.textContent).toContain('2 entries name a person and have no kind yet:');
    await act(async () => control('Set for all of them').click());
    await settle();
    expect(sent).toEqual([
        [
            { id: paper.id, genre: 'paper' },
            { id: reply.id, genre: 'paper' },
        ],
    ]);
    expect(host.textContent).not.toContain('have no kind yet');
});

test('goes back to what is stored when the server refuses, and says why', async () => {
    await open();
    refuse = { status: 409, data: { code: 'x', message: 'This list has changed.' } };
    await choose('What “A reply” is', 'poem');
    await settle();
    expect(host.querySelector('[role=alert]')?.textContent).toBe('This list has changed.');
    expect(control<HTMLSelectElement>('What “A reply” is').value).toBe('');
    refuse = null;
    await choose('What “A reply” is', 'poem');
    await settle();
    expect(host.querySelector('[role=alert]')).toBeNull();
    expect(control<HTMLSelectElement>('What “A reply” is').value).toBe('poem');
});

test('links the same work in another volume and takes the link away again', async () => {
    await open();
    await act(async () => control('Say where else “On liberty” is printed').click());
    await settle();
    expect(host.querySelector<HTMLInputElement>('input[type=search]')?.value).toBe('J. Carter');
    expect(search.mock.calls[0]?.[0].path).toContain('search=J.%20Carter');
    // The entries of this list are not offered.
    expect(host.querySelectorAll('section li')).toHaveLength(1);
    await act(async () => control('Choose “Freiheit” in “Proceedings”').click());
    await settle();
    expect(sent.at(-1)).toEqual([
        { id: paper.id, same_as: { version_id: 14, entry_id: german.entry_id } },
    ]);
    expect(host.querySelector('section')).toBeNull();
    expect(host.textContent).toContain('Also in: Verhandlungen · 1911 · German · “Freiheit”');
    await act(async () => control('“On liberty” is a work of its own: remove its links').click());
    await settle();
    expect(sent.at(-1)).toEqual([{ id: paper.id, same_as: null }]);
    expect(host.textContent).not.toContain('Verhandlungen');
});

test('an entry that has become a heading can still lose its link, but gets no other', async () => {
    stored.set(paper.id, { id: paper.id, genre: 'section', same_as: [german], same_as_hidden: 0 });
    await open();
    expect(host.querySelector('[aria-label="Say where else “On liberty” is printed"]')).toBeNull();
    await act(async () => control('“On liberty” is a work of its own: remove its links').click());
    await settle();
    expect(sent.at(-1)).toEqual([{ id: paper.id, same_as: null }]);
});

test('does not say that all is saved when one of two changes was refused', async () => {
    await open();
    const usual = transport.getMockImplementation()!;
    // The first is refused after a while, when the second already waits. That one is stored.
    transport.mockImplementationOnce(async () => {
        await new Promise((resolve) => setTimeout(resolve, 100));
        return http({ code: 'x', message: 'This list has changed.' }, 409);
    });
    await choose('What “On liberty” is', 'address');
    transport.mockImplementation(usual);
    await choose('What “A reply” is', 'poem');
    await settle();
    expect(host.querySelector('[role=alert]')?.textContent).toBe('This list has changed.');
    expect(host.textContent).not.toContain('Saved.');
    expect(control<HTMLSelectElement>('What “On liberty” is').value).toBe('');
    expect(control<HTMLSelectElement>('What “A reply” is').value).toBe('poem');
});

test('says that the search failed when a later page finds the session ended', async () => {
    const own = [entryFixture(1, { version_id: 11 })];
    search.mockResolvedValueOnce({
        data: pageFixture(own, { total: 25, pages: 2 }),
        headers: { get: () => null },
    });
    await open();
    await act(async () => control('Say where else “On liberty” is printed').click());
    await settle();
    search.mockRejectedValueOnce(
        Object.assign(new Error('expired'), {
            code: 'rest_cookie_invalid_nonce',
            data: { status: 403 },
        }),
    );
    await act(async () => control('Show more papers and chapters').click());
    await settle();
    expect(host.textContent).not.toContain('No other published table of contents');
    expect(host.querySelector('section [role=alert]')?.textContent).toContain(
        'The search did not answer.',
    );
});

test('shows what is stored when a later slice of many changes is refused', async () => {
    await open();
    const usual = transport.getMockImplementation()!;
    // The change is stored, but its answer is lost.
    transport.mockImplementationOnce(async (options) => {
        await usual(options);
        throw new Error('offline');
    });
    await choose('What “A reply” is', 'poem');
    await settle();
    expect(host.querySelector('[role=alert]')?.textContent).toBe(
        'The connection failed. Below is what is stored now.',
    );
    expect(control<HTMLSelectElement>('What “A reply” is').value).toBe('poem');
});

test('reads once, so that a late answer cannot bring back what was changed since', async () => {
    await open();
    await act(async () => {
        const details = host.querySelector('details')!;
        details.open = false;
        details.dispatchEvent(new Event('toggle'));
    });
    await open();
    expect(transport).toHaveBeenCalledTimes(1);
});

test('does not say that there is nothing while more could be read', async () => {
    const own = Array.from({ length: 20 }, (_, index) =>
        entryFixture(index + 1, { version_id: 11 }),
    );
    search.mockResolvedValue({
        data: pageFixture(own, { total: 25, pages: 2 }),
        headers: { get: () => null },
    });
    await open();
    await act(async () => control('Say where else “On liberty” is printed').click());
    await settle();
    expect(host.textContent).not.toContain('No other published table of contents');
    control('Show more papers and chapters');
});
