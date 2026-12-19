import { act, StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { beforeEach, afterEach, expect, it, jest } from '@jest/globals';
import { useEmbeddedItemRead } from '../useEmbeddedItemRead';
import { libraryReadRequest, type LibraryReadOptions } from '../../utils/libraryReadRequest';
import type { FreeLibrarySettings } from '../../types';

let mockSettings: FreeLibrarySettings;
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../utils/libraryReadRequest')>(
        '../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
const fetchMock = jest.mocked(libraryReadRequest);
const originalSettings = window.freeLibrarySettings;
const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const originalAct = controls.IS_REACT_ACT_ENVIRONMENT;
type Read = ReturnType<typeof useEmbeddedItemRead>;
let pending: Array<{
    options: LibraryReadOptions;
    resolve: (value: unknown) => void;
    reject: (error: unknown) => void;
}>;
const mounted: Array<{ root: ReturnType<typeof createRoot>; host: HTMLElement }> = [];
const response = (id: number, title = `Book ${id}`) => ({
    id,
    title,
    permalink: `/library/item/${id}`,
});
const required = <T,>(value: T | undefined): T => {
    if (value === undefined) throw new Error('Missing embedded-read fixture value.');
    return value;
};

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    mockSettings = {
        rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
        rest_nonce: 'synthetic-first-nonce',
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
});
afterEach(() => {
    for (const { root, host } of mounted.splice(0)) {
        act(() => root.unmount());
        host.remove();
    }
    jest.clearAllMocks();
    window.freeLibrarySettings = originalSettings;
    if (originalAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = originalAct;
});
const mount = (strict = false) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    mounted.push({ host, root });
    let latest: Read | undefined;
    const Harness = ({ id, token }: { id: number; token: string }) => {
        latest = useEmbeddedItemRead(id, token);
        const item = latest.item;
        const title =
            item !== null &&
            typeof item === 'object' &&
            'title' in item &&
            typeof item.title === 'string'
                ? item.title
                : '';
        return <p data-status={latest.status}>{title || latest.status}</p>;
    };
    const render = (id = 9, token = 'synthetic-first-token') =>
        act(() =>
            root.render(
                strict ? (
                    <StrictMode>
                        <Harness id={id} token={token} />
                    </StrictMode>
                ) : (
                    <Harness id={id} token={token} />
                ),
            ),
        );
    render();
    return { host, render, latest: () => required(latest) };
};
const settle = async (operation: () => void) =>
    act(async () => {
        operation();
        await Promise.resolve();
    });

it.each(['success', 'failure'])(
    'ignores late %s after an item change even when abort is ignored',
    async (kind) => {
        const view = mount();
        const first = required(pending[0]);
        expect(first.options.path).toBe('items/9?hierarchy=omit');
        expect(first.options.headers).toEqual({
            'X-WP-Nonce': 'synthetic-first-nonce',
            'X-Free-Library-Share-Token': 'synthetic-first-token',
        });
        view.render(10, 'synthetic-second-token');
        expect(first.options.signal.aborted).toBe(true);
        await settle(() => required(pending[1]).resolve(response(10)));
        await settle(() =>
            kind === 'success'
                ? first.resolve(response(9, 'Old private title'))
                : first.reject(new Error('Old failure')),
        );
        expect(view.host.textContent).toBe('Book 10');
        expect(view.latest().status).toBe('ready');
    },
);

it.each(['token', 'nonce', 'principal', 'endpoint'])(
    'retires a ready item synchronously when its %s changes',
    async (kind) => {
        const view = mount();
        await settle(() => required(pending[0]).resolve(response(9, 'Prior title')));
        const token = kind === 'token' ? 'synthetic-second-token' : 'synthetic-first-token';
        if (kind === 'nonce')
            mockSettings = { ...mockSettings, rest_nonce: 'synthetic-next-nonce' };
        if (kind === 'principal') mockSettings = { ...mockSettings, user_id: 8 };
        if (kind === 'endpoint')
            mockSettings = {
                ...mockSettings,
                rest_url: `${window.location.origin}/other/wp-json/free-library/v1/`,
            };
        window.freeLibrarySettings = mockSettings;
        view.render(9, token);
        expect(view.latest().item).toBeNull();
        expect(view.host.textContent).toBe('loading');
        expect(required(pending[1]).options.restUrl).toBe(mockSettings.rest_url);
        expect(required(pending[1]).options.headers['X-WP-Nonce']).toBe(mockSettings.rest_nonce);
        await settle(() => required(pending[1]).resolve(response(9, 'Current title')));
        expect(view.host.textContent).toBe('Current title');
    },
);

it('withholds a mismatched response identity and retries under a fresh request owner', async () => {
    const view = mount();
    await settle(() => required(pending[0]).resolve(response(10)));
    expect(view.latest().status).toBe('error');
    expect(view.latest().item).toBeNull();
    act(() => view.latest().retry());
    await settle(() => required(pending[1]).resolve(response(9)));
    expect(view.host.textContent).toBe('Book 9');
});

it.each([
    [{ code: 'rest_item_not_found', data: { status: 404 } }, 'missing'],
    [{ code: 'rest_item_not_found', data: { status: 503 } }, 'error'],
    [{ code: 'catalogue_read_unavailable', data: { status: 503 } }, 'error'],
    [{ code: 'rest_cookie_invalid_nonce', data: { status: 403 } }, 'session'],
])(
    'distinguishes clean absence, unavailable reads and session refusal: %p',
    async (failure, status) => {
        const view = mount();
        await settle(() => required(pending[0]).reject(failure));
        expect(view.latest().status).toBe(status);
        expect(view.latest().item).toBeNull();
    },
);

it('clears a drifted global context before publishing and refuses nonce retry', async () => {
    const view = mount();
    window.freeLibrarySettings = { ...mockSettings, rest_nonce: 'synthetic-drifted-nonce' };
    await settle(() => required(pending[0]).resolve(response(9, 'Withheld title')));
    expect(view.latest().status).toBe('session');
    expect(view.latest().item).toBeNull();
    act(() => view.latest().retry());
    expect(pending).toHaveLength(1);
});

it('keeps Strict Mode cleanup authoritative even when both effects share the input scope', async () => {
    const view = mount(true);
    const first = required(pending[0]);
    expect(first.options.signal.aborted).toBe(true);
    await settle(() => required(pending[1]).resolve(response(9, 'Current strict title')));
    await settle(() => first.resolve(response(9, 'Retired strict title')));
    expect(view.host.textContent).toBe('Current strict title');
});

it.each(['', 'synthetic-expired-anonymous-nonce'])(
    'loads a public embed without forwarding the anonymous nonce %p',
    async (nonce) => {
        mockSettings = { ...mockSettings, is_logged_in: false, user_id: 0, rest_nonce: nonce };
        window.freeLibrarySettings = mockSettings;
        const view = mount();
        expect(required(pending[0]).options.headers).toEqual({
            'X-Free-Library-Share-Token': 'synthetic-first-token',
        });
        await settle(() => required(pending[0]).resolve(response(9)));
        expect(view.host.textContent).toBe('Book 9');
    },
);

it('refuses a noncanonical item identity before sending a request', () => {
    const view = mount();
    view.render(1.5);
    expect(view.latest().status).toBe('error');
    expect(view.latest().item).toBeNull();
    expect(pending).toHaveLength(1);
    expect(required(pending[0]).options.signal.aborted).toBe(true);
});
