import type { DisplayEnvironment } from './displayStore';

// The display core depends on no application module, so the one shape check
// it needs lives here.
const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

export interface DisplayConfiguration {
    installationUrl: string;
    storagePolicy: 'allowed' | 'functional-consent' | 'denied';
}

/*
 * The host consent contract, read in one place.
 *
 * A host that gates storage on consent delivers one cookie,
 * `iarf_cookie_consent`, holding URL-encoded JSON
 * `{ "version": "1.0", "functional": true|false }`, and announces a change with
 * the `iarf-cookie-consent-updated` event on the window. Those names are the
 * contract (ADR-0155): a host with a different consent manager needs a new
 * contract version, not a second parser. The vendored appearance bootstrap
 * (`free-library/includes/appearance-v1/bootstrap.js`) is a standalone classic
 * script that cannot import this module, so it carries its own copy of the
 * rule; `hostConsent.test.ts` feeds both the same cookie values.
 */

/** Name of the host cookie carrying functional consent. */
export const HOST_CONSENT_COOKIE = 'iarf_cookie_consent';
/** Event a host fires on the window after its consent changes. */
export const HOST_CONSENT_EVENT = 'iarf-cookie-consent-updated';
/** The only consent payload version the contract reads. */
const HOST_CONSENT_VERSION = '1.0';

/** What a host's storage policy says about keeping data in the browser. */

/**
 * Whether the visitor permitted functional cookies ("Usability & UI Preferences").
 *
 * A missing, malformed or older consent is a refusal.
 */
export function functionalConsent(cookie: string): boolean {
    try {
        const prefix = `${HOST_CONSENT_COOKIE}=`;
        const part = cookie.split(';').find((value) => value.trim().startsWith(prefix));
        if (!part) return false;
        const consent: unknown = JSON.parse(decodeURIComponent(part.trim().slice(prefix.length)));
        return (
            isRecord(consent) &&
            consent.version === HOST_CONSENT_VERSION &&
            consent.functional === true
        );
    } catch {
        return false;
    }
}

/** Whether one storage policy permits storage under the current cookie. */
export function storageAllowed(policy: unknown, cookie: string): boolean {
    if (policy === 'allowed') return true;
    if (policy !== 'functional-consent') return false;
    return functionalConsent(cookie);
}

/** The public WordPress home, not the current catalogue/reader route. */
export function displayStorageKey(installationUrl: unknown, origin: string): string | null {
    if (typeof installationUrl !== 'string' || !installationUrl) return null;
    try {
        const url = new URL(installationUrl);
        if (
            url.origin !== origin ||
            !['https:', 'http:'].includes(url.protocol) ||
            url.username ||
            url.password ||
            url.search ||
            url.hash
        )
            return null;
        const path = url.pathname.replace(/\/+$/, '') + '/';
        return `free-library.display.v1:${path}`;
    } catch {
        return null;
    }
}

/** The host consent contract's answer for one storage policy. */
export function displayStorageAllowed(policy: unknown, cookie: string): boolean {
    return storageAllowed(policy, cookie);
}

export function createDisplayEnvironment(
    view: Window,
    configuration: DisplayConfiguration | undefined,
): DisplayEnvironment {
    const key = displayStorageKey(configuration?.installationUrl, view.location.origin);
    const isStorageAllowed = () =>
        key !== null && storageAllowed(configuration?.storagePolicy, view.document.cookie);
    return {
        isStorageAllowed,
        read: () => (key === null ? null : view.localStorage.getItem(key)),
        write: (value) => {
            if (key !== null) view.localStorage.setItem(key, value);
        },
        remove: () => {
            if (key !== null) view.localStorage.removeItem(key);
        },
        subscribePermission: (listener) => {
            const visible = () => {
                if (view.document.visibilityState === 'visible') listener();
            };
            view.addEventListener(HOST_CONSENT_EVENT, listener);
            view.addEventListener('pageshow', listener);
            view.document.addEventListener('visibilitychange', visible);
            return () => {
                view.removeEventListener(HOST_CONSENT_EVENT, listener);
                view.removeEventListener('pageshow', listener);
                view.document.removeEventListener('visibilitychange', visible);
            };
        },
        subscribeStorage: (listener) => {
            const changed = (event: StorageEvent) => {
                if (!isStorageAllowed() || (event.key !== key && event.key !== null)) return;
                try {
                    if (event.storageArea === view.localStorage) listener();
                } catch {
                    // A blocked storage getter cannot authorize an external update.
                }
            };
            view.addEventListener('storage', changed);
            return () => view.removeEventListener('storage', changed);
        },
    };
}
