import { act, StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import { useCatalogueRead } from '../useCatalogueRead';
import { useCatalogueFacets } from '../useCatalogueFacets';
import { libraryReadResponse, type LibraryReadOptions } from '../../utils/libraryReadRequest';
import type { FreeLibrarySettings } from '../../types';
import {
    readCataloguePage,
    readCataloguePageSeed,
    type CataloguePageModel,
} from '../../utils/cataloguePageRead';

let mockSettings: FreeLibrarySettings;
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../utils/libraryReadRequest')>(
        '../../utils/libraryReadRequest',
    ),
    libraryReadResponse: jest.fn(),
}));
const fetchMock = jest.mocked(libraryReadResponse);
const originalSettings = window.freeLibrarySettings;
const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const originalAct = controls.IS_REACT_ACT_ENVIRONMENT;
const response = (title = 'Current', id = 7) => ({
    data: [{ id, title }],
    headers: {
        get: (name: string) => (name === 'X-WP-Total' || name === 'X-WP-TotalPages' ? '1' : null),
    },
});
const parse = readCataloguePage;
let pending: {
    options: LibraryReadOptions;
    resolve: (value: Awaited<ReturnType<typeof libraryReadResponse>>) => void;
    reject: (error: unknown) => void;
}[];
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;
let latest: ReturnType<typeof useCatalogueRead<CataloguePageModel>>;
const Harness = ({
    query,
    enabled,
    initial,
}: {
    query: string;
    enabled: boolean;
    initial?: unknown;
}) => {
    latest = useCatalogueRead('items', query, parse, enabled, () =>
        readCataloguePageSeed(initial, Date.now() / 1000),
    );
    return <p data-status={latest.status}>{latest.model?.items.length ? 'rows' : latest.status}</p>;
};
const render = (query = 'page=1', enabled = true, strict = false, initial?: unknown) =>
    act(() =>
        root.render(
            strict ? (
                <StrictMode>
                    <Harness query={query} enabled={enabled} initial={initial} />
                </StrictMode>
            ) : (
                <Harness query={query} enabled={enabled} initial={initial} />
            ),
        ),
    );
const operation = (index = 0) => {
    const value = pending[index];
    if (!value) throw new Error('Missing synthetic catalogue request');
    return value;
};
const settle = (work: () => void) =>
    act(async () => {
        work();
        await Promise.resolve();
    });
beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    mockSettings = {
        rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
        rest_nonce: 'synthetic-captured-nonce',
        is_logged_in: true,
        user_id: 7,
        pdfjs_wasm_url: '',
        library_page_url: '/library/',
        login_url: '',
        access_visibility: 'public',
        gdrive_only_uploads: '',
        gdrive_enabled: false,
        youtube_enabled: false,
        video_stream_provider: 'original_file',
        video_archive_provider: 'local',
    };
    window.freeLibrarySettings = mockSettings;
    pending = [];
    fetchMock.mockImplementation(
        (options) => new Promise((resolve, reject) => pending.push({ options, resolve, reject })),
    );
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    jest.clearAllMocks();
    window.freeLibrarySettings = originalSettings;
    if (originalAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = originalAct;
});

it.each(['success', 'failure'])(
    'ignores late %s after the result query changes, even if abort is ignored',
    async (kind) => {
        render();
        const first = operation();
        render('page=2');
        expect(first.options.signal.aborted).toBe(true);
        expect(operation(1).options.path).toBe('items?page=2');
        await settle(() => operation(1).resolve(response('Current', 8)));
        await settle(() =>
            kind === 'success'
                ? first.resolve(response('Old'))
                : first.reject(new Error('Old failure')),
        );
        expect(latest.model?.items[0]?.id).toBe(8);
        expect(latest.modelQuery).toBe('page=2');
    },
);

it('retains previous-query results on failure without relabeling them as the failed query', async () => {
    render('search=old');
    await settle(() => operation().resolve(response('Old')));
    render('search=new');
    expect(latest.status).toBe('loading');
    expect(latest.modelQuery).toBe('search=old');
    await settle(() => operation(1).resolve({ ...response(), data: {} }));
    expect(latest.status).toBe('error');
    expect(latest.modelQuery).toBe('search=old');
    expect(latest.model?.items).toHaveLength(1);
    act(() => latest.retry());
    await settle(() => operation(2).resolve({ data: [], headers: { get: () => '0' } }));
    expect(latest.status).toBe('ready');
    expect(latest.model?.items).toEqual([]);
    expect(latest.modelQuery).toBe('search=new');
});

it('synchronously drops the old endpoint model and uses the exact new endpoint', async () => {
    render();
    await settle(() => operation().resolve(response('Old')));
    mockSettings = {
        ...mockSettings,
        rest_url: `${window.location.origin}/other/wp-json/free-library/v1/`,
    };
    window.freeLibrarySettings = mockSettings;
    render();
    expect(latest.model).toBeNull();
    expect(latest.status).toBe('loading');
    expect(operation(1).options.restUrl).toBe(mockSettings.rest_url);
    expect(operation(1).options.headers).toEqual({ 'X-WP-Nonce': 'synthetic-captured-nonce' });
});

