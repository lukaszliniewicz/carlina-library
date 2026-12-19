import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { createLibrarySettingsClient } from '../librarySettings';
import { captureManagementOwner } from '../../utils/managementSession';
import {
    librarySettingsFixture,
    managementRuntimeFixture,
} from '../../components/manage/test-fixtures/librarySettingsFixtures';

const originalFetch = Object.getOwnPropertyDescriptor(globalThis, 'fetch');
const originalSettings = Object.getOwnPropertyDescriptor(window, 'freeLibrarySettings');
const fetchMock = jest.fn<typeof fetch>();
const firstRequest = () => {
    const call = fetchMock.mock.calls[0];
    if (!call) throw new Error('Missing fixture request');
    return call;
};
const response = (data: unknown, status = 200): Response =>
    ({
        ok: status >= 200 && status < 300,
        status,
        json: async () => data,
        headers: new Headers(),
    }) as Response;
const deferred = <T>() => {
    let resolve!: (value: T) => void;
    const promise = new Promise<T>((next) => {
        resolve = next;
    });
    return { resolve, promise };
};
const bootstrap = () => ({
    rest_url: managementRuntimeFixture().rest_url,
    rest_nonce: managementRuntimeFixture().rest_nonce,
});
beforeEach(() => {
    window.freeLibrarySettings = managementRuntimeFixture();
    Object.defineProperty(globalThis, 'fetch', { configurable: true, value: fetchMock });
    fetchMock.mockReset().mockResolvedValue(response(librarySettingsFixture()));
});
afterEach(() => {
    if (originalFetch) Object.defineProperty(globalThis, 'fetch', originalFetch);
    else Reflect.deleteProperty(globalThis, 'fetch');
    if (originalSettings) Object.defineProperty(window, 'freeLibrarySettings', originalSettings);
    else Reflect.deleteProperty(window, 'freeLibrarySettings');
});

test('the default transport uses one captured request with explicit original credentials', async () => {
    const captured = bootstrap();
    const client = createLibrarySettingsClient(captured);
    captured.rest_nonce = 'argument-mutated-after-capture';
    await client.save({
        expected_revision: 'a'.repeat(64),
        changes: { bp_bio_field_name: 'Synthetic biography field' },
        clear_secrets: [],
    });
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(fetchMock).toHaveBeenCalledWith(`${managementRuntimeFixture().rest_url}settings`, {
        method: 'POST',
        credentials: 'same-origin',
        redirect: 'error',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-WP-Nonce': managementRuntimeFixture().rest_nonce,
        },
        body: JSON.stringify({
            expected_revision: 'a'.repeat(64),
            changes: { bp_bio_field_name: 'Synthetic biography field' },
            clear_secrets: [],
        }),
    });
});

test('plain REST routing keeps existing query fields and the captured signal', async () => {
    const captured = {
        ...bootstrap(),
        rest_url: `${window.location.origin}/index.php?rest_route=/free-library/v1/&site=7`,
    };
    window.freeLibrarySettings = { ...managementRuntimeFixture(), rest_url: captured.rest_url };
    const signal = new AbortController().signal;
    await createLibrarySettingsClient(captured).getSnapshot(signal);
    const [url, options] = firstRequest();
    const endpoint = new URL(String(url));
    expect(endpoint.searchParams.get('rest_route')).toBe('/free-library/v1/settings');
    expect(endpoint.searchParams.get('site')).toBe('7');
    expect(options?.signal).toBe(signal);
    expect(options?.body).toBeUndefined();
});

test('a screen context cannot adopt a different global principal at construction', async () => {
    const captured = bootstrap();
    const client = createLibrarySettingsClient(
        captured,
        captureManagementOwner(captured, {
            ...managementRuntimeFixture(),
            user_id: 9,
        }),
    );
    await expect(client.getSnapshot()).rejects.toThrow();
    expect(fetchMock).not.toHaveBeenCalled();
});

