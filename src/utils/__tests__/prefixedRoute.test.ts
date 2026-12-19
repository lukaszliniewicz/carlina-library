import { afterEach, describe, expect, test } from '@jest/globals';
import { bareRouterBase, prefixedInitialEntry } from '../prefixedRoute';
import type { FreeLibrarySettings } from '../../types';

const originalSettings = window.freeLibrarySettings;
const originalHref = window.location.href;

const useSettings = (settings: Partial<FreeLibrarySettings>) => {
    window.freeLibrarySettings = settings as FreeLibrarySettings;
};
const visit = (path: string) => window.history.replaceState(null, '', path);

afterEach(() => {
    window.freeLibrarySettings = originalSettings;
    window.history.replaceState(null, '', originalHref);
});

describe('the bare application base', () => {
    test('prefers the explicit app base path', () => {
        useSettings({
            app_base_path: '/library/',
            library_page_url: 'https://example.org/elsewhere/',
        });
        expect(bareRouterBase()).toBe('/library');
    });

    test('takes the path of a library page URL fallback, never the whole URL', () => {
        useSettings({ library_page_url: 'https://example.org/library/' });
        expect(bareRouterBase()).toBe('/library');
    });

    test('is the site root without either setting', () => {
        useSettings({});
        expect(bareRouterBase()).toBe('/');
    });
});

describe('the prefixed memory entry', () => {
    test('drops a share token from the query', () => {
        visit('/en/library/item/1?share_token=abc&page=2');
        expect(prefixedInitialEntry('en')).toBe('/library/item/1?page=2');
    });

    test('drops a literal share token fragment', () => {
        visit('/en/library/item/1#share_token=abc');
        expect(prefixedInitialEntry('en')).toBe('/library/item/1');
    });

    test('drops a percent-encoded share token fragment but keeps other keys', () => {
        visit('/en/library/item/1#share%5Ftoken=abc&keep=1');
        expect(prefixedInitialEntry('en')).toBe('/library/item/1#keep=1');
    });
});
