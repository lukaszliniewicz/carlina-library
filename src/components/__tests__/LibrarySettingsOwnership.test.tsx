import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { TextEncoder } from 'node:util';
import { MemoryRouter } from 'react-router-dom';
import LibrarySettings from '../manage/LibrarySettings';
import {
    librarySettingsFixture as snapshot,
    managementRuntimeFixture,
} from '../manage/test-fixtures/librarySettingsFixtures';

const mockSettings = managementRuntimeFixture();
interface Reply {
    status: number;
    data: unknown;
}
const mockReply = jest.fn<(path: string, method: string, data: unknown) => Promise<Reply>>();
const mockConfirm = jest.fn<(request: unknown) => Promise<boolean>>();
const mockNotify = jest.fn();
const dirty = jest.fn<(value: boolean) => void>();
const mockChangeSettings = jest.fn();
jest.mock('../../contexts/SettingsContext', () => ({
    useSettings: () => mockSettings,
    useChangeSettings: () => mockChangeSettings,
}));
jest.mock('../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ confirm: mockConfirm, notify: mockNotify }),
}));
jest.mock('../../utils/libraryRestTransport', () => ({
    libraryRestTransport: async (options: { path: string; method: string; data?: unknown }) => {
        const reply = await mockReply(options.path, options.method, options.data);
        return {
            ok: reply.status >= 200 && reply.status < 300,
            status: reply.status,
            data: reply.data,
            headers: { get: () => null },
        };
    },
}));

const deferred = <T,>() => {
    let resolve!: (value: T) => void;
    const promise = new Promise<T>((next) => {
        resolve = next;
    });
    return { promise, resolve };
};
const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const originalAct = controls.IS_REACT_ACT_ENVIRONMENT;
const originalSettings = Object.getOwnPropertyDescriptor(window, 'freeLibrarySettings');
const originalEncoder = Object.getOwnPropertyDescriptor(globalThis, 'TextEncoder');
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;
beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    Object.assign(mockSettings, managementRuntimeFixture());
    Object.defineProperty(globalThis, 'TextEncoder', { configurable: true, value: TextEncoder });
    window.freeLibrarySettings = mockSettings;
    mockReply.mockReset().mockResolvedValue({ status: 200, data: snapshot() });
    mockConfirm.mockReset().mockResolvedValue(true);
    mockNotify.mockReset();
    dirty.mockReset();
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    jest.useRealTimers();
    if (originalEncoder) Object.defineProperty(globalThis, 'TextEncoder', originalEncoder);
    else Reflect.deleteProperty(globalThis, 'TextEncoder');
    if (originalSettings) Object.defineProperty(window, 'freeLibrarySettings', originalSettings);
    else Reflect.deleteProperty(window, 'freeLibrarySettings');
    if (originalAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = originalAct;
});
const mount = (section = 'general') =>
    act(async () =>
        root.render(
            <MemoryRouter>
                <LibrarySettings
                    section={section}
                    onDirtyChange={dirty}
                    onSection={() => undefined}
                />
            </MemoryRouter>,
        ),
    );
const click = (label: string) => {
    const button = Array.from(host.querySelectorAll('button')).find(
        (node) => node.textContent === label,
    );
    if (!button) throw new Error(`Missing fixture button ${label}`);
    return act(async () => button.click());
};
const input = (key: string, value: string) => {
    const element = host.querySelector<HTMLInputElement>(`input[id$="-${key}"]`);
    if (!element) throw new Error(`Missing fixture input ${key}`);
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
    act(() => {
        setter?.call(element, value);
        element.dispatchEvent(new Event('input', { bubbles: true }));
    });
};
const submit = () =>
    act(async () => {
        host.querySelector('form')?.dispatchEvent(
            new Event('submit', { bubbles: true, cancelable: true }),
        );
    });
const writes = () =>
    mockReply.mock.calls.filter(([path, method]) => path === 'settings' && method === 'POST');

test('clearing a numeric setting shows a field message instead of submitting null', async () => {
    await mount();
    await mount('google');
    input('direct_upload_threshold', '');
    await submit();
    expect(writes()).toHaveLength(0);
    expect(host.textContent).toContain('Enter a number for this setting.');
    expect(
        host
            .querySelector<HTMLInputElement>('input[id$="-direct_upload_threshold"]')
            ?.getAttribute('aria-invalid'),
    ).toBe('true');
});

