import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { MemoryRouter } from 'react-router-dom';
import apiFetch from '@wordpress/api-fetch';
import ItemCard from '../../ItemCard';
import { itemFixture, mediaFixture } from '../itemTestFixture';
import { readLibraryItemPage } from '../../../utils/itemListRecords';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing workspaceItemCards fixture value.');
    return value;
}

jest.mock('react-router-dom', () => {
    const { TextEncoder, TextDecoder } =
        jest.requireActual<typeof import('node:util')>('node:util');
    Object.assign(globalThis, { TextEncoder, TextDecoder });
    return jest.requireActual('react-router-dom');
});

const mockSettings = {
    library_page_url: 'https://example.test/library/',
    is_editor_or_admin: true,
    access_visibility: 'public',
    rest_nonce: 'synthetic-nonce',
};
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({
        notify: jest.fn(),
        confirm: jest.fn<() => Promise<boolean>>().mockResolvedValue(false),
    }),
}));
jest.mock('../../../hooks/useAuth', () => ({
    __esModule: true,
    default: () => ({ isLoggedIn: true, userId: 7 }),
}));
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
// Positioning/focus belongs to the existing popover fixtures; inspect its real action content here.
jest.mock('../../ActionPopover', () => ({
    __esModule: true,
    default: ({ children }: { children: ReactNode }) => <div role="dialog">{children}</div>,
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const originalSettings = Object.getOwnPropertyDescriptor(window, 'freeLibrarySettings');
let root: Root;
let host: HTMLDivElement;
const mount = (raw: unknown) => {
    const item = required(readLibraryItemPage([raw])[0]);
    act(() =>
        root.render(
            <MemoryRouter>
                <ItemCard item={item} viewMode="compact" useAbsoluteLinks />
            </MemoryRouter>,
        ),
    );
    const trigger = host.querySelector<HTMLButtonElement>('button[aria-haspopup="dialog"]');
    expect(trigger).not.toBeNull();
    act(() => trigger?.click());
    return item;
};

beforeEach(() => {
    jest.mocked(apiFetch).mockClear();
    Object.defineProperty(window, 'freeLibrarySettings', {
        configurable: true,
        value: mockSettings,
    });
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    if (originalSettings) Object.defineProperty(window, 'freeLibrarySettings', originalSettings);
    else Reflect.deleteProperty(window, 'freeLibrarySettings');
});

test('canonical compact cards retain metadata, cover and active reader actions with exact denial hints', () => {
    mount({
        ...itemFixture({
            title: 'Canonical book',
            item_author: 'Bibliographic author',
            date_display: '1999',
        }),
        terms: { type: [{ name: 'Book', slug: 'book' }] },
        thumbnail_image: { src: 'https://example.test/cover.jpg', width: 320, height: 480 },
        assets: [{ ...mediaFixture(), id: 11 }],
        versions: [
            { ...mediaFixture(), id: 10 },
            { ...mediaFixture(), id: 11 },
        ],
        can_edit: true,
        can_delete: true,
    });
    expect(host.querySelector('h3')?.textContent).toBe('Canonical book');
    expect(host.textContent).toContain('Bibliographic author');
    expect(host.textContent).toContain('1999');
    expect(host.textContent).toContain('Book');
    expect(host.querySelector('img')?.getAttribute('src')).toBe('https://example.test/cover.jpg');
    expect(host.querySelector('a[href="/reader/11"]')?.textContent).toBe('Read');
    expect(host.querySelector('a[href="/reader/10"]')).toBeNull();
    expect(host.textContent).not.toContain('Edit Item');
    expect(host.textContent).not.toContain('Delete');
    expect(apiFetch).not.toHaveBeenCalled();
});

test('admitted thumbnails keep responsive sources and alternate text on the real card', () => {
    const srcset =
        'https://example.test/cover-small.jpg 400w, https://example.test/cover-large.jpg 800w';
    mount(
        itemFixture({
            thumbnail_image: {
                src: 'https://example.test/cover.jpg',
                srcset,
                alt: 'A canonical cover description',
            },
        }),
    );
    expect(host.querySelector('img')?.getAttribute('srcset')).toBe(srcset);
    expect(host.querySelector('img')?.getAttribute('alt')).toBe('A canonical cover description');
});

test('malformed responsive attributes are refused before they reach resource cards', () => {
    expect(() =>
        readLibraryItemPage([
            {
                ...itemFixture(),
                thumbnail_image: { src: 'https://example.test/cover.jpg', srcset: ['invalid'] },
            },
        ]),
    ).toThrow('Invalid library item response.');
});

test('canonical editorial metadata retains compact credit and the standard card provider action', () => {
    const version = {
        ...mediaFixture(),
        file_type: 'url',
        source_type: 'url',
        url: 'https://provider.example/course',
    };
    const item = mount({
        ...itemFixture({ title: 'External course', is_recommendation: true }),
        recommendation_kind: 'editorial',
        recommendation: {
            kind: 'editorial',
            provider_name: 'Course provider',
            label: 'Selected course',
        },
        terms: { type: [{ name: 'Course', slug: 'course' }] },
        assets: [version],
        versions: [version],
    });
    expect(host.textContent).toContain('Offered by Course provider');
    // Compact cards retain their catalogue link; the existing standard action owns the provider handoff.
    expect(host.querySelector('h3 a')?.getAttribute('href')).toBe(item.permalink);
    act(() =>
        root.render(
            <MemoryRouter>
                <ItemCard item={item} />
            </MemoryRouter>,
        ),
    );
    expect(host.querySelector('a[href="https://provider.example/course"]')?.textContent).toContain(
        'Continue to provider',
    );
    expect(
        host.querySelector('a[href="https://provider.example/course"]')?.getAttribute('target'),
    ).toBe('_blank');
    expect(apiFetch).not.toHaveBeenCalled();
});

const renderCompactCard = (props: {
    onEmbed?: () => void;
    context?: 'default' | 'draft' | 'bookmark' | 'my-library';
}) => {
    const item = required(readLibraryItemPage([itemFixture()])[0]);
    act(() =>
        root.render(
            <MemoryRouter>
                <ItemCard item={item} viewMode="compact" useAbsoluteLinks {...props} />
            </MemoryRouter>,
        ),
    );
};

test('compact catalogue cards keep the Embed action the caller passes', () => {
    const onEmbed = jest.fn();
    renderCompactCard({ onEmbed });
    const trigger = host.querySelector<HTMLButtonElement>('button[aria-haspopup="dialog"]');
    expect(trigger).not.toBeNull();
    act(() => trigger?.click());
    const embed = [...host.querySelectorAll('button')].find(
        (node) => node.textContent?.trim() === 'Embed',
    );
    expect(embed).toBeDefined();
    act(() => embed?.click());
    expect(onEmbed).toHaveBeenCalledTimes(1);
});

test('the draft badge appears on the compact cards the drafts tab uses', () => {
    renderCompactCard({ context: 'draft' });
    expect(host.textContent).toContain('DRAFT');
});