it.each(['nonce', 'principal'])(
    'retires prior results after %s drift and refuses credential replay',
    async (field) => {
        render();
        await settle(() => operation().resolve(response('Prior private rows')));
        mockSettings = {
            ...mockSettings,
            ...(field === 'nonce' ? { rest_nonce: 'synthetic-next-nonce' } : { user_id: 8 }),
        };
        window.freeLibrarySettings = mockSettings;
        render();
        expect(latest.status).toBe('session');
        expect(latest.model).toBeNull();
        act(() => latest.retry());
        expect(pending).toHaveLength(1);
    },
);

it('does not publish after unseen global credential drift', async () => {
    render();
    window.freeLibrarySettings = { ...mockSettings, rest_nonce: 'synthetic-next-nonce' };
    await settle(() => operation().resolve(response('Must not publish')));
    expect(latest.status).toBe('session');
    expect(latest.model).toBeNull();
});

it('refuses an expired nonce without refresh or automatic retry', async () => {
    render();
    await settle(() =>
        operation().reject({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } }),
    );
    expect(latest.status).toBe('session');
    act(() => latest.retry());
    expect(pending).toHaveLength(1);
});

it('aborts disabled reads and ignores an old response after reopening', async () => {
    render();
    const first = operation();
    render('page=1', false);
    expect(first.options.signal.aborted).toBe(true);
    expect(latest.status).toBe('idle');
    render();
    await settle(() => first.resolve(response('Old')));
    expect(latest.model).toBeNull();
    await settle(() => operation(1).resolve(response('New', 8)));
    expect(latest.model?.items[0]?.id).toBe(8);
});

const initial = () => ({
    seed_version: 2,
    items: [{ id: 77, title: 'Seeded' }],
    page: 1,
    pages: 1,
    total: 1,
    fresh_until: Math.floor(Date.now() / 1000) + 60,
});
it('consumes a seed once for the anonymous first query, without replay on return or retry', async () => {
    mockSettings = { ...mockSettings, is_logged_in: false, user_id: 0 };
    window.freeLibrarySettings = mockSettings;
    render('page=1', true, true, initial());
    expect(pending).toHaveLength(0);
    expect(latest.model?.items[0]?.id).toBe(77);
    render('page=2', true, true);
    expect(operation().options.headers).toEqual({});
    await settle(() => operation().resolve(response('Second', 8)));
    render('page=1', true, true);
    expect(pending).toHaveLength(2);
    expect(latest.model?.items[0]?.id).toBe(8);
    await settle(() => operation(1).resolve(response('First current')));
    act(() => latest.retry());
    expect(pending).toHaveLength(3);
});
it('ignores even a valid anonymous seed for an authenticated principal', () => {
    render('page=1', true, false, initial());
    expect(pending).toHaveLength(1);
    expect(latest.model).toBeNull();
});
it('retains exact request cleanup under StrictMode', async () => {
    render('page=1', true, true);
    expect(operation().options.signal.aborted).toBe(true);
    await settle(() => operation(1).resolve(response('Current', 8)));
    await settle(() => operation().resolve(response('Old')));
    expect(latest.model?.items[0]?.id).toBe(8);
});

let latestFacets: ReturnType<typeof useCatalogueFacets>;
const FacetsHarness = ({ query, enabled }: { query: string; enabled: boolean }) => {
    latestFacets = useCatalogueFacets(query, enabled, true);
    return <p>{latestFacets.status}</p>;
};
const facetsRender = (query: string, enabled = true) =>
    act(() => root.render(<FacetsHarness query={query} enabled={enabled} />));
const facetResponse = (count = 3) => ({
    ...response(),
    data: {
        type: [{ value: 'book', count }],
        content_category: [],
        language: [],
        author: [],
    },
});

it('keeps the last filter choices in place while the next are read, but not after a failure', async () => {
    facetsRender('search=first');
    expect(operation().options.path).toBe('items/facets?search=first');
    await settle(() => operation().resolve(facetResponse()));
    expect(latestFacets.data?.type[0]?.count).toBe(3);
    facetsRender('search=second');
    expect(latestFacets.status).toBe('loading');
    expect(latestFacets.data?.type[0]?.count).toBe(3);
    await settle(() => operation(1).resolve({ ...response(), data: {} }));
    expect(latestFacets.status).toBe('unavailable');
    expect(latestFacets.data).toBeNull();
    act(() => latestFacets.retry());
    await settle(() =>
        operation(2).resolve({
            ...response(),
            data: { type: [], content_category: [], language: [], author: [] },
        }),
    );
    expect(latestFacets.status).toBe('ready');
    expect(latestFacets.data?.type).toEqual([]);
});

it('keeps a closed facet drawer idle and rejects late results after reopening for another query', async () => {
    facetsRender('search=first', false);
    expect(pending).toHaveLength(0);
    facetsRender('search=first');
    const first = operation();
    facetsRender('search=second', false);
    expect(first.options.signal.aborted).toBe(true);
    await settle(() => first.resolve(facetResponse(99)));
    expect(latestFacets.data).toBeNull();
    facetsRender('search=second');
    await settle(() => operation(1).resolve(facetResponse(2)));
    expect(latestFacets.data?.type[0]?.count).toBe(2);
});

it('reports a refused facet credential separately from unavailable counts and cannot replay it', async () => {
    facetsRender('');
    await settle(() =>
        operation().reject({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } }),
    );
    expect(latestFacets.status).toBe('session');
    expect(latestFacets.data).toBeNull();
    act(() => latestFacets.retry());
    expect(pending).toHaveLength(1);
});
