import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import {
    CONTENT_LANGUAGE_KEY,
    clearContentLanguageChoice,
    functionalConsent,
    loadedPath,
    readContentLanguageChoice,
    themeDecidedRoute,
    themeLanguageApi,
    themeOwnsContentLanguage,
    writeContentLanguageChoice,
} from '../contentLanguageChoice';

const KEY = 'iarf-content-language';

/** The theme's contract-1 API over controllable spies. */
const themeApi = (overrides: Record<string, unknown> = {}) => {
    const api = {
        version: '1',
        key: KEY,
        languages: ['en', 'de'],
        permitted: jest.fn<() => boolean>(() => true),
        get: jest.fn<() => unknown>(() => 'de'),
        set: jest.fn<(language: string) => unknown>(() => 'saved'),
        clear: jest.fn<() => void>(),
    };
    Object.assign(api, overrides);
    (window as Window & { IARFContentLanguage?: unknown }).IARFContentLanguage = api;
    return api;
};

const consent = (value: unknown) => {
    document.cookie = `iarf_cookie_consent=${encodeURIComponent(JSON.stringify(value))}; path=/`;
};

const functionalConsentCookie = () => consent({ version: '1.0', functional: true });

/** The page's storage policy, as the server localises it for the display store. */
const setStoragePolicy = (storagePolicy?: unknown) => {
    if (storagePolicy === undefined) Reflect.deleteProperty(window, 'freeLibraryDisplaySettings');
    else
        Reflect.set(window, 'freeLibraryDisplaySettings', {
            installationUrl: window.location.origin + '/',
            storagePolicy,
        });
};

beforeEach(() => {
    window.localStorage.clear();
    document.cookie = 'iarf_cookie_consent=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
});

afterEach(() => {
    delete (window as Window & { IARFContentLanguage?: unknown }).IARFContentLanguage;
    Reflect.deleteProperty(window.performance, 'getEntriesByType');
    setStoragePolicy();
    jest.restoreAllMocks();
    window.localStorage.clear();
});

describe('functional consent', () => {
    test('reads the version-1.0 functional consent cookie value', () => {
        const value = encodeURIComponent(
            JSON.stringify({ version: '1.0', functional: true, analytics: false }),
        );
        expect(functionalConsent(`other=1; iarf_cookie_consent=${value}`)).toBe(true);
        expect(functionalConsent(`iarf_cookie_consent=${value}; other=1`)).toBe(true);
    });

    test('refuses a missing cookie', () => {
        expect(functionalConsent('other=1')).toBe(false);
        expect(functionalConsent('')).toBe(false);
        expect(functionalConsent('iarf_cookie_consent_other=1')).toBe(false);
    });

    test('refuses another version, a functional refusal and a non-object', () => {
        expect(
            functionalConsent(`iarf_cookie_consent=${encodeURIComponent('{"version":"2.0"}')}`),
        ).toBe(false);
        expect(
            functionalConsent(
                `iarf_cookie_consent=${encodeURIComponent('{"version":"1","functional":true}')}`,
            ),
        ).toBe(false);
        expect(
            functionalConsent(
                `iarf_cookie_consent=${encodeURIComponent('{"version":"1.0","functional":false}')}`,
            ),
        ).toBe(false);
        expect(
            functionalConsent(
                `iarf_cookie_consent=${encodeURIComponent('{"version":"1.0","functional":"true"}')}`,
            ),
        ).toBe(false);
        expect(functionalConsent(`iarf_cookie_consent=${encodeURIComponent('"1.0"')}`)).toBe(false);
        expect(functionalConsent(`iarf_cookie_consent=${encodeURIComponent('null')}`)).toBe(false);
        expect(functionalConsent(`iarf_cookie_consent=${encodeURIComponent('[true]')}`)).toBe(
            false,
        );
    });

    test('refuses malformed and undecodable values', () => {
        expect(functionalConsent('iarf_cookie_consent=%7Bnot-json')).toBe(false);
        expect(functionalConsent('iarf_cookie_consent=%E0%A4%A')).toBe(false);
    });
});

describe('the theme language API', () => {
    test('accepts a complete contract-1 object and ignores a malformed one', () => {
        expect(themeLanguageApi()).toBeNull();
        themeApi();
        expect(themeLanguageApi()?.version).toBe('1');
        for (const malformed of [
            { version: 1 },
            { version: '2' },
            { version: '1.0' },
            { get: 'de' },
            { set: undefined },
            { clear: null },
            { get: undefined, set: jest.fn(), clear: jest.fn() },
        ]) {
            themeApi(malformed);
            expect(themeLanguageApi()).toBeNull();
        }
        for (const value of ['theme', '1', 1, null, [], true]) {
            (window as Window & { IARFContentLanguage?: unknown }).IARFContentLanguage = value;
            expect(themeLanguageApi()).toBeNull();
        }
    });
});

