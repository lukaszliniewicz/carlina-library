import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import { libraryRestTransport } from '../../../utils/libraryRestTransport';
import UserAutocomplete from '../UserAutocomplete';
import type { NetworkUserResult } from '../../../utils/networkUserResults';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing UserAutocomplete fixture value.');
    return value;
}

const restUrl = `${window.location.origin}/wp-json/free-library/v1/`;
const mockSettings = {
    is_logged_in: true,
    user_id: 17,
    rest_nonce: 'user-picker-session',
    rest_url: restUrl,
};
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const requestMock =
    jest.fn<(options: Parameters<typeof libraryRestTransport>[0]) => Promise<unknown>>();
const transportMock = jest.mocked(libraryRestTransport);
const httpReply = (data: unknown, status = 200) => ({
    ok: status >= 200 && status < 300,
    status,
    data,
    headers: { get: () => null },
});
const mockTransport = async (options: Parameters<typeof libraryRestTransport>[0]) => {
    try {
        return httpReply(await requestMock(options));
    } catch (error: unknown) {
        if (
            typeof error === 'object' &&
            error !== null &&
            'data' in error &&
            typeof error.data === 'object' &&
            error.data !== null &&
            'status' in error.data &&
            typeof error.data.status === 'number'
        )
            return httpReply(error, error.data.status);
        throw error;
    }
};
const selected = jest.fn<(value: NetworkUserResult) => void>();
const submitted = jest.fn<(event: React.FormEvent) => void>();
const originalSettings = window.freeLibrarySettings;
let root: Root;
let mount: HTMLDivElement;
let mounted: boolean;
const row = (name = 'Linked user', id: number | string = '12') => ({
    id,
    label: name,
    value: name,
    avatar: null,
});
const render = async (onSelect = selected) =>
    act(async () =>
        root.render(
            <form onSubmit={submitted}>
                <UserAutocomplete onSelect={onSelect} />
            </form>,
        ),
    );
