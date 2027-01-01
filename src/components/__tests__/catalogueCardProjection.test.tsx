import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { MemoryRouter } from 'react-router-dom';
import ItemCard from '../ItemCard';
import HighlightsSection from '../highlights/HighlightsSection';
import fullItems from '../../../tests/fixtures/catalogue-card/items.json';
import cardItems from '../../../tests/fixtures/catalogue-card/cards.json';
import { readHighlightsSeed } from '../../utils/cataloguePageRead';
import type { FreeLibrarySettings } from '../../types';

// The catalogue seed prints each item trimmed to what its card reads
// (Free_Library_Catalogue_Card_Projection; cards.json is its output for
// items.json). A trimmed card must look and act exactly like a full one.

jest.mock('react-router-dom', () => {
    const { TextEncoder } = jest.requireActual<typeof import('node:util')>('node:util');
    Object.assign(globalThis, { TextEncoder });
    return jest.requireActual('react-router-dom');
});
jest.mock('@wordpress/api-fetch', () => ({
    __esModule: true,
    default: jest.fn(() => new Promise(() => undefined)),
}));
let mockSettings: FreeLibrarySettings;
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: jest.fn(), confirm: jest.fn() }),
}));
jest.mock('../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../utils/libraryReadRequest')>(
        '../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(() => new Promise(() => undefined)),
    libraryReadResponse: jest.fn(() => new Promise(() => undefined)),
}));
jest.mock('../../utils/libraryRestTransport', () => ({
    libraryRestTransport: jest.fn(() => new Promise(() => undefined)),
}));

const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const originalAct = controls.IS_REACT_ACT_ENVIRONMENT;
const originalSettings = window.freeLibrarySettings;
const originalResizeObserver = Object.getOwnPropertyDescriptor(globalThis, 'ResizeObserver');
const base: FreeLibrarySettings = {
    rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
    rest_nonce: 'synthetic-card-nonce',
    pdfjs_wasm_url: '',
    library_page_url: '/library/',
    login_url: '/login/',
    access_visibility: 'public',
    gdrive_only_uploads: '',
    gdrive_enabled: false,
    youtube_enabled: true,
    video_stream_provider: 'original_file',
    video_archive_provider: 'local',
    features: { localization: true, variant_player: true },
    languages: ['en', 'de'],
    is_logged_in: false,
    user_id: 0,
};
const principals: Record<string, Partial<FreeLibrarySettings>> = {
    visitor: {},
    member: { is_logged_in: true, user_id: 7 },
    editor: { is_logged_in: true, user_id: 1, is_editor_or_admin: true, can_manage_settings: true },
};

// React's generated ids differ between two roots; nothing else may.
const normalise = (html: string) => html.replace(/([:«_])r[0-9a-z]+([:»_])/g, '$1r$2');

const render = async (node: React.ReactNode, open: boolean): Promise<string> => {
    // A control opened in one render (a collapsed strip, a chosen mode) must not carry into the next.
    window.localStorage.clear();
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    await act(async () => {
        root.render(<MemoryRouter initialEntries={['/']}>{node}</MemoryRouter>);
    });
    const states = [normalise(document.body.innerHTML)];
    if (open) {
        // Press every control a reader can press on a card, menus inside menus included,
        // and keep what the card shows after each press: one press can close what the last opened.
        for (let round = 0; round < 3; round++) {
            for (const button of [...document.body.querySelectorAll('button')]) {
                await act(async () => {
                    button.click();
                });
                states.push(normalise(document.body.innerHTML));
            }
        }
    }
    const html = states.join('\n');
    await act(async () => root.unmount());
    host.remove();
    document.body.innerHTML = '';
    return html;
};

// Lazily loaded dialogs show their fallback on a first render only; load them before comparing.
const warm = async (nodes: React.ReactNode[]) => {
    for (const node of nodes) await render(node, true);
};

beforeEach(() => {
    // A control's timed feedback (Copied, a closing menu) must not fire part-way through one
    // render's presses and not the other's: time stands still unless a test moves it.
    jest.useFakeTimers({ doNotFake: ['queueMicrotask', 'nextTick'] });
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    window.localStorage.clear();
    Object.defineProperty(globalThis, 'ResizeObserver', {
        configurable: true,
        value: class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    });
});

