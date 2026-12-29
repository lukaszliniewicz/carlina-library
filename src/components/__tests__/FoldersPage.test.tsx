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
const folder = (name: string, works = 1) => ({ name, path: name, works, folders: false });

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

const NOVELS = 'Fiction/Novels & more';
const shelves: Record<string, unknown> = {
    '': level({
        folders: [{ ...folder('Fiction', 16), folders: true }, folder('Żywoty')],
        total: 17,
    }),
    Fiction: level({
        folder: 'Fiction',
        folders: [{ name: 'Novels & more', path: NOVELS, works: 14, folders: true }],
        works: [7, 3],
        total: 16,
    }),
    [NOVELS]: level({ folder: NOVELS, works: [5], total: 5 }),
};
/** A server with one source, which also answers for the works. */
const serve = () => {
    answers['GET source-folders?'] = ({ path }) => {
        const asked = new URLSearchParams(path.split('?')[1]);
        return asked.get('deep') ? { works: [9, 7, 3] } : shelves[asked.get('folder') ?? ''];
    };
    answers['GET items?'] = ({ path }) =>
        (/include=([\d,]+)/.exec(path)?.[1] ?? '')
            .split(',')
            .map((id) => ({ id: Number(id), title: `Work ${id}` }))
            .reverse();
};
const wide = (matches: boolean) =>
    Object.defineProperty(window, 'matchMedia', {
        configurable: true,
        value: () => ({ matches, addEventListener: jest.fn(), removeEventListener: jest.fn() }),
    });
const shown = () => [...mount.querySelectorAll('article')].map((each) => each.textContent);
const requests = () => mockRequest.mock.calls.map(([{ path }]) => path);
/** The rows of the tree, those with folders in them marked as open or closed. */
const tree = () =>
    [...mount.querySelectorAll('aside [data-folder-row]')].map((row) => {
        const state = row.querySelector('button')?.getAttribute('aria-expanded');
        const name = row.querySelector('a > span')?.textContent ?? '';
        return `${state ? (state === 'true' ? '- ' : '+ ') : ''}${name}`;
    });
const row = (name: string) => {
    const found = [...mount.querySelectorAll<HTMLAnchorElement>('aside a')].find(
        (each) => each.firstElementChild?.textContent === name,
    );
    if (!found) throw new Error(`No ${name} in the tree`);
    return found;
};
const key = (name: string) =>
    act(async () => {
        mount.ownerDocument.activeElement?.dispatchEvent(
            new KeyboardEvent('keydown', { key: name, bubbles: true, cancelable: true }),
        );
    });
beforeEach(() => {
    window.localStorage.clear();
    wide(true);
});

