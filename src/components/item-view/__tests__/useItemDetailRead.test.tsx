import { act, StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import { libraryReadRequest, type LibraryReadOptions } from '../../../utils/libraryReadRequest';
import type { FreeLibrarySettings } from '../../../types';
import { useItemDetailRead } from '../useItemDetailRead';

jest.mock('../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../../utils/libraryReadRequest')>(
        '../../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

type Request = Parameters<typeof useItemDetailRead>[0];
type Result = ReturnType<typeof useItemDetailRead>;
type PendingRead = {
    options: LibraryReadOptions;
    resolve: (value: unknown) => void;
    reject: (error: unknown) => void;
};

const defaultRequest: Request = {
    slug: 'first',
    localizationEnabled: true,
    requestedLanguage: 'en',
    shareToken: 'synthetic-first-token',
    session: { isLoggedIn: true, userId: 7, nonce: 'synthetic-first-nonce' },
    restUrl: `${window.location.origin}/wp-json/free-library/v1/`,
};
let pending: PendingRead[];
const mounted: Array<{ host: HTMLElement; root: ReturnType<typeof createRoot> }> = [];
const fetchMock =
    jest.mocked<(options: LibraryReadOptions) => Promise<unknown>>(libraryReadRequest);
const originalSettings = window.freeLibrarySettings;
const originalSeed = window.freeLibraryInitialState;
const settingsFor = (request: Request): FreeLibrarySettings => ({
    rest_url: request.restUrl,
    rest_nonce: request.session.nonce,
    is_logged_in: request.session.isLoggedIn,
    user_id: request.session.userId,
    pdfjs_wasm_url: '',
    library_page_url: `${window.location.origin}/`,
    login_url: '',
    access_visibility: 'public',
    gdrive_only_uploads: '',
    gdrive_enabled: false,
    youtube_enabled: false,
    video_stream_provider: 'original_file',
    video_archive_provider: 'local',
});

beforeEach(() => {
    pending = [];
    fetchMock.mockImplementation(
        (options) =>
            new Promise((resolve, reject) => {
                pending.push({ options, resolve, reject });
            }),
    );
});

afterEach(() => {
    for (const { host, root } of mounted.splice(0)) {
        act(() => root.unmount());
        host.remove();
    }
    jest.clearAllMocks();
    window.freeLibrarySettings = originalSettings;
    if (originalSeed === undefined) delete window.freeLibraryInitialState;
    else window.freeLibraryInitialState = originalSeed;
});

const mount = (initial: Request = defaultRequest, strict = false) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    mounted.push({ host, root });
    const observations: Result[] = [];
    const Harness = (request: Request) => {
        const result = useItemDetailRead(request);
        observations.push(result);
        return <p>{String(result.item?.title || result.error || result.status)}</p>;
    };
    const render = (request: Request) => {
        window.freeLibrarySettings = settingsFor(request);
        act(() =>
            root.render(
                strict ? (
                    <StrictMode>
                        <Harness {...request} />
                    </StrictMode>
                ) : (
                    <Harness {...request} />
                ),
            ),
        );
    };
    render(initial);
    return { host, render, observations, latest: () => required(observations.at(-1)) };
};

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing item-read fixture value.');
    return value;
}

const readAt = (index: number): PendingRead => required(pending[index]);

const settle = async (operation: () => void) => {
    await act(async () => {
        operation();
        await Promise.resolve();
    });
};

