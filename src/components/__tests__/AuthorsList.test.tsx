import { act, type AnchorHTMLAttributes, type ReactNode } from 'react';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import { createRoot, type Root } from 'react-dom/client';
import AuthorsList from '../AuthorsList';
import type { FreeLibrarySettings } from '../../types';
import type { LibraryReadOptions } from '../../utils/libraryReadRequest';

const mockSettings: FreeLibrarySettings = {
    rest_url: 'https://example.invalid/wp-json/free-library/v1/',
    rest_nonce: 'directory-owner',
    pdfjs_wasm_url: '',
    library_page_url: 'https://example.invalid/library/',
    login_url: '',
    access_visibility: 'public',
    gdrive_only_uploads: '',
    gdrive_enabled: false,
    youtube_enabled: false,
    video_stream_provider: 'original_file',
    video_archive_provider: 'local',
    is_logged_in: true,
    user_id: 17,
};
const mockResponse =
    jest.fn<(options: LibraryReadOptions) => Promise<ReturnType<typeof response>>>();
jest.mock('../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../utils/libraryReadRequest')>(
        '../../utils/libraryReadRequest',
    ),
    libraryReadResponse: (options: LibraryReadOptions) => mockResponse(options),
}));
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('react-router-dom', () => ({
    Link: ({
        to,
        children,
        ...props
    }: Omit<AnchorHTMLAttributes<HTMLAnchorElement>, 'href'> & {
        to: string;
        children: ReactNode;
    }) => (
        <a href={to} {...props}>
            {children}
        </a>
    ),
}));
jest.mock('../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../hooks/useInitialViewReady', () => ({ useInitialViewReady: () => undefined }));