describe('the library by its folders', () => {
    it('opens the tree at the present folder, and shows its works beside it by title', async () => {
        serve();
        await open(`/folders?source=${ID}&folder=Fiction`);
        expect(tree()).toEqual(['- Books', '- Fiction', '+ Novels & more', 'Żywoty']);
        expect(row('Fiction').getAttribute('aria-current')).toBe('page');
        expect(row('Novels & more').getAttribute('href')).toBe(
            `/folders?source=${ID}&folder=Fiction%2FNovels+%26+more`,
        );
        expect(find('h1').textContent).toBe('Fiction');
        // The only source is where one begins: it is not asked for a second time.
        expect(requests().filter((path) => path === 'source-folders?')).toHaveLength(1);
        expect(requests()).not.toContain(`source-folders?source=${ID}`);
        // Also what lies in the folders inside, in the order that was told.
        expect(shown()).toEqual(['Work 9', 'Work 7', 'Work 3']);
        await act(async () => find<HTMLInputElement>('main input, input[type=checkbox]').click());
        expect(shown()).toEqual(['Work 7', 'Work 3']);
        await act(async () => root.unmount());
        root = createRoot(mount);
        await open(`/folders?source=${ID}&folder=Fiction`);
        expect(shown()).toEqual(['Work 7', 'Work 3']);
    });

    it('reads a folder when it is opened, and once only', async () => {
        serve();
        await open();
        expect(tree()).toEqual(['- Books', '+ Fiction', 'Żywoty']);
        const before = requests().length;
        const toggle = () =>
            act(async () => find<HTMLButtonElement>('[aria-label="Folders in Fiction"]').click());
        await toggle();
        expect(tree()).toEqual(['- Books', '- Fiction', '+ Novels & more', 'Żywoty']);
        await toggle();
        await toggle();
        expect(requests()).toHaveLength(before + 1);
        // Only the tree opened. One is still where one was.
        expect(find('h1').textContent).toBe('Books');
        await act(async () => row('Novels & more').click());
        expect(find('h1').textContent).toBe('Novels & more');
        expect(shown()).toEqual(['Work 5']);
    });

    it('goes through the tree with the arrows', async () => {
        serve();
        await open();
        const at = () => mount.ownerDocument.activeElement?.firstElementChild?.textContent;
        row('Books').focus();
        await key('ArrowDown');
        expect(at()).toBe('Fiction');
        await key('ArrowRight');
        expect(tree()[1]).toBe('- Fiction');
        await key('ArrowRight');
        expect(at()).toBe('Novels & more');
        await key('ArrowLeft');
        expect(at()).toBe('Fiction');
        await key('ArrowLeft');
        expect(tree()[1]).toBe('+ Fiction');
        await key('ArrowUp');
        await key('ArrowUp');
        expect(at()).toBe('Books');
    });

    it('has the folders in the page and the tree in a drawer where there is no room beside', async () => {
        wide(false);
        serve();
        await open(`/folders?source=${ID}&folder=Fiction`);
        expect(mount.querySelector('aside')).toBeNull();
        expect(find('ul[aria-label=Folders] a').getAttribute('href')).toContain('Novels');
        expect(find('button[aria-haspopup=dialog]').textContent).toBe('All folders');
    });

    it('does not bring the drawer back when the window was wide in between', async () => {
        const heard = new Set<() => void>();
        let matches = false;
        Object.defineProperty(window, 'matchMedia', {
            configurable: true,
            value: () => ({
                get matches() {
                    return matches;
                },
                addEventListener: (_: string, listener: () => void) => heard.add(listener),
                removeEventListener: (_: string, listener: () => void) => heard.delete(listener),
            }),
        });
        const turn = (wider: boolean) =>
            act(async () => {
                matches = wider;
                heard.forEach((listener) => listener());
            });
        serve();
        await open();
        const drawer = () => find('button[aria-haspopup=dialog]').getAttribute('aria-expanded');
        await press('All folders');
        expect(drawer()).toBe('true');
        await turn(true);
        expect(mount.querySelector('aside')).not.toBeNull();
        await turn(false);
        expect(drawer()).toBe('false');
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
        expect(tree()).toEqual(['+ Books', '+ Papers']);
        expect(text()).toContain('Not all sources could be read.');
        expect(find<HTMLAnchorElement>('li:nth-child(2) a').getAttribute('href')).toBe(
            '/folders?source=other',
        );
    });

    it('finds a folder among many, whatever its accents and case', async () => {
        answers['GET source-folders?'] = () =>
            level({
                folders: [
                    ...Array.from({ length: 230 }, (_, index) => folder(`Shelf ${index}`)),
                    folder('Żywoty'),
                ],
                total: 231,
            });
        await open();
        expect(tree()).toHaveLength(201);
        await press('Show more');
        expect(tree()).toHaveLength(232);
        await write(find<HTMLInputElement>('input[type=search]'), 'zyw');
        expect(tree()).toEqual(['- Books', 'Żywoty']);
        await write(find<HTMLInputElement>('input[type=search]'), 'nothing like it');
        expect(text()).toContain('No open folder has such a name.');
    });

    it('lets one close a folder in which something was found', async () => {
        const many = Array.from({ length: 12 }, (_, index) => folder(`Shelf ${index}`));
        answers['GET source-folders?'] = ({ path }) =>
            path.includes('folder=Fiction')
                ? level({ folder: 'Fiction', folders: [folder('Fiction/Novels')], total: 1 })
                : level({
                      folders: [{ ...folder('Fiction'), folders: true }, ...many],
                      total: 13,
                  });
        await open(`/folders?source=${ID}&folder=Fiction`);
        const field = find<HTMLInputElement>('input[type=search]');
        const toggle = () =>
            act(async () => find<HTMLButtonElement>('[aria-label="Folders in Fiction"]').click());
        await write(field, 'novels');
        expect(tree()).toEqual(['- Books', '- Fiction', 'Fiction/Novels']);
        await toggle();
        expect(tree()).toEqual(['- Books', '+ Fiction']);
        await toggle();
        expect(tree()).toHaveLength(3);
        await toggle();
        // The next search shows again what it finds.
        await write(field, 'novel');
        expect(tree()).toHaveLength(3);
    });

    it('can be asked again after a failure, on the page and in the tree', async () => {
        answers['GET source-folders?'] = () => Promise.reject(new Error('down'));
        await open();
        expect(find('[role=alert]').textContent).toContain('could not be read');
        serve();
        await press('Try again');
        expect(find('h1').textContent).toBe('Books');
        answers['GET source-folders?'] = () => Promise.reject(new Error('down'));
        await act(async () => find<HTMLButtonElement>('[aria-label="Folders in Fiction"]').click());
        serve();
        await act(async () => find<HTMLButtonElement>('aside [role=status] button').click());
        expect(tree()).toContain('+ Novels & more');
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
        answers['GET items?'] = () => [];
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
