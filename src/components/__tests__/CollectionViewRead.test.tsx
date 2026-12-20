import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import type { LibraryListItem } from '../../utils/itemListRecords';

interface ShareProbe {
    isOpen: boolean;
    entityId: number;
    visibility?: string;
    onVisibilityChange?: (value: string) => void;
}
jest.mock('../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../utils/libraryReadRequest')>(
        '../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
jest.mock('react-router-dom', () => ({
    useParams: () => ({ slug: mockRoute.slug }),
    useLocation: () => ({ key: mockRoute.key }),
    Link: ({ to, children }: { to: string; children: ReactNode }) => <a href={to}>{children}</a>,
}));
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../hooks/useShareToken', () => ({
    __esModule: true,
    default: () => mockToken.value,
    shareTokenHeaders: (token: string, items: boolean) =>
        token
            ? {
                  [items ? 'X-Free-Library-Collection-Share-Token' : 'X-Free-Library-Share-Token']:
                      token,
              }
            : {},
}));
jest.mock('../ItemCard', () => ({
    __esModule: true,
    default: ({
        item,
        onEmbed,
        onRemove,
    }: {
        item: LibraryListItem;
        onEmbed?: () => void;
        onRemove?: () => void;
    }) => (
        <div data-testid={`item-${item.id}`}>
            {item.title}
            <button type="button" onClick={onEmbed}>{`Embed ${item.id}`}</button>
            {onRemove && <button type="button" onClick={onRemove}>{`Remove ${item.id}`}</button>}
        </div>
    ),
}));
jest.mock('../modals/ShareModal', () => ({
    __esModule: true,
    default: (props: ShareProbe) => {
        mockShareProps = props;
        return props.isOpen ? (
            <div data-testid="share" data-id={props.entityId} data-visibility={props.visibility} />
        ) : null;
    },
}));
jest.mock('../modals/EmbedModal', () => ({
    __esModule: true,
    default: ({ itemId }: { itemId: number }) => <div data-testid="embed" data-id={itemId} />,
}));

import { libraryReadRequest } from '../../utils/libraryReadRequest';
import CollectionView from '../CollectionView';
import { collectionFixture } from '../collection-view/testFixture';
import { itemFixture } from '../my-library/itemTestFixture';

const mockedFetch =
    jest.mocked<(options: Parameters<typeof libraryReadRequest>[0]) => Promise<unknown>>(
        libraryReadRequest,
    );
const mockRoute = { slug: 'one', key: 'entry-0' };
let entryCounter = 0;
const mockSettings = {
    rest_url: 'https://example.test/wp-json/free-library/v1/',
    is_logged_in: false,
    user_id: 0,
    rest_nonce: '',
};
const mockToken = { value: '' };
let mockShareProps: ShareProbe | null = null;
const originalSettings = Object.getOwnPropertyDescriptor(window, 'freeLibrarySettings');
const originalInitial = window.freeLibraryInitialState;
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
let root: Root;

function required<T>(value: T | null | undefined): T {
    if (value === undefined || value === null)
        throw new Error('Missing collection-read fixture value.');
    return value;
}
function deferred() {
    let resolve: ((value: unknown) => void) | undefined;
    let reject: ((value: unknown) => void) | undefined;
    const promise = new Promise<unknown>((yes, no) => {
        resolve = yes;
        reject = no;
    });
    return {
        promise,
        resolve: (value: unknown) => required(resolve)(value),
        reject: (value: unknown) => required(reject)(value),
    };
}
async function render(initialData?: unknown) {
    await act(async () => {
        root.render(<CollectionView initialData={initialData} />);
    });
    await act(async () => {});
}
function button(label: string): HTMLButtonElement {
    return required(
        Array.from(document.querySelectorAll('button')).find(
            (candidate) => candidate.textContent === label,
        ),
    );
}
const normal = (overrides: Parameters<typeof collectionFixture>[0] = {}) =>
    collectionFixture({ slug: 'one', ...overrides });

