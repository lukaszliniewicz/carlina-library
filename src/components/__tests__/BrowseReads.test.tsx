import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import { act, type ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { MemoryRouter, useLocation } from 'react-router-dom';
import Browse from '../Browse';
import { libraryReadRequest, libraryReadResponse } from '../../utils/libraryReadRequest';
import { entryFixture, pageFixture } from '../contents-entries/entryTestFixture';
import type { FreeLibrarySettings } from '../../types';

let mockSettings: FreeLibrarySettings;
jest.mock('react-router-dom', () => {
    const { TextEncoder } = jest.requireActual<typeof import('node:util')>('node:util');
    Object.assign(globalThis, { TextEncoder });
    return jest.requireActual('react-router-dom');
});
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../display/useLibraryDisplay', () => ({
    useDisplayPolicy: () => ({ profile: 'standard' }),
}));
jest.mock('../../hooks/useInitialViewReady', () => ({ useInitialViewReady: () => undefined }));
jest.mock('../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../utils/libraryReadRequest')>(
        '../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
    libraryReadResponse: jest.fn(),
}));
jest.mock('../appearance/AppearanceSurface', () => ({
    __esModule: true,
    default: ({ children }: { children: ReactNode }) => <div>{children}</div>,
}));
jest.mock('../CatalogueIntro', () => ({ __esModule: true, default: () => null }));
jest.mock('../highlights/HighlightsSection', () => ({ __esModule: true, default: () => null }));
jest.mock('../modals/EmbedModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../Modal', () => ({ __esModule: true, default: () => null }));
jest.mock('../QuickFilters', () => ({
    __esModule: true,
    default: ({
        onApplyParams,
    }: {
        onApplyParams: (params: Record<string, string> | null) => void;
    }) => (
        <div>
            <button type="button" onClick={() => onApplyParams(mockQuickFilterParams)}>
                Apply test preset
            </button>
            <button type="button" onClick={() => onApplyParams(null)}>
                Clear test preset
            </button>
        </div>
    ),
}));
jest.mock('../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../filters/CategoryFilter', () => ({ __esModule: true, default: () => null }));
jest.mock('../ItemCard', () => ({
    __esModule: true,
    default: ({ item }: { item: unknown }) => (
        <p data-card>
            {item && typeof item === 'object' && 'title' in item && typeof item.title === 'string'
                ? item.title
                : ''}
        </p>
    ),
}));

const metadata = jest.mocked(libraryReadRequest);
const pages = jest.mocked(libraryReadResponse);
const originalSettings = window.freeLibrarySettings;
const originalMatch = window.matchMedia;
const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const originalAct = controls.IS_REACT_ACT_ENVIRONMENT;
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;
let mockQuickFilterParams: Record<string, string> = {};
const seed = () => ({
    seed_version: 2,
    page: 1,
    pages: 1,
    total: 1,
    lang: 'en',
    items: [{ id: 7, title: 'Seeded title' }],
    fresh_until: Math.floor(Date.now() / 1000) + 60,
});
const Location = () => {
    const location = useLocation();
    return <output data-location>{location.search}</output>;
};
const mount = async (initialData: unknown = seed(), route = '/') =>
    act(async () => {
        root.render(
            <MemoryRouter initialEntries={[route]}>
                <Browse initialData={initialData} />
                <Location />
            </MemoryRouter>,
        );
        await Promise.resolve();
    });