test.each(['principal', 'nonce', 'endpoint', 'capability'])(
    'observed %s drift permanently retires that client without a request',
    async (kind) => {
        const client = createLibrarySettingsClient(bootstrap());
        window.freeLibrarySettings = {
            ...managementRuntimeFixture(),
            ...(kind === 'principal'
                ? { user_id: 9 }
                : kind === 'nonce'
                  ? { rest_nonce: 'other' }
                  : kind === 'endpoint'
                    ? { rest_url: `${bootstrap().rest_url}other/` }
                    : { can_manage_settings: false }),
        };
        await expect(client.getSnapshot()).rejects.toThrow();
        window.freeLibrarySettings = managementRuntimeFixture();
        await expect(client.getSnapshot()).rejects.toThrow();
        expect(fetchMock).not.toHaveBeenCalled();
    },
);

test('a response cannot complete after an observed principal change', async () => {
    const pending = deferred<Response>();
    fetchMock.mockReturnValueOnce(pending.promise);
    const promise = createLibrarySettingsClient(bootstrap()).getSnapshot();
    window.freeLibrarySettings = { ...managementRuntimeFixture(), user_id: 9 };
    pending.resolve(response(librarySettingsFixture()));
    await expect(promise).rejects.toThrow();
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

test('nonce rejection neither refreshes credentials nor replays a command', async () => {
    fetchMock.mockResolvedValueOnce(
        response(
            {
                code: 'rest_cookie_invalid_nonce',
                message: 'Nonce rejected.',
                data: { status: 403 },
            },
            403,
        ),
    );
    const client = createLibrarySettingsClient(bootstrap());
    await expect(client.disconnectGoogle('drive')).rejects.toMatchObject({
        code: 'rest_cookie_invalid_nonce',
        status: 403,
    });
    expect(client.isCurrent()).toBe(false);
    await expect(client.getSnapshot()).rejects.toThrow();
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

test('transport uncertainty is reported without exposing an arbitrary provider exception or retrying', async () => {
    fetchMock.mockRejectedValueOnce(new Error('arbitrary provider detail'));
    const client = createLibrarySettingsClient(bootstrap());
    await expect(client.migrateGoogle('youtube')).rejects.toThrow(
        'The request could not be verified',
    );
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

test('native error identity remains available for validation versus unknown-completion handling', async () => {
    fetchMock.mockResolvedValueOnce(
        response(
            { code: 'settings_write_unverified', message: 'Saved state could not be verified.' },
            500,
        ),
    );
    await expect(createLibrarySettingsClient(bootstrap()).generateKey()).rejects.toMatchObject({
        code: 'settings_write_unverified',
        status: 500,
        data: { status: 500 },
    });
});

test.each(['disconnect', 'migrate'] as const)(
    'the finite %s command retains its service and requires a snapshot',
    async (action) => {
        const client = createLibrarySettingsClient(bootstrap());
        await (action === 'disconnect'
            ? client.disconnectGoogle('drive')
            : client.migrateGoogle('drive'));
        expect(firstRequest()[1]?.body).toBe(JSON.stringify({ service: 'drive', action }));
        fetchMock.mockResolvedValueOnce(response({ success: true }));
        await expect(client.disconnectGoogle('drive')).rejects.toThrow();
    },
);

test('connect and generation admit only their operation-specific responses', async () => {
    const client = createLibrarySettingsClient(bootstrap());
    fetchMock.mockResolvedValueOnce(
        response({
            authorization_url: 'https://accounts.google.com/o/oauth2/v2/auth?state=opaque',
        }),
    );
    expect(await client.connectGoogle('youtube')).toContain('accounts.google.com/o/oauth2/v2/auth');
    expect(firstRequest()[1]?.body).toBe(JSON.stringify({ service: 'youtube', action: 'connect' }));
    const missingKey = librarySettingsFixture();
    missingKey.secrets.encryption_key = false;
    fetchMock.mockResolvedValueOnce(response(missingKey));
    await expect(client.generateKey()).rejects.toThrow();
});
