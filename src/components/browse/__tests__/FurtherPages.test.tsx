import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import { act, type ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { MemoryRouter } from 'react-router-dom';
import Browse from '../../Browse';
import { libraryReadRequest, libraryReadResponse } from '../../../utils/libraryReadRequest';
import { entryFixture, pageFixture } from '../../contents-entries/entryTestFixture';
import type { FreeLibrarySettings } from '../../../types';

let mockSettings: FreeLibrarySettings;
let mockProfile = 'standard';
jest.mock('react-router-dom', () => {
    const { TextEncoder } = jest.requireActual<typeof import('node:util')>('node:util');
    Object.assign(globalThis, { TextEncoder });
    return jest.requireActual('react-router-dom');
});
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../display/useLibraryDisplay', () => ({
    useDisplayPolicy: () => ({ profile: mockProfile }),
}));
jest.mock('../../../hooks/useInitialViewReady', () => ({ useInitialViewReady: () => undefined }));
jest.mock('../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../../utils/libraryReadRequest')>(
        '../../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
    libraryReadResponse: jest.fn(),
}));
jest.mock('../../appearance/AppearanceSurface', () => ({
    __esModule: true,
    default: ({ children }: { children: ReactNode }) => <div>{children}</div>,
}));
jest.mock('../../CatalogueIntro', () => ({ __esModule: true, default: () => null }));
jest.mock('../../highlights/HighlightsSection', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/EmbedModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../../Modal', () => ({ __esModule: true, default: () => null }));
jest.mock('../../QuickFilters', () => ({ __esModule: true, default: () => null }));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../filters/CategoryFilter', () => ({ __esModule: true, default: () => null }));
jest.mock('../../ItemCard', () => ({
    __esModule: true,
    default: ({ item }: { item: { id: number } }) => (
        <article data-card>
            <a href={`#${item.id}`} onClick={(event) => event.preventDefault()}>
                {`Work ${item.id}`}
            </a>
        </article>
    ),
}));

const metadata = jest.mocked(libraryReadRequest);
const pages = jest.mocked(libraryReadResponse);
const originalSettings = window.freeLibrarySettings;
const originalMatch = window.matchMedia;
const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const TOTAL = 75;
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;
let contents = 0;
let fails = 0;
/** What watches the end of the list now. */
let watching: { tell: IntersectionObserverCallback; end: Element | null }[] = [];

const settle = () =>
    act(async () => {
        for (let turn = 0; turn < 8; turn += 1) await Promise.resolve();
    });
const mount = async (route = '/') => {
    root = createRoot(host);
    act(() =>
        root.render(
            <MemoryRouter initialEntries={[route]}>
                <Browse />
            </MemoryRouter>,
        ),
    );
    await settle();
};
const asked = () =>
    pages.mock.calls.flatMap(([{ path }]) =>
        path.startsWith('items?') ? [Number(new URLSearchParams(path.slice(6)).get('page'))] : [],
    );
const shown = () =>
    [...host.querySelectorAll('[data-card]')].map((card) => Number(card.textContent?.slice(5)));
const works = (from: number, to: number) =>
    Array.from({ length: to - from + 1 }, (_, index) => from + index);
/** The end of the list comes into sight, for whoever watches it. */
const reachEnd = async () => {
    const [last] = watching.splice(0);
    if (!last?.end) return false;
    act(() =>
        last.tell(
            [{ isIntersecting: true } as IntersectionObserverEntry],
            {} as IntersectionObserver,
        ),
    );
    await settle();
    return true;
};
const link = (text: string) =>
    [...host.querySelectorAll('a')].find((each) => each.textContent === text);
const press = async (text: string, detail = 1) => {
    act(() => {
        link(text)?.dispatchEvent(
            new MouseEvent('click', { bubbles: true, cancelable: true, detail }),
        );
    });
    await settle();
};

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    mockProfile = 'standard';
    contents = 0;
    fails = 0;
    watching = [];
    window.history.replaceState(null, '', '/library/');
    mockSettings = {
        rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
        rest_nonce: 'synthetic-anonymous-bootstrap',
        is_logged_in: false,
        user_id: 0,
        catalogue_paging: 'scroll',
        pdfjs_wasm_url: '',
        library_page_url: '/library/',
        login_url: '',
        access_visibility: 'public',
        gdrive_only_uploads: '',
        gdrive_enabled: false,
        youtube_enabled: false,
        video_stream_provider: 'original_file',
        video_archive_provider: 'local',
        features: { localization: false },
        languages: ['en'],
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
    Object.defineProperty(globalThis, 'IntersectionObserver', {
        configurable: true,
        value: class {
            seen: (typeof watching)[number];
            constructor(tell: IntersectionObserverCallback) {
                this.seen = { tell, end: null };
                watching.push(this.seen);
            }
            observe(end: Element) {
                this.seen.end = end;
            }
            disconnect() {
                watching = watching.filter((each) => each !== this.seen);
            }
        },
    });
    metadata.mockResolvedValue([]);
    pages.mockImplementation(async ({ path }) => {
        if (path.startsWith('items/facets?'))
            return {
                data: { type: [], content_category: [], language: [], author: [] },
                headers: { get: () => null },
            };
        if (path.startsWith('tocs/entries?'))
            return {
                data: pageFixture(works(1, contents).map((number) => entryFixture(number))),
                headers: { get: () => null },
            };
        const page = Number(new URLSearchParams(path.slice(6)).get('page'));
        if (page === fails) throw new Error('Synthetic failure');
        return {
            data: works((page - 1) * 10 + 1, Math.min(page * 10, TOTAL)).map((id) => ({
                id,
                title: `Work ${id}`,
            })),
            headers: {
                get: (name) =>
                    ({ 'X-WP-Total': String(TOTAL), 'X-WP-TotalPages': '8' })[name] ?? null,
            },
        };
    });
    host = document.createElement('div');
    document.body.appendChild(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    jest.restoreAllMocks();
    jest.clearAllMocks();
    Reflect.deleteProperty(globalThis, 'IntersectionObserver');
    window.matchMedia = originalMatch;
    window.freeLibrarySettings = originalSettings;
    window.history.replaceState(null, '', '/');
});

it('goes on by itself for five pages, then waits to be asked', async () => {
    await mount();
    expect(shown()).toEqual(works(1, 10));
    expect(host.querySelector('nav[aria-label="Catalogue pages"]')).toBeNull();
    expect(host.textContent).toContain('1 to 10 of 75');
    for (let page = 2; page <= 6; page += 1) expect(await reachEnd()).toBe(true);
    expect(asked()).toEqual([1, 2, 3, 4, 5, 6]);
    expect(shown()).toEqual(works(1, 60));
    expect(await reachEnd()).toBe(false);
    expect(link('Show more')?.getAttribute('href')).toBe('/?fl_page=7');

    // Asked with the keyboard, the first of the new works has the focus.
    await press('Show more', 0);
    expect(shown()).toEqual(works(1, 70));
    expect(host.ownerDocument.activeElement?.textContent).toBe('Work 61');
    expect(await reachEnd()).toBe(true);
    expect(shown()).toEqual(works(1, 75));
    expect(host.textContent).toContain('1 to 75 of 75');
    expect(link('Show more')).toBeUndefined();
    expect(await reachEnd()).toBe(false);
});

it('starts with the page of the address and shows the ones before it when asked', async () => {
    await mount('/?fl_page=3');
    expect(shown()).toEqual(works(21, 30));
    expect(host.textContent).toContain('21 to 30 of 75');
    await press('Show previous works');
    expect(shown()).toEqual(works(11, 30));
    await reachEnd();
    expect(shown()).toEqual(works(11, 40));
    await press('Show previous works');
    expect(shown()).toEqual(works(1, 40));
    expect(link('Show previous works')).toBeUndefined();
});

it('says that a page could not be read and goes on after another try', async () => {
    fails = 2;
    await mount();
    await reachEnd();
    expect(shown()).toEqual(works(1, 10));
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('Could not load results.');
    expect(await reachEnd()).toBe(false);
    expect(link('Show more')).toBeUndefined();
    fails = 0;
    act(() => host.querySelector<HTMLButtonElement>('[role="alert"] button')?.click());
    await settle();
    expect(shown()).toEqual(works(1, 20));
    expect(await reachEnd()).toBe(true);
    expect(shown()).toEqual(works(1, 30));
});

it('starts again when something else is asked for', async () => {
    await mount();
    await reachEnd();
    expect(shown()).toEqual(works(1, 20));
    const sort = host.querySelector<HTMLSelectElement>('.fl-bar-sort select');
    if (!sort) throw new Error('Missing choice of the order');
    act(() => {
        sort.value = [...sort.options].find(({ selected }) => !selected)?.value ?? '';
        sort.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await settle();
    expect(shown()).toEqual(works(1, 10));
    expect(asked()).toEqual([1, 2, 1]);
});

it('keeps the page in sight in the address and comes back to the opened work', async () => {
    const into = jest.fn();
    Object.defineProperty(Element.prototype, 'scrollIntoView', { configurable: true, value: into });
    await mount();
    await reachEnd();
    const second = host.querySelector('[data-page="2"]');
    if (!second?.firstElementChild) throw new Error('Missing second page');
    jest.spyOn(second.firstElementChild, 'getBoundingClientRect').mockReturnValue({
        top: 10_000,
    } as DOMRect);
    const scroll = async () => {
        window.dispatchEvent(new Event('scroll'));
        await act(
            async () => new Promise<void>((done) => window.requestAnimationFrame(() => done())),
        );
    };
    await scroll();
    expect(window.location.search).toBe('');
    jest.mocked(second.firstElementChild.getBoundingClientRect).mockReturnValue({
        top: 100,
    } as DOMRect);
    await scroll();
    expect(window.location.search).toBe('?fl_page=2');

    // The address names the page of the work that is opened, though another one is in sight.
    await press('Work 4');
    expect(window.location.search).toBe('');
    await press('Work 17');
    expect(window.location.search).toBe('?fl_page=2');
    act(() => root.unmount());
    await mount('/?fl_page=2');
    expect(into).toHaveBeenCalledTimes(1);
    expect((into.mock.contexts[0] as Element).textContent).toBe('Work 17');
    act(() => root.unmount());
    await mount('/?fl_page=2');
    expect(into).toHaveBeenCalledTimes(1);
    Reflect.deleteProperty(Element.prototype, 'scrollIntoView');
});

it('does not run away from what was found inside books', async () => {
    contents = 3;
    await mount('/?q=trauma');
    expect(await reachEnd()).toBe(false);
    await press('Show more');
    expect(shown()).toEqual(works(1, 20));
});

it.each([
    ['when somebody wants them', 'pages', 'standard'],
    ['on an e-ink screen', 'scroll', 'eink'],
])('has pages %s', async (_case, paging, profile) => {
    mockSettings = { ...mockSettings, catalogue_paging: paging };
    window.freeLibrarySettings = mockSettings;
    mockProfile = profile;
    await mount('/?fl_page=2');
    expect(shown()).toEqual(works(11, 20));
    expect(host.querySelector('nav[aria-label="Catalogue pages"]')).not.toBeNull();
    expect(watching).toHaveLength(0);
    expect(link('Show previous works')).toBeUndefined();
});
