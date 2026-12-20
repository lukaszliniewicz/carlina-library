import { act } from 'react';
import { createRoot, Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing CollectionViewSharedItems fixture value.');
    return value;
}

jest.mock('../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../utils/libraryReadRequest')>(
        '../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
jest.mock('react-router-dom', () => ({
    __esModule: true,
    useParams: () => ({ slug: mockRoute.slug }),
    useNavigate: () => () => undefined,
    useLocation: () => ({
        key: `entry-${mockRoute.slug}`,
        pathname: `/collection/${mockRoute.slug}`,
        search: '',
        state: null,
    }),
    Link: ({ to, children, ...rest }: any) => (
        <a href={typeof to === 'string' && to ? to : '/collections'} {...rest}>
            {children}
        </a>
    ),
}));
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../hooks/useAuth', () => ({
    __esModule: true,
    default: () => ({ isLoggedIn: false, userId: 0 }),
}));
jest.mock('../modals/ShareModal', () => ({
    __esModule: true,
    default: () => null,
}));
jest.mock('../modals/EmbedModal', () => ({
    __esModule: true,
    default: () => null,
}));
// Keep the real ItemCard (and its real title links) so share-fragment
// propagation is proven. Only the actions kebab is stubbed out.
jest.mock('../ItemCardActions', () => ({
    __esModule: true,
    default: () => null,
}));

import { libraryReadRequest } from '../../utils/libraryReadRequest';
import CollectionView from '../CollectionView';
import { collectionFixture } from '../collection-view/testFixture';
import { itemFixture } from '../my-library/itemTestFixture';

const mockRoute = { slug: 'mixed-col' };
const mockSettings = {
    rest_url: 'https://example.test/wp-json/free-library/v1/',
    is_logged_in: false,
    user_id: 0,
    rest_nonce: '',
};
const originalSettings = Object.getOwnPropertyDescriptor(window, 'freeLibrarySettings');
const originalInitial = window.freeLibraryInitialState;
const mockedFetch =
    jest.mocked<(options: Parameters<typeof libraryReadRequest>[0]) => Promise<unknown>>(
        libraryReadRequest,
    );
(globalThis as any).IS_REACT_ACT_ENVIRONMENT = true;

let root: Root;

const setSharedUrl = (slug: string, token: string) => {
    mockRoute.slug = slug;
    window.history.replaceState(null, '', `/collection/${slug}#share_token=${token}`);
};

const renderView = async (initialData?: unknown) => {
    await act(async () => {
        root.render(<CollectionView initialData={initialData} />);
    });
    // Allow the mocked owned-read promise chain to settle.
    await act(async () => {});
};

beforeEach(() => {
    document.body.innerHTML = '<div id="test-root"></div>';
    root = createRoot(document.getElementById('test-root')!);
    mockedFetch.mockReset();
    delete window.freeLibraryInitialState;
    Object.defineProperty(window, 'freeLibrarySettings', {
        configurable: true,
        value: mockSettings,
    });
});

afterEach(() => {
    act(() => root.unmount());
    if (originalSettings) Object.defineProperty(window, 'freeLibrarySettings', originalSettings);
    else Reflect.deleteProperty(window, 'freeLibrarySettings');
    if (originalInitial) window.freeLibraryInitialState = originalInitial;
    else delete window.freeLibraryInitialState;
});

describe('CollectionView shared items (real item links)', () => {
    test('collection with items AND subcollections renders both; item links keep the token, subcollection links do not', async () => {
        setSharedUrl('mixed-col', 'visitor-token');
        window.freeLibraryInitialState = { route: 'collection', params: { slug: 'other' } };

        mockedFetch.mockImplementation((options) => {
            if (String(options.path).startsWith('collections/slug/')) {
                return Promise.resolve(
                    collectionFixture({
                        id: 11,
                        slug: 'mixed-col',
                        title: 'Mixed collection',
                        description: '',
                        visibility: 'private',
                        display_mode: 'subcollections',
                        capabilities: { share: false, manage: false },
                        subcollections: [
                            { id: 21, slug: 'child-col', title: 'Child', description: '' },
                        ],
                        item_count: 2,
                        items: [],
                    }),
                );
            }
            if (String(options.path).startsWith('collections/11?item_scope=direct')) {
                return Promise.resolve({
                    id: 11,
                    item_scope: 'direct',
                    item_count: 2,
                    items: [{ id: 31 }, { id: 32 }],
                });
            }
            return Promise.resolve([
                itemFixture({ id: 31, slug: 'first-item', title: 'First item' }),
                itemFixture({ id: 32, slug: 'second-item', title: 'Second item' }),
            ]);
        });

        await renderView();

        // Both sections render: subcollection card plus both direct items.
        expect(document.body.textContent).toContain('Child');
        expect(document.body.textContent).toContain('First item');
        expect(document.body.textContent).toContain('Second item');

        // Detail read is always collection-scoped and batched with the
        // collection bearer header; direct membership uses canonical summaries.
        const calls = mockedFetch.mock.calls;
        const itemCall = required(calls.find((call) => String(call[0].path).startsWith('items?')));
        expect(itemCall).toBeDefined();
        expect(itemCall[0].path).toContain('include=31,32');
        expect(itemCall[0].path).toContain('collection_id=11');
        expect(itemCall[0].headers).toEqual({
            'X-Free-Library-Collection-Share-Token': 'visitor-token',
        });

        // Real ItemCard title links propagate the bearer fragment so the
        // reader boundary keeps its credential; subcollection links stay
        // plain so no parent credential leaks into a descendant route.
        const hrefs = Array.from(document.querySelectorAll('a')).map((link) =>
            link.getAttribute('href'),
        );
        expect(hrefs).toContain('/item/first-item#share_token=visitor-token');
        expect(hrefs).toContain('/item/second-item#share_token=visitor-token');
        expect(hrefs).toContain('/collection/child-col');
        hrefs
            .filter((href) => href?.startsWith('/collection/'))
            .forEach((href) => expect(href).not.toContain('share_token'));
    });

    test('stale server initial data plus an incoming token refetches with the token', async () => {
        setSharedUrl('token-col', 'fresh-token');
        window.freeLibraryInitialState = { route: 'collection', params: { slug: 'token-col' } };
        const staleInitialData = {
            collection: collectionFixture({
                id: 12,
                slug: 'token-col',
                title: 'Token collection',
                description: '',
                visibility: 'private',
                display_mode: 'items',
                capabilities: { share: false, manage: false },
                subcollections: [],
            }),
            items: [],
        };

        mockedFetch.mockImplementation((options) => {
            if (String(options.path).startsWith('collections/slug/')) {
                return Promise.resolve({
                    ...staleInitialData.collection,
                    item_count: 1,
                    items: [{ id: 41 }],
                });
            }
            return Promise.resolve([
                itemFixture({ id: 41, slug: 'token-item', title: 'Token item' }),
            ]);
        });

        await renderView(staleInitialData);

        // The unauthenticated server snapshot (no items) is discarded once a
        // token is present; the token fetch supplies the shared item.
        expect(mockedFetch).toHaveBeenCalled();
        expect(document.body.textContent).toContain('Token item');
        const hrefs = Array.from(document.querySelectorAll('a')).map((link) =>
            link.getAttribute('href'),
        );
        expect(hrefs).toContain('/item/token-item#share_token=fresh-token');
        const collectionCall = required(mockedFetch.mock.calls[0])[0];
        expect(collectionCall.headers).toEqual({
            'X-Free-Library-Share-Token': 'fresh-token',
        });
    });
});
