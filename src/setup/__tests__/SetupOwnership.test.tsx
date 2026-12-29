import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act, StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import CataloguePresentation from '../../components/manage/CataloguePresentation';
import type { FreeLibrarySettings } from '../../types';
import { createSetupApiClient, type PublicPresentationState } from '../types';

const baseline: FreeLibrarySettings = {
    rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
    rest_nonce: 'synthetic-setup-nonce',
    is_logged_in: true,
    user_id: 7,
    can_manage_settings: true,
    pdfjs_wasm_url: '',
    access_visibility: 'public',
    library_page_url: '/library/',
    login_url: '/login/',
    gdrive_only_uploads: '',
    gdrive_enabled: false,
    youtube_enabled: false,
    video_stream_provider: 'original_file',
    video_archive_provider: 'local',
};
const mockSettings: FreeLibrarySettings = { ...baseline };
jest.mock('../../contexts/SettingsContext', () => ({
    useSettings: () => mockSettings,
    useChangeSettings: () => () => undefined,
}));
const presentation = (revision = 2): PublicPresentationState => ({
    schema_version: 1,
    command_version: 1,
    configured: true,
    revision,
    presentation: { catalogue_name: 'Original catalogue', catalogue_summary: 'Public summary.' },
});
type ResponseStub = Pick<Response, 'ok' | 'status' | 'json'>;
const response = (data: unknown, status = 200): ResponseStub => ({
    ok: status >= 200 && status < 300,
    status,
    json: async () => data,
});
const mockFetch = jest.fn<(...args: Parameters<typeof fetch>) => Promise<ResponseStub>>();
const deferred = <T,>() => {
    let resolve!: (value: T) => void;
    const promise = new Promise<T>((next) => {
        resolve = next;
    });
    return { promise, resolve };
};
const originalFetch = Object.getOwnPropertyDescriptor(globalThis, 'fetch');
const originalSettings = Object.getOwnPropertyDescriptor(window, 'freeLibrarySettings');
const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const originalAct = controls.IS_REACT_ACT_ENVIRONMENT;
let root: ReturnType<typeof createRoot>;
let host: HTMLDivElement;
let unmounted: boolean;
const saved = jest.fn();
const dirty = jest.fn();
beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    Object.assign(mockSettings, baseline, { presentation: presentation().presentation });
    window.freeLibrarySettings = mockSettings;
    Object.defineProperty(globalThis, 'fetch', { configurable: true, value: mockFetch });
    mockFetch.mockReset().mockResolvedValue(response(presentation()));
    saved.mockReset();
    dirty.mockReset();
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    unmounted = false;
});
afterEach(() => {
    if (!unmounted) act(() => root.unmount());
    host.remove();
    if (originalFetch) Object.defineProperty(globalThis, 'fetch', originalFetch);
    else Reflect.deleteProperty(globalThis, 'fetch');
    if (originalSettings) Object.defineProperty(window, 'freeLibrarySettings', originalSettings);
    else Reflect.deleteProperty(window, 'freeLibrarySettings');
    if (originalAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = originalAct;
});
const bootstrap = () => ({ rest_url: mockSettings.rest_url, rest_nonce: mockSettings.rest_nonce });
const settle = () =>
    act(async () => {
        await Promise.resolve();
        await Promise.resolve();
    });
const mount = async (strict = false) => {
    const component = <CataloguePresentation onDirtyChange={dirty} onSaved={saved} />;
    await act(async () => root.render(strict ? <StrictMode>{component}</StrictMode> : component));
};
const edit = () => {
    const input = host.querySelector<HTMLInputElement>('input');
    if (!input) throw new Error('Missing catalogue name');
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
    act(() => {
        setter?.call(input, 'Reviewed catalogue');
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
};
const submit = () =>
    act(() => {
        host.querySelector('form')?.dispatchEvent(
            new Event('submit', { bubbles: true, cancelable: true }),
        );
    });
const changed = {
    ...presentation(3),
    presentation: { catalogue_name: 'Reviewed catalogue', catalogue_summary: 'Public summary.' },
};

test('default setup transport preserves captured credentials and exact PUT without global nonce middleware', async () => {
    const client = createSetupApiClient(bootstrap());
    await client.getPresentation();
    mockFetch.mockResolvedValue(response(changed));
    const command = {
        command: 'public_presentation.replace' as const,
        command_version: 1 as const,
        expected_revision: 2,
        presentation: changed.presentation,
    };
    await client.replacePresentation(command);
    expect(mockFetch).toHaveBeenCalledTimes(2);
    expect(mockFetch.mock.calls[1]?.[0]).toBe(`${baseline.rest_url}setup/presentation`);
    expect(mockFetch.mock.calls[1]?.[1]).toMatchObject({
        method: 'PUT',
        credentials: 'same-origin',
        redirect: 'error',
        headers: { 'X-WP-Nonce': baseline.rest_nonce },
        body: JSON.stringify(command),
    });
});

test('default setup transport retains plain-permalink root and query parameters', async () => {
    mockSettings.rest_url = `${window.location.origin}/cms/?rest_route=/free-library/v1/&context=admin`;
    await createSetupApiClient(bootstrap()).getPresentation();
    const url = new URL(String(mockFetch.mock.calls[0]?.[0]));
    expect(url.pathname).toBe('/cms/');
    expect(Object.fromEntries(url.searchParams)).toEqual({
        rest_route: '/free-library/v1/setup/presentation',
        context: 'admin',
    });
});

test.each([
    { user_id: 9 },
    { is_logged_in: false },
    { rest_nonce: 'replacement' },
    { rest_url: `${window.location.origin}/other-api/` },
    { can_manage_settings: false },
])('setup client refuses observed principal/context drift permanently: %p', async (drift) => {
    const client = createSetupApiClient(bootstrap());
    window.freeLibrarySettings = { ...mockSettings, ...drift };
    await expect(client.getPresentation()).rejects.toMatchObject({
        code: 'free_library_setup_session_changed',
    });
    window.freeLibrarySettings = mockSettings;
    await expect(client.getPresentation()).rejects.toMatchObject({
        code: 'free_library_setup_session_changed',
    });
    expect(mockFetch).not.toHaveBeenCalled();
});

test('setup client rejects a late read and does not retry after a native nonce refusal', async () => {
    const pending = deferred<ResponseStub>();
    mockFetch.mockReturnValueOnce(pending.promise);
    const client = createSetupApiClient(bootstrap());
    const read = client.getPresentation();
    window.freeLibrarySettings = { ...mockSettings, user_id: 9 };
    pending.resolve(response(presentation()));
    await expect(read).rejects.toMatchObject({ code: 'free_library_setup_session_changed' });
    window.freeLibrarySettings = mockSettings;
    const next = createSetupApiClient(bootstrap());
    mockFetch.mockResolvedValue(
        response({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } }, 403),
    );
    await expect(next.getPresentation()).rejects.toMatchObject({
        code: 'rest_cookie_invalid_nonce',
        data: { status: 403 },
    });
    await expect(next.getPresentation()).rejects.toMatchObject({
        code: 'free_library_setup_session_changed',
    });
    expect(mockFetch).toHaveBeenCalledTimes(2);
});

test('other policy failures retain HTTP identity without retiring or replaying the client', async () => {
    const client = createSetupApiClient(bootstrap());
    mockFetch.mockResolvedValue(
        response({ code: 'rest_forbidden', message: 'private detail', data: { status: 403 } }, 403),
    );
    await expect(client.getPresentation()).rejects.toMatchObject({
        code: 'rest_forbidden',
        status: 403,
    });
    expect(client.isCurrent()).toBe(true);
    expect(mockFetch).toHaveBeenCalledTimes(1);
});

test('a client created without setup eligibility cannot gain it from a later host mutation', async () => {
    mockSettings.can_manage_settings = false;
    const client = createSetupApiClient(bootstrap());
    mockSettings.can_manage_settings = true;
    await expect(client.getPresentation()).rejects.toMatchObject({
        code: 'free_library_setup_session_changed',
    });
    expect(mockFetch).not.toHaveBeenCalled();
});

test('state, preset and preview reads and state replacement admit unknown responses at the client boundary', async () => {
    mockFetch.mockResolvedValue(response({}));
    const client = createSetupApiClient(bootstrap());
    const attempts = [
        () => client.getState(),
        () => client.getPresets(),
        () => client.previewExposure('personal_vault', {}),
        () =>
            client.replaceState({
                command: 'installation_context.replace',
                command_version: 1,
                expected_revision: 0,
                installation: {
                    setup_status: 'configured',
                    compatibility_profile: 'neutral',
                    identity: { kind: 'personal', name: 'Synthetic identity', slug: '' },
                },
            }),
    ];
    for (const attempt of attempts)
        await expect(attempt()).rejects.toMatchObject({
            code: 'free_library_setup_invalid_response',
        });
    expect(client.isCurrent()).toBe(true);
    expect(mockFetch).toHaveBeenCalledTimes(4);
});

test('settings presentation saves from a strict-mode mount through its current owner', async () => {
    await mount(true);
    edit();
    mockFetch.mockResolvedValue(response(changed));
    submit();
    await settle();
    expect(saved).toHaveBeenCalledWith(changed.presentation);
    expect(window.freeLibrarySettings.presentationSource).toEqual(changed.presentation);
    // A later-mounted catalogue or authors page reads the saved copy from the bootstrap.
    expect(window.freeLibrarySettings.presentation).toEqual({
        ...changed.presentation,
        display_language: 'en',
    });
    expect(host.textContent).toContain('Catalogue presentation saved.');
});

test.each(['unmount', 'actor', 'nonce', 'endpoint', 'capability'])(
    'settings presentation ignores a pending save after %s',
    async (drift) => {
        await mount();
        edit();
        const pending = deferred<ResponseStub>();
        mockFetch.mockReturnValueOnce(pending.promise);
        submit();
        if (drift === 'unmount') {
            act(() => root.unmount());
            unmounted = true;
        }
        if (drift === 'actor') window.freeLibrarySettings = { ...mockSettings, user_id: 9 };
        if (drift === 'nonce')
            window.freeLibrarySettings = { ...mockSettings, rest_nonce: 'replacement' };
        if (drift === 'endpoint')
            window.freeLibrarySettings = {
                ...mockSettings,
                rest_url: `${window.location.origin}/other-api/`,
            };
        if (drift === 'capability')
            window.freeLibrarySettings = { ...mockSettings, can_manage_settings: false };
        await act(async () => pending.resolve(response(changed)));
        await settle();
        expect(saved).not.toHaveBeenCalled();
        expect(window.freeLibrarySettings.presentation).toEqual(presentation().presentation);
        expect(host.textContent).not.toContain('Catalogue presentation saved.');
        expect(host.textContent?.includes('The session changed.')).toBe(drift !== 'unmount');
    },
);

test('uncertain presentation writes retain the local draft and bound the error', async () => {
    await mount();
    edit();
    mockFetch.mockResolvedValue(
        response({ message: 'private provider detail', code: 'internal_failure' }, 500),
    );
    submit();
    await settle();
    expect(host.querySelector<HTMLInputElement>('input')?.value).toBe('Reviewed catalogue');
    expect(saved).not.toHaveBeenCalled();
    expect(dirty).toHaveBeenLastCalledWith(true);
    expect(host.textContent).not.toContain('private provider detail');
    expect(mockFetch).toHaveBeenCalledTimes(2);
});

test('a refused draft shows each field message and marks that field invalid', async () => {
    await mount();
    const inputs = host.querySelectorAll<HTMLInputElement>('input');
    const setValue = (input: HTMLInputElement, value: string) => {
        const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
        act(() => {
            setter?.call(input, value);
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
    };
    setValue(inputs[0]!, 'https://example.org/catalogue');
    setValue(inputs[1]!, '<b>Summary</b>');
    submit();
    await settle();
    // Nothing was sent: the draft is validated before the request.
    expect(mockFetch).toHaveBeenCalledTimes(1);
    expect(inputs[0]!.getAttribute('aria-invalid')).toBe('true');
    expect(inputs[1]!.getAttribute('aria-invalid')).toBe('true');
    expect(inputs[0]!.getAttribute('aria-describedby')).toContain('-name-error');
    expect(inputs[1]!.getAttribute('aria-describedby')).toContain('-summary-error');
    expect(host.textContent).toContain(
        'Enter a single-line plain-text public catalogue name without links (maximum 190 bytes).',
    );
    expect(host.textContent).toContain(
        'Enter a single-line plain-text public catalogue summary without links (maximum 500 bytes).',
    );
});