describe('the choice with the theme API present', () => {
    test('every read and write delegates and the plain key is never touched', () => {
        const api = themeApi();
        window.localStorage.setItem(KEY, 'en');
        const setItem = jest.spyOn(Storage.prototype, 'setItem');
        const removeItem = jest.spyOn(Storage.prototype, 'removeItem');
        expect(readContentLanguageChoice()).toBe('de');
        expect(api.get).toHaveBeenCalledTimes(1);
        expect(writeContentLanguageChoice('de')).toBe('saved');
        expect(api.set).toHaveBeenCalledWith('de');
        clearContentLanguageChoice();
        expect(api.clear).toHaveBeenCalledTimes(1);
        expect(setItem).not.toHaveBeenCalled();
        expect(removeItem).not.toHaveBeenCalled();
        expect(window.localStorage.getItem(KEY)).toBe('en');
    });

    test('the API answer is reported as given and anything else is unavailable', () => {
        for (const answer of ['saved', 'consent-required', 'unavailable', 'invalid']) {
            themeApi({ set: jest.fn<(language: string) => unknown>(() => answer) });
            expect(writeContentLanguageChoice('de')).toBe(answer);
        }
        for (const answer of [undefined, null, true, 'done', '']) {
            themeApi({ set: jest.fn<(language: string) => unknown>(() => answer) });
            expect(writeContentLanguageChoice('de')).toBe('unavailable');
        }
    });

    test('a throwing API neither throws nor falls back to the plain key', () => {
        const fail = () => {
            throw new Error('Synthetic API failure');
        };
        const api = themeApi({
            get: jest.fn<() => unknown>(fail),
            set: jest.fn<(language: string) => unknown>(fail),
            clear: jest.fn<() => void>(fail),
        });
        functionalConsentCookie();
        const setItem = jest.spyOn(Storage.prototype, 'setItem');
        expect(readContentLanguageChoice()).toBe('');
        expect(writeContentLanguageChoice('de')).toBe('unavailable');
        expect(() => clearContentLanguageChoice()).not.toThrow();
        expect(api.set).toHaveBeenCalledTimes(1);
        expect(setItem).not.toHaveBeenCalled();
    });

    test('a non-string get result reads as no choice', () => {
        themeApi({ get: jest.fn<() => unknown>(() => 7) });
        expect(readContentLanguageChoice()).toBe('');
        themeApi({ get: jest.fn<() => unknown>(() => null) });
        expect(readContentLanguageChoice()).toBe('');
    });
});

describe('the choice without the theme API', () => {
    // A consent-gated host: the plain key is kept only with functional consent.
    beforeEach(() => setStoragePolicy('functional-consent'));

    test('a neutral install persists without any consent cookie', () => {
        setStoragePolicy('allowed');
        expect(writeContentLanguageChoice('de')).toBe('saved');
        expect(window.localStorage.getItem(KEY)).toBe('de');
        expect(readContentLanguageChoice()).toBe('de');
    });

    test('a page that states no policy does not store', () => {
        setStoragePolicy(undefined);
        window.localStorage.setItem(KEY, 'de');
        expect(readContentLanguageChoice()).toBe('');
        expect(writeContentLanguageChoice('pt-BR')).toBe('consent-required');
        expect(window.localStorage.getItem(KEY)).toBe('de');
    });

    test('a denied policy refuses even the functional consent cookie', () => {
        setStoragePolicy('denied');
        functionalConsentCookie();
        expect(readContentLanguageChoice()).toBe('');
        expect(writeContentLanguageChoice('de')).toBe('consent-required');
        expect(window.localStorage.getItem(KEY)).toBeNull();
    });

    test('reads and writes nothing without functional consent', () => {
        window.localStorage.setItem(KEY, 'de');
        expect(readContentLanguageChoice()).toBe('');
        const setItem = jest.spyOn(Storage.prototype, 'setItem');
        expect(writeContentLanguageChoice('de')).toBe('consent-required');
        expect(setItem).not.toHaveBeenCalled();
        expect(window.localStorage.getItem(KEY)).toBe('de');
    });

    test('retains the shared key and the exact language with consent', () => {
        functionalConsentCookie();
        expect(CONTENT_LANGUAGE_KEY).toBe(KEY);
        expect(readContentLanguageChoice()).toBe('');
        expect(writeContentLanguageChoice('pt-BR')).toBe('saved');
        expect(window.localStorage.getItem(KEY)).toBe('pt-BR');
        expect(readContentLanguageChoice()).toBe('pt-BR');
    });

    test('refuses an older consent version and a functional refusal', () => {
        window.localStorage.setItem(KEY, 'de');
        consent({ version: '0.9', functional: true });
        expect(readContentLanguageChoice()).toBe('');
        expect(writeContentLanguageChoice('de')).toBe('consent-required');
        consent({ version: '1.0', functional: false });
        expect(readContentLanguageChoice()).toBe('');
        expect(writeContentLanguageChoice('de')).toBe('consent-required');
    });

    test('clear removes the plain key whether or not consent remains', () => {
        functionalConsentCookie();
        expect(writeContentLanguageChoice('de')).toBe('saved');
        document.cookie = 'iarf_cookie_consent=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
        clearContentLanguageChoice();
        expect(window.localStorage.getItem(KEY)).toBeNull();
    });

    test('allows a language selection to continue when persistence fails', () => {
        functionalConsentCookie();
        jest.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
            throw new DOMException('Synthetic full storage', 'QuotaExceededError');
        });
        expect(writeContentLanguageChoice('de')).toBe('unavailable');
    });

    test('tolerates failed reads', () => {
        functionalConsentCookie();
        jest.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
            throw new DOMException('Synthetic restricted read', 'SecurityError');
        });
        expect(readContentLanguageChoice()).toBe('');
    });

    test('tolerates an unavailable storage object', () => {
        functionalConsentCookie();
        jest.spyOn(window, 'localStorage', 'get').mockImplementation(() => {
            throw new DOMException('Synthetic restricted storage', 'SecurityError');
        });
        expect(readContentLanguageChoice()).toBe('');
        expect(writeContentLanguageChoice('fr')).toBe('unavailable');
        expect(() => clearContentLanguageChoice()).not.toThrow();
    });
});