describe('item detail request lifetime', () => {
    test('ignores both late success and late failure even when the transport ignores abort', async () => {
        const view = mount();
        const first = readAt(0);
        view.render({ ...defaultRequest, slug: 'second', requestedLanguage: 'fr' });
        const second = readAt(1);
        expect(first.options.signal?.aborted).toBe(true);
        expect(second.options.path).toBe('items/slug/second?lang=fr');
        expect(second.options.headers).toEqual({
            'X-WP-Nonce': 'synthetic-first-nonce',
            'X-Free-Library-Share-Token': 'synthetic-first-token',
        });
        expect(second.options.path).not.toContain(defaultRequest.shareToken);
        await settle(() => second.resolve({ id: 2, title: 'Second resource' }));
        await settle(() => first.resolve({ id: 1, title: 'Stale resource' }));
        expect(view.latest().item?.id).toBe(2);
        expect(view.latest().headerPresentation?.title).toBe('Second resource');
        expect(view.host.textContent).toBe('Second resource');

        view.render({ ...defaultRequest, slug: 'third' });
        const third = readAt(2);
        view.render({ ...defaultRequest, slug: 'fourth' });
        await settle(() => readAt(3).resolve({ id: 4, title: 'Fourth resource' }));
        await settle(() => third.reject({ code: 'rest_item_not_found' }));
        expect(third.options.signal?.aborted).toBe(true);
        expect(view.latest().error).toBeNull();
        expect(view.host.textContent).toBe('Fourth resource');
    });

    test.each<[string, Partial<Request>]>([
        ['slug', { slug: 'second' }],
        ['language', { requestedLanguage: 'fr' }],
        ['share token', { shareToken: 'synthetic-second-token' }],
        ['principal', { session: { ...defaultRequest.session, userId: 8 } }],
        ['nonce', { session: { ...defaultRequest.session, nonce: 'synthetic-second-nonce' } }],
        ['endpoint', { restUrl: `${window.location.origin}/cms/?rest_route=/free-library/v1/` }],
        ['login', { session: { isLoggedIn: false, userId: 0, nonce: 'anonymous-item' } }],
    ])('hides an old result on the first render after changing %s', async (_name, change) => {
        const view = mount();
        await settle(() => readAt(0).resolve({ id: 1, title: 'First resource' }));
        const oldVisibilityUpdate = view.latest().updateVisibility;
        const beforeChange = view.observations.length;
        view.render({ ...defaultRequest, ...change });
        expect(view.observations.slice(beforeChange).every((result) => result.item === null)).toBe(
            true,
        );
        expect(
            view.observations
                .slice(beforeChange)
                .every((result) => result.headerPresentation === null),
        ).toBe(true);
        expect(
            view.observations
                .slice(beforeChange)
                .every(
                    (result) =>
                        result.coverPresentation === null && result.structurePresentation === null,
                ),
        ).toBe(true);
        expect(view.latest().status).toBe('loading');
        await settle(() => readAt(1).resolve({ id: 2, title: 'Current', visibility: 'public' }));
        act(() => oldVisibilityUpdate('private'));
        expect(view.latest().item?.visibility).toBe('public');
        act(() => view.latest().updateVisibility('private'));
        expect(view.latest().item?.visibility).toBe('private');
        act(() => view.latest().updateVisibility('invalid'));
        expect(view.latest().item?.visibility).toBe('private');
    });

    test('clears earlier errors on a new read and tolerates non-object failures', async () => {
        const view = mount();
        await settle(() =>
            readAt(0).reject({ code: 'rest_item_not_found', data: { status: 404 } }),
        );
        expect(view.latest().error).toBe('Item not found.');
        const beforeChange = view.observations.length;
        view.render({ ...defaultRequest, slug: 'second' });
        expect(view.observations.slice(beforeChange).every((result) => result.error === null)).toBe(
            true,
        );
        await settle(() => readAt(1).reject(null));
        expect(view.latest().error).toBe('Error loading item.');
        view.render({ ...defaultRequest, slug: 'third' });
        await settle(() => readAt(2).resolve({ id: 3, title: 'Recovered resource' }));
        expect(view.latest().status).toBe('ready');
        expect(view.latest().error).toBeNull();
        expect(view.host.textContent).toBe('Recovered resource');
    });

    test('aborts unmounted reads without publishing a late result', async () => {
        const view = mount();
        const request = readAt(0);
        const { root, host } = required(mounted.pop());
        act(() => root.unmount());
        const countAfterUnmount = view.observations.length;
        await settle(() => request.resolve({ id: 1, title: 'Unmounted resource' }));
        expect(request.options.signal?.aborted).toBe(true);
        expect(view.observations).toHaveLength(countAfterUnmount);
        host.remove();
    });

    test('reads fresh data in StrictMode and never replays the unproved application seed', async () => {
        window.freeLibraryInitialState = {
            route: 'item',
            params: { slug: 'first' },
            data: { id: 1, title: 'Unproved bootstrap resource', requested_language: 'en' },
        };
        const view = mount(defaultRequest, true);
        expect(pending).toHaveLength(2);
        expect(readAt(0).options.signal.aborted).toBe(true);
        expect(view.latest().item).toBeNull();
        await settle(() => readAt(1).resolve({ id: 1, title: 'Current resource' }));
        const oldVisibility = view.latest().updateVisibility;
        view.render({ ...defaultRequest, slug: 'other' });
        view.render(defaultRequest);
        expect(pending).toHaveLength(4);
        expect(view.latest().item).toBeNull();
        await settle(() =>
            readAt(3).resolve({ id: 1, title: 'Fresh return', visibility: 'public' }),
        );
        act(() => oldVisibility('private'));
        expect(view.latest().item?.visibility).toBe('public');
        expect(view.host.textContent).toBe('Fresh return');
    });

    test('starts from the server read of this very page and reads again for any other scope', async () => {
        const anonymous: Request = {
            ...defaultRequest,
            shareToken: '',
            session: { isLoggedIn: false, userId: 0, nonce: 'anonymous-item' },
            preloaded: { id: 1, slug: 'first', title: 'Preloaded resource' },
        };
        const view = mount(anonymous, true);
        expect(pending).toHaveLength(0);
        expect(view.latest().status).toBe('ready');
        expect(view.latest().headerPresentation?.title).toBe('Preloaded resource');
        expect(view.host.textContent).toBe('Preloaded resource');
        view.render({ ...anonymous, slug: 'other' });
        expect(pending).toHaveLength(1);
        expect(view.latest().item).toBeNull();
        await settle(() => readAt(0).resolve({ id: 2, title: 'Other resource' }));
        expect(view.host.textContent).toBe('Other resource');
        view.render(anonymous);
        expect(pending).toHaveLength(2);
        await settle(() => readAt(1).resolve({ id: 1, title: 'Fresh return' }));
        expect(view.host.textContent).toBe('Fresh return');
    });

    test('ignores a preload that is not an item record', () => {
        const view = mount({ ...defaultRequest, preloaded: { title: 'No identity' } });
        expect(pending).toHaveLength(1);
        expect(view.latest().status).toBe('loading');
    });

    test.each([
        { code: 'rest_item_not_found', data: { status: 404 }, expected: 'missing' },
        { code: 'rest_item_not_found', data: { status: 500 }, expected: 'error' },
        { code: 'rest_forbidden', data: { status: 403 }, expected: 'error' },
        { code: 'db_error', data: { status: 500 }, expected: 'error' },
        { code: 'catalogue_unavailable', data: { status: 503 }, expected: 'error' },
    ])('distinguishes clean absence from $code/$data.status', async ({ expected, ...error }) => {
        const view = mount();
        await settle(() => readAt(0).reject(error));
        expect(view.latest().status).toBe(expected);
        expect(view.latest().item).toBeNull();
    });

    test('retries only the failed current scope with the same captured credentials', async () => {
        const view = mount();
        await settle(() => readAt(0).reject(new Error('Private diagnostic')));
        const retry = view.latest().retry;
        act(() => {
            retry();
            retry();
        });
        expect(pending).toHaveLength(2);
        expect(readAt(1).options).toMatchObject({
            path: readAt(0).options.path,
            restUrl: defaultRequest.restUrl,
            headers: {
                'X-WP-Nonce': defaultRequest.session.nonce,
                'X-Free-Library-Share-Token': defaultRequest.shareToken,
            },
        });
        await settle(() => readAt(1).resolve({ id: 1, title: 'Recovered resource' }));
        expect(view.host.textContent).toBe('Recovered resource');
        act(() => retry());
        expect(pending).toHaveLength(2);
    });

    test('nonce refusal clears data and offers reload without another credential attempt', async () => {
        const view = mount();
        await settle(() =>
            readAt(0).reject({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } }),
        );
        expect(view.latest().status).toBe('session');
        expect(view.latest().error).toContain('Reload the library');
        expect(view.latest().item).toBeNull();
        act(() => view.latest().retry());
        expect(pending).toHaveLength(1);
    });

    test('global credential drift blocks pending data and local visibility acknowledgements without rerender', async () => {
        const view = mount();
        await settle(() => readAt(0).resolve({ id: 1, title: 'Verified', visibility: 'public' }));
        window.freeLibrarySettings = {
            ...settingsFor(defaultRequest),
            rest_nonce: 'different-global-nonce',
        };
        act(() => view.latest().updateVisibility('private'));
        expect(view.latest().item?.visibility).not.toBe('private');
        view.render({ ...defaultRequest, slug: 'other' });
        window.freeLibrarySettings = { ...settingsFor(defaultRequest), user_id: 99 };
        await settle(() => readAt(1).resolve({ id: 2, title: 'Unverified' }));
        expect(view.host.textContent).not.toBe('Unverified');
    });

    test('encodes the route slug and keeps share credentials out of the URL', () => {
        mount({ ...defaultRequest, slug: 'A/word?x=1#fragment' });
        expect(readAt(0).options.path).toBe('items/slug/A%2fword%3fx%3d1%23fragment?lang=en');
        expect(readAt(0).options.path).not.toContain(defaultRequest.shareToken);
    });

    test('asks for a non-ASCII item by the slug as WordPress stores it', () => {
        // The router hands the decoded text back; the stored slug has lower-case escapes.
        mount({ ...defaultRequest, slug: '自由' });
        expect(readAt(0).options.path).toBe('items/slug/%e8%87%aa%e7%94%b1?lang=en');
    });

    test('treats a malformed response as a read failure and permits a later valid read', async () => {
        const view = mount();
        await settle(() => readAt(0).resolve({ id: 0 }));
        expect(view.latest().error).toBe('Error loading item.');
        view.render({ ...defaultRequest, slug: 'second' });
        await settle(() => readAt(1).resolve({ id: 2, title: 'Valid resource' }));
        expect(view.latest().error).toBeNull();
        expect(view.latest().item?.id).toBe(2);
    });

    test('does not start a request without a slug or add language parameters when disabled', () => {
        const missing = mount({ ...defaultRequest, slug: undefined });
        expect(pending).toHaveLength(0);
        expect(missing.latest().error).toBe('Item not found.');
        mount({ ...defaultRequest, localizationEnabled: false });
        expect(readAt(0).options.path).toBe('items/slug/first');
    });
});

