import { act } from 'react';
import { createRoot, Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';

jest.mock('../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../utils/libraryReadRequest')>(
        '../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
jest.mock('react-router-dom', () => ({
    __esModule: true,
    useParams: () => ({ slug: 'my-col' }),
    useNavigate: () => () => undefined,
    useLocation: () => ({ key: 'share-test' }),
    Link: ({ to, children, ...rest }: any) => (
        <a
            href={typeof to === 'string' && to ? to : '/collections'}
            data-testid="router-link"
            {...rest}
        >
            {children}
        </a>
    ),
}));
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../hooks/useShareToken', () => ({
    __esModule: true,
    default: () => mockToken.value,
    shareTokenHeaders: () => ({}),
    withShareTokenFragment: (url: string, token: string) =>
        token ? `${url.split('#', 1)[0]}#share_token=${encodeURIComponent(token)}` : url,
}));
jest.mock('../modals/ShareModal', () => ({
    __esModule: true,
    default: (props: any) =>
        props.isOpen ? (
            <div
                data-testid="share-modal"
                data-entity-type={props.entityType}
                data-entity-id={props.entityId}
                data-can-manage={String(props.canManageAccess)}
                data-visibility={props.visibility}
                data-existing-token={props.existingToken}
            />
        ) : null,
}));
jest.mock('../modals/EmbedModal', () => ({
    __esModule: true,
    default: () => null,
}));
jest.mock('../ItemCard', () => ({
    __esModule: true,
    default: ({ item }: any) => <div data-testid={`item-${item.id}`}>{item.title}</div>,
}));

import CollectionView from '../CollectionView';
import { libraryReadRequest } from '../../utils/libraryReadRequest';
import { collectionFixture } from '../collection-view/testFixture';
import { itemFixture } from '../my-library/itemTestFixture';

const mockToken = { value: '' };
const mockedFetch =
    jest.mocked<(options: Parameters<typeof libraryReadRequest>[0]) => Promise<unknown>>(
        libraryReadRequest,
    );
const mockSettings = {
    rest_url: 'https://example.test/wp-json/free-library/v1/',
    is_logged_in: true,
    user_id: 5,
    rest_nonce: 'synthetic-nonce',
};
const originalSettings = Object.getOwnPropertyDescriptor(window, 'freeLibrarySettings');
const originalInitial = window.freeLibraryInitialState;
(globalThis as any).IS_REACT_ACT_ENVIRONMENT = true;

let root: Root;
const privateCollection = collectionFixture({
    id: 11,
    title: 'My private collection',
    visibility: 'private',
    capabilities: { share: true, manage: true },
});
const render = async (collection: unknown, items: unknown[] = []) => {
    window.freeLibraryInitialState = { route: 'collection', params: { slug: 'my-col' } };
    await act(async () => {
        root.render(<CollectionView initialData={{ collection, items }} />);
    });
    // Token-driven refetches resolve after the first commit.
    await act(async () => {});
};
const shareButton = () =>
    Array.from(document.querySelectorAll('button')).find(
        (element) => element.textContent === 'Share',
    );

beforeEach(() => {
    document.body.innerHTML = '<div id="test-root"></div>';
    root = createRoot(document.getElementById('test-root')!);
    Object.assign(mockSettings, { is_logged_in: true, user_id: 5, rest_nonce: 'synthetic-nonce' });
    Object.defineProperty(window, 'freeLibrarySettings', {
        configurable: true,
        value: mockSettings,
    });
    mockToken.value = '';
    mockedFetch.mockReset();
});
afterEach(() => {
    act(() => root.unmount());
    if (originalSettings) Object.defineProperty(window, 'freeLibrarySettings', originalSettings);
    else Reflect.deleteProperty(window, 'freeLibrarySettings');
    if (originalInitial) window.freeLibraryInitialState = originalInitial;
    else delete window.freeLibraryInitialState;
});

describe('CollectionView share button privileges', () => {
    test('private collection owner sees Share and opens the collection share dialog', async () => {
        // A bearer token discards the server snapshot and refetches, so serve
        // the same collection through the mocked fetch path.
        mockToken.value = 'visitor-token';
        mockedFetch.mockImplementation((options: any) =>
            String(options.path).startsWith('collections/slug/')
                ? Promise.resolve({ ...privateCollection, items: [] })
                : Promise.resolve([]),
        );
        await render(privateCollection);
        const button = shareButton();
        expect(button).toBeDefined();
        await act(async () => button!.click());
        const modal = document.querySelector('[data-testid="share-modal"]')!;
        expect(modal.getAttribute('data-entity-type')).toBe('collection');
        expect(modal.getAttribute('data-entity-id')).toBe('11');
        expect(modal.getAttribute('data-can-manage')).toBe('true');
        expect(modal.getAttribute('data-visibility')).toBe('private');
        expect(modal.getAttribute('data-existing-token')).toBe('visitor-token');
    });

    test('link visitor without a share grant sees no Share button or manage dialog', async () => {
        Object.assign(mockSettings, { is_logged_in: false, user_id: 0, rest_nonce: '' });
        await render({
            ...privateCollection,
            can_share: false,
            can_manage: false,
            capabilities: { share: false, manage: false },
        });
        expect(shareButton()).toBeUndefined();
        expect(document.querySelector('[data-testid="share-modal"]')).toBeNull();
    });

    test('editor with a share grant on a public collection keeps ordinary browsing unchanged', async () => {
        await render(
            {
                ...privateCollection,
                visibility: 'public',
                item_count: 1,
                items: [{ id: 31, title: 'A direct item' }],
            },
            [itemFixture({ id: 31, title: 'A direct item', slug: 'a-direct-item' })],
        );
        expect(shareButton()).toBeDefined();
        expect(document.querySelector('[data-testid="item-31"]')?.textContent).toBe(
            'A direct item',
        );
    });
});

describe('collection fragment links', () => {
    test('subcollection links carry no implicit parent token', async () => {
        const mixed = {
            ...privateCollection,
            display_mode: 'subcollections',
            subcollections: [{ id: 21, slug: 'child-col', title: 'Child' }],
        };
        mockedFetch.mockImplementation((options: Parameters<typeof libraryReadRequest>[0]) =>
            Promise.resolve(
                String(options.path).startsWith('collections/slug/')
                    ? mixed
                    : { id: 11, item_scope: 'direct', item_count: 0, items: [] },
            ),
        );
        await render({
            ...privateCollection,
            display_mode: 'subcollections',
            subcollections: [{ id: 21, slug: 'child-col', title: 'Child' }],
        });
        const links = Array.from(document.querySelectorAll('a[data-testid="router-link"]'));
        expect(links.length).toBeGreaterThan(0);
        links.forEach((link) => {
            expect(link.getAttribute('href')).not.toContain('share_token');
        });
        expect(
            links.find((link) => link.textContent?.includes('Child'))?.getAttribute('href'),
        ).toBe('/collection/child-col');
    });
});
