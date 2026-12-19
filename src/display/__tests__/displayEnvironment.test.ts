import { describe, expect, test } from '@jest/globals';
import {
    createDisplayEnvironment,
    displayStorageAllowed,
    displayStorageKey,
} from '../displayEnvironment';
import { createDisplayStore } from '../displayStore';

describe('installation-scoped display storage', () => {
    test('normalizes public home paths without catalogue-route or origin-wide fallback', () => {
        expect(displayStorageKey('https://library.test', 'https://library.test')).toBe(
            'free-library.display.v1:/',
        );
        expect(displayStorageKey('https://library.test/cms///', 'https://library.test')).toBe(
            'free-library.display.v1:/cms/',
        );
        expect(displayStorageKey('https://library.test/other/', 'https://library.test')).not.toBe(
            displayStorageKey('https://library.test/cms/', 'https://library.test'),
        );
        for (const value of [
            undefined,
            '',
            '/cms/',
            'https://other.test/',
            'https://user:pass@library.test/',
            'https://library.test/?key=x',
            'https://library.test/#x',
        ])
            expect(displayStorageKey(value, 'https://library.test')).toBeNull();
    });

    test('consent is explicit, versioned and fail-closed', () => {
        const cookie = (value: unknown) =>
            `other=x; iarf_cookie_consent=${encodeURIComponent(JSON.stringify(value))}`;
        expect(displayStorageAllowed('allowed', '')).toBe(true);
        expect(
            displayStorageAllowed(
                'functional-consent',
                cookie({ version: '1.0', functional: true }),
            ),
        ).toBe(true);
        for (const value of [
            null,
            {},
            { version: '2.0', functional: true },
            { version: '1.0', functional: false },
            { version: '1.0', functional: 'true' },
        ])
            expect(displayStorageAllowed('functional-consent', cookie(value))).toBe(false);
        expect(displayStorageAllowed('functional-consent', 'iarf_cookie_consent=%not-json')).toBe(
            false,
        );
        expect(displayStorageAllowed('denied', cookie({ version: '1.0', functional: true }))).toBe(
            false,
        );
        expect(displayStorageAllowed(undefined, '')).toBe(false);
    });

    test('adapter filters other keys/areas, rereads current values, and removes only its own key', () => {
        localStorage.clear();
        const key = displayStorageKey(window.location.origin + '/cms/', window.location.origin)!;
        const store = createDisplayStore(
            createDisplayEnvironment(window, {
                installationUrl: window.location.origin + '/cms/',
                storagePolicy: 'allowed',
            }),
        );
        store.setPreference('eink');
        localStorage.setItem('other-product', 'unchanged');
        localStorage.setItem(key, JSON.stringify({ version: 1, preference: 'standard' }));
        window.dispatchEvent(
            new StorageEvent('storage', { key: 'other-product', storageArea: localStorage }),
        );
        expect(store.getSnapshot().preference).toBe('eink');
        window.dispatchEvent(new StorageEvent('storage', { key, storageArea: sessionStorage }));
        expect(store.getSnapshot().preference).toBe('eink');
        window.dispatchEvent(
            new StorageEvent('storage', {
                key,
                newValue: JSON.stringify({ version: 1, preference: 'eink' }),
                storageArea: localStorage,
            }),
        );
        expect(store.getSnapshot().preference).toBe('standard');
        expect(localStorage.getItem('other-product')).toBe('unchanged');
        store.dispose();
    });
});