const itemCalls = () => pages.mock.calls.filter(([options]) => options.path.startsWith('items?'));
const button = (text: string) => {
    const value = [...host.querySelectorAll('button')].find(
        (node) => node.textContent?.trim() === text,
    );
    if (!value) throw new Error(`Missing catalogue button: ${text}`);
    return value;
};
beforeEach(() => {
    mockQuickFilterParams = {};
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    jest.useFakeTimers();
    window.localStorage.clear();
    mockSettings = {
        rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
        rest_nonce: 'synthetic-anonymous-bootstrap',
        is_logged_in: false,
        user_id: 0,
        pdfjs_wasm_url: '',
        library_page_url: '/library/',
        login_url: '',
        access_visibility: 'public',
        gdrive_only_uploads: '',
        gdrive_enabled: false,
        youtube_enabled: false,
        video_stream_provider: 'original_file',
        video_archive_provider: 'local',
        features: { localization: true },
        languages: ['en', 'de'],
    };
    window.freeLibrarySettings = mockSettings;
    window.matchMedia = jest.fn<typeof window.matchMedia>().mockReturnValue({
        matches: true,
        media: '',
        onchange: null,
        addListener: () => undefined,
        removeListener: () => undefined,
        addEventListener: () => undefined,
        removeEventListener: () => undefined,
        dispatchEvent: () => true,
    });
    metadata.mockImplementation(async (options) =>
        options.path === 'languages'
            ? {
                  languages: [
                      {
                          language_code: 'en',
                          native_name: 'English',
                          english_name: 'English',
                          enabled: true,
                          is_default: true,
                      },
                      {
                          language_code: 'de',
                          native_name: 'Disabled German',
                          enabled: false,
                          is_default: false,
                      },
                  ],
              }
            : [
                  {
                      slug: 'book',
                      name: 'Books',
                      media_type: 'document',
                      logical_archetype: null,
                      is_subsidiary: 0,
                      show_in_catalogue: 1,
                      type_config: null,
                  },
              ],
    );
    pages.mockImplementation(async (options) => ({
        data: options.path.startsWith('items/facets?')
            ? {
                  type: [{ value: 'book', count: 1 }],
                  content_category: [],
                  language: [{ value: 'en', count: 1 }],
                  author: [],
              }
            : options.path.startsWith('tocs/entries?')
              ? { entries: [], total: 0, page: 1, pages: 0, complete: true }
              : [{ id: 8, title: 'Current title' }],
        headers: {
            get: (name) => (name === 'X-WP-Total' || name === 'X-WP-TotalPages' ? '1' : null),
        },
    }));
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    jest.restoreAllMocks();
    jest.clearAllMocks();
    jest.useRealTimers();
    window.freeLibrarySettings = originalSettings;
    window.matchMedia = originalMatch;
    window.localStorage.clear();
    if (originalAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = originalAct;
});

it('uses the fresh anonymous seed once, loads native names and preserves filter URL intent', async () => {
    await mount();
    expect(itemCalls()).toHaveLength(0);
    expect(host.querySelector('[data-card]')?.textContent).toBe('Seeded title');
    expect(host.textContent).toContain('Book');
    expect(host.textContent).not.toContain('Disabled German');
    for (const [options] of metadata.mock.calls) expect(options.headers).toEqual({});
    await act(async () => button('Book').click());
    expect(host.querySelector('[data-location]')?.textContent).toBe('?type=book');
    expect(itemCalls()).toHaveLength(1);
    const query = new URLSearchParams(itemCalls()[0]?.[0].path.split('?')[1]);
    expect(Object.fromEntries(query)).toEqual({
        type: 'book',
        lang: 'en',
        is_recommendation: '0',
        orderby: 'date_created',
        order: 'desc',
        page: '1',
        per_page: '10',
        hierarchy: 'omit',
    });
    await act(async () => button('All').click());
    expect(itemCalls()).toHaveLength(2);
    expect(host.querySelector('[data-card]')?.textContent).toBe('Current title');
});

const facetCalls = () =>
    pages.mock.calls.filter(([options]) => options.path.startsWith('items/facets?'));
const preloadedFacets = {
    type: [{ value: 'book', count: 3 }],
    content_category: [],
    language: [{ value: 'en', count: 3 }],
    author: [],
};

it('starts the filters from the preloaded facets and asks again only when the filters change', async () => {
    await mount({ ...seed(), facets: preloadedFacets });
    expect(itemCalls()).toHaveLength(0);
    expect(facetCalls()).toHaveLength(0);
    expect(host.textContent).toContain('Book');
    await act(async () => button('Book').click());
    expect(facetCalls()).toHaveLength(1);
});

it.each(['absent', 'malformed', 'stale', 'wrong-language'])(
    'asks for the facets itself when the preload is %s',
    async (kind) => {
        const base = seed();
        const initial =
            kind === 'absent'
                ? base
                : kind === 'malformed'
                  ? { ...base, facets: { type: 'x' } }
                  : kind === 'stale'
                    ? { ...base, facets: preloadedFacets, fresh_until: 1 }
                    : { ...base, facets: preloadedFacets, lang: 'de' };
        await mount(initial);
        expect(facetCalls()).toHaveLength(1);
    },
);

it.each(['stale', 'wrong-language', 'bare-array'])(
    'fetches instead of consuming %s bootstrap content',
    async (kind) => {
        const initial =
            kind === 'bare-array'
                ? [{ id: 7, title: 'Legacy' }]
                : { ...seed(), ...(kind === 'stale' ? { fresh_until: 1 } : { lang: 'de' }) };
        await mount(initial);
        expect(itemCalls()).toHaveLength(1);
        expect(host.querySelector('[data-card]')?.textContent).toBe('Current title');
    },
);

it('continues with normalized browser language when preference storage is unavailable', async () => {
    jest.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
        throw new Error('Blocked storage');
    });
    jest.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
        throw new Error('Blocked storage');
    });
    await mount();
    expect(itemCalls()).toHaveLength(0);
    expect(host.querySelector('[data-card]')?.textContent).toBe('Seeded title');
});

