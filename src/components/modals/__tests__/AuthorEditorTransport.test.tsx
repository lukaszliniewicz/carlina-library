import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import EditAuthorModal from '../EditAuthorModal';
import EditItemAuthorNameModal from '../EditItemAuthorNameModal';
import MergeAuthorsModal from '../MergeAuthorsModal';
import { answerLook, STATE } from '../test-fixtures/mergeLookFixtures';
import AuthorManager from '../../manage/AuthorManager';
import { authorProfileRow } from '../test-fixtures/authorProfileFixtures';
import type { FreeLibrarySettings } from '../../../types';

const restUrl = `${window.location.origin}/wp-json/free-library/v1/`;
const mockSettings: FreeLibrarySettings = {
    is_logged_in: true,
    user_id: 17,
    rest_nonce: 'captured-author-nonce',
    rest_url: restUrl,
    pdfjs_wasm_url: '/pdfjs/wasm/',
    access_visibility: 'public',
    library_page_url: `${window.location.origin}/library/`,
    login_url: '/wp-login.php',
    gdrive_only_uploads: '',
    gdrive_enabled: false,
    youtube_enabled: false,
    video_stream_provider: 'original_file',
    video_archive_provider: 'local',
};
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('react-router-dom', () => ({
    Link: ({ to, children }: { to: string; children: ReactNode }) => <a href={to}>{children}</a>,
}));
jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({ children }: { children: ReactNode }) => <section>{children}</section>,
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../form/ImageUploader', () => ({ __esModule: true, default: () => null }));
jest.mock('../../form/UserAutocomplete', () => ({ __esModule: true, default: () => null }));
jest.mock('../../form/RichTextEditor', () => ({ __esModule: true, default: () => null }));
const mockMergeConfirm = jest.fn<() => Promise<boolean>>();
const mockMergeNotify = jest.fn();
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ confirm: mockMergeConfirm, notify: mockMergeNotify }),
}));
const NativeUserAutocomplete = jest.requireActual<typeof import('../../form/UserAutocomplete')>(
    '../../form/UserAutocomplete',
).default;

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
type Dialog = 'profile' | 'name';
type Reply = Pick<Response, 'ok' | 'status' | 'json' | 'text'> & {
    headers: Readonly<Pick<Headers, 'get'>>;
};
const reply = (data: unknown, status = 200, text = ''): Reply => ({
    ok: status >= 200 && status < 300,
    status,
    json: async () => data,
    text: async () => text,
    headers: { get: () => 'application/json' },
});
const nonceFailure = {
    code: 'rest_cookie_invalid_nonce',
    data: { status: 403 },
};
const nonceMiddleware = apiFetch.createNonceMiddleware('middleware-author-nonce');
apiFetch.nonceMiddleware = nonceMiddleware;
apiFetch.nonceEndpoint = `${window.location.origin}/nonce-refresh`;
apiFetch.use(nonceMiddleware);
apiFetch.use(apiFetch.createRootURLMiddleware(restUrl));
const nativeFetch = jest.fn<(...args: Parameters<typeof fetch>) => Promise<Reply>>();
const originalFetch = Object.getOwnPropertyDescriptor(globalThis, 'fetch');
const originalSettings = window.freeLibrarySettings;
const completed = jest.fn();
const closed = jest.fn();
let host: HTMLDivElement;
let root: Root;

