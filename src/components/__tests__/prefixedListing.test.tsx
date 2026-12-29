import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import { MemoryRouter, useLocation, useNavigate } from 'react-router-dom';
import PrefixedRouteGuard from '../PrefixedRouteGuard';
import CataloguePageLink from '../CataloguePageLink';
import ItemCard from '../ItemCard';
import {
    itemEquivalentUrl,
    listingLanguageTarget,
    prefixedListingHref,
    prefixedListingLanguage,
    prefixedInitialEntry,
    prefixedPageHref,
    searchWithoutLanguage,
    servedUnderPrefix,
} from '../../utils/prefixedRoute';
import { documentNavigation } from '../../utils/documentNavigation';
import type { FreeLibrarySettings } from '../../types';

jest.mock('react-router-dom', () => {
    const { TextEncoder } = jest.requireActual<typeof import('node:util')>('node:util');
    Object.assign(globalThis, { TextEncoder });
    return jest.requireActual('react-router-dom');
});
jest.mock('../ItemCardActions', () => ({ __esModule: true, default: () => null }));
jest.mock('../MyRating', () => ({ MyStars: () => null }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const settings: FreeLibrarySettings = {
    rest_url: 'https://example.test/wp-json/free-library/v1/',
    rest_nonce: 'nonce',
    pdfjs_wasm_url: 'https://example.test/wasm/',
    app_base_path: '/library/',
    public_content_languages: ['de', 'pl'],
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
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;

const address = () => `${window.location.pathname}${window.location.search}`;

const Probe = () => {
    const location = useLocation();
    return <output data-location>{`${location.pathname}${location.search}`}</output>;
};
const probe = () => host.querySelector('[data-location]')?.textContent;

const Navigator = ({ to, replace = false }: { to: string; replace?: boolean }) => {
    const navigate = useNavigate();
    return (
        <button type="button" data-to={to} onClick={() => navigate(to, { replace })}>
            {to}
        </button>
    );
};
const press = async (to: string) => {
    const button = host.querySelector<HTMLButtonElement>(`button[data-to="${to}"]`);
    if (!button) throw new Error(`Missing navigator ${to}`);
    await act(async () => button.click());
};

beforeEach(() => {
    assignMock = jest
        .spyOn(documentNavigation, 'assign')
        .mockImplementation(() => undefined) as unknown as jest.Mock;
    window.freeLibrarySettings = settings;
    window.history.replaceState({}, '', '/pl/library/');
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});

afterEach(async () => {
    await act(async () => root.unmount());
    host.remove();
    jest.restoreAllMocks();
    Reflect.deleteProperty(window, 'freeLibrarySettings');
    window.history.replaceState({}, '', '/');
});

describe('prefixed listing helpers', () => {
    test('the prefix carries the language, so lang leaves the query', () => {
        expect(searchWithoutLanguage('?q=a&lang=de&fl_page=2')).toBe('?q=a&fl_page=2');
        expect(searchWithoutLanguage('?lang=de')).toBe('');
        expect(prefixedListingHref('pl', '?q=a+b&lang=de', '#top')).toBe('/pl/library/?q=a+b#top');
        expect(prefixedListingHref('pl')).toBe('/pl/library/');
    });

    test('only the prefixed listing document is a listing', () => {
        expect(prefixedListingLanguage()).toBe('pl');
        window.history.replaceState({}, '', '/pl/library');
        expect(prefixedListingLanguage()).toBe('pl');
        window.history.replaceState({}, '', '/pl/library/item/alpha/');
        expect(prefixedListingLanguage()).toBe('');
        window.history.replaceState({}, '', '/de/library/');
        expect(prefixedListingLanguage()).toBe('');
        window.freeLibrarySettings = { ...settings, content_language: null };
        window.history.replaceState({}, '', '/library/');
        expect(prefixedListingLanguage()).toBe('');
    });

    test('an item links its equivalent only when the read gave one', () => {
        const url = 'https://example.test/pl/library/item/alpha/';
        expect(itemEquivalentUrl({ equivalents: { pl: url } }, 'pl')).toBe(url);
        expect(itemEquivalentUrl({ equivalents: { pl: url } }, 'de')).toBe('');
        // PHP encodes an empty map as an object here, but an array must not count.
        expect(itemEquivalentUrl({ equivalents: [] }, 'pl')).toBe('');
        expect(itemEquivalentUrl({}, 'pl')).toBe('');
    });

    test('the prefix serves the listing, items, readers and My Library', () => {
        expect(prefixedPageHref('pl', '/', '?q=x&lang=de')).toBe('/pl/library/?q=x');
        expect(prefixedPageHref('pl', '/item/alpha/', '?lang=de', '#toc')).toBe(
            '/pl/library/item/alpha#toc',
        );
        expect(prefixedPageHref('pl', '/reader/12', '?reader_page=3')).toBe(
            '/pl/library/reader/12?reader_page=3',
        );
        expect(prefixedPageHref('pl', '/my-library/')).toBe('/pl/library/my-library');
        expect(prefixedPageHref('pl', '/author/ada')).toBe('');
        expect(prefixedPageHref('pl', '/reader/draft')).toBe('');
        expect(prefixedPageHref('pl', '/item/alpha/edit')).toBe('');
        expect(prefixedPageHref('', '/item/alpha')).toBe('');
        window.freeLibrarySettings = { ...settings, permalink_trailing_slash: true };
        expect(prefixedPageHref('pl', '/item/alpha')).toBe('/pl/library/item/alpha/');
        window.freeLibrarySettings = { ...settings, app_base_path: '/', library_page_url: '' };
        expect(prefixedPageHref('pl', '/item/alpha')).toBe('');
    });

    test('only a public, listed item in a determined language has a prefixed page', () => {
        const row = { visibility: 'public', is_unlisted: false, source_language: 'en-GB' };
        expect(servedUnderPrefix(row)).toBe(true);
        expect(servedUnderPrefix({ ...row, visibility: 'members' })).toBe(false);
        expect(servedUnderPrefix({ ...row, is_unlisted: true })).toBe(false);
        for (const source of ['und', 'mul', 'zxx', '', undefined]) {
            expect(servedUnderPrefix({ ...row, source_language: source })).toBe(false);
        }
        expect(servedUnderPrefix(null)).toBe(false);
    });

    test('the memory entry never holds a share token', () => {
        window.history.replaceState(
            {},
            '',
            '/pl/library/item/alpha/?share_token=s3cret&q=x#share_token=s3cret',
        );
        expect(prefixedInitialEntry('pl')).toBe('/library/item/alpha/?q=x');
        window.history.replaceState({}, '', '/pl/library/item/alpha/#a=1&share_token=s3cret');
        expect(prefixedInitialEntry('pl')).toBe('/library/item/alpha/#a=1');
        window.history.replaceState({}, '', '/pl/library/item/alpha/#share%5Ftoken=s3cret');
        expect(prefixedInitialEntry('pl')).toBe('/library/item/alpha/');
        window.history.replaceState({}, '', '/pl/library/item/alpha/?q=a+b#toc');
        expect(prefixedInitialEntry('pl')).toBe('/library/item/alpha/?q=a+b#toc');
    });

    test('a language choice opens that language’s listing document', () => {
        expect(listingLanguageTarget('de', 'q=x&lang=pl')).toBe('/de/library/?q=x');
        expect(listingLanguageTarget('fr', 'q=x')).toBe('/library/?q=x&lang=fr');
        expect(listingLanguageTarget('en', '')).toBe('/library/?lang=en');
    });
});

describe('prefixed listing guard', () => {
    const mountListing = async (entry = '/library/') =>
        act(async () =>
            root.render(
                <MemoryRouter basename="/library" initialEntries={[entry]}>
                    <PrefixedRouteGuard initialPath="/" language="pl" />
                    <Probe />
                    <Navigator to="?q=freedom" />
                    <Navigator to="?q=freedom&fl_page=2" replace />
                    <Navigator to="?lang=de&type=book" />
                    <Navigator to="/author/ada" />
                </MemoryRouter>,
            ),
        );

    test('a search writes the prefixed address as a new history entry', async () => {
        await mountListing();
        const length = window.history.length;
        await press('?q=freedom');
        expect(address()).toBe('/pl/library/?q=freedom');
        expect(window.history.length).toBe(length + 1);
        expect(assignMock).not.toHaveBeenCalled();
    });

    test('a replacing move replaces the address', async () => {
        await mountListing();
        const length = window.history.length;
        await press('?q=freedom&fl_page=2');
        expect(address()).toBe('/pl/library/?q=freedom&fl_page=2');
        expect(window.history.length).toBe(length);
    });

    test('the address never carries lang under a prefix', async () => {
        await mountListing();
        await press('?lang=de&type=book');
        expect(address()).toBe('/pl/library/?type=book');
    });

    test('a reload with lang in the address drops it without a new entry', async () => {
        window.history.replaceState({}, '', '/pl/library/?lang=de&q=x');
        const length = window.history.length;
        await mountListing('/library/?lang=de&q=x');
        expect(address()).toBe('/pl/library/?q=x');
        expect(window.history.length).toBe(length);
    });

    test('Back and Forward move the memory router with the address', async () => {
        await mountListing();
        await press('?q=freedom');
        await act(async () => {
            window.history.replaceState(null, '', '/pl/library/?q=earlier');
            window.dispatchEvent(new PopStateEvent('popstate'));
        });
        expect(probe()).toBe('/?q=earlier');
        expect(address()).toBe('/pl/library/?q=earlier');
        expect(assignMock).not.toHaveBeenCalled();
    });

    test('another Library route is a document navigation to its bare URL', async () => {
        await mountListing();
        await press('/author/ada');
        expect(assignMock).toHaveBeenCalledWith('http://localhost/library/author/ada');
    });

    const mountItem = async () => {
        window.history.replaceState({}, '', '/pl/library/item/alpha');
        await act(async () =>
            root.render(
                <MemoryRouter basename="/library" initialEntries={['/library/item/alpha']}>
                    <PrefixedRouteGuard initialPath="/item/alpha" language="pl" />
                    <Probe />
                    <Navigator to="/?lang=pl&q=x" />
                    <Navigator to="?tab=toc" />
                    <Navigator to="/reader/12?reader_page=3" />
                    <Navigator to="/my-library" />
                    <Navigator to="/item/beta?lang=de" />
                    <Navigator to="/collection/quest" />
                    <Navigator to="/item/alpha/" />
                </MemoryRouter>,
            ),
        );
    };

    test('a prefixed item page keeps its query in the prefixed address', async () => {
        await mountItem();
        const length = window.history.length;
        await press('?tab=toc');
        expect(address()).toBe('/pl/library/item/alpha?tab=toc');
        expect(window.history.length).toBe(length + 1);
        await act(async () => {
            window.history.replaceState(null, '', '/pl/library/item/alpha');
            window.dispatchEvent(new PopStateEvent('popstate'));
        });
        expect(probe()).toBe('/item/alpha');
        expect(assignMock).not.toHaveBeenCalled();
    });

    test('a prefixed item page returns to the catalogue under its prefix', async () => {
        await mountItem();
        await press('/?lang=pl&q=x');
        expect(assignMock).toHaveBeenCalledWith('http://localhost/pl/library/?q=x');
    });

    test('a prefixed item page opens its reader and My Library under the prefix', async () => {
        await mountItem();
        await press('/reader/12?reader_page=3');
        expect(assignMock).toHaveBeenLastCalledWith(
            'http://localhost/pl/library/reader/12?reader_page=3',
        );
        await mountItem();
        await press('/my-library');
        expect(assignMock).toHaveBeenLastCalledWith('http://localhost/pl/library/my-library');
    });

    test('another item opens under the prefix and drops lang', async () => {
        await mountItem();
        await press('/item/beta?lang=de');
        expect(assignMock).toHaveBeenCalledWith('http://localhost/pl/library/item/beta');
    });

    test('the same item with a trailing slash stays in this document', async () => {
        await mountItem();
        await press('/item/alpha/');
        expect(assignMock).not.toHaveBeenCalled();
        expect(address()).toBe('/pl/library/item/alpha');
    });

    test('a page the prefix does not serve opens bare', async () => {
        await mountItem();
        await press('/collection/quest');
        expect(assignMock).toHaveBeenCalledWith('http://localhost/library/collection/quest');
    });

    test('a prefixed reader keeps a reading place in the address without a new entry', async () => {
        window.history.replaceState({}, '', '/pl/library/reader/12?reader_page=3&resume=1');
        const length = window.history.length;
        await act(async () =>
            root.render(
                <MemoryRouter
                    basename="/library"
                    initialEntries={['/library/reader/12?reader_page=3&resume=1']}
                >
                    <PrefixedRouteGuard initialPath="/reader/12" language="pl" />
                    <Navigator to="?annotation=5" replace />
                </MemoryRouter>,
            ),
        );
        expect(address()).toBe('/pl/library/reader/12?reader_page=3&resume=1');
        await press('?annotation=5');
        expect(address()).toBe('/pl/library/reader/12?annotation=5');
        expect(window.history.length).toBe(length);
        expect(assignMock).not.toHaveBeenCalled();
    });
});

describe('catalogue page links', () => {
    test('a prefixed listing links pages under its prefix and routes in place', async () => {
        await act(async () =>
            root.render(
                <MemoryRouter basename="/library" initialEntries={['/library/']}>
                    <CataloguePageLink prefix="pl" search="?fl_page=2">
                        2
                    </CataloguePageLink>
                    <Probe />
                </MemoryRouter>,
            ),
        );
        const link = host.querySelector('a');
        expect(link?.getAttribute('href')).toBe('/pl/library/?fl_page=2');
        // A modified click is the browser's: the link leaves it alone. The
        // window listener runs after React's and stops jsdom navigating.
        let leftToBrowser = false;
        const record = (event: MouseEvent) => {
            leftToBrowser = !event.defaultPrevented;
            event.preventDefault();
        };
        window.addEventListener('click', record);
        const modified = new MouseEvent('click', {
            bubbles: true,
            cancelable: true,
            ctrlKey: true,
        });
        await act(async () => link?.dispatchEvent(modified));
        window.removeEventListener('click', record);
        expect(leftToBrowser).toBe(true);
        expect(probe()).toBe('/');
        await act(async () => link?.click());
        expect(probe()).toBe('/?fl_page=2');
        expect(assignMock).not.toHaveBeenCalled();
    });

    test('a bare listing keeps its router link', async () => {
        await act(async () =>
            root.render(
                <MemoryRouter basename="/library" initialEntries={['/library/']}>
                    <CataloguePageLink prefix="" search="?fl_page=2">
                        2
                    </CataloguePageLink>
                </MemoryRouter>,
            ),
        );
        expect(host.querySelector('a')?.getAttribute('href')).toBe('/library?fl_page=2');
    });
});

describe('item cards on a prefixed listing', () => {
    const equivalent = 'https://example.test/pl/library/item/alpha/';
    const renderCard = async (item: Record<string, unknown>, prefixLanguage?: string) =>
        act(async () =>
            root.render(
                <MemoryRouter basename="/library" initialEntries={['/library/']}>
                    <ItemCard
                        item={{
                            id: 7,
                            title: 'Alfa',
                            slug: 'alpha',
                            visibility: 'public',
                            is_unlisted: false,
                            ...item,
                        }}
                        catalogueCard
                        contentLanguage="pl"
                        prefixLanguage={prefixLanguage}
                    />
                </MemoryRouter>,
            ),
        );
    const hrefs = () => [...host.querySelectorAll('a')].map((link) => link.getAttribute('href'));

    test('an item with an equivalent links its prefixed page', async () => {
        await renderCard({ equivalents: { pl: equivalent } }, 'pl');
        expect(hrefs().length).toBeGreaterThan(0);
        expect(new Set(hrefs())).toEqual(new Set([equivalent]));
    });

    test('an item without one links its prefixed page, which shows its own text', async () => {
        await renderCard({ equivalents: {}, source_language: 'en' }, 'pl');
        expect(new Set(hrefs())).toEqual(new Set(['/pl/library/item/alpha']));
    });

    test('an item that cannot have a prefixed page links its bare page', async () => {
        await renderCard({ equivalents: {}, source_language: 'und' }, 'pl');
        expect(new Set(hrefs())).toEqual(new Set(['/library/item/alpha?lang=pl']));
        // A plain link: a click leaves the document instead of a routed move
        // the prefixed guard would take under the prefix.
        let leftToBrowser = false;
        const record = (event: MouseEvent) => {
            leftToBrowser = !event.defaultPrevented;
            event.preventDefault();
        };
        window.addEventListener('click', record);
        await act(async () => host.querySelector('a')?.click());
        window.removeEventListener('click', record);
        expect(leftToBrowser).toBe(true);
        await renderCard({ equivalents: {}, source_language: 'en', is_unlisted: true }, 'pl');
        expect(new Set(hrefs())).toEqual(new Set(['/library/item/alpha?lang=pl']));
    });

    test('an item whose page is elsewhere keeps that page', async () => {
        await renderCard(
            {
                equivalents: {},
                permalink: 'https://example.test/courses/alpha/',
                library_permalink: 'https://example.test/library/item/alpha/',
            },
            'pl',
        );
        expect(hrefs()).not.toContain('/pl/library/item/alpha');
    });

    test('a bare listing never uses the equivalent', async () => {
        await renderCard({ equivalents: { pl: equivalent } });
        expect(new Set(hrefs())).toEqual(new Set(['/library/item/alpha?lang=pl']));
    });

    test('a signed-out link names no language the bare page already answers in', async () => {
        await renderCard({ source_language: 'pl' });
        expect(new Set(hrefs())).toEqual(new Set(['/library/item/alpha']));
        await renderCard({ source_language: 'en' });
        expect(new Set(hrefs())).toEqual(new Set(['/library/item/alpha?lang=pl']));
    });

    test('a visitor who stored another language keeps the language on the link', async () => {
        // The bare address would forward that visitor to the page in their stored language.
        window.IARFContentLanguage = {
            version: '1',
            get: () => 'de',
            set: () => 'saved',
            clear: () => {},
        };
        await renderCard({ source_language: 'pl' });
        delete window.IARFContentLanguage;
        expect(new Set(hrefs())).toEqual(new Set(['/library/item/alpha?lang=pl']));
    });

    test('a signed-in link keeps the language being browsed', async () => {
        const signedOut = window.freeLibrarySettings;
        window.freeLibrarySettings = { ...signedOut, is_logged_in: true };
        await renderCard({ source_language: 'pl' });
        window.freeLibrarySettings = signedOut;
        expect(new Set(hrefs())).toEqual(new Set(['/library/item/alpha?lang=pl']));
    });

    test('a stored percent-encoded slug is linked as its permalink writes it', async () => {
        await renderCard({ slug: '%e8%87%aa%e7%94%b1', source_language: 'pl' });
        expect(new Set(hrefs())).toEqual(new Set(['/library/item/%e8%87%aa%e7%94%b1']));
    });
});
