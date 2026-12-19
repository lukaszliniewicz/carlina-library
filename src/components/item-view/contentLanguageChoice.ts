/**
 * The one content-language choice, wherever it is made.
 *
 * The host theme prints `window.IARFContentLanguage` (contract version '1')
 * while its global control renders. That API applies functional consent,
 * mirrors the value its own pre-paint forwarder honours and accepts only the
 * languages the site serves. On a standalone install the plain shared key is
 * the whole preference, kept under the page's storage policy: a neutral host
 * allows functional storage, while a consent-gated host reads the one consent
 * contract in displayEnvironment.ts.
 */

import { isRecord } from '../../utils/records';
import { functionalConsent, storageAllowed } from '../../display/displayEnvironment';

export const CONTENT_LANGUAGE_KEY = 'iarf-content-language';

/** The outcome the theme's `set()` reports for one language. */
export type ContentLanguageWriteResult = 'saved' | 'consent-required' | 'unavailable' | 'invalid';

/** The theme's contract-1 language choice API. */
export interface ThemeLanguageApi {
    version: '1';
    key?: string;
    languages?: string[];
    permitted?: () => boolean;
    get: () => unknown;
    set: (language: string) => unknown;
    clear: () => void;
}

declare global {
    interface Window {
        IARFContentLanguage?: unknown;
    }
}

const WRITE_RESULTS: readonly string[] = ['saved', 'consent-required', 'unavailable', 'invalid'];

/** Keep the consent reader importable from where it has always been. */
export { functionalConsent };

/**
 * The page's storage policy, the same one the display store receives. A
 * missing or unknown policy denies persistence (ADR-0155); a neutral install
 * is localised `allowed` by its appearance provider, so it needs no cookie.
 */
function storagePolicy(): unknown {
    if (typeof window === 'undefined') return 'denied';
    return window.freeLibraryDisplaySettings?.storagePolicy ?? 'denied';
}

/** Whether this page lets the plain shared key be read or written. */
function contentLanguageStorageAllowed(cookie: string): boolean {
    return storageAllowed(storagePolicy(), cookie);
}

/** The theme's language API when it is a complete contract-1 object. */
export function themeLanguageApi(): ThemeLanguageApi | null {
    if (typeof window === 'undefined') return null;
    try {
        const api = window.IARFContentLanguage;
        if (!isRecord(api) || api.version !== '1') return null;
        return typeof api.get === 'function' &&
            typeof api.set === 'function' &&
            typeof api.clear === 'function'
            ? (api as unknown as ThemeLanguageApi)
            : null;
    } catch {
        return null;
    }
}

/** The visitor's explicit content language, or '' when none counts. */
export function readContentLanguageChoice(): string {
    try {
        const api = themeLanguageApi();
        if (api) {
            const value = api.get();
            return typeof value === 'string' ? value : '';
        }
        if (typeof window === 'undefined') return '';
        if (!contentLanguageStorageAllowed(document.cookie)) return '';
        return window.localStorage.getItem(CONTENT_LANGUAGE_KEY) || '';
    } catch {
        return '';
    }
}

/** Record an explicit content language choice; never throws. */
export function writeContentLanguageChoice(language: string): ContentLanguageWriteResult {
    try {
        const api = themeLanguageApi();
        if (api) {
            const result = api.set(language);
            return typeof result === 'string' && WRITE_RESULTS.includes(result)
                ? (result as ContentLanguageWriteResult)
                : 'unavailable';
        }
        if (typeof window === 'undefined') return 'unavailable';
        if (!contentLanguageStorageAllowed(document.cookie)) return 'consent-required';
        window.localStorage.setItem(CONTENT_LANGUAGE_KEY, language);
        return 'saved';
    } catch {
        return 'unavailable';
    }
}

/** Forget the choice, through the theme when it owns one. */
export function clearContentLanguageChoice(): void {
    try {
        const api = themeLanguageApi();
        if (api) {
            api.clear();
            return;
        }
        if (typeof window === 'undefined') return;
        window.localStorage.removeItem(CONTENT_LANGUAGE_KEY);
    } catch {
        // Nothing is read back without consent, so a failed removal is harmless.
    }
}

/** Whether the page's PHP settings say the theme owns the language choice. */
export function themeOwnsContentLanguage(settings: unknown): boolean {
    return isRecord(settings) && settings.content_language_control === 'theme';
}

/** The path this document was loaded or reloaded at; '' when the browser cannot say. */
export function loadedPath(): string {
    try {
        const entry = window.performance.getEntriesByType('navigation')[0];
        return entry?.name ? new URL(entry.name).pathname : '';
    } catch {
        return '';
    }
}

/**
 * Whether the theme has already decided where this route belongs. Wherever its
 * runtime is on the page (owned, or the API present despite the settings) it
 * forwards on every full load, so the route the document loaded at is its call;
 * after in-app navigation to another path, the app's own forwarder applies.
 */
export function themeDecidedRoute(settings: unknown): boolean {
    if (!themeOwnsContentLanguage(settings) && !themeLanguageApi()) return false;
    const loaded = loadedPath();
    if (!loaded) return true;
    return samePath(loaded, window.location.pathname);
}

/** Compare two paths whatever their escaping (`%E6` or `%e6`) or trailing slash. */
function samePath(a: string, b: string): boolean {
    const normal = (path: string) => {
        let decoded = path;
        try {
            decoded = decodeURIComponent(path);
        } catch {
            // A malformed escape compares as written.
        }
        return decoded.replace(/\/+$/, '');
    };
    return normal(a) === normal(b);
}