const render = async (kind: Dialog, create = false) => {
    await act(async () =>
        root.render(
            kind === 'profile' ? (
                <EditAuthorModal
                    isOpen
                    authorSlug={create ? undefined : 'author-41'}
                    initialName="A transport author"
                    onClose={closed}
                    onSuccess={completed}
                />
            ) : (
                <EditItemAuthorNameModal
                    isOpen
                    authorId={41}
                    authorSlug="author-41"
                    currentName="Doe, 李"
                    canonicalName="Doe, 李"
                    onClose={closed}
                    onSave={completed}
                />
            ),
        ),
    );
};
const prepareName = async () => {
    const input = host.querySelector<HTMLInputElement>('input[aria-label="Custom display name"]');
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
    if (!input || !setter) throw new Error('Missing author name input.');
    await act(async () => {
        setter.call(input, 'A transport alias');
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
};
const save = async (kind: Dialog) => {
    const label = kind === 'profile' ? 'Save Changes' : 'Update Display Name';
    const button = Array.from(host.querySelectorAll('button')).find(
        (node) => node.textContent?.trim() === label,
    );
    if (!button) throw new Error('Missing author save control.');
    await act(async () => button.click());
};
const acknowledgement = (kind: Dialog) =>
    kind === 'profile'
        ? authorProfileRow({ name: 'A transport author' })
        : {
              author: authorProfileRow({
                  aliases: [{ name: 'A transport alias', type: 'pseudonym' }],
              }),
              alias: { name: 'A transport alias', type: 'pseudonym' },
              created: true,
          };

beforeEach(() => {
    Object.assign(mockSettings, { rest_url: restUrl, rest_nonce: 'captured-author-nonce' });
    window.freeLibrarySettings = { ...mockSettings };
    nonceMiddleware.nonce = 'middleware-author-nonce';
    nativeFetch.mockReset();
    completed.mockReset();
    closed.mockReset();
    mockMergeConfirm.mockReset().mockResolvedValue(true);
    mockMergeNotify.mockReset();
    // The look before a merge is a question of its own; these tests are about what is written.
    const answering = async (input: RequestInfo | URL, options?: RequestInit) => {
        const look =
            typeof options?.body === 'string' ? answerLook(JSON.parse(options.body)) : null;
        return look ? reply(look) : nativeFetch(input, options);
    };
    Object.defineProperty(globalThis, 'fetch', { configurable: true, value: answering });
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    window.freeLibrarySettings = originalSettings;
    if (originalFetch) Object.defineProperty(globalThis, 'fetch', originalFetch);
    else Reflect.deleteProperty(globalThis, 'fetch');
    jest.useRealTimers();
});

test.each<Dialog>(['profile', 'name'])(
    '%s nonce refusal makes one captured write without middleware refresh or replay',
    async (kind) => {
        let writes = 0;
        nativeFetch.mockImplementation(async (input, options) => {
            if (String(input) === apiFetch.nonceEndpoint)
                return reply(null, 200, 'refreshed-author-nonce');
            if ((options?.method ?? 'GET') === 'GET') return reply(authorProfileRow());
            writes += 1;
            return writes === 1 ? reply(nonceFailure, 403) : reply(acknowledgement(kind));
        });
        await render(kind, true);
        if (kind === 'name') await prepareName();
        await save(kind);
        expect(writes).toBe(1);
        expect(nativeFetch.mock.calls.map(([input]) => String(input))).toEqual(
            kind === 'profile'
                ? [`${restUrl}authors`]
                : [
                      `${restUrl}authors/author-41?context=edit`,
                      `${restUrl}authors/author-41/aliases`,
                  ],
        );
        const write = nativeFetch.mock.calls.find(
            ([, options]) => (options?.method ?? 'GET') !== 'GET',
        );
        expect(write?.[1]).toMatchObject({
            credentials: 'same-origin',
            redirect: 'error',
            headers: { 'X-WP-Nonce': 'captured-author-nonce' },
        });
        expect(write?.[1]?.signal).toBeUndefined();
        expect(completed).not.toHaveBeenCalled();
        expect(closed).not.toHaveBeenCalled();
        await save(kind);
        expect(writes).toBe(1);
    },
);

const merge = async () => {
    await act(async () =>
        root.render(
            <MergeAuthorsModal
                isOpen
                authorsToMerge={[
                    { id: '11', name: 'Primary' },
                    { id: '12', name: 'Source one' },
                    { id: '13', name: 'Source two' },
                ]}
                onClose={closed}
                onSuccess={completed}
                isCurrentScope={() => true}
            />,
        ),
    );
    const primary = host.querySelector<HTMLInputElement>('input[type="radio"]');
    const action = [...host.querySelectorAll('button')].find(
        (button) => button.textContent === 'Merge Selected',
    );
    if (!primary || !action) throw new Error('Missing merge controls.');
    await act(async () => primary.click());
    await act(async () => action.click());
    return action;
};

test('merge nonce refusal sends one captured write without middleware refresh or replay', async () => {
    nativeFetch.mockImplementation(async (input) =>
        String(input) === apiFetch.nonceEndpoint
            ? reply(null, 200, 'refreshed-author-nonce')
            : reply(nonceFailure, 403),
    );
    const action = await merge();
    expect(nativeFetch).toHaveBeenCalledTimes(1);
    expect(nativeFetch.mock.calls[0]?.[0]).toBe(`${restUrl}authors/merge`);
    expect(nativeFetch.mock.calls[0]?.[1]).toMatchObject({
        method: 'POST',
        credentials: 'same-origin',
        redirect: 'error',
        headers: { 'X-WP-Nonce': 'captured-author-nonce' },
    });
    expect(nativeFetch.mock.calls[0]?.[1]?.signal).toBeUndefined();
    expect(host.textContent).toContain('The session changed.');
    await act(async () => action.click());
    expect(nativeFetch).toHaveBeenCalledTimes(1);
    expect(completed).not.toHaveBeenCalled();
    expect(closed).not.toHaveBeenCalled();
});

test('merge uses the captured subpath plain-permalink endpoint and exact ordered identity', async () => {
    mockSettings.rest_url = `${window.location.origin}/tenant/?rest_route=/free-library/v1/`;
    window.freeLibrarySettings = { ...mockSettings };
    nativeFetch.mockResolvedValueOnce(reply({ primary_author: { id: '11' } }));
    await merge();
    expect(nativeFetch).toHaveBeenCalledTimes(1);
    const request = nativeFetch.mock.calls[0];
    const url = new URL(String(request?.[0]));
    expect(url.pathname).toBe('/tenant/');
    expect(url.searchParams.get('rest_route')).toBe('/free-library/v1/authors/merge');
    expect(JSON.parse(String(request?.[1]?.body))).toEqual({
        primary_id: 11,
        merge_ids: [12, 13],
        make_pseudonyms: true,
        expected_state: STATE,
    });
    expect(request?.[1]?.headers).toMatchObject({ 'X-WP-Nonce': 'captured-author-nonce' });
    expect(completed).toHaveBeenCalledTimes(1);
    expect(closed).toHaveBeenCalledTimes(1);
});

const searchUsers = async () => {
    jest.useFakeTimers();
    await act(async () => root.render(<NativeUserAutocomplete onSelect={completed} />));
    const input = host.querySelector('input');
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
    if (!input || !setter) throw new Error('Missing user search input.');
    await act(async () => {
        setter.call(input, 'Linked & 李');
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    await act(async () => jest.advanceTimersByTime(300));
};

test('nested user search refuses a nonce without global middleware refresh or retry', async () => {
    nativeFetch.mockImplementation(async (input) =>
        String(input) === apiFetch.nonceEndpoint
            ? reply(null, 200, 'refreshed-author-nonce')
            : reply(nonceFailure, 403),
    );
    await searchUsers();
    expect(nativeFetch).toHaveBeenCalledTimes(1);
    expect(nativeFetch.mock.calls[0]?.[0]).toBe(
        `${restUrl}searches/users?term=Linked+%26+%E6%9D%8E`,
    );
    expect(nativeFetch.mock.calls[0]?.[1]).toMatchObject({
        method: 'GET',
        credentials: 'same-origin',
        redirect: 'error',
        headers: { 'X-WP-Nonce': 'captured-author-nonce' },
    });
    expect(host.textContent).toContain('Your session could not be verified.');
    expect(host.textContent).not.toContain('Retry user search');
    await act(async () => jest.advanceTimersByTime(2000));
    expect(nativeFetch).toHaveBeenCalledTimes(1);
    expect(completed).not.toHaveBeenCalled();
});

test('nested user search uses the captured plain-permalink subpath and retains finite selection', async () => {
    mockSettings.rest_url = `${window.location.origin}/tenant/?rest_route=/free-library/v1/`;
    window.freeLibrarySettings = { ...mockSettings };
    nativeFetch.mockResolvedValueOnce(
        reply([{ id: '12', label: 'Linked user', value: 'Linked user', avatar: null }]),
    );
    await searchUsers();
    expect(nativeFetch).toHaveBeenCalledTimes(1);
    const url = new URL(String(nativeFetch.mock.calls[0]?.[0]));
    expect(url.pathname).toBe('/tenant/');
    expect(url.searchParams.get('rest_route')).toBe('/free-library/v1/searches/users');
    expect(url.searchParams.get('term')).toBe('Linked & 李');
    const choice = [...host.querySelectorAll('button')].find(
        (button) => button.textContent === 'Linked user',
    );
    if (!choice) throw new Error('Missing admitted user choice.');
    await act(async () => choice.click());
    expect(completed).toHaveBeenCalledTimes(1);
    expect(completed).toHaveBeenCalledWith({ id: 12, name: 'Linked user', avatar: '' });
});

const renderManager = async () => act(async () => root.render(<AuthorManager />));
const managerButton = (label: string) => {
    const button = [...host.querySelectorAll('button')].find(
        (node) => node.textContent?.trim() === label,
    );
    if (!button) throw new Error(`Missing manager action ${label}.`);
    return button;
};

test('manager nonce refusal makes one captured GET without middleware refresh or retry', async () => {
    nativeFetch.mockImplementation(async (input) =>
        String(input) === apiFetch.nonceEndpoint
            ? reply(null, 200, 'refreshed-author-nonce')
            : reply(nonceFailure, 403),
    );
    await renderManager();
    expect(nativeFetch).toHaveBeenCalledTimes(1);
    expect(nativeFetch.mock.calls[0]?.[0]).toBe(`${restUrl}authors?per_page=100&is_structured=0`);
    expect(nativeFetch.mock.calls[0]?.[1]).toMatchObject({
        method: 'GET',
        credentials: 'same-origin',
        redirect: 'error',
        headers: { 'X-WP-Nonce': 'captured-author-nonce' },
    });
    expect(host.textContent).toContain('Your session could not be verified.');
    expect(host.textContent).not.toContain('No authors need review.');
});

test('manager reads its editor projection through the captured plain-permalink subpath', async () => {
    mockSettings.rest_url = `${window.location.origin}/tenant/?rest_route=/free-library/v1/`;
    window.freeLibrarySettings = { ...mockSettings };
    nativeFetch.mockResolvedValueOnce(reply([authorProfileRow()]));
    await renderManager();
    expect(nativeFetch).toHaveBeenCalledTimes(1);
    const url = new URL(String(nativeFetch.mock.calls[0]?.[0]));
    expect(url.pathname).toBe('/tenant/');
    expect(url.searchParams.get('rest_route')).toBe('/free-library/v1/authors');
    expect(url.searchParams.get('per_page')).toBe('100');
    expect(url.searchParams.get('is_structured')).toBe('0');
    expect(host.textContent).toContain('Doe, 李');
});

test('a manager query change invalidates a pending real merge confirmation before native dispatch', async () => {
    jest.useFakeTimers();
    nativeFetch.mockResolvedValue(
        reply([
            authorProfileRow(),
            authorProfileRow({ id: '42', slug: 'author-42', name: 'Second author' }),
        ]),
    );
    let release!: (accepted: boolean) => void;
    mockMergeConfirm.mockReturnValueOnce(
        new Promise<boolean>((resolve) => {
            release = resolve;
        }),
    );
    await renderManager();
    const choices = [...host.querySelectorAll<HTMLInputElement>('tbody input[type="checkbox"]')];
    expect(choices).toHaveLength(2);
    await act(async () => choices.forEach((choice) => choice.click()));
    await act(async () => managerButton('Merge').click());
    const primary = host.querySelector<HTMLInputElement>('input[type="radio"]');
    if (!primary) throw new Error('Missing primary-author choice.');
    await act(async () => primary.click());
    await act(async () => managerButton('Merge Selected').click());
    const search = host.querySelector<HTMLInputElement>('input[aria-label="Search authors..."]');
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
    if (!search || !setter) throw new Error('Missing manager query.');
    await act(async () => {
        setter.call(search, 'Replacement');
        search.dispatchEvent(new Event('input', { bubbles: true }));
        release(true);
    });
    await act(async () => jest.advanceTimersByTime(350));
    expect(
        nativeFetch.mock.calls.filter(([, options]) => (options?.method ?? 'GET') !== 'GET'),
    ).toHaveLength(0);
    expect(nativeFetch).toHaveBeenCalledTimes(2);
    expect(mockMergeConfirm).toHaveBeenCalledTimes(1);
});

test.each<Dialog>(['profile', 'name'])(
    '%s hydration nonce refusal retires the owner instead of refreshing credentials',
    async (kind) => {
        let reads = 0;
        nativeFetch.mockImplementation(async (input) => {
            if (String(input) === apiFetch.nonceEndpoint)
                return reply(null, 200, 'refreshed-author-nonce');
            reads += 1;
            return reads === 1 ? reply(nonceFailure, 403) : reply(authorProfileRow());
        });
        await render(kind);
        expect(reads).toBe(1);
        expect(nativeFetch).toHaveBeenCalledTimes(1);
        expect(host.textContent).toContain('session changed');
        expect(completed).not.toHaveBeenCalled();
    },
);

test.each<Dialog>(['profile', 'name'])(
    '%s reads and saves through the captured subpath plain-permalink REST endpoint',
    async (kind) => {
        mockSettings.rest_url = `${window.location.origin}/tenant/?rest_route=/free-library/v1/`;
        window.freeLibrarySettings = { ...mockSettings };
        nativeFetch.mockImplementation(async (_input, options) =>
            reply(
                (options?.method ?? 'GET') === 'GET' ? authorProfileRow() : acknowledgement(kind),
            ),
        );
        await render(kind);
        if (kind === 'name') await prepareName();
        await save(kind);
        expect(nativeFetch).toHaveBeenCalledTimes(2);
        const requests = nativeFetch.mock.calls.map(([input, options]) => ({
            url: new URL(String(input)),
            options,
        }));
        expect(requests.map(({ url }) => url.pathname)).toEqual(['/tenant/', '/tenant/']);
        expect(requests.map(({ url }) => url.searchParams.get('rest_route'))).toEqual([
            '/free-library/v1/authors/author-41',
            kind === 'profile'
                ? '/free-library/v1/authors/author-41'
                : '/free-library/v1/authors/author-41/aliases',
        ]);
        expect(requests.map(({ url }) => url.searchParams.get('context'))).toEqual(['edit', null]);
        expect(requests.map(({ options }) => options?.headers)).toEqual([
            expect.objectContaining({ 'X-WP-Nonce': 'captured-author-nonce' }),
            expect.objectContaining({ 'X-WP-Nonce': 'captured-author-nonce' }),
        ]);
        expect(requests[1]?.options?.method).toBe(kind === 'profile' ? 'PUT' : 'POST');
        expect(JSON.parse(String(requests[1]?.options?.body))).toMatchObject(
            kind === 'profile'
                ? { name: 'Doe, 李' }
                : {
                      expected_user_id: 17,
                      author_id: 41,
                      alias: { name: 'A transport alias', type: 'pseudonym' },
                  },
        );
        expect(completed).toHaveBeenCalledTimes(1);
        expect(closed).toHaveBeenCalledTimes(1);
    },
);
