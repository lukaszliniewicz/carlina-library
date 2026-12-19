import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import apiFetch from '@wordpress/api-fetch';
import ModerationQueue from '../ModerationQueue';
import { libraryReadResponse, type LibraryReadOptions } from '../../../utils/libraryReadRequest';
import { libraryRestTransport } from '../../../utils/libraryRestTransport';
import type { FreeLibrarySettings } from '../../../types';

let mockSettings: FreeLibrarySettings;
const mockConfirm = jest.fn<(options: unknown) => Promise<boolean>>();
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ confirm: mockConfirm }),
}));
jest.mock('../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../../utils/libraryReadRequest')>(
        '../../../utils/libraryReadRequest',
    ),
    libraryReadResponse: jest.fn(),
}));
jest.mock('../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
// The retained mock also permits a bounded run against the pre-repair component.
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
const legacy = jest.mocked(apiFetch);
const readMock = jest.mocked(libraryReadResponse);
const postMock = jest.mocked(libraryRestTransport);
const originalSettings = window.freeLibrarySettings;
const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const originalAct = controls.IS_REACT_ACT_ENVIRONMENT;
type ReadReply = Awaited<ReturnType<typeof libraryReadResponse>>;
type PostReply = Awaited<ReturnType<typeof libraryRestTransport>>;
let reads: {
    options: LibraryReadOptions;
    resolve: (value: ReadReply) => void;
    reject: (error: unknown) => void;
}[];
let posts: {
    options: Parameters<typeof libraryRestTransport>[0];
    resolve: (value: PostReply) => void;
    reject: (error: unknown) => void;
}[];
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;
let alive: boolean;
const item = (patch: Record<string, unknown> = {}) => ({
    id: 17,
    parent_id: 0,
    status: 'pending',
    title: 'Pending title',
    slug: 'pending-title',
    description: '<p>Native description</p>',
    date_created: '2026-10-01 12:34:56',
    author_id: '37',
    submitter: null,
    ...patch,
});
const reply = (items: unknown = [item()], total = '1', pages = '1'): ReadReply => ({
    data: items,
    headers: {
        get: (name) => (name === 'X-WP-Total' ? total : name === 'X-WP-TotalPages' ? pages : null),
    },
});
const acknowledged = (): PostReply => ({
    ok: true,
    status: 200,
    data: { message: 'Native localized acknowledgement' },
    headers: { get: () => null },
});
const required = <T,>(value: T | undefined): T => {
    if (value === undefined) throw new Error('Missing moderation fixture value');
    return value;
};
const lastRead = () => required(reads.at(-1));
const lastPost = () => required(posts.at(-1));
const settle = (work: () => void) =>
    act(async () => {
        work();
        await Promise.resolve();
    });
const mount = () =>
    act(async () => {
        root.render(<ModerationQueue />);
        await Promise.resolve();
    });
const load = async (response = reply()) => {
    await mount();
    await settle(() => lastRead().resolve(response));
};
const button = (label: string) => {
    const result = [...host.querySelectorAll('button')].find(
        (node) => node.textContent?.trim() === label,
    );
    if (!result) throw new Error(`Missing moderation button: ${label}`);
    return result;
};
beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    mockSettings = {
        rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
        rest_nonce: 'synthetic-moderation-nonce',
        is_logged_in: true,
        user_id: 7,
        is_editor_or_admin: true,
        locale: 'en-US',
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
    reads = [];
    posts = [];
    readMock
        .mockReset()
        .mockImplementation(
            (options) => new Promise((resolve, reject) => reads.push({ options, resolve, reject })),
        );
    postMock
        .mockReset()
        .mockImplementation(
            (options) => new Promise((resolve, reject) => posts.push({ options, resolve, reject })),
        );
    legacy.mockReset().mockResolvedValue([item()]);
    mockConfirm.mockReset().mockResolvedValue(true);
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    alive = true;
});
afterEach(() => {
    if (alive) act(() => root.unmount());
    host.remove();
    jest.clearAllMocks();
    window.freeLibrarySettings = originalSettings;
    if (originalAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = originalAct;
});

it('admits native pending roots with captured credentials and canonical creation/ownership fields', async () => {
    await load();
    expect(lastRead().options.path).toBe('items?status=pending&per_page=100&page=1&hierarchy=omit');
    expect(lastRead().options.headers).toEqual({ 'X-WP-Nonce': 'synthetic-moderation-nonce' });
    expect(host.textContent).toContain('Pending title');
    expect(host.textContent).toContain('Account #37');
    expect(host.textContent).toContain('2026');
    expect(host.textContent).not.toContain('Invalid Date');
    expect(host.querySelector('a')?.getAttribute('href')).toBe(
        `${window.location.origin}/library/item/pending-title`,
    );
    expect(button('Approve').disabled).toBe(false);
});

it('does not invent an item link when the catalogue page is not configured', async () => {
    mockSettings = { ...mockSettings, library_page_url: '' };
    window.freeLibrarySettings = mockSettings;
    await load();
    expect(host.textContent).toContain('Pending title');
    expect(host.querySelector('a[href*="/item/"]')).toBeNull();
});

it('keeps failed reads distinct from an empty pending queue', async () => {
    readMock.mockRejectedValueOnce(new Error('Synthetic unavailable read'));
    legacy.mockRejectedValueOnce(new Error('Synthetic unavailable read'));
    await mount();
    expect(host.textContent).not.toContain('No pending submissions.');
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('Could not verify');
    await act(async () => button('Refresh queue').click());
    await settle(() => lastRead().resolve(reply([], '0', '0')));
    expect(host.textContent).toContain('No pending submissions.');
});

it('refuses a published fallback instead of rendering it as a submission to approve', async () => {
    await load(reply([item({ status: 'publish' })]));
    expect(host.textContent).not.toContain('Pending title');
    expect(host.querySelector('[role="alert"]')).not.toBeNull();
    expect(postMock).not.toHaveBeenCalled();
});

it('does not fetch or offer moderation for a non-editor bootstrap', async () => {
    mockSettings = { ...mockSettings, is_editor_or_admin: false };
    window.freeLibrarySettings = mockSettings;
    await mount();
    expect(readMock).not.toHaveBeenCalled();
    expect(host.textContent).toContain('not allowed to moderate');
});

it('does not interpret an anonymous bootstrap with a stale editor flag as a pending-queue read', async () => {
    mockSettings = { ...mockSettings, is_logged_in: false, user_id: 0 };
    window.freeLibrarySettings = mockSettings;
    await mount();
    expect(readMock).not.toHaveBeenCalled();
    expect(host.textContent).toMatch(/Reload this page/);
    expect(host.textContent).not.toContain('No pending submissions.');
});

it.each(['cancel', 'failed-provider'])(
    'keeps rejection confirmation fail-closed: %s',
    async (kind) => {
        await load();
        if (kind === 'cancel') mockConfirm.mockResolvedValue(false);
        else mockConfirm.mockRejectedValue(new Error('Synthetic dialog failure'));
        await act(async () => button('Reject').click());
        expect(postMock).not.toHaveBeenCalled();
        expect(button('Approve').disabled).toBe(false);
    },
);

it.each(['nonce', 'principal', 'endpoint'])(
    'reproves %s after an awaited rejection confirmation',
    async (kind) => {
        await load();
        let finish: ((value: boolean) => void) | undefined;
        mockConfirm.mockImplementation(
            () =>
                new Promise((resolve) => {
                    finish = resolve;
                }),
        );
        act(() => {
            button('Reject').click();
            button('Reject').click();
        });
        expect(mockConfirm).toHaveBeenCalledTimes(1);
        mockSettings = {
            ...mockSettings,
            ...(kind === 'nonce'
                ? { rest_nonce: 'synthetic-new' }
                : kind === 'principal'
                  ? { user_id: 8 }
                  : { rest_url: mockSettings.rest_url + 'other/' }),
        };
        window.freeLibrarySettings = mockSettings;
        await mount();
        await settle(() => required(finish)(true));
        expect(postMock).not.toHaveBeenCalled();
        expect(host.textContent).toMatch(/Reload this page/);
    },
);

it('sends one POST for double input, retains the row until acknowledgement, then refreshes by GET', async () => {
    await load();
    act(() => {
        button('Approve').click();
        button('Approve').click();
    });
    expect(posts).toHaveLength(1);
    expect(lastPost().options.path).toBe('moderation/submissions/17/approve');
    expect(lastPost().options.headers).toEqual({ 'X-WP-Nonce': 'synthetic-moderation-nonce' });
    expect(button('Approve').disabled).toBe(true);
    expect(host.textContent).toContain('Pending title');
    await settle(() => lastPost().resolve(acknowledged()));
    expect(reads).toHaveLength(2);
    expect(button('Approve').disabled).toBe(true);
    await settle(() => lastRead().resolve(reply([], '0', '0')));
    expect(host.textContent).toContain('No pending submissions.');
    expect(posts).toHaveLength(1);
});

it('retires a confirmation after unseen global nonce drift without dispatching a POST', async () => {
    await load();
    let finish: ((value: boolean) => void) | undefined;
    mockConfirm.mockImplementation(
        () =>
            new Promise((resolve) => {
                finish = resolve;
            }),
    );
    act(() => button('Reject').click());
    window.freeLibrarySettings = { ...mockSettings, rest_nonce: 'synthetic-unseen-nonce' };
    await settle(() => required(finish)(true));
    expect(postMock).not.toHaveBeenCalled();
    expect(host.textContent).toMatch(/Reload this page/);
});

it('retires late completion after unseen global principal drift without requiring another render', async () => {
    await load();
    act(() => button('Approve').click());
    window.freeLibrarySettings = { ...mockSettings, user_id: 8 };
    await settle(() => lastPost().resolve(acknowledged()));
    expect(host.textContent).not.toContain('Pending title');
    expect(host.textContent).toMatch(/Reload this page/);
    expect(reads).toHaveLength(1);
});

it('retires controls when the committed editor context is disabled during a POST', async () => {
    await load();
    act(() => button('Approve').click());
    const original = lastPost();
    mockSettings = { ...mockSettings, is_editor_or_admin: false };
    await mount();
    expect(original.options.signal?.aborted).toBe(true);
    await settle(() => original.resolve(acknowledged()));
    expect(host.textContent).toContain('not allowed to moderate');
    expect(host.textContent).not.toContain('Pending title');
    expect(reads).toHaveLength(1);
});

it('holds uncertain delivery until a fresh queue review and explicit new decision', async () => {
    await load();
    act(() => button('Approve').click());
    await settle(() => lastPost().reject(new Error('Synthetic lost acknowledgement')));
    expect(host.textContent).toContain('may have completed');
    expect(host.textContent).toContain('Pending title');
    expect(reads).toHaveLength(1);
    expect(button('Approve').disabled).toBe(true);
    await act(async () => button('Review queue').click());
    await settle(() => lastRead().resolve(reply()));
    expect(button('Approve').disabled).toBe(true);
    act(() => button('Start a new decision').click());
    expect(posts).toHaveLength(1);
    expect(button('Approve').disabled).toBe(false);
    act(() => button('Approve').click());
    expect(posts).toHaveLength(2);
});

it('keeps confirmed status truthful when its queue follow-up fails, without another POST', async () => {
    await load();
    act(() => button('Approve').click());
    await settle(() => lastPost().resolve(acknowledged()));
    await settle(() => lastRead().reject(new Error('Synthetic queue failure after commit')));
    expect(host.textContent).toContain('decision was saved, but the queue could not be refreshed');
    expect(host.textContent).not.toContain('may have completed');
    expect(button('Approve').disabled).toBe(true);
    await act(async () => button('Refresh queue').click());
    await settle(() => lastRead().resolve(reply([], '0', '0')));
    expect(posts).toHaveLength(1);
    expect(host.textContent).toContain('No pending submissions.');
});

it('does not replay a refused nonce or clear its decision hold with a GET', async () => {
    await load();
    act(() => button('Approve').click());
    await settle(() =>
        lastPost().resolve({
            ...acknowledged(),
            ok: false,
            status: 403,
            data: { code: 'rest_cookie_invalid_nonce', data: { status: 403 } },
        }),
    );
    expect(host.textContent).toContain('Reload this page before making another decision');
    expect(button('Approve').disabled).toBe(true);
    expect(reads).toHaveLength(1);
    expect(posts).toHaveLength(1);
});

it.each(['principal', 'endpoint'])(
    'ignores a late acknowledgement after %s drift and retires pending controls',
    async (kind) => {
        await load();
        act(() => button('Approve').click());
        const original = lastPost();
        mockSettings = {
            ...mockSettings,
            ...(kind === 'principal'
                ? { user_id: 8 }
                : { rest_url: mockSettings.rest_url + 'other/' }),
        };
        window.freeLibrarySettings = mockSettings;
        await mount();
        expect(original.options.signal?.aborted).toBe(true);
        await settle(() => original.resolve(acknowledged()));
        expect(host.textContent).toMatch(/Reload this page/);
        expect(posts).toHaveLength(1);
    },
);

it('aborts and ignores completion after unmount', async () => {
    await load();
    act(() => button('Approve').click());
    const original = lastPost();
    act(() => root.unmount());
    alive = false;
    expect(original.options.signal?.aborted).toBe(true);
    await settle(() => original.resolve(acknowledged()));
    expect(reads).toHaveLength(1);
});

it('reaches later native pages and moves back when moderating the final row shrinks the queue', async () => {
    await load(reply([item()], '101', '2'));
    expect(host.textContent).toContain('101 pending submissions');
    act(() => button('Next').click());
    expect(lastRead().options.path).toContain('page=2');
    expect(host.textContent).toContain('Page 1 of 2');
    await settle(() => lastRead().resolve(reply([item({ id: 117 })], '101', '2')));
    expect(host.textContent).toContain('Page 2 of 2');
    act(() => button('Approve').click());
    await settle(() => lastPost().resolve(acknowledged()));
    await settle(() => lastRead().resolve(reply([], '100', '1')));
    expect(lastRead().options.path).toContain('page=1');
    expect(host.textContent).not.toContain('No pending submissions.');
    await settle(() => lastRead().resolve(reply([item({ id: 75 })], '100', '1')));
    expect(button('Approve').disabled).toBe(false);
    expect(posts).toHaveLength(1);
});