afterEach(() => {
    jest.useRealTimers();
    if (originalAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = originalAct;
    window.freeLibrarySettings = originalSettings;
    if (originalResizeObserver)
        Object.defineProperty(globalThis, 'ResizeObserver', originalResizeObserver);
    else Reflect.deleteProperty(globalThis, 'ResizeObserver');
});

test('the fixtures are the projection of the same items', () => {
    expect(cardItems.map((item) => item.id)).toEqual(fullItems.map((item) => item.id));
    expect(JSON.stringify(cardItems).length * 2).toBeLessThan(JSON.stringify(fullItems).length);
});

test.each(Object.keys(principals))(
    'a trimmed card renders and acts like the full item for a %s',
    async (principal) => {
        mockSettings = { ...base, ...principals[principal] };
        window.freeLibrarySettings = mockSettings;
        await warm(
            fullItems.flatMap((full) =>
                (['default', 'compact'] as const).map((viewMode) => (
                    <ItemCard key={viewMode} item={full} viewMode={viewMode} catalogueCard />
                )),
            ),
        );
        for (const [index, full] of fullItems.entries()) {
            const card = cardItems[index];
            for (const viewMode of ['default', 'compact'] as const) {
                for (const prefix of [undefined, 'de']) {
                    for (const open of [false, true]) {
                        const props = {
                            viewMode,
                            catalogueCard: true,
                            contentLanguage: prefix ?? 'en',
                            prefixLanguage: prefix,
                            showLanguageCoverage: true,
                            searchQuery: prefix ? '' : 'synthetic',
                        };
                        const expected = await render(<ItemCard item={full} {...props} />, open);
                        const actual = await render(<ItemCard item={card} {...props} />, open);
                        expect({ item: full.id, viewMode, prefix, open, html: actual }).toEqual({
                            item: full.id,
                            viewMode,
                            prefix,
                            open,
                            html: expected,
                        });
                    }
                }
            }
        }
    },
    120000,
);

test('a card offers a translated document from its trimmed row', async () => {
    mockSettings = { ...base };
    window.freeLibrarySettings = mockSettings;
    // A book whose only file is a translated document: the row alone decides Read and Downloads.
    const book = fullItems.find((item) => item.id === 101);
    const trimmed = cardItems.find((item) => item.id === 101);
    if (!book || !trimmed) throw new Error('The fixtures hold book 101.');
    const full = { ...book, assets: [] };
    const card = { ...trimmed, assets: [] };
    expect(book.translations).toHaveLength(1);
    const props = { viewMode: 'default' as const, catalogueCard: true, contentLanguage: 'en' };
    await warm([<ItemCard key="warm" item={full} {...props} />]);
    const expected = await render(<ItemCard item={full} {...props} />, true);
    expect(expected).not.toEqual(
        await render(<ItemCard item={{ ...full, translations: [] }} {...props} />, true),
    );
    expect(await render(<ItemCard item={card} {...props} />, true)).toEqual(expected);
}, 60000);

test('a book read aloud in several files is there to be heard, not fetched', async () => {
    mockSettings = { ...base, is_logged_in: true, user_id: 3 };
    window.freeLibrarySettings = mockSettings;
    const card = cardItems.find((item) => item.id === 109);
    if (!card) throw new Error('The fixtures hold book 109.');
    for (const open of [false, true]) {
        const html = await render(<ItemCard item={card} viewMode="default" catalogueCard />, open);
        expect(html).toContain('/listen/409"');
        expect(html).not.toContain('Downloads');
    }
}, 60000);

// The server preloads the strip for a signed-out first view only, as the strip reads it.
test('the highlight strip renders trimmed preloads like full ones', async () => {
    mockSettings = { ...base };
    window.freeLibrarySettings = mockSettings;
    const now = Math.floor(Date.now() / 1000);
    // Through the reader Browse uses, freshness and all.
    const seed = (items: unknown[]) =>
        readHighlightsSeed(
            {
                highlights: {
                    fresh_until: now + 600,
                    data: { settings: { enabled: true, mode: 'cards', limit: 8 }, items },
                },
            },
            now,
        );
    const full = seed(fullItems);
    const card = seed(cardItems);
    expect(full).not.toBeNull();
    expect(card).not.toBeNull();
    await warm([<HighlightsSection key="warm" contentLanguage="en" preloaded={full} />]);
    for (const open of [false, true]) {
        const expected = await render(
            <HighlightsSection contentLanguage="en" preloaded={full} />,
            open,
        );
        expect(expected).toContain(fullItems[0]?.title);
        expect(
            await render(<HighlightsSection contentLanguage="en" preloaded={card} />, open),
        ).toEqual(expected);
    }
}, 60000);
