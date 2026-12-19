import { act, StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import { useLibraryRegistryRead } from '../useLibraryRegistryRead';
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
const parse = (value: unknown): string[] => {
    if (!Array.isArray(value) || !value.every((row: unknown) => typeof row === 'string'))
        throw new Error('Malformed synthetic registry');
    return value.map((row: string) => row);
};
let pending: {
    options: LibraryReadOptions;
    resolve: (value: unknown) => void;
    reject: (error: unknown) => void;
}[];
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;
let latest: ReturnType<typeof useLibraryRegistryRead<string[]>>;
type Resource = 'languages' | 'taxonomies/type/terms';
const Harness = ({ path, enabled }: { path: Resource; enabled: boolean }) => {
    latest = useLibraryRegistryRead(path, parse, enabled);
    return <p data-status={latest.status}>{latest.model?.join(',') || latest.status}</p>;
};
const render = (path: Resource = 'languages', enabled = true, strict = false) =>
    act(() =>
        root.render(
            strict ? (
                <StrictMode>
                    <Harness path={path} enabled={enabled} />
                </StrictMode>
            ) : (
                <Harness path={path} enabled={enabled} />
            ),
        ),
    );
const operation = (index = 0) => {
    const value = pending[index];
    if (!value) throw new Error('Missing synthetic registry request');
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
    'ignores late %s after a registry resource changes, even if abort is ignored',
    async (kind) => {
        render();
        const first = operation();
        render('taxonomies/type/terms');
        expect(first.options.signal.aborted).toBe(true);
        expect(operation(1).options.path).toBe('taxonomies/type/terms');
        await settle(() => operation(1).resolve(['Current']));
        await settle(() =>
            kind === 'success' ? first.resolve(['Old']) : first.reject(new Error('Old failure')),
        );
        expect(latest.model).toEqual(['Current']);
        expect(host.textContent).toBe('Current');
    },
);

it('drops the previous endpoint model synchronously and uses the exact replacement endpoint', async () => {
    render();
    await settle(() => operation().resolve(['Old']));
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
    'retires a ready model after %s drift and refuses credential replay',
    async (field) => {
        render();
        await settle(() => operation().resolve(['Prior private registry']));
        mockSettings = {
            ...mockSettings,
            ...(field === 'nonce' ? { rest_nonce: 'synthetic-next-nonce' } : { user_id: 8 }),
        };
        window.freeLibrarySettings = mockSettings;
        render();
        expect(latest.status).toBe('session');
        expect(latest.model).toBeNull();
        act(() => latest.reload());
        expect(pending).toHaveLength(1);
    },
);

it('does not publish a response after unseen global credential drift', async () => {
    render();
    window.freeLibrarySettings = { ...mockSettings, rest_nonce: 'synthetic-next-nonce' };
    await settle(() => operation().resolve(['Must not publish']));
    render();
    expect(latest.status).toBe('session');
    expect(latest.model).toBeNull();
});

it('keeps malformed metadata distinct from a clean empty registry and explicitly retries', async () => {
    render();
    await settle(() => operation().resolve({ rows: [] }));
    expect(latest.status).toBe('error');
    expect(latest.model).toBeNull();
    act(() => latest.reload());
    await settle(() => operation(1).resolve([]));
    expect(latest.status).toBe('ready');
    expect(latest.model).toEqual([]);
});

it('does not globally refresh or retry an expired captured nonce', async () => {
    render();
    await settle(() =>
        operation().reject({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } }),
    );
    expect(latest.status).toBe('session');
    act(() => latest.reload());
    expect(pending).toHaveLength(1);
});

it('omits stale bootstrap nonces for anonymous reads', () => {
    mockSettings = { ...mockSettings, is_logged_in: false, user_id: 0 };
    window.freeLibrarySettings = mockSettings;
    render();
    expect(operation().options.headers).toEqual({});
});

it('aborts disabled reads and cannot publish the previous result after reopening', async () => {
    render();
    const first = operation();
    render('languages', false);
    expect(first.options.signal.aborted).toBe(true);
    expect(latest.status).toBe('idle');
    render();
    await settle(() => first.resolve(['Old']));
    expect(latest.model).toBeNull();
    await settle(() => operation(1).resolve(['New']));
    expect(latest.model).toEqual(['New']);
});

it('retains exact cleanup under StrictMode', async () => {
    render('languages', true, true);
    expect(operation().options.signal.aborted).toBe(true);
    await settle(() => operation(1).resolve(['Current']));
    await settle(() => operation().resolve(['Old']));
    expect(latest.model).toEqual(['Current']);
});