describe('the owning settings flag', () => {
    test("is true only for the theme owner's exact value", () => {
        expect(themeOwnsContentLanguage({ content_language_control: 'theme' })).toBe(true);
        expect(themeOwnsContentLanguage({ content_language_control: 'Theme' })).toBe(false);
        expect(themeOwnsContentLanguage({ content_language_control: '' })).toBe(false);
        expect(themeOwnsContentLanguage({ content_language_control: true })).toBe(false);
        expect(themeOwnsContentLanguage({})).toBe(false);
        expect(themeOwnsContentLanguage(null)).toBe(false);
        expect(themeOwnsContentLanguage(undefined)).toBe(false);
        expect(themeOwnsContentLanguage('theme')).toBe(false);
        expect(themeOwnsContentLanguage(['theme'])).toBe(false);
    });
});

describe('the route the theme decided', () => {
    // jsdom has no navigation timing; each case defines the entry it needs.
    const loadedAt = (entries: unknown) =>
        Object.defineProperty(window.performance, 'getEntriesByType', {
            configurable: true,
            value: (type: string) => (type === 'navigation' ? entries : []),
        });
    const owned = { content_language_control: 'theme' };

    beforeEach(() => window.history.replaceState({}, '', '/library/item/alpha/'));

    test('reads the path the document loaded at', () => {
        loadedAt([{ name: 'https://example.test/pl/library/item/alpha/?x=1#y' }]);
        expect(loadedPath()).toBe('/pl/library/item/alpha/');
        loadedAt([]);
        expect(loadedPath()).toBe('');
        loadedAt([{ name: 'not a url' }]);
        expect(loadedPath()).toBe('');
    });

    test('is never the theme without its runtime or ownership', () => {
        loadedAt([{ name: 'https://example.test/library/item/alpha/' }]);
        expect(themeDecidedRoute({})).toBe(false);
        expect(themeDecidedRoute(null)).toBe(false);
    });

    test('is the theme on the loaded route, trailing slash or not', () => {
        loadedAt([{ name: 'https://example.test/library/item/alpha' }]);
        expect(themeDecidedRoute(owned)).toBe(true);
        themeApi();
        expect(themeDecidedRoute({})).toBe(true);
    });

    test('compares paths whatever their escaping', () => {
        window.history.replaceState({}, '', '/library/item/%E6%97%A5%E6%9C%AC/');
        loadedAt([{ name: 'https://example.test/library/item/%e6%97%a5%e6%9c%ac' }]);
        expect(themeDecidedRoute(owned)).toBe(true);
        loadedAt([{ name: 'https://example.test/library/item/%E6%97%A5/' }]);
        expect(themeDecidedRoute(owned)).toBe(false);
    });

    test('is the app after in-app navigation to another path', () => {
        loadedAt([{ name: 'https://example.test/library/' }]);
        expect(themeDecidedRoute(owned)).toBe(false);
    });

    test('defers to the theme when the browser cannot say where it loaded', () => {
        expect(themeDecidedRoute(owned)).toBe(true);
        loadedAt([]);
        expect(themeDecidedRoute(owned)).toBe(true);
    });
});
