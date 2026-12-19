import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import PrefixedRouteGuard from '../PrefixedRouteGuard';
import {
    bareRouterBase,
    prefixedInitialEntry,
    relativeToBasename,
} from '../../utils/prefixedRoute';
import {
    languageChoiceTarget,
    resolveRequestedLanguage,
    storedPreferenceTarget,
} from '../item-view/publicLanguageSelection';
import { documentNavigation } from '../../utils/documentNavigation';
import useShareToken from '../../hooks/useShareToken';
import type { FreeLibrarySettings } from '../../types';

(globalThis as typeof globalThis & { TextEncoder: unknown }).TextEncoder = TextEncoder;
(globalThis as typeof globalThis & { TextDecoder: unknown }).TextDecoder = TextDecoder;

// react-router reads TextEncoder when it is first evaluated, so require it
// after the polyfill above rather than through a hoisted import.
const { Link, MemoryRouter, useLocation, useNavigate } =
    jest.requireActual<typeof import('react-router-dom')>('react-router-dom');

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const baseSettings: FreeLibrarySettings = {
    rest_url: 'https://example.test/wp-json/free-library/v1/',
    rest_nonce: 'nonce',
    pdfjs_wasm_url: 'https://example.test/wasm/',
    app_base_path: '/library/',
    public_content_languages: ['pl'],
    content_language: 'pl',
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

let assignMock: jest.Mock;
const originalReadyState = Object.getOwnPropertyDescriptor(document, 'readyState');

beforeEach(() => {
    assignMock = jest
        .spyOn(documentNavigation, 'assign')
        .mockImplementation(() => undefined) as unknown as jest.Mock;
    jest.spyOn(document, 'readyState', 'get').mockReturnValue('loading');
    window.freeLibrarySettings = baseSettings;
    window.history.replaceState({}, '', '/pl/library/item/alpha/?x=1#h');
});

afterEach(() => {
    if (originalReadyState) {
        Object.defineProperty(document, 'readyState', originalReadyState);
    }
    jest.restoreAllMocks();
    Reflect.deleteProperty(window, 'freeLibrarySettings');
    document.body.innerHTML = '';
});

describe('language-prefixed memory routing', () => {
    test('the bare base never includes the language and the entry keeps it out', () => {
        expect(bareRouterBase()).toBe('/library');
        expect(prefixedInitialEntry('pl')).toBe('/library/item/alpha/?x=1#h');
        expect(
            relativeToBasename(prefixedInitialEntry('pl').split(/[?#]/)[0] || '/', '/library'),
        ).toBe('/item/alpha/');
    });

    test('mounting with the same basename and entry exposes the bare route', async () => {
        const host = document.createElement('div');
        document.body.appendChild(host);
        const root = createRoot(host);
        const entry = prefixedInitialEntry('pl');
        const initialPath = relativeToBasename(entry.split(/[?#]/)[0] || '/', bareRouterBase());
        const Probe = () => {
            const location = useLocation();
            return <div data-testid="path">{location.pathname}</div>;
        };
        await act(async () =>
            root.render(
                <MemoryRouter basename="/library" initialEntries={[entry]}>
                    <PrefixedRouteGuard initialPath={initialPath} />
                    <Probe />
                    <Link to="/item/beta">Beta</Link>
                </MemoryRouter>,
            ),
        );
        expect(host.querySelector('[data-testid="path"]')?.textContent).toBe('/item/alpha/');
        expect(host.querySelector('a')?.getAttribute('href')).toBe('/library/item/beta');
        await act(async () => root.unmount());
    });
});

describe('prefixed route guard', () => {
    test('a path change leaves the memory router for the bare URL', async () => {
        const host = document.createElement('div');
        document.body.appendChild(host);
        const root = createRoot(host);
        const Navigator = () => {
            const navigate = useNavigate();
            return (
                <>
                    <button type="button" onClick={() => navigate('/item/b')}>
                        Next
                    </button>
                    <button type="button" onClick={() => navigate('/item/a?filter=1')}>
                        Filter
                    </button>
                </>
            );
        };
        await act(async () =>
            root.render(
                <MemoryRouter basename="/library" initialEntries={['/library/item/a']}>
                    <PrefixedRouteGuard initialPath="/item/a" />
                    <Link to="/item/b">Next link</Link>
                    <Link to="/item/a?filter=1">Filter link</Link>
                    <a href="#section">Hash</a>
                    <Navigator />
                </MemoryRouter>,
            ),
        );
        const links = Array.from(host.querySelectorAll('a'));
        expect(links.map((link) => link.getAttribute('href'))).toEqual([
            '/library/item/b',
            '/library/item/a?filter=1',
            '#section',
        ]);

        const buttons = Array.from(host.querySelectorAll('button'));
        await act(async () => buttons[1]?.click());
        expect(assignMock).not.toHaveBeenCalled();

        await act(async () => buttons[0]?.click());
        expect(assignMock).toHaveBeenCalledWith('http://localhost/library/item/b');
        await act(async () => root.unmount());
    });
});

describe('item requested language', () => {
    test('a prefixed page ignores query, stored and browser language', () => {
        expect(
            resolveRequestedLanguage({
                localizationEnabled: true,
                contentLanguage: 'pl',
                queryLanguage: 'de',
                storedPreference: 'de',
                browserLanguage: 'de-DE',
                locale: 'de_DE',
                documentLanguage: 'de',
            }),
        ).toBe('pl');
    });

    test('an anonymous bare page reads the source unless the URL asks otherwise', () => {
        expect(
            resolveRequestedLanguage({
                localizationEnabled: true,
                storedPreference: 'pl',
                browserLanguage: 'pl-PL',
                locale: 'pl_PL',
                documentLanguage: 'pl',
            }),
        ).toBe('');
        expect(
            resolveRequestedLanguage({
                localizationEnabled: true,
                queryLanguage: 'de',
                storedPreference: 'pl',
            }),
        ).toBe('de');
    });

    test('a signed-in bare page keeps the existing precedence chain', () => {
        expect(
            resolveRequestedLanguage({
                localizationEnabled: true,
                signedIn: true,
                queryLanguage: 'de',
                storedPreference: 'pl',
                browserLanguage: 'fr-FR',
                locale: 'en_US',
                documentLanguage: 'en',
            }),
        ).toBe('de');
        expect(
            resolveRequestedLanguage({
                localizationEnabled: true,
                signedIn: true,
                storedPreference: 'pl',
                browserLanguage: 'fr-FR',
                locale: 'en_US',
                documentLanguage: 'en',
            }),
        ).toBe('pl');
        expect(
            resolveRequestedLanguage({
                localizationEnabled: true,
                signedIn: true,
                browserLanguage: 'fr-FR',
                locale: 'en_US',
                documentLanguage: 'en',
            }),
        ).toBe('fr-FR');
        expect(resolveRequestedLanguage({ localizationEnabled: false })).toBe('');
    });

    test('a stored preference forwards only to a published equivalent', () => {
        const item = {
            source_language: 'en',
            equivalents: {
                pl: 'https://example.test/pl/library/item/alpha/',
            },
        };
        expect(storedPreferenceTarget(item, '', 'pl')).toBe(
            'https://example.test/pl/library/item/alpha/',
        );
        expect(storedPreferenceTarget(item, '', 'en')).toBe('');
        expect(storedPreferenceTarget(item, '', 'de')).toBe('');
        expect(storedPreferenceTarget(item, 'pl', 'pl')).toBe('');
        expect(storedPreferenceTarget(null, '', 'pl')).toBe('');
    });

    test('a forward respects the visit and keeps its query and hash', () => {
        const item = {
            source_language: 'en',
            equivalents: { pl: 'https://example.test/pl/library/item/alpha/' },
        };
        expect(storedPreferenceTarget(item, '', 'pl', { signedIn: true })).toBe('');
        expect(storedPreferenceTarget(item, '', 'pl', { shareToken: 'secret' })).toBe('');
        expect(storedPreferenceTarget(item, '', 'pl', { queryLanguage: 'de' })).toBe('');
        expect(
            storedPreferenceTarget(item, '', 'pl', {
                search: '?utm_source=news&lang=&ref=a%26b',
                hash: '#chapter-3',
            }),
        ).toBe('https://example.test/pl/library/item/alpha/?utm_source=news&ref=a%26b#chapter-3');
    });

    describe('content language choice', () => {
        const item = {
            source_language: 'en',
            bare_url: 'https://example.test/library/item/x/',
            equivalents: { pl: 'https://example.test/pl/library/item/x/' },
        };

        test('a language with an equivalent opens it', () => {
            expect(languageChoiceTarget(item, 'pl', '')).toEqual({
                kind: 'navigate',
                url: 'https://example.test/pl/library/item/x/',
            });
        });

        test('a prefixed page leaves for the bare page', () => {
            expect(languageChoiceTarget(item, 'en', 'pl')).toEqual({
                kind: 'navigate',
                url: 'https://example.test/library/item/x/',
            });
            expect(languageChoiceTarget(item, 'de', 'pl')).toEqual({
                kind: 'navigate',
                url: 'https://example.test/library/item/x/?lang=de',
            });
        });

        test('a bare page stays in place without an equivalent', () => {
            expect(languageChoiceTarget(item, 'de', '')).toEqual({
                kind: 'in-place',
                language: 'de',
            });
            expect(languageChoiceTarget(item, 'en', '')).toEqual({
                kind: 'in-place',
                language: null,
            });
        });
    });
});

describe('share tokens on prefixed pages', () => {
    function ShareTokenProbe({ onToken }: { onToken: (token: string) => void }) {
        onToken(useShareToken());
        return null;
    }

    const renderToken = async (): Promise<string> => {
        let seen = 'unset';
        const host = document.createElement('div');
        document.body.appendChild(host);
        const root = createRoot(host);
        await act(async () => {
            root.render(<ShareTokenProbe onToken={(token) => (seen = token)} />);
        });
        await act(async () => root.unmount());
        return seen;
    };

    test('a prefixed page never uses a share token but still scrubs it', async () => {
        window.freeLibrarySettings = { ...baseSettings, content_language: 'pl' };
        window.history.replaceState({}, '', '/pl/library/item/alpha/#share_token=secret');
        expect(await renderToken()).toBe('');
        expect(window.location.hash).toBe('');
    });

    test('a bare page still reads the token', async () => {
        window.freeLibrarySettings = { ...baseSettings, content_language: null };
        window.history.replaceState({}, '', '/library/item/beta/#share_token=secret');
        expect(await renderToken()).toBe('secret');
    });
});