it('keeps failed names distinct from empty availability and preserves removable selections', async () => {
    metadata.mockResolvedValue({ malformed: [] });
    await mount(undefined, '/?type=missing');
    expect(host.textContent).toContain('Some filter names could not be loaded');
    expect(button('missing').getAttribute('aria-pressed')).toBe('true');
    await act(async () => button('missing').click());
    expect(host.querySelector('[data-location]')?.textContent).toBe('');
});

it('debounces typing while submitting preserves the current search and other URL fields', async () => {
    await mount(undefined, '/?view=compact&available_in=en');
    const count = itemCalls().length;
    const input = host.querySelector<HTMLInputElement>('input[type="search"]');
    if (!input) throw new Error('Missing catalogue search');
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
    act(() => {
        setter?.call(input, 'belief');
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    expect(itemCalls()).toHaveLength(count);
    await act(async () => jest.advanceTimersByTime(350));
    expect(itemCalls()).toHaveLength(count + 1);
    expect(host.querySelector('[data-location]')?.textContent).toContain('view=compact');
    expect(new URLSearchParams(itemCalls().at(-1)?.[0].path.split('?')[1]).get('search')).toBe(
        'belief',
    );
    const settledCount = itemCalls().length;
    await act(async () =>
        input
            .closest('form')
            ?.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })),
    );
    expect(itemCalls()).toHaveLength(settledCount + 1);
    expect(new URLSearchParams(itemCalls().at(-1)?.[0].path.split('?')[1]).get('search')).toBe(
        'belief',
    );
});

it('admits quick-filter strings before updating URL and request intent', async () => {
    mockQuickFilterParams = {
        type: 'book',
        includeRecommendations: '0',
        viewMode: 'wide',
        custom: 'stored-but-inert',
    };
    await mount(null, '/?type=video&category=old&available_in=en&q=old&view=compact&fl_page=3');
    await act(async () => button('Apply test preset').click());
    await act(async () => jest.advanceTimersByTime(350));
    const location = new URLSearchParams(host.querySelector('[data-location]')?.textContent || '');
    expect(location.get('type')).toBe('book');
    for (const key of [
        'view',
        'include_recommendations',
        'custom',
        'q',
        'category',
        'available_in',
        'fl_page',
    ])
        expect(location.has(key)).toBe(false);
    const request = new URLSearchParams(itemCalls().at(-1)?.[0].path.split('?')[1]);
    expect(request.get('type')).toBe('book');
    expect(request.get('include_recommendations')).not.toBe('1');

    await act(async () => button('Clear test preset').click());
    expect(
        new URLSearchParams(host.querySelector('[data-location]')?.textContent || '').has('type'),
    ).toBe(false);
});