test('publishes header and item atomically, with a current retry after malformed consumed attribution', async () => {
    const view = mount();
    await settle(() =>
        readAt(0).resolve({
            id: 1,
            title: 'Malformed credit',
            authors_full: [{ id: 7, name: { invalid: true } }],
        }),
    );
    expect(view.latest().status).toBe('error');
    expect(view.latest().item).toBeNull();
    expect(view.latest().headerPresentation).toBeNull();
    expect(view.latest().languagePresentation).toBeNull();
    expect(view.latest().error).toBe('Error loading item.');
    act(() => view.latest().retry());
    await settle(() =>
        readAt(1).resolve({
            id: 1,
            title: 'Current attribution',
            authors_full: [{ id: '7', name: 'Current author', role: 'author' }],
            sibling_translations: [
                {
                    id: 8,
                    title: 'Current edition',
                    slug: 'current-edition',
                    language_label: 'French',
                },
            ],
        }),
    );
    expect(view.latest().status).toBe('ready');
    expect(view.latest().headerPresentation?.credits[0]?.name).toBe('Current author');
    expect(view.latest().headerPresentation?.editions[0]?.label).toBe('French');
});

test.each([
    { cover_url: {} },
    { parent_slug: {} },
    { structure: [{ id: 'bad', title: 'Invalid child' }] },
])(
    'admits cover and hierarchy with the current item, or retains one retryable failure: %p',
    async (fields) => {
        const view = mount();
        await settle(() =>
            readAt(0).resolve({ id: 40, title: 'Malformed presentation', ...fields }),
        );
        expect(view.latest().status).toBe('error');
        expect(view.latest().item).toBeNull();
        expect(view.latest().headerPresentation).toBeNull();
        expect(view.latest().coverPresentation).toBeNull();
        expect(view.latest().structurePresentation).toBeNull();
        act(() => view.latest().retry());
        await settle(() =>
            readAt(1).resolve({
                id: 40,
                title: 'Current presentation',
                cover_url: '/current-cover',
                structure: [{ id: '41', title: 'Current child' }],
            }),
        );
        expect(view.latest().status).toBe('ready');
        expect(view.latest().coverPresentation?.jacket.title).toBe('Current presentation');
        expect(view.latest().structurePresentation?.nodes[0]?.id).toBe(41);
    },
);