const fill = async (value: string) =>
    act(async () => {
        const input = mount.querySelector('input')!;
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input,
            value,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
const advance = async () =>
    act(async () => {
        jest.advanceTimersByTime(300);
    });
const button = (label: string) => {
    const result = Array.from(mount.querySelectorAll('button')).find(
        (node) => node.textContent?.trim() === label,
    );
    if (!result) throw new Error(`Missing button ${label}`);
    return result;
};
const deferred = () => {
    let resolve!: (value: unknown) => void;
    const promise = new Promise<unknown>((yes) => {
        resolve = yes;
    });
    return { promise, resolve };
};
beforeEach(() => {
    jest.useFakeTimers();
    jest.clearAllMocks();
    Object.assign(mockSettings, {
        is_logged_in: true,
        user_id: 17,
        rest_nonce: 'user-picker-session',
        rest_url: restUrl,
    });
    window.freeLibrarySettings = { ...originalSettings, ...mockSettings } as NonNullable<
        typeof originalSettings
    >;
    requestMock.mockReset().mockResolvedValue([row()]);
    transportMock.mockReset().mockImplementation(mockTransport);
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
    mounted = true;
});
afterEach(() => {
    if (mounted) act(() => root.unmount());
    mount.remove();
    window.freeLibrarySettings = originalSettings;
    jest.clearAllTimers();
    jest.useRealTimers();
});

describe('linked-user read and selection ownership', () => {
    it('retires a nonce-refused context across query changes and admits a fresh authenticated context', async () => {
        requestMock.mockRejectedValueOnce({
            code: 'rest_cookie_invalid_nonce',
            data: { status: 403 },
        });
        await render();
        await fill('Linked');
        await advance();
        expect(mount.textContent).toContain('Your session could not be verified.');
        expect(mount.textContent).not.toContain('Retry user search');
        expect(mount.querySelector('input')?.disabled).toBe(true);
        await fill('Another');
        await advance();
        expect(requestMock).toHaveBeenCalledTimes(1);
        mockSettings.rest_nonce = 'fresh-user-picker-session';
        window.freeLibrarySettings = { ...window.freeLibrarySettings!, ...mockSettings };
        await render();
        await advance();
        expect(requestMock).toHaveBeenCalledTimes(2);
        expect(mount.querySelector('input')?.disabled).toBe(false);
        expect(mount.textContent).toContain('Linked user');
    });

    it('does not select delivered results after endpoint drift', async () => {
        await render();
        await fill('Linked');
        await advance();
        window.freeLibrarySettings = {
            ...window.freeLibrarySettings!,
            rest_url: `${window.location.origin}/another/wp-json/free-library/v1/`,
        };
        await act(async () => button('Linked user').click());
        expect(selected).not.toHaveBeenCalled();
        expect(mount.querySelector('ul')).toBeNull();
    });

    it('aborts pending work when the contextual endpoint changes', async () => {
        const pending = deferred();
        requestMock.mockReturnValueOnce(pending.promise);
        await render();
        await fill('Linked');
        await advance();
        const old = required(requestMock.mock.calls[0])[0];
        mockSettings.rest_url = `${window.location.origin}/another/wp-json/free-library/v1/`;
        window.freeLibrarySettings = { ...window.freeLibrarySettings!, ...mockSettings };
        await render();
        expect(old.signal?.aborted).toBe(true);
        await act(async () => pending.resolve([row('Old endpoint')]));
        expect(mount.textContent).not.toContain('Old endpoint');
    });

    it('debounces requests and preserves the existing three-character threshold', async () => {
        await render();
        await fill('Li');
        await advance();
        expect(requestMock).not.toHaveBeenCalled();
        expect(mount.textContent).not.toContain('No users found.');
        await fill('Linked & 李');
        await advance();
        expect(required(requestMock.mock.calls[0])[0]).toMatchObject({
            restUrl,
            path: 'searches/users?term=Linked%20%26%20%E6%9D%8E',
            headers: { 'X-WP-Nonce': mockSettings.rest_nonce },
        });
        await act(async () => {
            button('Linked user').click();
            button('Linked user').click();
        });
        expect(selected).toHaveBeenCalledTimes(1);
        expect(selected).toHaveBeenCalledWith({ id: 12, name: 'Linked user', avatar: '' });
        expect(submitted).not.toHaveBeenCalled();
    });
    it('hides old results immediately and aborts pending work before the replacement debounce settles', async () => {
        await render();
        await fill('First');
        await advance();
        expect(mount.textContent).toContain('Linked user');
        const pending = deferred();
        requestMock.mockReturnValueOnce(pending.promise);
        await fill('Second');
        expect(mount.textContent).not.toContain('Linked user');
        await advance();
        const old = required(requestMock.mock.calls[1])[0];
        await fill('Third');
        expect(old.signal?.aborted).toBe(true);
        await act(async () => pending.resolve([row('Stale user')]));
        expect(mount.textContent).not.toContain('Stale user');
        await advance();
        expect(mount.textContent).toContain('Linked user');
    });
    it.each(['failed', 'partial', 'unsafe', 'duplicate'])(
        'distinguishes a %s read from absence and offers an explicit retry',
        async (fault) => {
            if (fault === 'failed')
                requestMock.mockRejectedValueOnce(new Error('private backend detail'));
            else
                requestMock.mockResolvedValueOnce(
                    fault === 'partial'
                        ? [{ id: 12 }]
                        : fault === 'unsafe'
                          ? [{ ...row(), avatar: 'javascript:bad' }]
                          : [row(), row('Another')],
                );
            await render();
            await fill('Linked');
            await advance();
            expect(mount.querySelector('[role="alert"]')?.textContent).toBe(
                'Users could not be loaded. Please try again.',
            );
            expect(mount.textContent).not.toContain('private backend');
            expect(mount.textContent).not.toContain('No users found.');
            requestMock.mockResolvedValueOnce([]);
            await act(async () => button('Retry user search').click());
            await advance();
            expect(mount.textContent).toContain('No users found.');
            expect(selected).not.toHaveBeenCalled();
        },
    );
    it('does not select delivered results after the bootstrap session drifts', async () => {
        await render();
        await fill('Linked');
        await advance();
        window.freeLibrarySettings = { ...window.freeLibrarySettings!, rest_nonce: 'different' };
        await act(async () => button('Linked user').click());
        expect(selected).not.toHaveBeenCalled();
        expect(mount.querySelector('[role="alert"]')).not.toBeNull();
        expect(mount.querySelector('ul')).toBeNull();
    });
    it('settles an in-flight read with a fixed error after window-only session drift', async () => {
        const pending = deferred();
        requestMock.mockReturnValueOnce(pending.promise);
        await render();
        await fill('Linked');
        await advance();
        window.freeLibrarySettings = { ...window.freeLibrarySettings!, user_id: 99 };
        await act(async () => pending.resolve([row()]));
        expect(mount.textContent).toContain('Your session could not be verified.');
        expect(mount.textContent).not.toContain('Searching users...');
    });
    it('aborts old-principal work and never renders it in the new principal context', async () => {
        const pending = deferred();
        requestMock.mockReturnValueOnce(pending.promise);
        await render();
        await fill('Linked');
        await advance();
        const old = required(requestMock.mock.calls[0])[0];
        mockSettings.user_id = 18;
        window.freeLibrarySettings = { ...window.freeLibrarySettings!, ...mockSettings };
        await render();
        expect(old.signal?.aborted).toBe(true);
        await act(async () => pending.resolve([row('Old principal')]));
        expect(mount.textContent).not.toContain('Old principal');
        await advance();
        expect(requestMock).toHaveBeenCalledTimes(2);
    });
    it('cancels reads on unmount and uses the latest selection callback within one lifetime', async () => {
        await render();
        await fill('Linked');
        await advance();
        const fresh = jest.fn<(value: NetworkUserResult) => void>();
        await render(fresh);
        await act(async () => button('Linked user').click());
        expect(selected).not.toHaveBeenCalled();
        expect(fresh).toHaveBeenCalledTimes(1);
        const pending = deferred();
        requestMock.mockReturnValueOnce(pending.promise);
        await fill('Another');
        await advance();
        const request = required(requestMock.mock.calls[1])[0];
        act(() => root.unmount());
        mounted = false;
        expect(request.signal?.aborted).toBe(true);
        await act(async () => pending.resolve([row('Late user')]));
        expect(fresh).toHaveBeenCalledTimes(1);
    });
});
