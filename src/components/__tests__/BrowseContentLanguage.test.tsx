import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import { act, type ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { MemoryRouter, useLocation } from 'react-router-dom';
import Browse from '../Browse';
import { libraryReadRequest, libraryReadResponse } from '../../utils/libraryReadRequest';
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
jest.mock('../QuickFilters', () => ({ __esModule: true, default: () => null }));
jest.mock('../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../filters/CategoryFilter', () => ({ __esModule: true, default: () => null }));
jest.mock('../ItemCard', () => ({ __esModule: true, default: () => null }));

const metadata = jest.mocked(libraryReadRequest);
const pages = jest.mocked(libraryReadResponse);
const originalSettings = window.freeLibrarySettings;
const originalMatch = window.matchMedia;
const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const originalAct = controls.IS_REACT_ACT_ENVIRONMENT;
const KEY = 'iarf-content-language';
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;

const Location = () => {
    const location = useLocation();
    return <output data-location>{location.search}</output>;
};

const mount = async (route = '/') =>
    act(async () => {
        root.render(
            <MemoryRouter initialEntries={[route]}>
                <Browse />
                <Location />
            </MemoryRouter>,
        );
        await Promise.resolve();
    });

const languageSelect = () =>
    [...host.querySelectorAll('select')].find((select) => select.id.endsWith('-content-language'));

const chooseLanguage = async (code: string) => {
    const select = languageSelect();
    if (!select) throw new Error('Missing catalogue language control');
    const setter = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value')?.set;
    await act(async () => {
        setter?.call(select, code);
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
};

const consentCookie = () => {
    document.cookie = `iarf_cookie_consent=${encodeURIComponent(
        JSON.stringify({ version: '1.0', functional: true }),
    )}; path=/`;
};

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    window.localStorage.clear();
    document.cookie = 'iarf_cookie_consent=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
    // The page's storage policy is what permits persistence; these cases are
    // about a host that asks for functional consent.
    window.freeLibraryDisplaySettings = {
        installationUrl: window.location.origin + '/',
        storagePolicy: 'functional-consent',
    };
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
                          native_name: 'Deutsch',
                          english_name: 'German',
                          enabled: true,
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
            : [],
        headers: {
            get: (name) => (name === 'X-WP-Total' || name === 'X-WP-TotalPages' ? '0' : null),
        },
    }));
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});

afterEach(() => {
    act(() => root.unmount());
    host.remove();
    delete (window as Window & { IARFContentLanguage?: unknown }).IARFContentLanguage;
    jest.restoreAllMocks();
    jest.clearAllMocks();
    window.freeLibrarySettings = originalSettings;
    Reflect.deleteProperty(window, 'freeLibraryDisplaySettings');
    window.matchMedia = originalMatch;
    window.localStorage.clear();
    document.cookie = 'iarf_cookie_consent=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
    if (originalAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = originalAct;
});

const catalogueReads = () =>
    pages.mock.calls
        .map(([options]) => options.path)
        .filter((path) => path.startsWith('items?') || path.startsWith('items/facets?'));

it('asks once, in the start language, where the theme owns the choice and none is stored', async () => {
    Object.assign(mockSettings, {
        content_language: null,
        content_language_control: 'theme',
        catalogue_language: 'en',
        languages: ['en', 'de'],
    });
    await mount();
    const reads = catalogueReads();
    expect(reads).toHaveLength(2);
    expect(reads.every((path) => path.includes('lang=en'))).toBe(true);
});

it('does not ask twice when a stored choice names no registry language', async () => {
    window.localStorage.setItem(KEY, 'xx');
    consentCookie();
    Object.assign(mockSettings, { catalogue_language: 'de', languages: ['en', 'de'] });
    await mount();
    const reads = catalogueReads();
    expect(reads).toHaveLength(2);
    expect(reads.every((path) => path.includes('lang=de'))).toBe(true);
});

it('writes nothing while the catalogue loads a passive language', async () => {
    const setItem = jest.spyOn(Storage.prototype, 'setItem');
    await mount();
    expect(host.textContent).toContain('English');
    expect(setItem.mock.calls.filter(([key]) => key === KEY)).toHaveLength(0);
    expect(window.localStorage.getItem(KEY)).toBeNull();
});

it('writes one explicit catalogue language choice with consent and no theme API', async () => {
    consentCookie();
    const setItem = jest.spyOn(Storage.prototype, 'setItem');
    await mount();
    expect(languageSelect()).toBeTruthy();
    await chooseLanguage('de');
    expect(setItem.mock.calls.filter(([key]) => key === KEY)).toHaveLength(1);
    expect(window.localStorage.getItem(KEY)).toBe('de');
    expect(host.querySelector('[data-location]')?.textContent).toContain('lang=de');
});

it('writes the choice through the theme API instead of the plain key', async () => {
    consentCookie();
    const set = jest.fn<(language: string) => unknown>(() => 'saved');
    (window as Window & { IARFContentLanguage?: unknown }).IARFContentLanguage = {
        version: '1',
        key: KEY,
        languages: ['en', 'de'],
        get: () => '',
        set,
        clear: () => undefined,
    };
    const setItem = jest.spyOn(Storage.prototype, 'setItem');
    await mount();
    await chooseLanguage('de');
    expect(set).toHaveBeenCalledTimes(1);
    expect(set).toHaveBeenCalledWith('de');
    expect(setItem.mock.calls.filter(([key]) => key === KEY)).toHaveLength(0);
    expect(window.localStorage.getItem(KEY)).toBeNull();
});

it('keeps the catalogue language control on a standalone install', async () => {
    await mount();
    expect(host.textContent).toContain('Catalogue language');
    expect(languageSelect()).toBeTruthy();
});

it('drops the catalogue language control when the theme owns the choice', async () => {
    mockSettings = { ...mockSettings, content_language_control: 'theme' };
    window.freeLibrarySettings = mockSettings;
    await mount();
    expect(host.textContent).not.toContain('Catalogue language');
    expect(host.textContent).not.toContain('Catalogue display');
    expect(languageSelect()).toBeUndefined();
    expect(host.textContent).toContain('Resource language');
});