test('commits current item and canonical language metadata together and rejects malformed availability before publication', async () => {
    const view = mount();
    await settle(() =>
        readAt(0).resolve({ id: 1, title: 'Malformed languages', available_languages: ['en'] }),
    );
    expect(view.latest().status).toBe('error');
    expect(view.latest().item).toBeNull();
    expect(view.latest().languagePresentation).toBeNull();
    expect(view.latest().error).toBe('Error loading item.');
    act(() => view.latest().retry());
    await settle(() =>
        readAt(1).resolve({
            id: 1,
            title: 'Current languages',
            source_language: 'en',
            resolved_language: 'fr',
            available_languages: [
                { language: 'en', delivery_level: 'text' },
                { language: 'fr', delivery_level: 'subtitled' },
            ],
        }),
    );
    expect(view.latest().status).toBe('ready');
    expect(view.latest().languagePresentation).toEqual({
        options: [
            { code: 'en', level: 'text' },
            { code: 'fr', level: 'subtitled' },
        ],
        currentLanguage: 'fr',
        sourceLanguage: 'en',
    });
    view.render({ ...defaultRequest, slug: 'replacement' });
    expect(view.latest().item).toBeNull();
    expect(view.latest().languagePresentation).toBeNull();
});

test.each(['catalogue_hierarchy_limit', 'catalogue_output_limit'])(
    'recovers %s through an explicit omitted root without constructing a complete tree',
    async (code) => {
        const view = mount();
        await settle(() => readAt(0).reject({ code, data: { status: 413 } }));
        expect(readAt(1).options.path).toBe('items/slug/first?lang=en&hierarchy=omit');
        expect(readAt(1).options.headers).toEqual(readAt(0).options.headers);
        expect(view.latest().status).toBe('loading');
        await settle(() =>
            readAt(1).resolve({ id: 90, title: 'Paged root', hierarchy_included: false }),
        );
        expect(view.latest().status).toBe('ready');
        expect(view.latest().structurePresentation).toBeNull();
        expect(view.latest().outlinePresentation).toMatchObject({
            id: 90,
            hierarchyIncluded: false,
        });
        expect(view.latest().outlinePresentation).not.toHaveProperty('nodes');
        expect(view.latest().outlineRequest).toMatchObject({
            id: 90,
            language: 'en',
            shareToken: defaultRequest.shareToken,
            session: defaultRequest.session,
        });
        expect(view.latest().outlineRequest?.current()).toBe(true);
        const owner = view.latest().outlineRequest;
        act(() => owner?.refuseSession());
        expect(owner?.current()).toBe(false);
        expect(view.latest().status).toBe('session');
        expect(view.latest().item).toBeNull();
        expect(view.latest().outlineRequest).toBeNull();
    },
);

