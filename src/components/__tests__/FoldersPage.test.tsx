import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import FoldersPage from '../FoldersPage';

type Request = { path: string; method?: string; data?: Record<string, unknown> };
const mockRequest = jest.fn<(options: Request) => Promise<unknown>>();
jest.mock('@wordpress/api-fetch', () => ({
    __esModule: true,
    default: (options: Request) => mockRequest(options),
}));
jest.mock('../ItemCard', () => ({
    __esModule: true,
    default: ({ item }: { item: { title: string } }) => <article>{item.title}</article>,
}));
jest.mock('../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../Modal', () => ({
    __esModule: true,
    default: ({ children }: { children: ReactNode }) => <div role="dialog">{children}</div>,
}));
jest.mock('../../utils/itemListRecords', () => ({
    LIBRARY_ITEM_PAGE_SIZE: 100,
    readLibraryItemPage: (value: unknown) => value,
}));
const mockShelves = {
    status: 'ready',
    rows: [{ id: 9, title: 'Old shelf', visibility: 'public' }],
    reload: jest.fn(async () => undefined),
};
jest.mock('../form/useCollectionChoices', () => ({ useCollectionChoices: () => mockShelves }));
jest.mock('../../contexts/SettingsContext', () => ({
    useSettings: () => ({ is_editor_or_admin: true }),
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const ID = '11111111-1111-4111-8111-111111111111';
const level = (part: Record<string, unknown> = {}) => ({
    source: { id: ID, name: 'Books' },
    folder: '',
    folders: [],
    works: [],
    total: 0,
    ...part,
});
const folder = (name: string, works = 1) => ({ name, path: name, works });

let root: Root;
let mount: HTMLDivElement;
let answers: Record<string, (options: Request) => unknown>;
const text = () => mount.textContent ?? '';
const press = (label: string) =>
    act(async () => {
        const button = [...mount.querySelectorAll('button')].find(
            (each) => each.textContent === label,
        );
        if (!button) throw new Error(`No button “${label}” in: ${text()}`);
        button.click();
    });
const write = (input: HTMLInputElement | HTMLSelectElement, value: string) =>
    act(async () => {
        const prototype = Object.getPrototypeOf(input) as object;
        Object.getOwnPropertyDescriptor(prototype, 'value')?.set?.call(input, value);
        input.dispatchEvent(
            new Event(input.tagName === 'SELECT' ? 'change' : 'input', { bubbles: true }),
        );
    });
const find = <T extends Element>(selector: string): T => {
    const found = mount.querySelector<T>(selector);
    if (!found) throw new Error(`No ${selector}`);
    return found;
};
const open = (address = '/folders') =>
    act(async () =>
        root.render(
            <MemoryRouter initialEntries={[address]}>
                <FoldersPage />
            </MemoryRouter>,
        ),
    );
const sent = (method: string) =>
    mockRequest.mock.calls.map(([options]) => options).filter((each) => each.method === method);

beforeEach(() => {
    answers = {};
    mockRequest.mockReset();
    mockRequest.mockImplementation(async (options) => {
        const key = Object.keys(answers).find((each) =>
            `${options.method ?? 'GET'} ${options.path}`.startsWith(each),
        );
        if (!key) throw new Error(`Nothing answers ${options.method ?? 'GET'} ${options.path}`);
        return answers[key]?.(options);
    });
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});

describe('the library by its folders', () => {
    it('shows the folders with their works, and what lies here in the order it was told', async () => {
        answers['GET source-folders?'] = () =>
            level({
                folder: 'Fiction',
                folders: [{ name: 'Novels & more', path: 'Fiction/Novels & more', works: 14 }],
                works: [7, 3],
                total: 16,
            });
        answers['GET items?'] = () => [
            { id: 3, title: 'Second' },
            { id: 7, title: 'First' },
        ];
        await open(`/folders?source=${ID}&folder=Fiction`);
        expect(mockRequest.mock.calls[0]?.[0].path).toBe(
            `source-folders?source=${ID}&folder=Fiction`,
        );
        expect(mockRequest.mock.calls[1]?.[0].path).toContain('include=7,3&');
        expect([...mount.querySelectorAll('article')].map((each) => each.textContent)).toEqual([
            'First',
            'Second',
        ]);
        expect(find('h1').textContent).toBe('Fiction');
        expect(text()).toContain('16 works');
        expect([...mount.querySelectorAll('a')].map((each) => each.getAttribute('href'))).toEqual([
            '/folders',
            `/folders?source=${ID}`,
            `/folders?source=${ID}&folder=Fiction%2FNovels+%26+more`,
        ]);
    });

    it('begins with the sources when there are several', async () => {
        answers['GET source-folders?'] = () => ({
            sources: [
                { id: ID, name: 'Books', works: 3 },
                { id: 'other', name: 'Papers', works: 1 },
            ],
            unread: 1,
        });
        await open();
        expect(text()).toContain('Not all sources could be read.');
        expect(text()).toContain('Books');
        expect(find<HTMLAnchorElement>('li:nth-child(2) a').getAttribute('href')).toBe(
            '/folders?source=other',
        );
    });

    it('finds a folder among many, whatever its accents and case', async () => {
        answers['GET source-folders?'] = () =>
            level({
                folders: [
                    ...Array.from({ length: 70 }, (_, index) => folder(`Shelf ${index}`)),
                    folder('Żywoty'),
                ],
                total: 71,
            });
        await open();
        expect(mount.querySelectorAll('ul li')).toHaveLength(60);
        await press('Show more');
        expect(mount.querySelectorAll('ul li')).toHaveLength(71);
        await write(find<HTMLInputElement>('input[type=search]'), 'zyw');
        expect(find('ul').textContent).toContain('Żywoty');
        expect(mount.querySelectorAll('ul li')).toHaveLength(1);
    });

    it('can be asked again after a failure', async () => {
        answers['GET source-folders?'] = () => Promise.reject(new Error('down'));
        await open();
        expect(find('[role=alert]').textContent).toContain('could not be read');
        answers['GET source-folders?'] = () => level({ folders: [folder('Here now')], total: 1 });
        await press('Try again');
        expect(text()).toContain('Here now');
    });
});

describe('a collection from a folder', () => {
    const ids = Array.from({ length: 450 }, (_, index) => index + 1);
    const receipt = ({ path, data }: Request) => ({
        id: Number(path.split('/')[1]),
        ...data,
        added_count: (data?.add_item_ids as number[]).length,
        removed_count: 0,
        changed: true,
    });
    beforeEach(() => {
        answers['GET source-folders?source=' + ID + '&deep=1'] = () => ({ works: ids });
        answers['GET source-folders?'] = () =>
            level({ folders: [folder('Fiction', 450)], total: 450 });
        answers['GET collections/'] = () => ({ permalink: 'https://library.example/c/books/' });
        answers['POST collections'] = () => ({ id: 5 });
        answers['PATCH collections/'] = receipt;
    });

    it('gets the name of the folder and all works below, some at a time', async () => {
        await open();
        await press('Make a collection');
        expect(find<HTMLInputElement>('[role=dialog] input[type=text]').value).toBe('Books');
        await press('Create collection');
        expect(sent('POST')[0]?.data).toMatchObject({ title: 'Books', visibility: 'public' });
        expect(sent('PATCH').map(({ data }) => (data?.add_item_ids as number[]).length)).toEqual([
            200, 200, 50,
        ]);
        expect(text()).toContain('Added to the collection: 450 works.');
        expect(find('[role=dialog] a').getAttribute('href')).toBe(
            'https://library.example/c/books/',
        );
    });

    it('goes on where it stopped, with the same collection', async () => {
        let times = 0;
        answers['PATCH collections/'] = (options) => {
            times += 1;
            if (times === 2) throw new Error('down');
            return receipt(options);
        };
        await open();
        await press('Make a collection');
        await press('Create collection');
        expect(find('[role=dialog] [role=alert]').textContent).toContain('200 of 450');
        // One of the works has gone meanwhile.
        answers['GET source-folders?source=' + ID + '&deep=1'] = () => ({
            works: ids.filter((id) => id !== 300),
        });
        await press('Go on');
        expect(sent('POST')).toHaveLength(1);
        expect((sent('PATCH').at(-1)?.data?.add_item_ids as number[]).at(-1)).toBe(450);
        expect(text()).toContain('Added to the collection: 449 works.');
    });

    it('does not call works known that an unheard answer added', async () => {
        let heard = false;
        answers['PATCH collections/'] = (options) => {
            if (!heard) {
                heard = true;
                throw new Error('lost');
            }
            return { ...receipt(options), added_count: 0, changed: false };
        };
        await open();
        await press('Make a collection');
        await press('Create collection');
        await press('Go on');
        expect(text()).toContain('In the collection now: 450 works.');
        expect(text()).not.toContain('were in it already');
    });

    it('says in the same breath that the catalogue lags behind', async () => {
        answers['PATCH collections/'] = (options) =>
            Promise.reject(
                Object.assign(new Error('cache'), {
                    code: 'collection_membership_committed_cache_failed',
                    data: { membership_committed: true, receipt: receipt(options) },
                }),
            );
        await open();
        await press('Make a collection');
        await press('Create collection');
        expect(find('[role=dialog] [role=status]').textContent).toBe(
            'Added to the collection: 450 works. The catalogue may show this a little later.',
        );
    });

    it('says so when the collections could not be read', async () => {
        mockShelves.status = 'error';
        await open();
        await press('Make a collection');
        await act(async () =>
            find<HTMLInputElement>('[role=dialog] input[id$="-existing"]').click(),
        );
        expect(find('[role=dialog]').textContent).toContain('Collections could not be loaded.');
        await press('Retry');
        expect(mockShelves.reload).toHaveBeenCalled();
        expect(mount.ownerDocument.activeElement?.tagName).toBe('SELECT');
        mockShelves.status = 'ready';
    });

    it('adds to an existing collection', async () => {
        await open();
        await press('Make a collection');
        await act(async () =>
            find<HTMLInputElement>('[role=dialog] input[id$="-existing"]').click(),
        );
        // Each label belongs to one field.
        const named = [...mount.querySelectorAll('[role=dialog] [id]')].map((each) => each.id);
        expect(new Set(named).size).toBe(named.length);
        await write(find<HTMLSelectElement>('[role=dialog] select'), '9');
        await press('Add to the collection');
        expect(sent('POST')).toHaveLength(0);
        expect(sent('PATCH')[0]?.path).toBe('collections/9/items');
        await press('Close');
        answers['PATCH collections/'] = (options) => ({
            ...receipt(options),
            added_count: 0,
            changed: false,
        });
        await press('Make a collection');
        await act(async () =>
            find<HTMLInputElement>('[role=dialog] input[id$="-existing"]').click(),
        );
        await write(find<HTMLSelectElement>('[role=dialog] select'), '9');
        await press('Add to the collection');
        expect(text()).toContain('All of them were in the collection already.');
    });

    it('goes back to the name when the collection was refused', async () => {
        answers['POST collections'] = () =>
            Promise.reject(
                Object.assign(new Error('no'), { code: 'bad_request', data: { status: 400 } }),
            );
        await open();
        await press('Make a collection');
        await write(find<HTMLInputElement>('[role=dialog] input[type=text]'), 'Taken');
        await press('Create collection');
        expect(find('[role=dialog] [role=alert]').textContent).toContain('did not work');
        await press('Try again');
        expect(find<HTMLInputElement>('[role=dialog] input[type=text]').value).toBe('Taken');
        expect(sent('PATCH')).toHaveLength(0);
    });

    it('adds nothing when it is unclear whether the collection was made', async () => {
        answers['POST collections'] = () => Promise.reject(new Error('lost'));
        await open();
        await press('Make a collection');
        await press('Create collection');
        expect(find('[role=dialog] [role=alert]').textContent).toContain('It is not clear');
        expect(sent('PATCH')).toHaveLength(0);
    });
});