test('long lists, ratings and recommendations are chosen here, and the page learns what was stored', async () => {
    await mount();
    const box = (key: string) => {
        const found = host.querySelector<HTMLInputElement>(`input[id$="-${key}"]`);
        if (!found) throw new Error(`Missing fixture checkbox ${key}`);
        return found;
    };
    expect(mockChangeSettings).toHaveBeenLastCalledWith(
        expect.objectContaining({ personal_ratings: false }),
    );
    expect(box('personal-ratings').checked).toBe(false);
    expect(box('recommendations-used').checked).toBe(true);
    expect(host.querySelector('input[id$="-recommendation-label"]')).not.toBeNull();
    const paging = host.querySelector<HTMLSelectElement>('select[id$="-catalogue_paging"]');
    if (!paging) throw new Error('Missing choice for long lists');
    act(() => {
        paging.value = 'scroll';
        paging.dispatchEvent(new Event('change', { bubbles: true }));
    });
    act(() => box('personal-ratings').click());
    act(() => box('recommendations-used').click());
    // What belongs to recommendations is of no use without them.
    expect(host.querySelector('input[id$="-recommendation-label"]')).toBeNull();
    const stored = snapshot();
    stored.revision = 'b'.repeat(64);
    stored.values.personal_ratings = 'on';
    stored.values.catalogue_paging = 'scroll';
    stored.values.recommendation_settings.used = false;
    mockReply.mockResolvedValueOnce({ status: 200, data: stored });
    await submit();
    expect(writes()).toHaveLength(1);
    expect(writes()[0]?.[2]).toMatchObject({
        changes: {
            catalogue_paging: 'scroll',
            personal_ratings: 'on',
            recommendation_settings: { used: false, label: 'Editorial selection' },
        },
    });
    expect(mockChangeSettings).toHaveBeenLastCalledWith(
        expect.objectContaining({
            catalogue_paging: 'scroll',
            personal_ratings: true,
            recommendation_settings: expect.objectContaining({ used: false }),
        }),
    );
});

test('books of their own are offered where the site can have them, and switched by name', async () => {
    const box = () => host.querySelector<HTMLInputElement>('input[id$="-own-works"]');
    await mount();
    expect(box()).toBeNull();
    act(() => root.unmount());
    root = createRoot(host);
    const stored = snapshot();
    Object.assign(stored.values, { own_works: 'off' });
    mockReply.mockResolvedValue({ status: 200, data: stored });
    await mount();
    expect(box()?.checked).toBe(false);
    act(() => box()?.click());
    const saved = { ...stored, revision: 'c'.repeat(64) };
    saved.values = { ...stored.values, own_works: 'on' } as typeof stored.values;
    mockReply.mockResolvedValueOnce({ status: 200, data: saved });
    await submit();
    expect(writes()[0]?.[2]).toMatchObject({ changes: { own_works: 'on' } });
    expect(box()?.checked).toBe(true);
    expect(mockChangeSettings).toHaveBeenLastCalledWith(
        expect.objectContaining({ own_works: true }),
    );
});

test('a stored enabled encryption toggle stays operable without a key', async () => {
    const stored = snapshot();
    stored.values.encryption_enable = true;
    stored.secrets.encryption_key = false;
    mockReply.mockResolvedValueOnce({ status: 200, data: stored });
    await mount();
    await mount('encryption');
    const toggle = host.querySelector<HTMLInputElement>('input[id$="-encryption_enable"]');
    expect(toggle?.checked).toBe(true);
    expect(toggle?.disabled).toBe(false);
});

test('a pending key reveal cannot disclose into another principal', async () => {
    await mount();
    await mount('encryption');
    const pending = deferred<Reply>();
    mockReply.mockImplementation(async (path) =>
        path === 'settings/encryption-key' ? pending.promise : { status: 200, data: snapshot() },
    );
    await click('Show key for backup');
    window.freeLibrarySettings = { ...mockSettings, user_id: 9 };
    await act(async () => pending.resolve({ status: 200, data: { key: 'T'.repeat(32) } }));
    expect(host.querySelector('input[id$="-revealed-key"]')).toBeNull();
});