test.each([
    { code: 'catalogue_hierarchy_limit', data: { status: 503 } },
    { code: 'catalogue_hierarchy_limit', data: { status: '413' } },
    { code: 'other_refusal', data: { status: 413 } },
])('does not reinterpret another failure as an outline fallback: %p', async (failure) => {
    const view = mount();
    await settle(() => readAt(0).reject(failure));
    expect(pending).toHaveLength(1);
    expect(view.latest().status).toBe('error');
    expect(view.latest().outlineRequest).toBeNull();
});

test('abandons an old fallback when the item scope changes, even if transport ignores abort', async () => {
    const view = mount();
    await settle(() =>
        readAt(0).reject({ code: 'catalogue_hierarchy_limit', data: { status: 413 } }),
    );
    const oldRoot = readAt(1);
    view.render({
        ...defaultRequest,
        slug: 'replacement',
        shareToken: 'synthetic-replacement-token',
    });
    expect(oldRoot.options.signal.aborted).toBe(true);
    await settle(() => readAt(2).resolve({ id: 91, title: 'Replacement' }));
    await settle(() =>
        oldRoot.resolve({ id: 90, title: 'Stale paged root', hierarchy_included: false }),
    );
    expect(view.latest().item?.id).toBe(91);
    expect(view.latest().outlineRequest).toBeNull();
    expect(view.host.textContent).toBe('Replacement');
});

test('requires the omitted marker and never falls back repeatedly when the root is still refused', async () => {
    const view = mount();
    await settle(() =>
        readAt(0).reject({ code: 'catalogue_hierarchy_limit', data: { status: 413 } }),
    );
    await settle(() =>
        readAt(1).resolve({
            id: 90,
            title: 'Contradictory root',
            hierarchy_included: false,
            structure: [],
        }),
    );
    expect(view.latest().status).toBe('error');
    expect(view.latest().item).toBeNull();
    expect(view.latest().outlineRequest).toBeNull();
    act(() => view.latest().retry());
    await settle(() => readAt(2).reject({ code: 'catalogue_output_limit', data: { status: 413 } }));
    await settle(() => readAt(3).reject({ code: 'catalogue_output_limit', data: { status: 413 } }));
    expect(pending).toHaveLength(4);
    expect(view.latest().status).toBe('error');
});
