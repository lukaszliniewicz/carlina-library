import { expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import LibraryLayout from '../layout/LibraryLayout';
import LibraryName from '../LibraryName';
import ItemContributors from '../item-view/ItemContributors';
import { readItemHeader } from '../item-view/itemHeader';
import { ItemHeader } from '../item-view/HeroSection';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing LibraryNavigation fixture value.');
    return value;
}

jest.mock('react-router-dom', () => {
    const { TextEncoder } = jest.requireActual<typeof import('node:util')>('node:util');
    Object.assign(globalThis, { TextEncoder });
    return jest.requireActual('react-router-dom');
});
let mockRecommendations: { used: boolean } | undefined;
let mockNamed: Record<string, unknown> = {};
jest.mock('../../contexts/SettingsContext', () => ({
    useSettings: () => ({
        is_logged_in: true,
        recommendation_settings: mockRecommendations,
        ...mockNamed,
    }),
    useChangeSettings: () => () => undefined,
}));
jest.mock('../appearance/AppearanceControl', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

test('item routes inherit the shared Library menu with My Library immediately after Catalogue', () => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    try {
        act(() =>
            root.render(
                <MemoryRouter initialEntries={['/item/example']}>
                    <Routes>
                        <Route element={<LibraryLayout />}>
                            <Route path="/item/:slug" element={<h1>Example item</h1>} />
                        </Route>
                    </Routes>
                </MemoryRouter>,
            ),
        );
        const links = [...host.querySelectorAll('nav a')];
        expect(links.slice(0, 2).map((link) => link.textContent)).toEqual([
            'Catalogue',
            'My Library',
        ]);
        expect(required(links[0]).getAttribute('aria-current')).toBe('page');
        expect(host.querySelector('h1')?.textContent).toBe('Example item');
    } finally {
        act(() => root.unmount());
        host.remove();
    }
});

test.each([
    [undefined, true],
    [{ used: true }, true],
    [{ used: false }, false],
])('the menu leads to recommendations where the library has them: %j', (stored, shown) => {
    mockRecommendations = stored;
    const host = document.createElement('div');
    const root = createRoot(host);
    try {
        act(() =>
            root.render(
                <MemoryRouter>
                    <LibraryLayout />
                </MemoryRouter>,
            ),
        );
        const labels = [...host.querySelectorAll('nav a')].map((link) => link.textContent);
        expect(labels.includes('Recommendations')).toBe(shown);
        expect(labels).toContain('Collections');
    } finally {
        mockRecommendations = undefined;
        act(() => root.unmount());
    }
});

test('in a profile the name leads to the catalogue, not to the start of the profile', () => {
    mockNamed = { presentation: { catalogue_name: 'Example shelf' }, name_in_bar: true };
    const host = document.createElement('div');
    const root = createRoot(host);
    try {
        act(() =>
            root.render(
                <MemoryRouter>
                    <LibraryName catalogue="https://books.example.org/library/" />
                </MemoryRouter>,
            ),
        );
        expect(host.querySelector('a')?.href).toBe('https://books.example.org/library/');
    } finally {
        mockNamed = {};
        act(() => root.unmount());
    }
});

test.each([
    [false, []],
    [true, ['/']],
])(
    'the bar carries the name only where the theme asks for it (%j), as a way to the catalogue',
    (named, addresses) => {
        mockNamed = {
            presentation: { catalogue_name: 'Example shelf', catalogue_summary: 'Books.' },
            name_in_bar: named,
        };
        const host = document.createElement('div');
        const root = createRoot(host);
        try {
            act(() =>
                root.render(
                    <MemoryRouter initialEntries={['/authors']}>
                        <LibraryLayout />
                    </MemoryRouter>,
                ),
            );
            const names = [...host.querySelectorAll('a')].filter(
                (link) => link.textContent === 'Example shelf',
            );
            expect(names.map((link) => link.getAttribute('href'))).toEqual(addresses);
            expect(host.querySelector('nav')?.textContent).not.toContain('Example shelf');
        } finally {
            mockNamed = {};
            act(() => root.unmount());
        }
    },
);

test('the Library layout offers a skip link past its navigation to the routed content', () => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    try {
        act(() =>
            root.render(
                <MemoryRouter initialEntries={['/item/example']}>
                    <Routes>
                        <Route element={<LibraryLayout />}>
                            <Route path="/item/:slug" element={<h1>Example item</h1>} />
                        </Route>
                    </Routes>
                </MemoryRouter>,
            ),
        );
        const skip = required(host.querySelector<HTMLAnchorElement>('a[href^="#"]'));
        expect(skip.textContent).toBe('Skip to content');
        const target = required(document.getElementById(skip.getAttribute('href')!.slice(1)));
        expect(target.tabIndex).toBe(-1);
        expect(target.textContent).toContain('Example item');
        skip.click();
        expect(target.ownerDocument.activeElement).toBe(target);
    } finally {
        act(() => root.unmount());
        host.remove();
    }
});

test('header and contributor targets retain encoded local routes without a configured canonical base', () => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    const header = readItemHeader({
        id: 1,
        title: 'Resource',
        authors_full: [{ id: 7, name: 'Example author', slug: 'author/name' }],
        sibling_translations: [
            { id: 8, title: 'French edition', slug: 'edition/name', language_label: 'French' },
        ],
    });
    try {
        act(() =>
            root.render(
                <MemoryRouter>
                    <ItemHeader header={header} />
                    <ItemContributors authors={header.credits} />
                </MemoryRouter>,
            ),
        );
        expect([...host.querySelectorAll('a')].map((link) => link.getAttribute('href'))).toEqual([
            '/author/author%2fname',
            '/item/edition%2fname',
            '/author/author%2fname',
            '/author/author%2fname',
        ]);
    } finally {
        act(() => root.unmount());
        host.remove();
    }
});
