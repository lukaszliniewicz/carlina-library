import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { MemoryRouter } from 'react-router-dom';
import ItemView from '../ItemView';
import { documentNavigation } from '../../utils/documentNavigation';
import type { FreeLibrarySettings } from '../../types';

const KEY = 'iarf-content-language';
const equivalent = 'https://example.test/library/item/german/';

let mockSettings: FreeLibrarySettings;
jest.mock('react-router-dom', () => {
    const { TextEncoder } = jest.requireActual<typeof import('node:util')>('node:util');
    Object.assign(globalThis, { TextEncoder });
    return jest.requireActual('react-router-dom');
});
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../display/useLibraryDisplay', () => ({
    useDisplayPolicy: () => ({ profile: 'standard', instantNavigation: false }),
}));
jest.mock('../../hooks/useInitialViewReady', () => ({ useInitialViewReady: () => undefined }));
jest.mock('../item-view/useItemDetailRead', () => {
    const requests: unknown[] = [];
    const read = {
        // A loading read still runs the effects that follow the item.
        status: 'loading',
        item: {
            id: 7,
            slug: 'german',
            source_language: 'en',
            equivalents: { de: equivalent },
        },
        languagePresentation: null,
        headerPresentation: null,
        coverPresentation: null,
        structurePresentation: null,
        outlinePresentation: null,
        outlineRequest: null,
        error: null,
        current: () => true,
        retry: () => undefined,
        updateVisibility: async () => undefined,
    };
    return {
        useItemDetailRead: (request: unknown) => {
            requests.push(request);
            return read;
        },
        requests,
    };
});

interface ReadRequest {
    requestedLanguage: string;
}
const { requests } = jest.requireMock<{ requests: ReadRequest[] }>(
    '../item-view/useItemDetailRead',
);
const lastRequest = () => requests.at(-1)?.requestedLanguage;

const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const originalAct = controls.IS_REACT_ACT_ENVIRONMENT;
const originalSettings = window.freeLibrarySettings;
let replaceMock: jest.Mock;
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;

const consentCookie = () => {
    document.cookie = `iarf_cookie_consent=${encodeURIComponent(
        JSON.stringify({ version: '1.0', functional: true }),
    )}; path=/`;
};

const mount = async () =>
    act(async () => {
        root.render(
            <MemoryRouter initialEntries={['/item/german/']}>
                <ItemView />
            </MemoryRouter>,
        );
        await Promise.resolve();
    });

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    window.localStorage.clear();
    document.cookie = 'iarf_cookie_consent=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
    window.history.replaceState({}, '', '/library/item/german/');
    // The page's storage policy is what permits persistence; these cases are
    // about a host that asks for functional consent.
    window.freeLibraryDisplaySettings = {
        installationUrl: window.location.origin + '/',
        storagePolicy: 'functional-consent',
    };
    replaceMock = jest
        .spyOn(documentNavigation, 'replace')
        .mockImplementation(() => undefined) as unknown as jest.Mock;
    mockSettings = {
        rest_url: 'https://example.test/wp-json/free-library/v1/',
        rest_nonce: 'nonce',
        pdfjs_wasm_url: '',
        app_base_path: '/library/',
        public_content_languages: ['de'],
        content_language: '',
        is_logged_in: false,
        user_id: 0,
        access_visibility: 'public',
        library_page_url: 'https://example.test/library/',
        login_url: 'https://example.test/login/',
        gdrive_only_uploads: '',
        gdrive_enabled: false,
        youtube_enabled: false,
        video_stream_provider: 'original_file',
        video_archive_provider: 'local',
        features: { localization: true },
        localeContext: null,
    };
    window.freeLibrarySettings = mockSettings;
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});