test('a credential confirmation cannot dispatch after the principal changes', async () => {
    await mount();
    await mount('google');
    input('google_oauth_client_id', 'synthetic-replacement-client');
    const pending = deferred<boolean>();
    mockConfirm.mockReturnValueOnce(pending.promise);
    act(() => {
        host.querySelector('form')?.dispatchEvent(
            new Event('submit', { bubbles: true, cancelable: true }),
        );
    });
    expect(mockConfirm).toHaveBeenCalledTimes(1);
    window.freeLibrarySettings = { ...mockSettings, user_id: 9 };
    await act(async () => pending.resolve(true));
    expect(
        mockReply.mock.calls.filter(([path, method]) => path === 'settings' && method === 'POST')
            .length,
    ).toBe(0);
    expect(mockNotify).not.toHaveBeenCalled();
});

test.each(['nonce', 'endpoint', 'capability', 'logout'])(
    'a pending credential confirmation cannot transfer after %s drift',
    async (kind) => {
        await mount();
        await mount('google');
        input('google_oauth_client_id', 'synthetic-replacement-client');
        const pending = deferred<boolean>();
        mockConfirm.mockReturnValueOnce(pending.promise);
        await submit();
        window.freeLibrarySettings = {
            ...mockSettings,
            ...(kind === 'nonce'
                ? { rest_nonce: 'synthetic-replacement-nonce' }
                : kind === 'endpoint'
                  ? { rest_url: `${mockSettings.rest_url}other/` }
                  : kind === 'capability'
                    ? { can_manage_settings: false }
                    : { is_logged_in: false, user_id: 0 }),
        };
        await act(async () => pending.resolve(true));
        expect(writes()).toHaveLength(0);
        expect(mockNotify).not.toHaveBeenCalled();
    },
);

test('one synchronous reservation covers duplicate submissions and the pending confirmation', async () => {
    await mount();
    await mount('google');
    input('google_oauth_client_id', 'synthetic-replacement-client');
    const pending = deferred<boolean>();
    mockConfirm.mockReturnValueOnce(pending.promise);
    await submit();
    await submit();
    expect(mockConfirm).toHaveBeenCalledTimes(1);
    await act(async () => pending.resolve(false));
    expect(writes()).toHaveLength(0);
    expect(
        host.querySelector<HTMLInputElement>('input[id$="-google_oauth_client_id"]')?.value,
    ).toBe('synthetic-replacement-client');
});

test('the retired Items per page setting is no longer offered', async () => {
    await mount();
    expect(host.textContent).not.toContain('Items per page');
    expect(host.querySelector('input[id$="-items_per_page"]')).toBeNull();
});

test('a current save sends only changes and its original revision before accepting a redacted snapshot', async () => {
    await mount();
    input('bp_bio_field_name', '17');
    const saved = snapshot();
    saved.revision = 'b'.repeat(64);
    saved.values.bp_bio_field_name = '17';
    mockReply.mockResolvedValueOnce({ status: 200, data: saved });
    await submit();
    expect(writes()).toEqual([
        [
            'settings',
            'POST',
            {
                expected_revision: 'a'.repeat(64),
                changes: { bp_bio_field_name: '17' },
                clear_secrets: [],
            },
        ],
    ]);
    expect(mockNotify).toHaveBeenCalledTimes(1);
    expect(dirty).toHaveBeenLastCalledWith(false);
});

test.each(['lost acknowledgement', 'malformed success'])(
    '%s preserves the draft and blocks another write until explicit review',
    async (kind) => {
        await mount();
        input('bp_bio_field_name', '17');
        mockReply.mockResolvedValueOnce(
            kind === 'lost acknowledgement'
                ? {
                      status: 500,
                      data: {
                          code: 'settings_write_unverified',
                          message: 'Saved state could not be verified.',
                      },
                  }
                : { status: 200, data: { success: true } },
        );
        await submit();
        expect(host.querySelector<HTMLInputElement>('input[id$="-bp_bio_field_name"]')?.value).toBe(
            '17',
        );
        expect(host.querySelector('[role="alert"]')).not.toBeNull();
        await submit();
        expect(writes()).toHaveLength(1);
        expect(mockNotify).not.toHaveBeenCalled();
        await click('Reload settings');
        expect(mockConfirm).toHaveBeenCalledTimes(1);
        expect(host.querySelector<HTMLInputElement>('input[id$="-bp_bio_field_name"]')?.value).toBe(
            '',
        );
        expect(writes()).toHaveLength(1);
    },
);

