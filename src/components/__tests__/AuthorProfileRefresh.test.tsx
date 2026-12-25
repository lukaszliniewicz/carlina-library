import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import type { LibraryReadOptions } from '../../utils/libraryReadRequest';
import AuthorProfile from '../AuthorProfile';
import { itemFixture } from '../my-library/itemTestFixture';
import { entryFixture, pageFixture } from '../contents-entries/entryTestFixture';
import type { FreeLibrarySettings } from '../../types';
import type { AuthorCourse } from '../../utils/authorCourses';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing AuthorProfileRefresh fixture value.');
    return value;
}

const mockSettings: FreeLibrarySettings = {
    rest_url: 'https://example.invalid/wp-json/free-library/v1/',
    pdfjs_wasm_url: 'https://example.invalid/pdfjs-wasm/',
    library_page_url: 'https://example.invalid/library/',
    login_url: 'https://example.invalid/wp-login.php',
    access_visibility: 'public',
    gdrive_only_uploads: '',
    gdrive_enabled: false,
    youtube_enabled: false,
    video_stream_provider: 'original_file',
    video_archive_provider: 'local',
    is_logged_in: true,
    user_id: 17,
    rest_nonce: 'profile-refresh-session',
    is_editor_or_admin: true,
};
let mockSlug = 'alpha';
let mockModal: { onSuccess: (value: unknown) => void; onClose: () => void } | null = null;
const mockNavigate = jest.fn();
const mockNotify = jest.fn();
let mockCourses: AuthorCourse[] = [];
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify }),
}));
jest.mock('react-router-dom', () => ({
    Link: ({ to, children }: { to: string; children: ReactNode }) => <a href={to}>{children}</a>,
    useParams: () => ({ slug: mockSlug }),
    useNavigate: () => mockNavigate,
}));
jest.mock('../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../utils/libraryReadRequest')>(
        '../../utils/libraryReadRequest',
    ),
    libraryReadRequest: (options: LibraryReadOptions) => mockTransport(options),
    libraryReadResponse: async (options: LibraryReadOptions) => ({
        data: await mockTransport(options),
        headers: {
            get: (name: string) => (name === 'X-WP-Total' ? String(mockTotal) : null),
        },
    }),
}));
jest.mock('../../hooks/useInitialViewReady', () => ({ useInitialViewReady: () => undefined }));
jest.mock('../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../ItemCard', () => ({
    __esModule: true,
    default: ({ item }: { item: { id: number; title: string } }) => (
        <div data-resource-id={item.id}>{item.title}</div>
    ),
}));
jest.mock('../AuthorCourses', () => ({
    __esModule: true,
    default: ({ courses }: { courses: AuthorCourse[] }) => {
        mockCourses = courses;
        return null;
    },
}));
jest.mock('../modals/EditAuthorModal', () => ({
    __esModule: true,
    default: (props: NonNullable<typeof mockModal>) => {
        mockModal = props;
        return <div data-author-modal />;
    },
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock = jest.fn<(options: LibraryReadOptions) => Promise<unknown>>();
let mockTotal = 1;
let mockContents: unknown[] = [];
let mockContentsReply: Promise<unknown> | null = null;
interface PreparedProfile {
    author: { id: number | string };
    items: unknown;
}
let mockInitialReads: PreparedProfile | null = null;
function mockTransport(options: LibraryReadOptions): Promise<unknown> {
    // Papers and chapters have tests of their own.
    if (options.path.startsWith('tocs/entries?'))
        return mockContentsReply ?? Promise.resolve(pageFixture(mockContents));
    if (mockInitialReads) {
        if (options.path === `authors/${encodeURIComponent(mockSlug)}`)
            return Promise.resolve(mockInitialReads.author);
        if (
            options.path ===
            `items?bibliographic_author_ids[]=${mockInitialReads.author.id}&per_page=100&hierarchy=omit`
        )
            return Promise.resolve(mockInitialReads.items);
        return Promise.reject(new Error('Unexpected prepared profile read.'));
    }
    return fetchMock(options);
}
const originalSettings = window.freeLibrarySettings;
const originalInitialState = window.freeLibraryInitialState;
let root: Root | null;
let container: HTMLDivElement;
const pending = () => {
    let resolve!: (value: unknown) => void;
    let reject!: (value: unknown) => void;
    const promise = new Promise<unknown>((res, rej) => {
        resolve = res;
        reject = rej;
    });
    return { promise, resolve, reject };
};
const profile = (slug = 'alpha', id = 7) => ({
    author: { id, slug, name: `${slug} author`, author_type: 'custom', photo_url: '' },
    items: [itemFixture({ id: id * 10, title: `${slug} retained resource` })],
});
async function render(data: unknown = profile()) {
    window.freeLibraryInitialState = { route: 'author', params: { slug: mockSlug }, data };
    await act(async () => root?.render(<AuthorProfile />));
}
// Supply a canonical request pair without consuming the later refresh response script.
async function renderLoaded(data: PreparedProfile = profile()) {
    mockInitialReads = data;
    try {
        await render(data);
    } finally {
        mockInitialReads = null;
    }
}
async function edit() {
    const button = Array.from(container.querySelectorAll('button')).find((node) =>
        node.textContent?.includes('Edit Profile'),
    );
    expect(button).toBeDefined();
    await act(async () => button?.click());
    expect(mockModal).not.toBeNull();
    return mockModal!.onSuccess;
}
const updated = (name = 'updated author') => ({ id: 7, slug: 'alpha', name });
const text = () => container.textContent || '';
const loadMoreButton = () =>
    required(
        Array.from(container.querySelectorAll('button')).find(
            (button) => button.textContent === 'Load more' || button.textContent === 'Loading…',
        ),
    );

beforeEach(() => {
    mockSlug = 'alpha';
    mockModal = null;
    mockInitialReads = null;
    mockSettings.rest_url = 'https://example.invalid/wp-json/free-library/v1/';
    mockSettings.is_editor_or_admin = true;
    mockSettings.user_id = 17;
    mockSettings.rest_nonce = 'profile-refresh-session';
    mockSettings.is_logged_in = true;
    window.freeLibrarySettings = { ...mockSettings } as NonNullable<
        typeof window.freeLibrarySettings
    >;
    mockNavigate.mockReset();
    mockNotify.mockReset();
    mockCourses = [];
    mockTotal = 1;
    fetchMock.mockReset();
    container = document.createElement('div');
    document.body.appendChild(container);
    root = createRoot(container);
});
afterEach(async () => {
    await act(async () => root?.unmount());
    mockContents = [];
    root = null;
    container.remove();
    window.freeLibrarySettings = originalSettings;
    if (originalInitialState === undefined) delete window.freeLibraryInitialState;
    else window.freeLibraryInitialState = originalInitialState;
});

describe('initial author read ownership', () => {
    it.each([404, 500])('only a clean author absence is missing (status %s)', async (status) => {
        fetchMock.mockRejectedValueOnce({ code: 'rest_author_not_found', data: { status } });
        await act(async () => root?.render(<AuthorProfile />));
        expect(text()).toContain(
            status === 404 ? 'Author not found.' : 'The author profile could not be loaded.',
        );
        expect(Boolean(container.querySelector('[role="alert"]'))).toBe(status !== 404);
    });

    it('an unsupported null response is a finite error rather than a missing author', async () => {
        fetchMock.mockResolvedValueOnce(null);
        await act(async () => root?.render(<AuthorProfile />));
        expect(container.querySelector('[role="alert"]')?.textContent).toBe(
            'The author profile could not be loaded.',
        );
        expect(text()).not.toContain('Author not found.');
    });

    it('retries a failed resource stage through a fresh owned pair without partial success', async () => {
        fetchMock
            .mockResolvedValueOnce(profile().author)
            .mockRejectedValueOnce(new Error('Synthetic resource read failure'))
            .mockResolvedValueOnce(profile().author)
            .mockResolvedValueOnce(profile().items);
        await act(async () => root?.render(<AuthorProfile />));
        expect(text()).not.toContain('alpha author');
        expect(text()).not.toContain('No resources found');
        const retry = required(
            Array.from(container.querySelectorAll('button')).find(
                (button) => button.textContent === 'Try again',
            ),
        );
        await act(async () => retry.click());
        expect(text()).toContain('alpha author');
        expect(text()).toContain('alpha retained resource');
        expect(fetchMock.mock.calls.map(([options]) => options.path)).toEqual([
            'authors/alpha',
            'items?bibliographic_author_ids[]=7&per_page=100&hierarchy=omit',
            'authors/alpha',
            'items?bibliographic_author_ids[]=7&per_page=100&hierarchy=omit',
        ]);
        expect(container.querySelector('[role="alert"]')).toBeNull();
    });

    it('nonce refusal offers reload and makes no dependent request', async () => {
        fetchMock.mockRejectedValueOnce({
            code: 'rest_cookie_invalid_nonce',
            data: { status: 403 },
        });
        await act(async () => root?.render(<AuthorProfile />));
        expect(container.querySelector('[role="alert"]')?.textContent).toContain(
            'Your session could not be verified.',
        );
        expect(text()).toContain('Reload library');
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });
    it('shows a retryable read failure instead of claiming that a failed author lookup is missing', async () => {
        const diagnostic = jest.spyOn(console, 'error').mockImplementation(() => undefined);
        try {
            fetchMock.mockRejectedValueOnce({ code: 'db_error', data: { status: 500 } });
            await act(async () => root?.render(<AuthorProfile />));
            expect(container.querySelector('[role="alert"]')?.textContent).toBe(
                'The author profile could not be loaded.',
            );
            expect(text()).not.toContain('Author not found.');
            expect(diagnostic).not.toHaveBeenCalled();
        } finally {
            diagnostic.mockRestore();
        }
    });

    it('replaces malformed bootstrap resources through a fresh canonical read', async () => {
        fetchMock
            .mockResolvedValueOnce(profile().author)
            .mockResolvedValueOnce([
                itemFixture({ id: 94, title: 'canonical replacement resource' }),
            ]);
        await render({
            ...profile(),
            items: [itemFixture({ id: 0, title: 'unverified seed resource' })],
        });
        expect(text()).toContain('canonical replacement resource');
        expect(text()).not.toContain('unverified seed resource');
        expect(fetchMock).toHaveBeenCalledTimes(2);
    });

    it('replaces malformed bootstrap metadata through the canonical read', async () => {
        const data = {
            ...profile(),
            author: { ...profile().author, name: 'invalid seed name', photo_url: {} },
        };
        fetchMock
            .mockResolvedValueOnce({ ...profile().author, id: '7' })
            .mockResolvedValueOnce([
                itemFixture({ id: 94, title: 'canonical refreshed resources' }),
            ]);
        await render(data);
        expect(text()).toContain('alpha author');
        expect(text()).toContain('canonical refreshed resources');
        expect(text()).not.toContain('invalid seed name');
        expect(required(fetchMock.mock.calls[1])[0].path).toBe(
            'items?bibliographic_author_ids[]=7&per_page=100&hierarchy=omit',
        );
    });

    it('publishes the current initial profile and resources', async () => {
        delete window.freeLibraryInitialState;
        fetchMock
            .mockResolvedValueOnce(profile().author)
            .mockResolvedValueOnce([itemFixture({ id: 90, title: 'current initial resources' })]);
        await act(async () => root?.render(<AuthorProfile />));
        expect(text()).toContain('alpha author');
        expect(text()).toContain('current initial resources');
    });

    it.each([99, 100])(
        'shows no remainder notice when every listed resource is accounted for (%s)',
        async (count) => {
            mockTotal = count;
            await renderLoaded({
                ...profile(),
                items: Array.from({ length: count }, (_, index) => itemFixture({ id: index + 1 })),
            });
            expect(text()).not.toContain('available resources.');
            expect(container.querySelectorAll('[data-resource-id]')).toHaveLength(count);
            expect(text()).toContain(`${count} resource`);
        },
    );

    it('counts the true total from X-WP-Total and appends the next page on request', async () => {
        mockTotal = 150;
        fetchMock
            .mockResolvedValueOnce(profile().author)
            .mockResolvedValueOnce(
                Array.from({ length: 100 }, (_, index) => itemFixture({ id: index + 1 })),
            )
            .mockResolvedValueOnce(
                Array.from({ length: 50 }, (_, index) => itemFixture({ id: 101 + index })),
            );
        await act(async () => root?.render(<AuthorProfile />));
        expect(text()).toContain('150 resources');
        expect(text()).toContain('Showing 100 of 150 available resources.');
        const more = required(
            Array.from(container.querySelectorAll('button')).find(
                (button) => button.textContent === 'Load more',
            ),
        );
        await act(async () => more.click());
        expect(container.querySelectorAll('[data-resource-id]')).toHaveLength(150);
        expect(text()).not.toContain('available resources.');
        expect(required(fetchMock.mock.calls[2])[0].path).toContain('&page=2');
    });

    it('advances the explicit page through an overlapping page', async () => {
        mockTotal = 150;
        const first = Array.from({ length: 100 }, (_, index) => itemFixture({ id: index + 1 }));
        fetchMock
            // 50 repeats of the first page plus 10 new ones.
            .mockResolvedValueOnce(
                Array.from({ length: 60 }, (_, index) => itemFixture({ id: index + 51 })),
            )
            .mockResolvedValueOnce([itemFixture({ id: 111 })]);
        await renderLoaded({ ...profile(), items: first });
        await act(async () => loadMoreButton().click());
        expect(required(fetchMock.mock.calls.at(-1))[0].path).toContain('&page=2');
        await act(async () => loadMoreButton().click());
        expect(required(fetchMock.mock.calls.at(-1))[0].path).toContain('&page=3');
    });

    it('keeps the next page after a refresh shrinks the list', async () => {
        mockTotal = 150;
        const first = Array.from({ length: 100 }, (_, index) => itemFixture({ id: index + 1 }));
        fetchMock
            .mockResolvedValueOnce(
                Array.from({ length: 99 }, (_, index) => itemFixture({ id: index + 1 })),
            )
            .mockResolvedValueOnce([itemFixture({ id: 200 })]);
        await renderLoaded({ ...profile(), items: first });
        const onSuccess = await edit();
        await act(async () => onSuccess(updated()));
        await act(async () => loadMoreButton().click());
        expect(required(fetchMock.mock.calls.at(-1))[0].path).toContain('&page=2');
    });

    it('stops when a page repeats only what is already shown', async () => {
        mockTotal = 150;
        const first = Array.from({ length: 100 }, (_, index) => itemFixture({ id: index + 1 }));
        fetchMock.mockResolvedValueOnce(first);
        await renderLoaded({ ...profile(), items: first });
        await act(async () => loadMoreButton().click());
        expect(
            Array.from(container.querySelectorAll('button')).some(
                (button) => button.textContent === 'Load more',
            ),
        ).toBe(false);
        expect(text()).toContain('150 resources');
    });

    it('does not leave Load more stuck when the scope changes mid-request', async () => {
        mockTotal = 150;
        const first = Array.from({ length: 100 }, (_, index) => itemFixture({ id: index + 1 }));
        const hanging = pending();
        fetchMock
            .mockResolvedValueOnce(profile().author)
            .mockResolvedValueOnce(first)
            .mockReturnValueOnce(hanging.promise)
            .mockResolvedValueOnce(profile().author)
            .mockResolvedValueOnce(first);
        await act(async () => root?.render(<AuthorProfile />));
        await act(async () => loadMoreButton().click());
        expect(loadMoreButton().disabled).toBe(true);
        mockSettings.rest_url = 'https://example.invalid/other-rest/';
        window.freeLibrarySettings = { ...mockSettings } as NonNullable<
            typeof window.freeLibrarySettings
        >;
        await act(async () => root?.render(<AuthorProfile />));
        expect(loadMoreButton().disabled).toBe(false);
    });

    it('does not publish a malformed initial resource page', async () => {
        delete window.freeLibraryInitialState;
        const diagnostic = jest.spyOn(console, 'error').mockImplementation(() => undefined);
        try {
            fetchMock
                .mockResolvedValueOnce(profile().author)
                .mockResolvedValueOnce([
                    itemFixture({ id: 0, title: 'unverified initial resource' }),
                ]);
            await act(async () => root?.render(<AuthorProfile />));
            expect(text()).not.toContain('alpha author');
            expect(text()).not.toContain('unverified initial resource');
            expect(container.querySelector('[role="alert"]')?.textContent).toBe(
                'The author profile could not be loaded.',
            );
            expect(diagnostic).not.toHaveBeenCalled();
            expect(mockNotify).not.toHaveBeenCalled();
        } finally {
            diagnostic.mockRestore();
        }
    });

    it.each(['viewer', 'nonce', 'endpoint'])(
        'does not publish the old resource read after a %s replacement',
        async (change) => {
            delete window.freeLibraryInitialState;
            const previous = pending();
            const current = pending();
            fetchMock
                .mockResolvedValueOnce(profile().author)
                .mockReturnValueOnce(previous.promise)
                .mockReturnValue(current.promise);
            await act(async () => root?.render(<AuthorProfile />));
            if (change === 'viewer') mockSettings.user_id = 18;
            if (change === 'nonce') mockSettings.rest_nonce = 'next-initial-session';
            if (change === 'endpoint')
                mockSettings.rest_url = 'https://example.invalid/other-rest/';
            window.freeLibrarySettings = { ...mockSettings } as NonNullable<
                typeof window.freeLibrarySettings
            >;
            await act(async () => root?.render(<AuthorProfile />));
            await act(async () =>
                previous.resolve([itemFixture({ id: 91, title: 'old private initial resource' })]),
            );
            expect(text()).not.toContain('old private initial resource');
            expect(required(fetchMock.mock.calls[0])[0].signal?.aborted).toBe(true);
            expect(required(fetchMock.mock.calls[1])[0].signal?.aborted).toBe(true);
            expect(required(fetchMock.mock.calls[2])[0].headers).toEqual({
                'X-WP-Nonce': mockSettings.rest_nonce,
            });
            expect(required(fetchMock.mock.calls[2])[0].restUrl).toBe(mockSettings.rest_url);
        },
    );

    it('does not reuse the original server seed for a replacement viewer', async () => {
        const current = pending();
        fetchMock
            .mockResolvedValueOnce(profile().author)
            .mockResolvedValueOnce(profile().items)
            .mockReturnValue(current.promise);
        const data = profile();
        await render(data);
        expect(text()).toContain('alpha retained resource');
        mockSettings.user_id = 18;
        mockSettings.rest_nonce = 'next-seeded-session';
        window.freeLibrarySettings = { ...mockSettings } as NonNullable<
            typeof window.freeLibrarySettings
        >;
        await render(data);
        expect(text()).not.toContain('alpha retained resource');
    });

    it('does not start a dependent resource read after an obsolete author reply', async () => {
        delete window.freeLibraryInitialState;
        const oldAuthor = pending();
        const current = pending();
        fetchMock.mockReturnValueOnce(oldAuthor.promise).mockReturnValue(current.promise);
        await act(async () => root?.render(<AuthorProfile />));
        mockSettings.user_id = 18;
        window.freeLibrarySettings = { ...mockSettings } as NonNullable<
            typeof window.freeLibrarySettings
        >;
        await act(async () => root?.render(<AuthorProfile />));
        await act(async () => oldAuthor.resolve(profile().author));
        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(text()).not.toContain('alpha author');
    });

    it('retains the fresh viewer result when an old resource reply arrives last', async () => {
        delete window.freeLibraryInitialState;
        const previous = pending();
        const freshAuthor = pending();
        const freshItems = pending();
        fetchMock
            .mockResolvedValueOnce(profile().author)
            .mockReturnValueOnce(previous.promise)
            .mockReturnValueOnce(freshAuthor.promise)
            .mockReturnValueOnce(freshItems.promise);
        await act(async () => root?.render(<AuthorProfile />));
        mockSettings.user_id = 18;
        mockSettings.rest_nonce = 'fresh-viewer-session';
        window.freeLibrarySettings = { ...mockSettings } as NonNullable<
            typeof window.freeLibrarySettings
        >;
        await act(async () => root?.render(<AuthorProfile />));
        await act(async () =>
            freshAuthor.resolve({ ...profile().author, name: 'fresh viewer author' }),
        );
        await act(async () =>
            freshItems.resolve([itemFixture({ id: 92, title: 'fresh authorized resources' })]),
        );
        await act(async () =>
            previous.resolve([itemFixture({ id: 91, title: 'old private initial resource' })]),
        );
        expect(text()).toContain('fresh viewer author');
        expect(text()).toContain('fresh authorized resources');
        expect(text()).not.toContain('old private initial resource');
        expect(required(fetchMock.mock.calls[3])[0].headers).toEqual({
            'X-WP-Nonce': 'fresh-viewer-session',
        });
    });

    it('ignores an initial resource reply after bootstrap drift without rerender', async () => {
        delete window.freeLibraryInitialState;
        const previous = pending();
        fetchMock.mockResolvedValueOnce(profile().author).mockReturnValueOnce(previous.promise);
        await act(async () => root?.render(<AuthorProfile />));
        window.freeLibrarySettings = {
            ...mockSettings,
            user_id: 18,
            rest_nonce: 'bootstrap-drift',
        } as NonNullable<typeof window.freeLibrarySettings>;
        await act(async () =>
            previous.resolve([itemFixture({ id: 91, title: 'old private initial resource' })]),
        );
        expect(text()).not.toContain('old private initial resource');
        expect(mockNotify).not.toHaveBeenCalled();
    });

    it('aborts the initial read on unmount and ignores a late reply', async () => {
        delete window.freeLibraryInitialState;
        const previous = pending();
        fetchMock.mockReturnValue(previous.promise);
        await act(async () => root?.render(<AuthorProfile />));
        await act(async () => root?.unmount());
        root = null;
        await act(async () => previous.resolve(profile().author));
        expect(required(fetchMock.mock.calls[0])[0].signal?.aborted).toBe(true);
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('preserves anonymous public profile and resource reads', async () => {
        delete window.freeLibraryInitialState;
        mockSettings.is_logged_in = false;
        mockSettings.user_id = 0;
        mockSettings.rest_nonce = 'anonymous-profile-nonce';
        window.freeLibrarySettings = { ...mockSettings } as NonNullable<
            typeof window.freeLibrarySettings
        >;
        fetchMock
            .mockResolvedValueOnce(profile().author)
            .mockResolvedValueOnce([itemFixture({ id: 93, title: 'public profile resources' })]);
        await act(async () => root?.render(<AuthorProfile />));
        expect(text()).toContain('public profile resources');
        expect(required(fetchMock.mock.calls[0])[0].headers).toEqual({});
        expect(required(fetchMock.mock.calls[1])[0].headers).toEqual({});
    });
});

describe('a person whom only tables of contents name', () => {
    it('shows their papers and chapters and does not call the page empty', async () => {
        mockContents = [entryFixture(1), entryFixture(2)];
        mockTotal = 0;
        await renderLoaded({ ...profile(), items: [] });
        mockTotal = 1;
        expect(text()).toContain('2 papers and chapters');
        expect(text()).toContain('Paper 1');
        expect(text()).not.toContain('0 resources');
        expect(text()).not.toContain('No resources found');
    });

    it('never shows the papers of one person on the page of the next', async () => {
        mockContents = [entryFixture(1)];
        await renderLoaded();
        expect(text()).toContain('Paper 1');
        const reply = pending();
        mockContentsReply = reply.promise;
        try {
            mockSlug = 'beta';
            await renderLoaded(profile('beta', 8));
            expect(text()).toContain('beta author');
            expect(text()).not.toContain('Paper 1');
            await act(async () => reply.reject(new Error('unavailable')));
        } finally {
            mockContentsReply = null;
        }
        expect(text()).not.toContain('Paper 1');
        expect(text()).toContain('Papers and chapters could not be loaded.');
    });

    it('reads them again after an edit, since an entry may show the name of the person', async () => {
        const credited = (name: string) => [
            entryFixture(1, {
                contributors: [{ name: '', role: 'author', author_id: 7, author_name: name }],
            }),
        ];
        mockContents = credited('alpha author');
        await renderLoaded();
        const complete = await edit();
        mockContents = credited('updated author');
        fetchMock.mockResolvedValue([]);
        await act(async () => complete(updated()));
        expect(text()).toContain('Paper 1');
        expect(text()).not.toContain('Printed as');
    });

    it('says that nothing is there once both answers are empty', async () => {
        mockTotal = 0;
        await renderLoaded({ ...profile(), items: [] });
        mockTotal = 1;
        expect(text()).toContain('0 resources');
        expect(text()).toContain('No resources found');
    });
});

describe('saved author resource refresh ownership', () => {
    it('session refusal clears the profile and fences a late saved-profile callback', async () => {
        fetchMock.mockRejectedValueOnce({
            code: 'rest_cookie_invalid_nonce',
            data: { status: 403 },
        });
        await renderLoaded();
        const complete = await edit();
        await act(async () => complete(updated()));
        expect(text()).toContain('Reload library');
        expect(text()).not.toContain('alpha retained resource');
        expect(container.querySelector('[data-author-modal]')).toBeNull();
        await act(async () => complete(updated('obsolete after refusal')));
        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(text()).not.toContain('obsolete after refusal');
        expect(mockNotify).not.toHaveBeenCalled();
    });

    it('route-owned edit intent closes, and the old close cannot dismiss a replacement editor', async () => {
        await renderLoaded();
        await edit();
        const oldClose = required(mockModal).onClose;
        mockSlug = 'beta';
        await renderLoaded(profile('beta', 8));
        expect(container.querySelector('[data-author-modal]')).toBeNull();
        await edit();
        await act(async () => oldClose());
        expect(container.querySelector('[data-author-modal]')).not.toBeNull();
        expect(fetchMock).not.toHaveBeenCalled();
    });
    it('retains verified resources when a refresh array contains an invalid row', async () => {
        fetchMock.mockResolvedValue([
            itemFixture({ id: 0, title: 'unverified refreshed resource' }),
        ]);
        await renderLoaded();
        const complete = await edit();
        await act(async () => complete(updated()));
        expect(text()).toContain('updated author');
        expect(text()).toContain('alpha retained resource');
        expect(text()).not.toContain('unverified refreshed resource');
        expect(mockNotify).toHaveBeenCalledTimes(1);
    });

    it.each(['omitted', 'null', 'empty'])(
        'preserves the optional course projection contract for a %s acknowledgement',
        async (projection) => {
            const course: AuthorCourse = {
                course_id: 2,
                published_revision_id: 3,
                library_item_id: 70,
                title: 'Published course',
                description: '',
                type: 'course',
                url: 'https://example.invalid/learn/course',
            };
            const data = { ...profile(), author: { ...profile().author, lms_courses: [course] } };
            fetchMock.mockReturnValue(pending().promise);
            await renderLoaded(data);
            expect(mockCourses).toEqual([course]);
            const complete = await edit();
            await act(async () =>
                complete({
                    ...updated(),
                    ...(projection === 'omitted'
                        ? {}
                        : { lms_courses: projection === 'null' ? null : [] }),
                }),
            );
            expect(mockCourses).toEqual(projection === 'empty' ? [] : [course]);
            expect(text().includes('alpha retained resource')).toBe(projection === 'empty');
        },
    );

    it('groups resources in native lexical order while preserving each group source order', async () => {
        const data = {
            ...profile(),
            items: [
                itemFixture({
                    id: 1,
                    title: 'Z first',
                    terms: { type: [{ name: 'Zine', slug: 'zine' }] },
                }),
                itemFixture({
                    id: 2,
                    title: 'Accented',
                    terms: { type: [{ name: 'Édition', slug: 'edition' }] },
                }),
                itemFixture({
                    id: 3,
                    title: 'Article',
                    terms: { type: [{ name: 'Articles', slug: 'article' }] },
                }),
                itemFixture({
                    id: 4,
                    title: 'Z second',
                    terms: { type: [{ name: 'Zine', slug: 'zine' }] },
                }),
                itemFixture({ id: 5, title: 'Unclassified' }),
            ],
        };
        await renderLoaded(data);
        expect(Array.from(container.querySelectorAll('h3'), (node) => node.textContent)).toEqual([
            'Articles',
            'Others',
            'Zine',
            'Édition',
        ]);
        expect(
            Array.from(container.querySelectorAll('[data-resource-id]'), (node) =>
                node.getAttribute('data-resource-id'),
            ),
        ).toEqual(['3', '5', '1', '4', '2']);
    });

    it('uses the admitted author and current explicit credentials for the read', async () => {
        const request = pending();
        fetchMock.mockReturnValue(request.promise);
        await renderLoaded();
        const complete = await edit();
        await act(async () => complete(updated()));
        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(required(fetchMock.mock.calls[0])[0]).toMatchObject({
            path: 'items?bibliographic_author_ids[]=7&per_page=100&hierarchy=omit',
            headers: { 'X-WP-Nonce': 'profile-refresh-session' },
        });
        expect(required(fetchMock.mock.calls[0])[0].signal?.aborted).toBe(false);
        await act(async () =>
            request.resolve([itemFixture({ id: 71, title: 'current refreshed resource' })]),
        );
        expect(text()).toContain('updated author');
        expect(text()).toContain('current refreshed resource');
        expect(text()).not.toContain('alpha retained resource');
        expect(mockNotify).not.toHaveBeenCalled();
    });

    it.each(['reject', 'malformed'] as const)(
        'retains the previous resources and reports a fixed failure on %s',
        async (failure) => {
            const request = pending();
            fetchMock.mockReturnValue(request.promise);
            await renderLoaded();
            const complete = await edit();
            await act(async () => complete(updated()));
            await act(async () => {
                if (failure === 'reject') request.reject(new Error('private database diagnostic'));
                else request.resolve({ unavailable: true });
            });
            expect(text()).toContain('updated author');
            expect(text()).toContain('alpha retained resource');
            expect(mockNotify).toHaveBeenCalledTimes(1);
            expect(mockNotify).toHaveBeenCalledWith(
                'The author was saved, but their resources could not be refreshed. Reload the profile to try again.',
                'error',
            );
        },
    );

    it('accepts a genuine empty list', async () => {
        fetchMock.mockResolvedValue([]);
        await renderLoaded();
        const complete = await edit();
        await act(async () => complete(updated()));
        expect(text()).not.toContain('alpha retained resource');
        expect(mockNotify).not.toHaveBeenCalled();
    });

    it('aborts and ignores a superseded same-profile refresh', async () => {
        const first = pending();
        const second = pending();
        fetchMock.mockReturnValueOnce(first.promise).mockReturnValueOnce(second.promise);
        await renderLoaded();
        const complete = await edit();
        await act(async () => complete(updated('first saved name')));
        await act(async () => complete(updated('second saved name')));
        expect(required(fetchMock.mock.calls[0])[0].signal?.aborted).toBe(true);
        await act(async () => second.resolve([itemFixture({ id: 72, title: 'newest resources' })]));
        await act(async () =>
            first.resolve([itemFixture({ id: 73, title: 'late older resources' })]),
        );
        expect(text()).toContain('newest resources');
        expect(text()).not.toContain('late older resources');
    });

    it('keeps the new profile when an old refresh resolves after navigation', async () => {
        const request = pending();
        fetchMock.mockReturnValue(request.promise);
        await renderLoaded();
        const complete = await edit();
        await act(async () => complete(updated()));
        mockSlug = 'beta';
        await renderLoaded(profile('beta', 8));
        expect(required(fetchMock.mock.calls[0])[0].signal?.aborted).toBe(true);
        await act(async () =>
            request.resolve([itemFixture({ id: 73, title: 'old profile resources' })]),
        );
        expect(text()).toContain('beta author');
        expect(text()).toContain('beta retained resource');
        expect(text()).not.toContain('old profile resources');
        expect(mockNotify).not.toHaveBeenCalled();
    });

    it('ignores an old completion after leaving and returning to the same route', async () => {
        await renderLoaded();
        const complete = await edit();
        mockSlug = 'beta';
        await renderLoaded(profile('beta', 8));
        mockSlug = 'alpha';
        await renderLoaded();
        await act(async () => complete(updated('old lifetime')));
        expect(text()).toContain('alpha author');
        expect(text()).not.toContain('old lifetime');
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('ignores a reply after window credentials change without a rerender', async () => {
        const request = pending();
        fetchMock.mockReturnValue(request.promise);
        await renderLoaded();
        const complete = await edit();
        await act(async () => complete(updated()));
        window.freeLibrarySettings = { ...mockSettings, rest_nonce: 'next-session' };
        await act(async () => request.reject(new Error('old session failure')));
        expect(text()).toContain('alpha retained resource');
        expect(mockNotify).not.toHaveBeenCalled();
    });

    it('aborts on a new session and refuses the previous completion callback', async () => {
        const request = pending();
        const currentRead = pending();
        fetchMock.mockReturnValueOnce(request.promise).mockReturnValue(currentRead.promise);
        const data = profile();
        await renderLoaded(data);
        const oldComplete = await edit();
        await act(async () => oldComplete(updated()));
        mockSettings.rest_nonce = 'new-profile-session';
        window.freeLibrarySettings = { ...mockSettings } as NonNullable<
            typeof window.freeLibrarySettings
        >;
        await render(data);
        expect(required(fetchMock.mock.calls[0])[0].signal?.aborted).toBe(true);
        await act(async () => oldComplete(updated('old principal completion')));
        await act(async () =>
            request.resolve([itemFixture({ id: 74, title: 'old principal resources' })]),
        );
        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(required(fetchMock.mock.calls[1])[0]).toMatchObject({
            path: 'authors/alpha',
            headers: { 'X-WP-Nonce': 'new-profile-session' },
        });
        expect(text()).not.toContain('old principal completion');
        expect(text()).not.toContain('old principal resources');
    });

    it('aborts on unmount and consumes late rejection without a notification', async () => {
        const request = pending();
        fetchMock.mockReturnValue(request.promise);
        await renderLoaded();
        const complete = await edit();
        await act(async () => complete(updated()));
        await act(async () => root?.unmount());
        root = null;
        expect(required(fetchMock.mock.calls[0])[0].signal?.aborted).toBe(true);
        await act(async () => request.reject(new Error('late unmounted failure')));
        expect(mockNotify).not.toHaveBeenCalled();
    });

    it('does not apply a malformed or wrong-identity save acknowledgement', async () => {
        await renderLoaded();
        const complete = await edit();
        expect(() => complete({ ...updated(), id: 8 })).toThrow('Invalid author profile response.');
        expect(text()).toContain('alpha author');
        expect(fetchMock).not.toHaveBeenCalled();
    });
});

describe('who somebody is', () => {
    it('goes on to the address of the person that a merged record belongs to', async () => {
        mockSlug = 'former-name';
        mockInitialReads = profile('alpha');
        await act(async () => root?.render(<AuthorProfile />));
        expect(mockNavigate).toHaveBeenCalledWith('/author/alpha', { replace: true });
    });

    it('stays where it is on the person’s own address and links to the registers', async () => {
        const known = profile('alpha');
        await renderLoaded({
            ...known,
            author: {
                ...known.author,
                identifiers: [{ scheme: 'viaf', value: '1', url: 'https://viaf.org/viaf/1' }],
            } as PreparedProfile['author'],
        });
        expect(mockNavigate).not.toHaveBeenCalled();
        const link = [...container.querySelectorAll('a')].find(
            (each) => each.textContent === 'VIAF',
        );
        expect(link?.href).toBe('https://viaf.org/viaf/1');
        expect(link?.rel).toBe('noopener noreferrer');
    });
});