it('keeps the submitted keyword while the debounce catches up with a new edit', async () => {
    await mount(undefined, '/');
    const input = host.querySelector<HTMLInputElement>('input[type="search"]');
    if (!input) throw new Error('Missing catalogue search');
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
    const type = (value: string) =>
        act(() => {
            setter?.call(input, value);
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
    const searches = () =>
        itemCalls().map(([options]) =>
            new URLSearchParams(options.path.split('?')[1]).get('search'),
        );
    type('b');
    await act(async () =>
        input
            .closest('form')
            ?.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })),
    );
    expect(searches().at(-1)).toBe('b');
    const count = itemCalls().length;
    // The debounce still holds the term from before the submit; a fast edit
    // must not re-issue that older request.
    type('be');
    expect(itemCalls()).toHaveLength(count);
    expect(searches().at(-1)).toBe('b');
});

it('moves an out-of-range page address to the last page', async () => {
    pages.mockImplementation(async (options) => ({
        data: options.path.startsWith('items/facets?')
            ? { type: [], content_category: [], language: [], author: [] }
            : [{ id: 8, title: 'Current title' }],
        headers: {
            get: (name) => (name === 'X-WP-Total' ? '12' : name === 'X-WP-TotalPages' ? '2' : null),
        },
    }));
    await mount(undefined, '/?fl_page=5');
    expect(host.querySelector('[data-location]')?.textContent).toBe('?fl_page=2');
});

it('does not bring a submitted keyword back after the search changed elsewhere', async () => {
    mockQuickFilterParams = { type: 'book' };
    await mount(undefined, '/');
    const input = host.querySelector<HTMLInputElement>('input[type="search"]');
    if (!input) throw new Error('Missing catalogue search');
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
    const type = (value: string) =>
        act(() => {
            setter?.call(input, value);
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
    const searches = () =>
        itemCalls().map(([options]) =>
            new URLSearchParams(options.path.split('?')[1]).get('search'),
        );
    type('foo');
    await act(async () =>
        input
            .closest('form')
            ?.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })),
    );
    expect(searches().at(-1)).toBe('foo');
    // A quick filter clears the keyword; let its debounce settle.
    await act(async () => button('Apply test preset').click());
    await act(async () => jest.advanceTimersByTime(350));
    const count = itemCalls().length;
    type('b');
    expect(itemCalls()).toHaveLength(count);
    expect(searches().at(-1) ?? '').toBe('');
});

const contentsCalls = () =>
    pages.mock.calls.filter(([options]) => options.path.startsWith('tocs/entries?'));
const answerSearch = (entries: unknown[], items: unknown[]) =>
    pages.mockImplementation(async (options) => ({
        data: options.path.startsWith('items/facets?')
            ? { type: [], content_category: [], language: [], author: [] }
            : options.path.startsWith('tocs/entries?')
              ? pageFixture(entries)
              : items,
        headers: {
            get: (name) =>
                name === 'X-WP-Total'
                    ? String(items.length)
                    : name === 'X-WP-TotalPages'
                      ? '1'
                      : null,
        },
    }));

it('asks the contents lists the same question and leads to what they hold', async () => {
    const scrolled = jest.fn();
    Element.prototype.scrollIntoView = scrolled;
    answerSearch([entryFixture(1), entryFixture(2)], [{ id: 8, title: 'Current title' }]);
    await mount(undefined, '/?q=paper&type=book&fl_page=1');
    const query = new URLSearchParams(contentsCalls()[0]?.[0].path.split('?')[1]);
    expect(Object.fromEntries(query)).toEqual({
        search: 'paper',
        search_mode: 'terms',
        type: 'book',
        lang: 'en',
        is_recommendation: '0',
        per_page: '20',
    });
    expect(host.textContent).toContain('1 result');
    await act(async () => button('2 papers and chapters').click());
    expect(scrolled).toHaveBeenCalledTimes(1);
    expect(host.ownerDocument.activeElement?.textContent).toBe('Papers and chapters');
});

