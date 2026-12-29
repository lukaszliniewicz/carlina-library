import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import { act, type ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { MemoryRouter, useLocation } from 'react-router-dom';
import Browse from '../Browse';
import { libraryReadRequest, libraryReadResponse } from '../../utils/libraryReadRequest';
import { documentNavigation } from '../../utils/documentNavigation';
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
jest.mock('../highlights/HighlightsSection', () => ({
    __esModule: true,
    default: ({ prefixLanguage }: { prefixLanguage?: string }) => (
        <output data-highlights={prefixLanguage ?? ''} />
    ),
}));
jest.mock('../modals/EmbedModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../Modal', () => ({ __esModule: true, default: () => null }));
jest.mock('../QuickFilters', () => ({ __esModule: true, default: () => null }));
jest.mock('../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../filters/CategoryFilter', () => ({ __esModule: true, default: () => null }));
jest.mock('../ItemCard', () => ({
    __esModule: true,
    default: ({ prefixLanguage }: { prefixLanguage?: string }) => (
        <p data-card={prefixLanguage ?? ''} />
    ),
}));

const metadata = jest.mocked(libraryReadRequest);
const pages = jest.mocked(libraryReadResponse);
const originalMatch = window.matchMedia;
const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const originalAct = controls.IS_REACT_ACT_ENVIRONMENT;
const KEY = 'iarf-content-language';
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;
let assignMock: jest.Mock;

const Location = () => {
    const location = useLocation();
    return <output data-location>{location.search}</output>;
};

const mount = async (route = '/', initialData?: unknown) =>
    act(async () => {
        root.render(
            <MemoryRouter initialEntries={[route]}>
                <Browse initialData={initialData} />
                <Location />
            </MemoryRouter>,
        );
        await Promise.resolve();
    });

const reads = (prefix: string) =>
    pages.mock.calls
        .map(([options]) => options.path)
        .filter((path) => path.startsWith(prefix))
        .map((path) => new URLSearchParams(path.slice(path.indexOf('?') + 1)));

const languageSelect = () =>
    [...host.querySelectorAll('select')].find((select) => select.id.endsWith('-content-language'));

const choose = async (select: HTMLSelectElement | undefined, value: string) => {
    if (!select) throw new Error('Missing select');
    const setter = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value')?.set;
    await act(async () => {
        setter?.call(select, value);
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
};

const language = (code: string, name: string, isDefault = false) => ({
    language_code: code,
    native_name: name,
    english_name: name,
    enabled: true,
    is_default: isDefault,
});

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    window.localStorage.clear();
    assignMock = jest
        .spyOn(documentNavigation, 'assign')
        .mockImplementation(() => undefined) as unknown as jest.Mock;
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
        languages: ['en', 'de', 'pl'],
        public_content_languages: ['de', 'pl'],
        content_language: 'pl',
    };
    window.freeLibrarySettings = mockSettings;
    window.history.replaceState({}, '', '/pl/library/');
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
                      language('en', 'English', true),
                      language('de', 'Deutsch'),
                      language('pl', 'Polski'),
                      language('fr', 'Français'),
                  ],
              }
            : [],
    );
    pages.mockImplementation(async (options) => ({
        data: options.path.startsWith('items/facets?')
            ? { type: [], content_category: [], language: [], author: [] }
            : [{ id: 7, title: 'Alfa' }],
        headers: {
            get: (name) => (name === 'X-WP-Total' ? '30' : name === 'X-WP-TotalPages' ? '3' : null),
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
    window.matchMedia = originalMatch;
    window.localStorage.clear();
    window.history.replaceState({}, '', '/');
    if (originalAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = originalAct;
});

it('reads the prefix language, ignoring ?lang and a stored choice', async () => {
    window.localStorage.setItem(KEY, 'de');
    await mount('/?lang=de');
    const [list] = reads('items?');
    const [facets] = reads('items/facets?');
    expect(list?.get('lang')).toBe('pl');
    expect(list?.get('equivalents')).toBe('1');
    expect(facets?.get('lang')).toBe('pl');
    expect(facets?.has('equivalents')).toBe(false);
    expect(host.querySelector('[data-card]')?.getAttribute('data-card')).toBe('pl');
    expect(host.querySelector('[data-highlights]')?.getAttribute('data-highlights')).toBe('pl');
});

it('keeps lang out of the query when a filter changes', async () => {
    await mount('/?lang=de');
    const sort = host.querySelector<HTMLSelectElement>('select[aria-label="Sort"]') ?? undefined;
    await choose(sort, 'title-asc');
    const search = new URLSearchParams(host.querySelector('[data-location]')?.textContent ?? '');
    expect(search.get('orderby')).toBe('title');
    expect(search.has('lang')).toBe(false);
    expect(assignMock).not.toHaveBeenCalled();
    const lists = reads('items?');
    expect(lists[lists.length - 1]?.get('lang')).toBe('pl');
});

it('links pages under the prefix and routes them in place', async () => {
    await mount('/');
    const page = [...host.querySelectorAll('a')].find((link) => link.textContent === '2');
    expect(page?.getAttribute('href')).toBe('/pl/library/?fl_page=2');
    await act(async () => page?.click());
    expect(host.querySelector('[data-location]')?.textContent).toBe('?fl_page=2');
    expect(assignMock).not.toHaveBeenCalled();
    const lists = reads('items?');
    expect(lists[lists.length - 1]?.get('page')).toBe('2');
});

it('opens another language as its own listing document', async () => {
    await mount('/?q=freedom&fl_page=2');
    await choose(languageSelect(), 'de');
    expect(assignMock).toHaveBeenLastCalledWith('http://localhost/de/library/?q=freedom');
    await choose(languageSelect(), 'fr');
    expect(assignMock).toHaveBeenLastCalledWith('http://localhost/library/?q=freedom&lang=fr');
});

it('uses a prefixed seed for its own language', async () => {
    await mount('/', {
        seed_version: 2,
        page: 1,
        pages: 1,
        total: 1,
        lang: 'pl',
        items: [{ id: 7, title: 'Alfa', equivalents: {} }],
        fresh_until: Math.floor(Date.now() / 1000) + 60,
    });
    expect(reads('items?')).toHaveLength(0);
});

it('changes nothing on the bare listing', async () => {
    mockSettings = { ...mockSettings, content_language: null };
    window.freeLibrarySettings = mockSettings;
    window.history.replaceState({}, '', '/library/');
    await mount('/');
    const [list] = reads('items?');
    expect(list?.has('equivalents')).toBe(false);
    expect(host.querySelector('[data-card]')?.getAttribute('data-card')).toBe('');
    expect(host.querySelector('[data-highlights]')?.getAttribute('data-highlights')).toBe('');
    const page = [...host.querySelectorAll('a')].find((link) => link.textContent === '2');
    expect(page?.getAttribute('href')).toBe('/?fl_page=2');
    await choose(languageSelect(), 'de');
    expect(assignMock).not.toHaveBeenCalled();
    expect(host.querySelector('[data-location]')?.textContent).toContain('lang=de');
});