const response = (
    authors: unknown,
    total: unknown = Array.isArray(authors) ? String(authors.length) : null,
) => ({
    data: authors,
    headers: { get: (name: string) => (name === 'X-WP-Total' ? total : null) },
});
const author = (id: number) => ({
    id,
    slug: `author-${id}`,
    name: `Author ${id}`,
    bio: '<p>A public biography &amp; its context.</p>',
});
const pending = () => {
    let resolve!: (value: ReturnType<typeof response>) => void;
    let reject!: (value: unknown) => void;
    const promise = new Promise<ReturnType<typeof response>>((yes, no) => {
        resolve = yes;
        reject = no;
    });
    return { promise, resolve, reject };
};
let root: Root | null;
let mount: HTMLDivElement;
const originalSettings = window.freeLibrarySettings;
const originalSeed = window.freeLibraryInitialState;
const text = () => mount.textContent ?? '';
const render = async () => {
    await act(async () => root?.render(<AuthorsList />));
};
const button = (name: string) => {
    const target = Array.from(mount.querySelectorAll('button')).find(
        (node) => node.textContent === name,
    );
    if (!target) throw new Error(`Missing directory button: ${name}`);
    return target;
};
const click = async (name: string) => {
    await act(async () => button(name).click());
};
const type = (value: string) => {
    const input = mount.querySelector('input');
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
    if (!input || !setter) throw new Error('Missing directory search fixture.');
    act(() => {
        setter.call(input, value);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
};
beforeEach(() => {
    (
        globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }
    ).IS_REACT_ACT_ENVIRONMENT = true;
    jest.useFakeTimers();
    mockResponse.mockReset();
    mockSettings.rest_url = 'https://example.invalid/wp-json/free-library/v1/';
    mockSettings.rest_nonce = 'directory-owner';
    mockSettings.is_logged_in = true;
    mockSettings.user_id = 17;
    delete mockSettings.presentation;
    window.freeLibrarySettings = { ...mockSettings };
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(async () => {
    await act(async () => root?.unmount());
    mount.remove();
    root = null;
    window.freeLibrarySettings = originalSettings;
    if (originalSeed === undefined) delete window.freeLibraryInitialState;
    else window.freeLibraryInitialState = originalSeed;
    jest.useRealTimers();
});

it('requests a bounded page with captured credentials and confirmed page/count metadata', async () => {
    mockResponse.mockResolvedValue(response([author(1)], '50'));
    await render();
    expect(mockResponse.mock.calls[0]?.[0]).toMatchObject({
        path: 'authors?context=directory&per_page=24&page=1',
        restUrl: mockSettings.rest_url,
        headers: { 'X-WP-Nonce': 'directory-owner' },
    });
    expect(text()).toContain('50 contributors');
    expect(text()).toContain('A public biography & its context.');
    mockResponse.mockResolvedValue(response([author(25)], '50'));
    await click('Next');
    expect(mockResponse.mock.calls[1]?.[0].path).toContain('page=2');
    expect(text()).toContain('Page 2 of 3');
    mockResponse.mockResolvedValue(response([author(1)], '50'));
    await click('Previous');
    expect(text()).toContain('Page 1 of 3');
});

it('says what the page is in one sentence, whatever the library is called', async () => {
    mockSettings.presentation = { catalogue_name: "Somebody's Library", catalogue_summary: '' };
    mockResponse.mockResolvedValue(response([author(1)]));
    await render();
    expect(text()).toContain('The people whose work is in the library.');
    expect(text()).not.toContain("Somebody's Library");
    expect(text()).toContain('1 contributor');
});
it('says how many works there are of each person', async () => {
    mockResponse.mockResolvedValue(
        response([
            { ...author(1), works: 1 },
            { ...author(2), works: 1204 },
            { ...author(3), works: 0 },
            author(4),
        ]),
    );
    await render();
    const said = Array.from(mount.querySelectorAll('h2')).map((name) =>
        Array.from(
            name.parentElement?.querySelectorAll('p') ?? [],
            (line) => line.textContent,
        ).find((line) => / works?$/.test(line ?? '')),
    );
    // Where the answer does not say, neither does the card.
    expect(said).toEqual(['1 work', '1204 works', 'No works', undefined]);
});
it('begins again at the first page when the order changes', async () => {
    mockResponse.mockResolvedValue(response([author(1)], '50'));
    await render();
    mockResponse.mockResolvedValue(response([author(25)], '50'));
    await click('Next');
    expect(text()).toContain('Page 2 of 3');
    const order = mount.querySelector('select');
    if (!order) throw new Error('Missing order.');
    mockResponse.mockResolvedValue(response([{ ...author(9), works: 40 }], '50'));
    await act(async () => {
        order.value = 'works';
        order.dispatchEvent(new Event('change', { bubbles: true }));
    });
    expect(mockResponse.mock.calls[2]?.[0].path).toBe(
        'authors?context=directory&per_page=24&page=1&orderby=works',
    );
    expect(text()).toContain('Page 1 of 3');
    expect(text()).toContain('40 works');
});
it('retires the old request during debounce, then uses the normalized search', async () => {
    const old = pending();
    mockResponse.mockReturnValueOnce(old.promise);
    await render();
    type('  Berdyaev  ');
    expect(mockResponse).toHaveBeenCalledTimes(1);
    expect(mockResponse.mock.calls[0]?.[0].signal.aborted).toBe(true);
    await act(async () => old.resolve(response([author(1)], '50')));
    expect(text()).not.toContain('Author 1');
    expect(text()).not.toContain('50 contributors');
    mockResponse.mockResolvedValue(response([{ ...author(7), name: 'Nikolai Berdyaev' }]));
    await act(async () => {
        jest.advanceTimersByTime(350);
    });
    expect(mockResponse.mock.calls[1]?.[0].path).toContain('search=Berdyaev');
    expect(text()).toContain('Nikolai Berdyaev');
});
it('does not retire a pending read for whitespace-only input changes', async () => {
    const read = pending();
    mockResponse.mockReturnValueOnce(read.promise);
    await render();
    type('  ');
    await act(async () => read.resolve(response([author(1)])));
    expect(text()).toContain('Author 1');
    expect(mockResponse).toHaveBeenCalledTimes(1);
});

it('masks confirmed rows and totals as soon as the normalized search changes', async () => {
    const next = pending();
    mockResponse
        .mockResolvedValueOnce(response([author(1)], '50'))
        .mockReturnValueOnce(next.promise);
    await render();
    type('Current');
    expect(text()).not.toContain('Author 1');
    expect(text()).not.toContain('50 contributors');
    expect(mockResponse).toHaveBeenCalledTimes(1);
    await act(async () => {
        jest.advanceTimersByTime(350);
    });
    expect(mockResponse.mock.calls[1]?.[0].path).toContain('page=1&search=Current');
    await act(async () => next.resolve(response([author(2)])));
    expect(text()).toContain('Author 2');
    expect(text()).toContain('1 contributor');
});

it('refuses a continuation whose total cannot cover its offset and rows', async () => {
    mockResponse
        .mockResolvedValueOnce(response([author(1)], '50'))
        .mockResolvedValueOnce(response([author(25)], '1'));
    await render();
    await click('Next');
    expect(text()).toContain('Author 1');
    expect(text()).toContain('Page 1 of 3');
    expect(text()).not.toContain('Author 25');
    expect(mount.querySelector('[role="alert"]')).not.toBeNull();
});
it('keeps a confirmed page and label after failure, then retries the requested cursor', async () => {
    mockResponse
        .mockResolvedValueOnce(response([author(1)], '50'))
        .mockRejectedValueOnce(new Error('Private diagnostic'));
    await render();
    await click('Next');
    expect(text()).toContain('Author 1');
    expect(text()).toContain('Page 1 of 3');
    expect(text()).not.toContain('Private diagnostic');
    mockResponse.mockResolvedValue(response([author(25)], '50'));
    await click('Try again');
    expect(mockResponse.mock.calls[2]?.[0].path).toContain('page=2');
    expect(text()).toContain('Page 2 of 3');
});
it('serializes repeated continuation clicks before React commits', async () => {
    const next = pending();
    mockResponse
        .mockResolvedValueOnce(response([author(1)], '50'))
        .mockReturnValueOnce(next.promise);
    await render();
    const action = button('Next');
    await act(async () => {
        action.click();
        action.click();
    });
    expect(mockResponse).toHaveBeenCalledTimes(2);
    await act(async () => next.resolve(response([author(25)], '50')));
    expect(text()).toContain('Page 2 of 3');
});
it.each([null, '-1', '01', '0'])(
    'rejects a missing, malformed or contradictory count (%s)',
    async (total) => {
        mockResponse.mockResolvedValue(response([author(2)], total));
        await render();
        expect(text()).not.toContain('Author 2');
        expect(mount.querySelector('[role="alert"]')?.textContent).toContain(
            'Could not load authors.',
        );
        expect(text()).not.toContain('No authors found');
    },
);
it('keeps the confirmed page when a continuation row is malformed', async () => {
    mockResponse
        .mockResolvedValueOnce(response([author(1)], '50'))
        .mockResolvedValueOnce(response([{ ...author(25), id: 0 }], '50'));
    await render();
    await click('Next');
    expect(text()).toContain('Author 1');
    expect(text()).toContain('Page 1 of 3');
    expect(text()).not.toContain('Author 25');
    expect(mount.querySelector('[role="alert"]')).not.toBeNull();
});
it('does not consume an unproved application SEO seed', async () => {
    window.freeLibraryInitialState = {
        route: 'authors',
        params: {},
        data: { authors: [author(99)] },
    };
    const read = pending();
    mockResponse.mockReturnValueOnce(read.promise);
    await render();
    expect(text()).not.toContain('Author 99');
    await act(async () => read.resolve(response([author(2)])));
    expect(text()).toContain('Author 2');
});
it.each(['viewer', 'nonce', 'endpoint'])(
    'ignores replies owned by a replaced %s',
    async (change) => {
        const old = pending();
        mockResponse.mockReturnValueOnce(old.promise).mockResolvedValueOnce(response([author(2)]));
        await render();
        if (change === 'viewer') mockSettings.user_id = 19;
        if (change === 'nonce') mockSettings.rest_nonce = 'next-directory-owner';
        if (change === 'endpoint')
            mockSettings.rest_url = 'https://example.invalid/cms/?rest_route=/free-library/v1/';
        window.freeLibrarySettings = { ...mockSettings };
        await render();
        await act(async () => old.resolve(response([author(1)], '50')));
        expect(text()).toContain('Author 2');
        expect(text()).not.toContain('Author 1');
        expect(mockResponse.mock.calls[0]?.[0].signal.aborted).toBe(true);
        expect(mockResponse.mock.calls[1]?.[0]).toMatchObject({
            restUrl: mockSettings.rest_url,
            headers: { 'X-WP-Nonce': mockSettings.rest_nonce },
        });
    },
);
it('rejects a pending completion after global credential drift without rerender', async () => {
    const old = pending();
    mockResponse.mockReturnValueOnce(old.promise);
    await render();
    window.freeLibrarySettings = { ...mockSettings, rest_nonce: 'unobserved-new-owner' };
    await act(async () => old.resolve(response([author(1)], '50')));
    expect(text()).not.toContain('Author 1');
    expect(text()).not.toContain('50 contributors');
});
it('clears confirmed rows/counts after nonce refusal and offers reload', async () => {
    mockResponse
        .mockResolvedValueOnce(response([author(1)], '50'))
        .mockRejectedValueOnce({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } });
    await render();
    await click('Next');
    expect(text()).not.toContain('Author 1');
    expect(text()).not.toContain('50 contributors');
    expect(button('Reload library')).toBeDefined();
    expect(mount.querySelector('input')?.disabled).toBe(true);
    expect(mockResponse).toHaveBeenCalledTimes(2);
});
it('omits anonymous cookie credentials and preserves a genuine empty directory', async () => {
    mockSettings.is_logged_in = false;
    mockSettings.user_id = 0;
    mockSettings.rest_nonce = 'anonymous-directory';
    window.freeLibrarySettings = { ...mockSettings };
    mockResponse.mockResolvedValue(response([]));
    await render();
    expect(mockResponse.mock.calls[0]?.[0].headers).toEqual({});
    expect(text()).toContain('0 contributors');
    expect(mount.querySelector('[role="alert"]')).toBeNull();
});
it('recovers a now-out-of-range page once through the first page', async () => {
    mockResponse
        .mockResolvedValueOnce(response([author(1)], '50'))
        .mockResolvedValueOnce(response([], '1'))
        .mockResolvedValueOnce(response([author(9)], '1'));
    await render();
    await click('Next');
    expect(
        mockResponse.mock.calls.map(([options]) =>
            new URL(options.path, 'https://example.invalid/').searchParams.get('page'),
        ),
    ).toEqual(['1', '2', '1']);
    expect(text()).toContain('Author 9');
    expect(text()).toContain('1 contributor');
    expect(mount.querySelector('[role="alert"]')).toBeNull();
});
it('does not claim an empty directory when a positive count contradicts it', async () => {
    mockResponse.mockResolvedValue(response([], '10'));
    await render();
    expect(mount.querySelector('[role="alert"]')).not.toBeNull();
    expect(text()).not.toContain('No authors found');
});
it('aborts on unmount and consumes a late rejection', async () => {
    const old = pending();
    mockResponse.mockReturnValueOnce(old.promise);
    await render();
    await act(async () => root?.unmount());
    root = null;
    expect(mockResponse.mock.calls[0]?.[0].signal.aborted).toBe(true);
    await act(async () => old.reject(new Error('Late diagnostic')));
    expect(mount.childNodes).toHaveLength(0);
});