afterEach(() => {
    act(() => root.unmount());
    host.remove();
    delete (window as Window & { IARFContentLanguage?: unknown }).IARFContentLanguage;
    Reflect.deleteProperty(window.performance, 'getEntriesByType');
    jest.restoreAllMocks();
    window.localStorage.clear();
    document.cookie = 'iarf_cookie_consent=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
    window.freeLibrarySettings = originalSettings;
    if (originalAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = originalAct;
});

it('forwards a consented stored preference on a standalone install', async () => {
    consentCookie();
    window.localStorage.setItem(KEY, 'de');
    await mount();
    expect(replaceMock).toHaveBeenCalledTimes(1);
    expect(replaceMock).toHaveBeenCalledWith(equivalent);
});
it('does not forward a stored preference without functional consent', async () => {
    window.localStorage.setItem(KEY, 'de');
    await mount();
    expect(replaceMock).not.toHaveBeenCalled();
});

it('does not forward when the theme owns the choice', async () => {
    consentCookie();
    window.localStorage.setItem(KEY, 'de');
    mockSettings = { ...mockSettings, content_language_control: 'theme' };
    window.freeLibrarySettings = mockSettings;
    await mount();
    expect(replaceMock).not.toHaveBeenCalled();
});

it('leaves forwarding to the theme runtime even when the settings do not say it owns the choice', async () => {
    (window as Window & { IARFContentLanguage?: unknown }).IARFContentLanguage = {
        version: '1',
        key: KEY,
        languages: ['en', 'de'],
        get: () => 'de',
        set: () => 'saved',
        clear: () => undefined,
    };
    await mount();
    expect(replaceMock).not.toHaveBeenCalled();
});

// jsdom has no navigation timing; a test that needs it defines its own entry.
const loadedAt = (url: string) =>
    Object.defineProperty(window.performance, 'getEntriesByType', {
        configurable: true,
        value: (type: string) => (type === 'navigation' ? [{ name: url }] : []),
    });

it('leaves the route the page loaded at to the theme, even after a reload', async () => {
    consentCookie();
    loadedAt('https://example.test/library/item/german');
    (window as Window & { IARFContentLanguage?: unknown }).IARFContentLanguage = {
        version: '1',
        key: KEY,
        languages: ['en', 'de'],
        get: () => 'de',
        set: () => 'saved',
        clear: () => undefined,
    };
    mockSettings = { ...mockSettings, content_language_control: 'theme' };
    window.freeLibrarySettings = mockSettings;
    await mount();
    expect(replaceMock).not.toHaveBeenCalled();
});

it('forwards after in-app navigation away from the route the theme decided', async () => {
    consentCookie();
    loadedAt('https://example.test/library/');
    (window as Window & { IARFContentLanguage?: unknown }).IARFContentLanguage = {
        version: '1',
        key: KEY,
        languages: ['en', 'de'],
        get: () => 'de',
        set: () => 'saved',
        clear: () => undefined,
    };
    mockSettings = { ...mockSettings, content_language_control: 'theme' };
    window.freeLibrarySettings = mockSettings;
    await mount();
    expect(replaceMock).toHaveBeenCalledTimes(1);
    expect(replaceMock).toHaveBeenCalledWith(equivalent);
});

it('asks for the locale language instead of the browser one when the theme owns the choice', async () => {
    // Only the signed-in chain reaches a browser-language fallback.
    mockSettings = { ...mockSettings, is_logged_in: true, user_id: 5, locale: 'en-GB' };
    window.freeLibrarySettings = mockSettings;
    await mount();
    expect(lastRequest()).toBe('en-US');
    await act(async () => root.unmount());
    mockSettings = { ...mockSettings, content_language_control: 'theme' };
    window.freeLibrarySettings = mockSettings;
    root = createRoot(host);
    await mount();
    expect(lastRequest()).toBe('en-GB');
});

it('reads an item with no translation into the prefix language in its own text', async () => {
    window.history.replaceState({}, '', '/de/library/item/german/?lang=fr');
    mockSettings = { ...mockSettings, content_language: 'de', item_text_language: 'en' };
    window.freeLibrarySettings = mockSettings;
    await mount();
    expect(lastRequest()).toBe('en');
    await act(async () => root.unmount());
    // With a translation the prefix names the language read.
    mockSettings = { ...mockSettings, item_text_language: '' };
    window.freeLibrarySettings = mockSettings;
    root = createRoot(host);
    await mount();
    expect(lastRequest()).toBe('de');
    // A stale item language without a prefix is ignored.
    await act(async () => root.unmount());
    mockSettings = { ...mockSettings, content_language: '', item_text_language: 'en' };
    window.freeLibrarySettings = mockSettings;
    root = createRoot(host);
    await mount();
    expect(lastRequest()).toBe('');
});
