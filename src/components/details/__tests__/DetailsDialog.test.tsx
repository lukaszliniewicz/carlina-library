import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import DetailsDialog from '../DetailsDialog';

type Request = { path: string; method?: string; data?: Record<string, unknown> };
const mockRequest = jest.fn<(options: Request) => Promise<unknown>>();
jest.mock('@wordpress/api-fetch', () => ({
    __esModule: true,
    default: (options: Request) => mockRequest(options),
}));
jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({ children, onClose }: { children: ReactNode; onClose: () => void }) => (
        <div role="dialog">
            <button onClick={onClose}>Close</button>
            {children}
        </div>
    ),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('react-router-dom', () => ({
    Link: ({ to, children }: { to: string; children: ReactNode }) => <a href={to}>{children}</a>,
}));
const mockSettings = { rest_nonce: 'n', user_id: 7, is_logged_in: true };
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const origin = (from: string, still: boolean | null, provider = '') => ({
    from,
    provider,
    at: '2026-12-29T05:00:00Z',
    by: null,
    still,
});
const details = (overrides: Record<string, unknown> = {}) => ({
    title: 'Middlemarch',
    fields: [
        { field: 'title', value: 'Middlemarch', mark: 'm-title', origin: origin('epub', true) },
        { field: 'authors', value: ['G. Eliot'], mark: 'm-authors', origin: origin('epub', null) },
        {
            field: 'publisher',
            value: 'Wrong House',
            mark: 'm-publisher',
            origin: origin('lookup', false, 'openlibrary'),
        },
        { field: 'pages', value: '', mark: 'm-pages', origin: null },
        { field: 'isbn', value: '978-0-14-143954-9', mark: 'm-isbn', origin: null },
    ],
    cover: { url: 'https://library.example/a.png', mark: 'm-cover', origin: origin('epub', true) },
    added: null,
    labels: { isbn: 'ISBN' },
    books: true,
    ...overrides,
});
const found = {
    token: 'token-1',
    link: 'https://books.example/1',
    found: [
        { field: 'cover', value: 'https://covers.example/1.jpg', provider: 'google', same: false },
        { field: 'title', value: 'Middlemarch', provider: 'google', same: true },
        { field: 'authors', value: ['George Eliot'], provider: 'google', same: false },
        { field: 'publisher', value: 'Penguin', provider: 'openlibrary', same: false },
        { field: 'pages', value: '810', provider: 'google', same: false },
    ],
};

let root: Root;
let mount: HTMLDivElement;
const onClose = jest.fn<(changed: boolean) => void>();
const text = () => mount.textContent ?? '';
const press = (label: string) =>
    act(async () => {
        const button = [...mount.querySelectorAll('button')].find(
            (each) => each.textContent === label,
        );
        if (!button) throw new Error(`No button “${label}” in: ${text()}`);
        button.click();
    });
const box = (label: string) => {
    const input = [...mount.querySelectorAll('label')]
        .find((each) => each.textContent?.startsWith(label))
        ?.querySelector('input');
    if (!input) throw new Error(`Nothing to tick for “${label}”`);
    return input;
};
const open = async (answers: ((options: Request) => unknown)[]) => {
    for (const answer of answers) mockRequest.mockImplementationOnce(async (each) => answer(each));
    await act(async () => root.render(<DetailsDialog itemId={5} onClose={onClose} />));
};
const refuse =
    (code: string, message = '') =>
    () => {
        throw { code, message };
    };

beforeEach(() => {
    mockRequest.mockReset();
    onClose.mockReset();
    window.freeLibrarySettings = mockSettings as unknown as typeof window.freeLibrarySettings;
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});