beforeEach(() => {
    document.body.innerHTML = '<div id="collection-test"></div>';
    root = createRoot(required(document.getElementById('collection-test')));
    mockRoute.slug = 'one';
    entryCounter += 1;
    mockRoute.key = `entry-${entryCounter}`;
    mockToken.value = '';
    mockShareProps = null;
    Object.assign(mockSettings, {
        is_logged_in: false,
        user_id: 0,
        rest_nonce: '',
        rest_url: 'https://example.test/wp-json/free-library/v1/',
    });
    Object.defineProperty(window, 'freeLibrarySettings', {
        configurable: true,
        value: mockSettings,
    });
    delete window.freeLibraryInitialState;
    mockedFetch.mockReset();
});
afterEach(() => {
    act(() => root.unmount());
    if (originalSettings) Object.defineProperty(window, 'freeLibrarySettings', originalSettings);
    else Reflect.deleteProperty(window, 'freeLibrarySettings');
    if (originalInitial) window.freeLibraryInitialState = originalInitial;
    else delete window.freeLibraryInitialState;
});

describe('owned collection detail reads', () => {
    test('nonce refusal offers session reload without adopting fresh credentials', async () => {
        mockedFetch.mockRejectedValue({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } });
        await render();
        expect(document.querySelector('[role="alert"]')?.textContent).toContain(
            'Your session could not be verified.',
        );
        expect(button('Reload library')).toBeDefined();
        expect(mockedFetch).toHaveBeenCalledTimes(1);
    });
    test('a complete normal seed renders without requests or refetching for local sort', async () => {
        window.freeLibraryInitialState = { route: 'collection', params: { slug: 'one' } };
        const seed = {
            collection: normal({ item_count: 1, items: [{ id: 1 }] }),
            items: [itemFixture({ title: 'Seed item' })],
        };
        await render(seed);
        expect(document.body.textContent).toContain('Seed item');
        const sort = required(document.querySelector('select'));
        act(() => {
            sort.value = 'title';
            sort.dispatchEvent(new Event('change', { bubbles: true }));
        });
        expect(mockedFetch).not.toHaveBeenCalled();
    });

    test('back from an item restores the search and sort of that history entry only', async () => {
        window.freeLibraryInitialState = { route: 'collection', params: { slug: 'one' } };
        const seed = () => ({
            collection: normal({ item_count: 2, items: [{ id: 1 }, { id: 2 }] }),
            items: [
                itemFixture({ id: 1, title: 'Zeta congress' }),
                itemFixture({ id: 2, title: 'Alpha' }),
            ],
        });
        const searchBox = () =>
            required(document.querySelector<HTMLInputElement>('input[type="search"]'));
        const sortBox = () => required(document.querySelector('select'));
        await render(seed());
        act(() => {
            const setValue = required(
                Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set,
            );
            setValue.call(searchBox(), 'congress');
            searchBox().dispatchEvent(new Event('input', { bubbles: true }));
        });
        act(() => {
            sortBox().value = 'title';
            sortBox().dispatchEvent(new Event('change', { bubbles: true }));
        });
        expect(document.querySelector('[data-testid="item-2"]')).toBeNull();

        // Opening an item replaces the view; going back mounts it again on the same entry.
        await act(async () => {
            root.render(<p>item page</p>);
        });
        await render(seed());
        expect(searchBox().value).toBe('congress');
        expect(sortBox().value).toBe('title');
        expect(document.querySelector('[data-testid="item-1"]')).not.toBeNull();
        expect(document.querySelector('[data-testid="item-2"]')).toBeNull();

        // A new visit to the same collection is a new entry and starts afresh.
        mockRoute.key = 'entry-new-visit';
        await act(async () => {
            root.render(<p>elsewhere</p>);
        });
        await render(seed());
        expect(searchBox().value).toBe('');
        expect(sortBox().value).toBe('collection');
        expect(document.querySelector('[data-testid="item-2"]')).not.toBeNull();
    });

    test('a jump to another entry of the same collection shows and keeps that entry own controls', async () => {
        window.freeLibraryInitialState = { route: 'collection', params: { slug: 'one' } };
        const seed = {
            collection: normal({ item_count: 2, items: [{ id: 1 }, { id: 2 }] }),
            items: [
                itemFixture({ id: 1, title: 'Zeta congress' }),
                itemFixture({ id: 2, title: 'Alpha' }),
            ],
        };
        const searchBox = () =>
            required(document.querySelector<HTMLInputElement>('input[type="search"]'));
        const type = (value: string) =>
            act(() => {
                required(
                    Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set,
                ).call(searchBox(), value);
                searchBox().dispatchEvent(new Event('input', { bubbles: true }));
            });
        mockRoute.key = 'entry-a';
        await render(seed);
        type('congress');
        // A later entry of the same collection, reached without unmounting the view.
        mockRoute.key = 'entry-b';
        await render(seed);
        expect(searchBox().value).toBe('');
        type('alpha');
        // Back to the first entry straight from the history menu: still mounted.
        mockRoute.key = 'entry-a';
        await render(seed);
        expect(searchBox().value).toBe('congress');
        mockRoute.key = 'entry-b';
        await render(seed);
        expect(searchBox().value).toBe('alpha');
    });

    test('removing a member drops its card and lowers the header count at once', async () => {
        window.freeLibraryInitialState = { route: 'collection', params: { slug: 'one' } };
        await render({
            collection: normal({ item_count: 2, items: [{ id: 1 }, { id: 2 }] }),
            items: [
                itemFixture({ id: 1, title: 'First member' }),
                itemFixture({ id: 2, title: 'Second member' }),
            ],
        });
        expect(document.body.textContent).toContain('2 items');
        act(() => button('Remove 1').click());
        expect(document.querySelector('[data-testid="item-1"]')).toBeNull();
        expect(document.querySelector('[data-testid="item-2"]')).not.toBeNull();
        expect(document.body.textContent).toContain('1 item');
    });

    test('newest first follows the displayed publication dates, not their leading year', async () => {
        window.freeLibraryInitialState = { route: 'collection', params: { slug: 'one' } };
        const items = [
            itemFixture({ id: 1, title: 'May', date_display: 'May 2024' }),
            itemFixture({ id: 2, title: 'Year', date_display: '2024' }),
            itemFixture({ id: 3, title: 'Undated', date_display: '' }),
        ];
        await render({
            collection: normal({ item_count: 3, items: items.map((item) => ({ id: item.id })) }),
            items,
        });
        const sort = required(document.querySelector('select'));
        act(() => {
            sort.value = 'newest';
            sort.dispatchEvent(new Event('change', { bubbles: true }));
        });
        expect(
            Array.from(document.querySelectorAll('[data-testid^="item-"]')).map((node) =>
                node.getAttribute('data-testid'),
            ),
        ).toEqual(['item-1', 'item-2', 'item-3']);
    });

    test('a100-of101 SSR seed refetches complete membership in serial100 batches and collection order', async () => {
        window.freeLibraryInitialState = { route: 'collection', params: { slug: 'one' } };
        const collection = normal({
            item_count: 101,
            items: Array.from({ length: 101 }, (_, index) => ({ id: index + 1 })),
        });
        mockedFetch.mockImplementation((options) => {
            const path = String(options.path);
            if (path.startsWith('collections/slug/')) return Promise.resolve(collection);
            const ids = (new URLSearchParams(path.split('?')[1]).get('include') ?? '')
                .split(',')
                .map(Number);
            return Promise.resolve(
                ids.reverse().map((id) => itemFixture({ id, title: `Item ${id}` })),
            );
        });
        await render({
            collection,
            items: Array.from({ length: 100 }, (_, index) => itemFixture({ id: index + 1 })),
        });
        const cards = document.querySelectorAll('[data-testid^="item-"]');
        expect(cards).toHaveLength(100);
        expect(cards[0]?.textContent).toContain('Item 1');
        act(() => button('Show more').click());
        const expanded = document.querySelectorAll('[data-testid^="item-"]');
        expect(expanded).toHaveLength(101);
        expect(expanded[100]?.textContent).toContain('Item 101');
        const batches = mockedFetch.mock.calls.filter(([options]) =>
            String(options.path).startsWith('items?'),
        );
        expect(batches).toHaveLength(2);
        expect(
            new URLSearchParams(String(required(batches[0])[0].path).split('?')[1])
                .get('include')
                ?.split(','),
        ).toHaveLength(100);
        expect(required(batches[1])[0].path).toContain('include=101&per_page=100&collection_id=11');
        expect(new Set(mockedFetch.mock.calls.map(([options]) => options.signal)).size).toBe(1);
        expect(required(mockedFetch.mock.calls[0])[0].signal).toBeInstanceOf(AbortSignal);
    });

    test('a failed late item batch keeps the items already read and retry completes them', async () => {
        const collection = normal({
            item_count: 101,
            items: Array.from({ length: 101 }, (_, index) => ({ id: index + 1 })),
        });
        let failSecond = true;
        mockedFetch.mockImplementation((options) => {
            const path = String(options.path);
            if (path.startsWith('collections/slug/')) return Promise.resolve(collection);
            const ids = (new URLSearchParams(path.split('?')[1]).get('include') ?? '')
                .split(',')
                .map(Number);
            if (ids.length > 0 && ids[0] === 101 && failSecond)
                return Promise.reject({ code: 'db_error', data: { status: 500 } });
            return Promise.resolve(ids.map((id) => itemFixture({ id, title: `Item ${id}` })));
        });
        await render();
        expect(document.querySelectorAll('[data-testid^="item-"]')).toHaveLength(100);
        expect(document.querySelector('[role="alert"]')).toBeNull();
        expect(document.querySelector('[role="status"]')?.textContent).toContain(
            'Some items could not be loaded.',
        );
        failSecond = false;
        await act(async () => button('Try again').click());
        await act(async () => {});
        expect(document.querySelectorAll('[data-testid^="item-"]')).toHaveLength(100);
        expect(document.querySelector('[role="status"]')).toBeNull();
        act(() => button('Show more').click());
        expect(document.querySelectorAll('[data-testid^="item-"]')).toHaveLength(101);
    });

    test('a failed item stage remains an error rather than an empty collection and retry completes it', async () => {
        let itemReads = 0;
        mockedFetch.mockImplementation((options) =>
            String(options.path).startsWith('collections/slug/')
                ? Promise.resolve(normal({ item_count: 1, items: [{ id: 1 }] }))
                : ++itemReads === 1
                  ? Promise.reject({ code: 'db_error', data: { status: 500 } })
                  : Promise.resolve([itemFixture({ title: 'Recovered item' })]),
        );
        await render();
        expect(document.querySelector('[role="alert"]')?.textContent).toBe(
            'The collection could not be loaded.',
        );
        expect(document.body.textContent).not.toContain('This collection has no items.');
        await act(async () => button('Try again').click());
        expect(document.body.textContent).toContain('Recovered item');
        expect(document.querySelector('[role="alert"]')).toBeNull();
    });

    test.each([404, 500])('only a clean missing response is absence (status%s)', async (status) => {
        mockedFetch.mockRejectedValue({ code: 'rest_collection_not_found', data: { status } });
        await render();
        expect(document.body.textContent).toContain(
            status === 404 ? 'Collection not found.' : 'The collection could not be loaded.',
        );
        expect(Boolean(document.querySelector('[role="alert"]'))).toBe(status !== 404);
    });

    test.each([false, true])(
        'late old-route success/failure cannot replace the current read (failure%s)',
        async (fails) => {
            const old = deferred();
            mockedFetch.mockImplementation((options) =>
                String(options.path).includes('/one')
                    ? old.promise
                    : Promise.resolve(normal({ id: 22, slug: 'two', title: 'Current collection' })),
            );
            await render();
            const firstSignal = required(mockedFetch.mock.calls[0])[0].signal;
            mockRoute.slug = 'two';
            await render();
            expect(firstSignal?.aborted).toBe(true);
            await act(async () => {
                if (fails) old.reject(new Error('Synthetic old read failure'));
                else old.resolve(normal({ title: 'Obsolete collection' }));
            });
            expect(document.body.textContent).toContain('Current collection');
            expect(document.body.textContent).not.toContain('Obsolete collection');
            expect(document.querySelector('[role="alert"]')).toBeNull();
        },
    );

    test.each(['principal', 'nonce', 'token', 'endpoint'])(
        'a %s transition aborts an old item stage and captures current credentials',
        async (change) => {
            Object.assign(mockSettings, {
                is_logged_in: true,
                user_id: 5,
                rest_nonce: 'synthetic-first',
            });
            const oldItems = deferred();
            let reads = 0;
            mockedFetch.mockImplementation((options) => {
                const path = String(options.path);
                if (path.startsWith('collections/slug/')) {
                    const id = ++reads === 1 ? 1 : 2;
                    return Promise.resolve(
                        normal({
                            title: id === 1 ? 'Obsolete owner' : 'Current owner',
                            item_count: 1,
                            items: [{ id }],
                        }),
                    );
                }
                return path.includes('include=1&')
                    ? oldItems.promise
                    : Promise.resolve([itemFixture({ id: 2, title: 'Current item' })]);
            });
            await render();
            const oldSignal = required(mockedFetch.mock.calls[1])[0].signal;
            if (change === 'principal') mockSettings.user_id = 6;
            if (change === 'nonce') mockSettings.rest_nonce = 'synthetic-next';
            if (change === 'endpoint') mockSettings.rest_url = 'https://example.test/new-rest/';
            if (change === 'token') mockToken.value = 'synthetic-token';
            await render();
            expect(oldSignal?.aborted).toBe(true);
            await act(async () =>
                oldItems.resolve([itemFixture({ id: 1, title: 'Obsolete item' })]),
            );
            expect(document.body.textContent).toContain('Current item');
            expect(document.body.textContent).not.toContain('Obsolete item');
            expect(required(mockedFetch.mock.calls[2])[0].headers).toMatchObject({
                'X-WP-Nonce': mockSettings.rest_nonce,
            });
        },
    );

    test('a nonce transition immediately hides ready data and never re-adopts an old SSR seed', async () => {
        Object.assign(mockSettings, {
            is_logged_in: true,
            user_id: 5,
            rest_nonce: 'synthetic-first',
        });
        window.freeLibraryInitialState = { route: 'collection', params: { slug: 'one' } };
        const seed = { collection: normal({ title: 'Obsolete SSR seed' }), items: [] };
        await render(seed);
        expect(document.body.textContent).toContain('Obsolete SSR seed');
        const next = deferred();
        mockedFetch.mockReturnValueOnce(next.promise);
        mockSettings.rest_nonce = 'synthetic-next';
        await render(seed);
        expect(document.body.textContent).not.toContain('Obsolete SSR seed');
        expect(document.querySelector('[role="status"]')).not.toBeNull();
        await act(async () => next.resolve(normal({ title: 'Fresh nonce read' })));
        mockedFetch.mockResolvedValueOnce(normal({ title: 'Fresh return read' }));
        mockSettings.rest_nonce = 'synthetic-first';
        await render(seed);
        expect(document.body.textContent).toContain('Fresh return read');
        expect(document.body.textContent).not.toContain('Obsolete SSR seed');
        expect(mockedFetch).toHaveBeenCalledTimes(2);
    });

    test('route changes close share/embed intents and ignore an old visibility completion', async () => {
        Object.assign(mockSettings, {
            is_logged_in: true,
            user_id: 5,
            rest_nonce: 'synthetic-first',
        });
        mockedFetch.mockImplementation((options) =>
            String(options.path).startsWith('collections/slug/')
                ? Promise.resolve(
                      normal({
                          id: mockRoute.slug === 'one' ? 11 : 22,
                          slug: mockRoute.slug,
                          visibility: 'private',
                          capabilities: { manage: true, share: true },
                          item_count: 1,
                          items: [{ id: 1 }],
                      }),
                  )
                : Promise.resolve([itemFixture()]),
        );
        await render();
        act(() => {
            button('Share').click();
            button('Embed 1').click();
        });
        const oldShare = required(mockShareProps);
        expect(document.querySelector('[data-testid="share"]')).not.toBeNull();
        expect(document.querySelector('[data-testid="embed"]')).not.toBeNull();
        mockRoute.slug = 'two';
        await render();
        expect(document.querySelector('[data-testid="share"]')).toBeNull();
        expect(document.querySelector('[data-testid="embed"]')).toBeNull();
        act(() => oldShare.onVisibilityChange?.('public'));
        act(() => button('Share').click());
        expect(document.querySelector('[data-testid="share"]')?.getAttribute('data-id')).toBe('22');
        expect(
            document.querySelector('[data-testid="share"]')?.getAttribute('data-visibility'),
        ).toBe('private');
    });
});