test('a native prevalidation rejection keeps the editable draft without claiming a write', async () => {
    await mount();
    input('bp_bio_field_name', '17');
    mockReply.mockResolvedValueOnce({
        status: 400,
        data: { code: 'invalid_settings_field', message: 'Review the field.' },
    });
    await submit();
    expect(host.querySelector<HTMLInputElement>('input[id$="-bp_bio_field_name"]')?.value).toBe(
        '17',
    );
    const save = Array.from(host.querySelectorAll('button')).find(
        (button) => button.textContent === 'Save settings',
    );
    expect(save?.disabled).toBe(false);
    expect(mockNotify).not.toHaveBeenCalled();
});

test('a delayed save cannot announce completion into another principal', async () => {
    await mount();
    input('bp_bio_field_name', '17');
    const pending = deferred<Reply>();
    mockReply.mockReturnValueOnce(pending.promise);
    await submit();
    window.freeLibrarySettings = { ...mockSettings, user_id: 9 };
    await act(async () => pending.resolve({ status: 200, data: snapshot() }));
    expect(writes()).toHaveLength(1);
    expect(mockNotify).not.toHaveBeenCalled();
    expect(host.querySelector('form')).toBeNull();
});

test('a malformed initial read exposes no settings form and can be retried explicitly', async () => {
    mockReply.mockResolvedValueOnce({ status: 200, data: { values: {} } });
    await mount();
    expect(host.querySelector('form')).toBeNull();
    await click('Retry');
    expect(host.querySelector('form')).not.toBeNull();
    expect(writes()).toHaveLength(0);
});

test('a byte-valid Unicode backup key is displayed exactly and expires after one minute', async () => {
    jest.useFakeTimers();
    await mount();
    await mount('encryption');
    const key = 'é'.repeat(16);
    mockReply.mockResolvedValueOnce({ status: 200, data: { key } });
    await click('Show key for backup');
    expect(host.querySelector<HTMLInputElement>('input[id$="-revealed-key"]')?.value).toBe(key);
    act(() => jest.advanceTimersByTime(60000));
    expect(host.querySelector('input[id$="-revealed-key"]')).toBeNull();
});

test('a pending key confirmation cannot dispatch after its screen unmounts', async () => {
    await mount();
    await mount('encryption');
    const pending = deferred<boolean>();
    mockConfirm.mockReturnValueOnce(pending.promise);
    await click('Show key for backup');
    act(() => root.unmount());
    root = createRoot(host);
    await act(async () => pending.resolve(true));
    expect(
        mockReply.mock.calls.filter(([path]) => path === 'settings/encryption-key'),
    ).toHaveLength(0);
    expect(mockNotify).not.toHaveBeenCalled();
});

test('a delayed Google connect response cannot navigate another principal', async () => {
    await mount();
    await mount('google');
    const pending = deferred<Reply>();
    mockReply.mockReturnValueOnce(pending.promise);
    const navigationError = jest.spyOn(console, 'error').mockImplementation(() => undefined);
    try {
        await click('Reconnect');
        window.freeLibrarySettings = { ...mockSettings, user_id: 9 };
        await act(async () =>
            pending.resolve({
                status: 200,
                data: {
                    authorization_url: 'https://accounts.google.com/o/oauth2/v2/auth?state=opaque',
                },
            }),
        );
        // JSDOM reports an attempted location.assign as an unsupported-navigation error.
        expect(navigationError).not.toHaveBeenCalled();
        expect(mockNotify).not.toHaveBeenCalled();
        expect(host.querySelector('form')).toBeNull();
    } finally {
        navigationError.mockRestore();
    }
});

test('unmounting settings clears the management dirty flag', async () => {
    await mount();
    input('bp_bio_field_name', '17');
    expect(dirty).toHaveBeenLastCalledWith(true);
    act(() => root.unmount());
    root = createRoot(host);
    expect(dirty).toHaveBeenLastCalledWith(false);
});

test('a displayed key is removed when the current context renders another principal', async () => {
    await mount();
    await mount('encryption');
    mockReply.mockResolvedValueOnce({ status: 200, data: { key: 'T'.repeat(32) } });
    await click('Show key for backup');
    expect(host.querySelector('input[id$="-revealed-key"]')).not.toBeNull();
    mockSettings.user_id = 9;
    await mount();
    expect(host.querySelector('input[id$="-revealed-key"]')).toBeNull();
    expect(host.querySelector('form')).toBeNull();
});
