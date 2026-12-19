import { act, type AnchorHTMLAttributes, type ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import { NotificationsProvider } from '../../contexts/NotificationsContext';
import ItemCardActions from '../ItemCardActions';
import type { LibraryItem } from '../../types';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing itemDeletionActions fixture value.');
    return value;
}

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
let mockSettings = { user_id: 7, is_logged_in: true, rest_nonce: 'synthetic-nonce' };
const mockNotify = jest.fn();
const mockConfirm = jest.fn<() => Promise<boolean>>();
const mockNavigate = jest.fn();
let mockRealNotifications = false;
const originalResizeObserver = Object.getOwnPropertyDescriptor(globalThis, 'ResizeObserver');
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../contexts/NotificationsContext', () => {
    const actual = jest.requireActual<typeof import('../../contexts/NotificationsContext')>(
        '../../contexts/NotificationsContext',
    );
    return {
        ...actual,
        useNotifications: () => {
            const notifications = actual.useNotifications();
            return mockRealNotifications
                ? notifications
                : { notify: mockNotify, confirm: mockConfirm };
        },
    };
});
jest.mock('../../hooks/useShareToken', () => ({
    __esModule: true,
    default: () => '',
    withShareTokenFragment: (path: string) => path,
}));
jest.mock('react-router-dom', () => ({
    Link: ({
        to,
        children,
        ...props
    }: { to: string; children?: ReactNode } & AnchorHTMLAttributes<HTMLAnchorElement>) => (
        <a href={to} {...props}>
            {children}
        </a>
    ),
    useNavigate: () => mockNavigate,
    useLocation: () => ({ pathname: '/', search: '', state: null }),
}));
jest.mock('../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../modals/ShareModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../reader/ReaderFormatChooser', () => ({ __esModule: true, default: () => null }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
const mounted: Array<{ root: ReturnType<typeof createRoot>; host: HTMLElement }> = [];
const fixture = (id = 31): LibraryItem => ({
    id,
    title: `Catalogue book ${id}`,
    slug: `book-${id}`,
    description: '',
    thumbnail_url: '',
    cover_url: '',
    is_recommendation: false,
    media_type: 'document',
    permalink: `https://library.example/library/item/book-${id}/`,
    visibility: 'public',
    access_level: 'public',
    capabilities: { read_content: false, edit: false, delete: true, share: false },
});
const mount = (
    id = 31,
    onDelete: (() => void) | null = jest.fn(),
    compact = false,
    realDialog = false,
) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    mounted.push({ root, host });
    const initialOnDelete = onDelete ?? undefined;
    const render = (
        itemId = id,
        afterDelete = initialOnDelete,
        overrides: Record<string, unknown> = {},
    ) => {
        const actions = (
            <ItemCardActions
                item={{ ...fixture(itemId), ...overrides }}
                onDelete={afterDelete}
                compact={compact}
            />
        );
        act(() =>
            root.render(
                realDialog ? <NotificationsProvider>{actions}</NotificationsProvider> : actions,
            ),
        );
    };
    render();
    const unmount = () => {
        act(() => root.unmount());
        host.remove();
        mounted.splice(
            mounted.findIndex((view) => view.root === root),
            1,
        );
    };
    return { host, render, onDelete: initialOnDelete, unmount };
};
const deleteButton = (host: HTMLElement) =>
    host.querySelector<HTMLButtonElement>('button[title="Delete"]');
const clickDelete = (host: HTMLElement) => {
    const button = deleteButton(host);
    expect(button).not.toBeNull();
    act(() => button?.click());
};
const flush = async () =>
    act(async () => {
        for (let turn = 0; turn < 12; turn++) await Promise.resolve();
    });

beforeEach(() => {
    mockSettings = { user_id: 7, is_logged_in: true, rest_nonce: 'synthetic-nonce' };
    fetchMock.mockReset();
    mockNotify.mockClear();
    mockNavigate.mockClear();
    mockConfirm.mockReset().mockResolvedValue(true);
    mockRealNotifications = false;
    Object.defineProperty(globalThis, 'ResizeObserver', {
        configurable: true,
        value: class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    });
});
afterEach(() => {
    for (const { root, host } of mounted.splice(0)) {
        act(() => root.unmount());
        host.remove();
    }
    if (originalResizeObserver)
        Object.defineProperty(globalThis, 'ResizeObserver', originalResizeObserver);
    else Reflect.deleteProperty(globalThis, 'ResizeObserver');
});

test.each<[string, Record<string, unknown>]>([
    ['alias-only', { capabilities: undefined, can_delete: true }],
    ['administrator fallback', { capabilities: undefined }],
    ['truthy string', { capabilities: { edit: false, delete: 'false', share: false } }],
    ['partial malformed set', { capabilities: { edit: 'unknown', delete: true, share: false } }],
])('native management admission refuses %s without reserving a command', (_name, overrides) => {
    Object.assign(mockSettings, { is_editor_or_admin: true });
    const view = mount();
    view.render(31, view.onDelete, overrides);
    expect(deleteButton(view.host)).toBeNull();
    expect(mockConfirm).not.toHaveBeenCalled();
    expect(fetchMock).not.toHaveBeenCalled();
});

test('a delayed deletion confirmation cannot authorize a replacement item', async () => {
    let confirm!: (value: boolean) => void;
    mockConfirm.mockImplementation(
        () =>
            new Promise((resolve) => {
                confirm = resolve;
            }),
    );
    fetchMock.mockResolvedValue({ id: 31 });
    const view = mount();
    clickDelete(view.host);
    view.render(32);
    act(() => confirm(true));
    await flush();
    expect(fetchMock).not.toHaveBeenCalled();
    expect(view.onDelete).not.toHaveBeenCalled();
    expect(mockNavigate).not.toHaveBeenCalled();
});

test('deletion reserves confirmation synchronously', async () => {
    const confirmations: Array<(value: boolean) => void> = [];
    mockConfirm.mockImplementation(
        () =>
            new Promise((resolve) => {
                confirmations.push(resolve);
            }),
    );
    const view = mount();
    const button = deleteButton(view.host);
    act(() => {
        button?.click();
        button?.click();
    });
    const count = mockConfirm.mock.calls.length;
    act(() => confirmations.forEach((resolve) => resolve(false)));
    await flush();
    expect(count).toBe(1);
    expect(fetchMock).not.toHaveBeenCalled();
});

test('canceling the actual deletion dialog restores focus to its opener', async () => {
    mockRealNotifications = true;
    const view = mount(31, jest.fn(), false, true);
    const opener = deleteButton(view.host);
    opener?.focus();
    clickDelete(view.host);
    expect(opener?.disabled).toBe(false);
    expect(opener?.getAttribute('aria-disabled')).toBe('true');
    const shadow = document.querySelector<HTMLElement>(
        '[data-free-library-notifications="true"]',
    )?.shadowRoot;
    expect(shadow).not.toBeNull();
    const cancel = Array.from(
        shadow?.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button') ?? [],
    ).find((button) => button.textContent?.trim() === 'Cancel');
    expect(cancel).toBeDefined();
    act(() => cancel?.click());
    await flush();
    expect(opener?.ownerDocument.activeElement).toBe(opener);
    expect(deleteButton(view.host)?.disabled).toBe(false);
    expect(fetchMock).not.toHaveBeenCalled();
});

test('a resolved deletion response must echo the requested item identity', async () => {
    fetchMock.mockResolvedValue({ id: 999 });
    const view = mount();
    clickDelete(view.host);
    await flush();
    expect(view.onDelete).not.toHaveBeenCalled();
    expect(mockNotify).toHaveBeenCalledWith(
        'Could not verify deletion. Refresh this page before trying again.',
        'error',
    );
});

test('an exact committed-deletion error completes the view and reports the unfinished follow-up', async () => {
    fetchMock.mockRejectedValue({
        code: 'item_activity_cleanup_failed',
        message: 'Private provider diagnostic',
        data: { status: 500, item_id: 31, catalogue_deleted: true, activity_item_ids: [31] },
    });
    const view = mount();
    clickDelete(view.host);
    await flush();
    expect(view.onDelete).toHaveBeenCalledTimes(1);
    expect(mockNotify).toHaveBeenCalledWith(
        'The item was deleted, but follow-up work could not be verified.',
        'error',
    );
});

test('a healthy deletion checks its identity before completing the card', async () => {
    let settle!: (value: unknown) => void;
    fetchMock.mockImplementation(
        () =>
            new Promise((resolve) => {
                settle = resolve;
            }),
    );
    const view = mount();
    clickDelete(view.host);
    await flush();
    expect(view.onDelete).not.toHaveBeenCalled();
    expect(fetchMock).toHaveBeenCalledWith(
        expect.objectContaining({
            path: 'items/31',
            method: 'DELETE',
            data: { force: true },
            signal: expect.any(AbortSignal),
        }),
    );
    act(() => settle({ id: 31, message: 'A translated message is not a contract key.' }));
    await flush();
    expect(view.onDelete).toHaveBeenCalledTimes(1);
    expect(mockNotify).not.toHaveBeenCalled();
    expect(mockNavigate).not.toHaveBeenCalled();
});

test.each([true, '31', '1e0', 0, -1, 1.5, Number.NaN])(
    'an invalid native item identity cannot start deletion (%s)',
    async (id) => {
        const view = mount();
        view.render(31, view.onDelete, { id: id as unknown as number });
        expect(deleteButton(view.host)).toBeNull();
        expect(view.host.textContent).toContain('Some item actions are unavailable.');
        act(() => deleteButton(view.host)?.click());
        await flush();
        expect(mockConfirm).not.toHaveBeenCalled();
        expect(fetchMock).not.toHaveBeenCalled();
    },
);

test.each([false, undefined, 'yes'])(
    'only exact confirmation true starts deletion (%s)',
    async (answer) => {
        mockConfirm.mockResolvedValue(answer as boolean);
        const view = mount();
        clickDelete(view.host);
        await flush();
        expect(fetchMock).not.toHaveBeenCalled();
        expect(deleteButton(view.host)?.disabled).toBe(false);
    },
);

test.each(['principal', 'credentials', 'logout', 'permission', 'title'])(
    'confirmation expires after a %s change',
    async (change) => {
        let confirm!: (value: boolean) => void;
        mockConfirm.mockImplementation(
            () =>
                new Promise((resolve) => {
                    confirm = resolve;
                }),
        );
        const view = mount();
        clickDelete(view.host);
        if (change === 'principal') mockSettings = { ...mockSettings, user_id: 8 };
        if (change === 'credentials')
            mockSettings = { ...mockSettings, rest_nonce: 'replacement-nonce' };
        if (change === 'logout') mockSettings = { ...mockSettings, is_logged_in: false };
        view.render(
            31,
            view.onDelete,
            change === 'permission'
                ? {
                      capabilities: {
                          read_content: false,
                          edit: false,
                          delete: false,
                          share: false,
                      },
                  }
                : change === 'title'
                  ? { title: 'New title' }
                  : {},
        );
        act(() => confirm(true));
        await flush();
        expect(fetchMock).not.toHaveBeenCalled();
        expect(view.onDelete).not.toHaveBeenCalled();
        expect(mockNotify).not.toHaveBeenCalled();
    },
);

test('duplicate card controls share pending and uncertain deletion state, including a newly mounted view', async () => {
    let fail!: (error: unknown) => void;
    fetchMock.mockImplementation(
        () =>
            new Promise((_resolve, reject) => {
                fail = reject;
            }),
    );
    const first = mount();
    const second = mount();
    clickDelete(first.host);
    await flush();
    expect(
        second.host.querySelector<HTMLButtonElement>('button[title="Deleting..."]')?.disabled,
    ).toBe(true);
    expect(mockConfirm).toHaveBeenCalledTimes(1);
    act(() => fail(new Error('Private connection details')));
    await flush();
    const third = mount();
    mockSettings = { ...mockSettings, rest_nonce: 'replacement-nonce' };
    for (const view of [first, second, third]) {
        view.render();
        const button = view.host.querySelector<HTMLButtonElement>(
            'button[title="Refresh to check deletion"]',
        );
        expect(button?.disabled).toBe(true);
        act(() => button?.click());
        expect(view.onDelete).not.toHaveBeenCalled();
    }
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(mockNotify).toHaveBeenCalledWith(
        'Could not verify deletion. Refresh this page before trying again.',
        'error',
    );
});

test('an old completion cannot finish or release a replacement deletion', async () => {
    const settlements: Array<(value: unknown) => void> = [];
    fetchMock.mockImplementation(
        () =>
            new Promise((resolve) => {
                settlements.push(resolve);
            }),
    );
    const view = mount();
    clickDelete(view.host);
    await flush();
    const oldSignal = required(fetchMock.mock.calls[0])[0].signal;
    view.render(32);
    expect(oldSignal?.aborted).toBe(true);
    clickDelete(view.host);
    await flush();
    act(() => required(settlements[0])({ id: 31 }));
    await flush();
    expect(view.onDelete).not.toHaveBeenCalled();
    expect(
        view.host.querySelector<HTMLButtonElement>('button[title="Deleting..."]')?.disabled,
    ).toBe(true);
    act(() => required(settlements[1])({ id: 32 }));
    await flush();
    expect(view.onDelete).toHaveBeenCalledTimes(1);
    expect(mockNotify).not.toHaveBeenCalled();
});

test('an unchanged item completes through the latest committed view callback', async () => {
    let settle!: (value: unknown) => void;
    fetchMock.mockImplementation(
        () =>
            new Promise((resolve) => {
                settle = resolve;
            }),
    );
    const view = mount();
    clickDelete(view.host);
    await flush();
    const afterRefresh = jest.fn();
    view.render(31, afterRefresh);
    act(() => settle({ id: 31 }));
    await flush();
    expect(afterRefresh).toHaveBeenCalledTimes(1);
    expect(view.onDelete).not.toHaveBeenCalled();
    expect(mockNotify).not.toHaveBeenCalled();
});

test('unmount cancels feedback even if the server ignores transport cancellation', async () => {
    let settle!: (value: unknown) => void;
    fetchMock.mockImplementation(
        () =>
            new Promise((resolve) => {
                settle = resolve;
            }),
    );
    const view = mount();
    clickDelete(view.host);
    await flush();
    const signal = required(fetchMock.mock.calls[0])[0].signal;
    view.unmount();
    expect(signal?.aborted).toBe(true);
    act(() => settle({ id: 31 }));
    await flush();
    expect(view.onDelete).not.toHaveBeenCalled();
    expect(mockNotify).not.toHaveBeenCalled();
    expect(mockNavigate).not.toHaveBeenCalled();
    const fresh = mount();
    expect(deleteButton(fresh.host)?.disabled).toBe(false);
});

test('a rejected confirmation does not leave a reservation or send a request', async () => {
    mockConfirm.mockRejectedValue(new Error('Private dialog error'));
    const view = mount();
    clickDelete(view.host);
    await flush();
    expect(fetchMock).not.toHaveBeenCalled();
    expect(deleteButton(view.host)?.disabled).toBe(false);
    expect(mockNotify).toHaveBeenCalledWith(
        'Could not open deletion confirmation. Please try again.',
        'error',
    );
    mockConfirm.mockResolvedValue(true);
    fetchMock.mockResolvedValue({ id: 31 });
    clickDelete(view.host);
    await flush();
    expect(view.onDelete).toHaveBeenCalledTimes(1);
});

test('a completed deletion remains completed when refreshing its view throws', async () => {
    fetchMock.mockResolvedValue({ id: 31 });
    const onDelete = jest.fn(() => {
        throw new Error('Private view error');
    });
    const view = mount(31, onDelete);
    clickDelete(view.host);
    await flush();
    expect(onDelete).toHaveBeenCalledTimes(1);
    expect(view.host.querySelector<HTMLButtonElement>('button[title="Deleted"]')?.disabled).toBe(
        true,
    );
    expect(mockNotify).toHaveBeenCalledWith(
        'The item was deleted, but the view could not be refreshed. Refresh this page before continuing.',
        'error',
    );
    const second = mount();
    expect(second.host.querySelector<HTMLButtonElement>('button[title="Deleted"]')?.disabled).toBe(
        true,
    );
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

test.each([
    {
        code: 'item_cache_invalidation_failed',
        data: { status: 500, item_id: 999, catalogue_deleted: true },
    },
    {
        code: 'item_cache_invalidation_failed',
        data: { status: 500, item_id: '31', catalogue_deleted: true },
    },
    {
        code: 'item_cache_invalidation_failed',
        data: { status: 500, item_id: 31, catalogue_deleted: 'true' },
    },
    {
        code: 'item_cache_invalidation_failed',
        data: { status: '500', item_id: 31, catalogue_deleted: true },
    },
    { code: 'unknown_failure', data: { status: 500, item_id: 31, catalogue_deleted: true } },
])('malformed or unrelated partial outcomes cannot hide the card (%j)', async (error) => {
    fetchMock.mockRejectedValue(error);
    const view = mount();
    clickDelete(view.host);
    await flush();
    expect(view.onDelete).not.toHaveBeenCalled();
    expect(
        view.host.querySelector<HTMLButtonElement>('button[title="Refresh to check deletion"]')
            ?.disabled,
    ).toBe(true);
    expect(mockNotify).toHaveBeenCalledWith(
        'Could not verify deletion. Refresh this page before trying again.',
        'error',
    );
});

test('an exact cache post-commit failure reports deletion and uses the ordinary no-callback navigation', async () => {
    fetchMock.mockRejectedValue({
        code: 'item_cache_invalidation_failed',
        data: {
            status: 500,
            item_id: 31,
            catalogue_deleted: true,
            cache_invalidation: 'unverified',
        },
    });
    const view = mount(31, null);
    clickDelete(view.host);
    await flush();
    expect(mockNavigate).toHaveBeenCalledWith('/', { replace: true });
    expect(mockNotify).toHaveBeenCalledWith(
        'The item was deleted, but follow-up work could not be verified.',
        'error',
    );
});

test('the compact portal menu shares deletion completion with the utility view', async () => {
    let settle!: (value: unknown) => void;
    fetchMock.mockImplementation(
        () =>
            new Promise((resolve) => {
                settle = resolve;
            }),
    );
    const compact = mount(31, jest.fn(), true);
    const utility = mount();
    act(() =>
        compact.host
            .querySelector<HTMLButtonElement>('button[aria-label="Actions for Catalogue book 31"]')
            ?.click(),
    );
    const button = Array.from(document.querySelectorAll<HTMLButtonElement>('button')).find(
        (candidate) => candidate.textContent?.trim() === 'Delete',
    );
    expect(button).toBeDefined();
    act(() => button?.click());
    await flush();
    expect(
        utility.host.querySelector<HTMLButtonElement>('button[title="Deleting..."]')?.disabled,
    ).toBe(true);
    act(() => settle({ id: 31 }));
    await flush();
    expect(compact.onDelete).toHaveBeenCalledTimes(1);
    expect(utility.onDelete).not.toHaveBeenCalled();
    expect(utility.host.querySelector<HTMLButtonElement>('button[title="Deleted"]')?.disabled).toBe(
        true,
    );
    expect(fetchMock).toHaveBeenCalledTimes(1);
});
