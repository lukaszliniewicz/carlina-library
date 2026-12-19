import { afterEach, describe, expect, test } from '@jest/globals';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import {
    HOST_CONSENT_COOKIE,
    HOST_CONSENT_EVENT,
    displayStorageAllowed,
    functionalConsent,
} from '../displayEnvironment';

const bootstrapPath = path.join(
    __dirname,
    '..',
    '..',
    '..',
    'free-library',
    'includes',
    'appearance-v1',
    'bootstrap.js',
);
const bootstrapSource = readFileSync(bootstrapPath, 'utf8');

const setConsentCookie = (value: string) => {
    document.cookie = `${HOST_CONSENT_COOKIE}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/`;
    if (value) document.cookie = `${HOST_CONSENT_COOKIE}=${value}; path=/`;
};

/**
 * Run the vendored appearance bootstrap as the page would, with one storage
 * policy, and report whether it considers storage permitted.
 */
const bootstrapAllows = (policy: string): boolean => {
    Reflect.deleteProperty(window, 'IARFAppearanceV1');
    localStorage.clear();
    const script = document.createElement('script');
    script.setAttribute('data-iarf-owner', 'fixture');
    script.setAttribute('data-iarf-scope', 'document');
    script.setAttribute('data-iarf-storage-policy', policy);
    Object.defineProperty(document, 'currentScript', { configurable: true, get: () => script });
    try {
        new Function('window', 'document', bootstrapSource)(window, document);
    } finally {
        Reflect.deleteProperty(document, 'currentScript');
    }
    const state = window.IARFAppearanceV1?.getState();
    if (!state) throw new Error('The vendored appearance bootstrap did not start.');
    return state.persistence === 'available';
};

afterEach(() => {
    setConsentCookie('');
    localStorage.clear();
    Reflect.deleteProperty(window, 'IARFAppearanceV1');
});

describe('the host consent contract', () => {
    test('names the one cookie and event every consumer shares', () => {
        expect(HOST_CONSENT_COOKIE).toBe('iarf_cookie_consent');
        expect(HOST_CONSENT_EVENT).toBe('iarf-cookie-consent-updated');
    });

    // The vendored bootstrap cannot import the Library module, so identical
    // cookie values must produce identical answers in both readers.
    const encoded = (value: unknown) => encodeURIComponent(JSON.stringify(value));
    const cases: Array<[string, string]> = [
        ['missing', ''],
        ['functional consent', encoded({ version: '1.0', functional: true })],
        ['functional refusal', encoded({ version: '1.0', functional: false })],
        ['older version', encoded({ version: '0.9', functional: true })],
        ['string truthy', encoded({ version: '1.0', functional: 'true' })],
        ['non-object', encoded('1.0')],
        ['null', encoded(null)],
        ['array', encoded([true])],
        ['malformed json', '%7Bnot-json'],
        ['undecodable', '%E0%A4%A'],
    ];
    test.each(cases)('reads the %s cookie value as the bootstrap does', (_label, value) => {
        const cookie = value ? `other=1; ${HOST_CONSENT_COOKIE}=${value}` : 'other=1';
        setConsentCookie(value);
        const bootstrap = bootstrapAllows('functional-consent');
        expect(functionalConsent(cookie)).toBe(bootstrap);
        expect(displayStorageAllowed('functional-consent', cookie)).toBe(bootstrap);
    });

    test.each([
        ['allowed', true],
        ['denied', false],
        ['unknown', false],
        ['', false],
    ] as const)('policy %s means %s without consulting the cookie', (policy, expected) => {
        const consent = encoded({ version: '1.0', functional: true });
        expect(displayStorageAllowed(policy, `${HOST_CONSENT_COOKIE}=${consent}`)).toBe(expected);
        expect(bootstrapAllows(policy)).toBe(policy === 'allowed');
    });
});