describe('details and cover of an item', () => {
    it('says where each detail came from, and claims nothing it does not know', async () => {
        await open([() => details()]);
        expect(mockRequest.mock.calls[0]?.[0].path).toBe('items/5/details');
        expect(text()).toContain('MiddlemarchThe e-book itself');
        expect(text()).toContain('G. EliotWhen it was added: The e-book itself');
        expect(text()).toContain('Changed since. Before: Open Library');
        expect(text()).not.toContain('Pages');
    });

    it('fills what is empty and leaves what would be replaced to the person', async () => {
        await open([() => details(), () => found]);
        await press('Look it up');
        expect(mockRequest.mock.calls[1]?.[0]).toMatchObject({
            path: 'items/5/details/lookup',
            data: { isbn: '9780141439549', provider: 'google' },
        });
        expect(box('Pages').checked).toBe(true);
        expect(
            [box('Cover'), box('Authors'), box('Publisher')].map((each) => each.checked),
        ).toEqual([false, false, false]);
        expect(text()).toContain('Now: Wrong House');
        expect(text()).toContain('The same in both: Title');
    });

    it('sends the names of what is taken with what was seen there, never the values', async () => {
        const after = details({
            cover: { url: 'https://library.example/b.png', mark: 'x', origin: null },
        });
        await open([() => details(), () => found, () => after]);
        await press('Look it up');
        await act(async () => box('Cover').click());
        await press('Take over what is ticked');
        expect(mockRequest.mock.calls[2]?.[0]).toEqual({
            path: 'items/5/details',
            method: 'POST',
            data: { token: 'token-1', take: { pages: 'm-pages', cover: 'm-cover' } },
        });
        expect(text()).toContain('Taken over: Pages, Cover');
        await press('Close');
        expect(onClose).toHaveBeenCalledWith(true);
    });

    it('shows what somebody else wrote meanwhile, and keeps the choice open', async () => {
        const newer = details({
            fields: [{ field: 'pages', value: '799', mark: 'm-new', origin: null }],
        });
        await open([
            () => details(),
            () => found,
            refuse('details_changed', 'Somebody has changed one of these details meanwhile.'),
            () => newer,
        ]);
        await press('Look it up');
        await press('Take over what is ticked');
        expect(mount.querySelector('[role=alert]')?.textContent).toContain('Somebody has changed');
        expect(text()).toContain('Now: 799');
        await press('Close');
        expect(onClose).toHaveBeenCalledWith(false);
    });

    it('does not go on calling a detail the same that somebody changed meanwhile', async () => {
        const changed = details({
            fields: [
                { field: 'title', value: 'Middlemarch, revised', mark: 'm-other', origin: null },
                { field: 'pages', value: '', mark: 'm-new', origin: null },
            ],
        });
        await open([() => details(), () => found, refuse('details_changed'), () => changed]);
        await press('Look it up');
        expect(text()).toContain('The same in both: Title');
        await press('Take over what is ticked');
        expect(text()).not.toContain('The same in both');
        expect(text()).toContain('Now: Middlemarch, revised');
    });

    it('tells the page of a save that ends after the dialog was closed', async () => {
        let finish: (answer: unknown) => void = () => undefined;
        await open([
            () => details(),
            () => found,
            () => new Promise((resolve) => (finish = resolve)),
        ]);
        await press('Look it up');
        await press('Take over what is ticked');
        await press('Close');
        expect(onClose).toHaveBeenLastCalledWith(false);
        act(() => root.render(null));
        await act(async () => finish(details()));
        expect(onClose).toHaveBeenLastCalledWith(true);
    });

    it('explains a name that several people have', async () => {
        await open([() => details(), () => found, refuse('author_name_ambiguous')]);
        await press('Look it up');
        await press('Take over what is ticked');
        expect(mount.querySelector('[role=alert]')?.textContent).toContain('Several people');
    });

    it('searches by title at once when no catalogue knows the ISBN', async () => {
        const row = {
            title: 'Middlemarch',
            author_names: ['George Eliot'],
            author: 'George Eliot',
            year: 2003,
            publication_date: '2003',
            isbn10: '',
            isbn13: '9780141439549',
            thumbnail_url: '',
            infoLink: '',
            provider: 'openlibrary',
        };
        await open([
            () => details(),
            refuse('not_found'),
            () => ({
                books: [row],
                provider: 'openlibrary',
                pagination: { total_pages: 1, current_page: 1 },
            }),
            () => found,
        ]);
        await press('Look it up');
        expect(mount.querySelector('[role=alert]')?.textContent).toContain('Search by title');
        expect(mockRequest.mock.calls[2]?.[0].path).toContain('query=Middlemarch&search_by=title');
        await press('Compare');
        expect(mockRequest.mock.calls[3]?.[0].data).toEqual({
            isbn: '9780141439549',
            provider: 'openlibrary',
        });
        expect(text()).toContain('What to take over');
    });

    it('offers no lookup where catalogues know nothing of the kind', async () => {
        await open([() => details({ books: false })]);
        expect(text()).not.toContain('Look it up');
        expect(mount.querySelector('a')?.getAttribute('href')).toBe('/edit-item/5');
    });
});