it('does not call a search empty when the contents lists could not be asked', async () => {
    answerSearch([], []);
    const answer = pages.getMockImplementation();
    pages.mockImplementation(async (options) => {
        if (options.path.startsWith('tocs/entries?')) throw new Error('offline');
        if (!answer) throw new Error('No answer is set.');
        return answer(options);
    });
    await mount(undefined, '/?q=paper');
    expect(host.textContent).toContain('Tables of contents could not be searched.');
    expect(host.textContent).not.toContain('No items found.');
});

it.each([
    [[entryFixture(1)], false],
    [[], true],
])(
    'calls a search empty only when the contents lists hold nothing either %#',
    async (entries, empty) => {
        answerSearch(entries, []);
        await mount(undefined, '/?q=paper');
        expect(host.textContent).toContain('0 results');
        expect(host.textContent?.includes('1 paper or chapter')).toBe(!empty);
        expect(host.textContent?.includes('No items found.')).toBe(empty);
    },
);

it.each([false, true])(
    'drops the papers of the last search when the next one fails, with one message (results fail: %s)',
    async (resultsFail) => {
        answerSearch([entryFixture(1)], [{ id: 8, title: 'Current title' }]);
        await mount(undefined, '/?q=paper');
        expect(host.textContent).toContain('1 paper or chapter');
        const answered = pages.getMockImplementation();
        pages.mockImplementation(async (options) => {
            if (
                options.path.startsWith('tocs/entries?') ||
                (resultsFail && options.path.startsWith('items?'))
            )
                throw new Error('unavailable');
            return answered?.(options) as ReturnType<typeof libraryReadResponse>;
        });
        const input = host.querySelector<HTMLInputElement>('input[type="search"]');
        const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
        act(() => {
            setter?.call(input, 'peace');
            input?.dispatchEvent(new Event('input', { bubbles: true }));
        });
        await act(async () => jest.advanceTimersByTime(350));
        expect(contentsCalls()).toHaveLength(2);
        expect(host.textContent).not.toContain('1 paper or chapter');
        expect(host.textContent).not.toContain('Paper 1');
        expect(host.textContent?.includes('Tables of contents could not be searched.')).toBe(
            !resultsFail,
        );
    },
);

it.each(['/?type=book', '/?q=paper&search_in=description'])(
    'leaves the contents lists alone for %s',
    async (route) => {
        await mount(undefined, route);
        expect(itemCalls()).toHaveLength(1);
        expect(contentsCalls()).toHaveLength(0);
    },
);

it('offers whose books to list only where people have books of their own', async () => {
    const asked = async () => {
        await act(async () => {
            jest.advanceTimersByTime(400);
            await Promise.resolve();
        });
        return new URLSearchParams(itemCalls().at(-1)?.[0].path.split('?')[1]).get('whose');
    };
    await mount(null, '/?whose=mine');
    expect(host.querySelector('[aria-label="Whose books"]')).toBeNull();
    expect(await asked()).toBeNull();
    await act(async () => root.unmount());
    root = createRoot(host);

    mockSettings = { ...mockSettings, is_logged_in: true, user_id: 7, own_works: true };
    window.freeLibrarySettings = mockSettings;
    await mount(null, '/?whose=mine');
    const pressed = () =>
        host.querySelector('[aria-label="Whose books"] [aria-pressed="true"]')?.textContent;
    expect(pressed()).toBe('My own');
    expect(await asked()).toBe('mine');
    await act(async () => button('Shared with me').click());
    expect(host.querySelector('[data-location]')?.textContent).toBe('?whose=shared');
    expect(await asked()).toBe('shared');
    await act(async () => button('Everything I can read').click());
    expect(host.querySelector('[data-location]')?.textContent).toBe('');
    expect(await asked()).toBeNull();
});
