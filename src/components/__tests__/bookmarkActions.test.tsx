import { act, type AnchorHTMLAttributes, type ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import ItemCardActions from '../ItemCardActions';
import type { LibraryItem } from '../../types';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing bookmarkActions fixture value.');
    return value;
}

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
let mockSettings = { user_id: 7, is_logged_in: true, rest_nonce: 'synthetic-nonce' };
const mockNotify = jest.fn();
const originalResizeObserver = Object.getOwnPropertyDescriptor(globalThis, 'ResizeObserver');
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify, confirm: jest.fn() }),
}));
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
    useNavigate: () => jest.fn(),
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
const fixture = (id = 11, changes: Record<string, unknown> = {}): LibraryItem => ({
    id,
    title: `Saved book ${id}`,
    slug: `book-${id}`,
    description: '',
    thumbnail_url: '',
    cover_url: '',
    is_recommendation: false,
    media_type: 'document',
    permalink: `https://library.example/library/item/book-${id}/`,
    visibility: 'public',
    access_level: 'public',
    is_bookmarked: true,
    ...changes,
});
const mount = (id = 11, copies = 1, compact = false, changes: Record<string, unknown> = {}) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    mounted.push({ root, host });
    const render = (itemId = id) =>
        act(() =>
            root.render(
                <>
                    {Array.from({ length: copies }, (_, index) => (
                        <ItemCardActions
                            key={index}
                            item={fixture(itemId, changes)}
                            compact={compact}
                        />
                    ))}
                </>,
            ),
        );
    render();
    return { host, render };
};
const savedButton = (host: HTMLElement) =>
    host.querySelector<HTMLButtonElement>('button[title="Remove from My Books"]');
const click = (button: HTMLButtonElement | null) => {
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

test('bookmark removal requests an explicit state and keeps confirmed state while pending', async () => {
    let settle!: (value: unknown) => void;
    fetchMock.mockImplementation(
        () =>
            new Promise((resolve) => {
                settle = resolve;
            }),
    );
    const view = mount();
    click(savedButton(view.host));
    expect(fetchMock).toHaveBeenCalledWith(
        expect.objectContaining({
            path: 'users/me/bookmarks/11',
            method: 'PUT',
            data: { is_bookmarked: false },
        }),
    );
    expect(savedButton(view.host)?.disabled).toBe(true);
    act(() => settle({ item_id: 11, is_bookmarked: false }));
    await flush();
    expect(view.host.querySelector('button[title="Save to My Books"]')).not.toBeNull();
});

test('two action views share the pending bookmark reservation', async () => {
    let settle!: (value: unknown) => void;
    fetchMock.mockImplementation(
        () =>
            new Promise((resolve) => {
                settle = resolve;
            }),
    );
    const view = mount(12, 2);
    const buttons = Array.from(
        view.host.querySelectorAll<HTMLButtonElement>('button[title="Remove from My Books"]'),
    );
    click(required(buttons[0]));
    click(required(buttons[1]));
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(buttons.every((button) => button.disabled)).toBe(true);
    act(() => settle({ item_id: 12, is_bookmarked: false }));
    await flush();
    expect(view.host.querySelectorAll('button[title="Save to My Books"]')).toHaveLength(2);
});

test('the compact saved-book menu removes and adds with checked explicit states', async () => {
    let settle!: (value: unknown) => void;
    fetchMock.mockImplementation(
        () =>
            new Promise((resolve) => {
                settle = resolve;
            }),
    );
    const view = mount(19, 1, true);
    const open = () =>
        click(
            view.host.querySelector<HTMLButtonElement>(
                'button[aria-label="Actions for Saved book 19"]',
            ),
        );
    const action = (label: string) =>
        Array.from(document.querySelectorAll<HTMLButtonElement>('button')).find(
            (button) => button.textContent?.trim() === label,
        ) ?? null;
    open();
    click(action('Remove from My Books'));
    expect(required(fetchMock.mock.calls[0])[0].data).toEqual({ is_bookmarked: false });
    open();
    expect(action('Remove from My Books')?.disabled).toBe(true);
    act(() => settle({ item_id: 19, is_bookmarked: false }));
    await flush();
    click(action('Save to My Books'));
    expect(required(fetchMock.mock.calls[1])[0].data).toEqual({ is_bookmarked: true });
    act(() => settle({ item_id: 19, is_bookmarked: true }));
    await flush();
    open();
    expect(action('Remove from My Books')?.disabled).toBe(false);
});

test('a changed item does not inherit an old bookmark completion or error', async () => {
    let fail!: (error: unknown) => void;
    fetchMock.mockImplementation(
        () =>
            new Promise((_resolve, reject) => {
                fail = reject;
            }),
    );
    const view = mount(13);
    click(savedButton(view.host));
    const signal = required(fetchMock.mock.calls[0])[0].signal;
    view.render(14);
    expect(signal?.aborted).toBe(true);
    expect(savedButton(view.host)?.disabled).toBe(false);
    act(() => fail(new Error('private server diagnostic')));
    await flush();
    expect(savedButton(view.host)).not.toBeNull();
    expect(mockNotify).not.toHaveBeenCalled();
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

test.each([
    { item_id: 999, is_bookmarked: false },
    { item_id: 15, is_bookmarked: true },
    { status: 'removed' },
])('an unproved bookmark response refreshes truth rather than accepting %j', async (response) => {
    fetchMock.mockImplementation(async ({ method }) => (method === 'PUT' ? response : [15]));
    const view = mount(15);
    click(savedButton(view.host));
    await flush();
    expect(savedButton(view.host)?.disabled).toBe(false);
    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(required(fetchMock.mock.calls[1])[0].path).toBe('users/7/bookmarks');
    expect(mockNotify).toHaveBeenCalledWith(
        'The request could not be confirmed. Saved status has been refreshed.',
        'error',
    );
});

test('an unknown saved status can only be checked before another write', async () => {
    fetchMock.mockRejectedValue(new Error('private server diagnostic'));
    const view = mount(16);
    click(savedButton(view.host));
    await flush();
    const check = view.host.querySelector<HTMLButtonElement>('button[title="Check saved status"]');
    expect(check).not.toBeNull();
    expect(savedButton(view.host)).toBeNull();
    expect(view.host.querySelector('button[title="Save to My Books"]')).toBeNull();
    fetchMock.mockResolvedValue([]);
    click(check);
    await flush();
    expect(view.host.querySelector('button[title="Save to My Books"]')).not.toBeNull();
    expect(fetchMock.mock.calls.filter(([options]) => options.method === 'PUT')).toHaveLength(1);
    expect(fetchMock.mock.calls.filter(([options]) => !options.method)).toHaveLength(2);
    expect(mockNotify.mock.calls.flat().join(' ')).not.toContain('private server diagnostic');
});

test('a replaced credential context discards delayed recovery and its notification', async () => {
    let finishRecovery!: (value: unknown) => void;
    fetchMock.mockImplementation(async ({ method }) => {
        if (method === 'PUT') throw new Error('private server diagnostic');
        return new Promise((resolve) => {
            finishRecovery = resolve;
        });
    });
    const view = mount(17);
    click(savedButton(view.host));
    await flush();
    const recoverySignal = required(fetchMock.mock.calls[1])[0].signal;
    mockSettings = { ...mockSettings, rest_nonce: 'replacement-synthetic-nonce' };
    view.render();
    expect(recoverySignal?.aborted).toBe(true);
    act(() => finishRecovery([]));
    await flush();
    expect(savedButton(view.host)).not.toBeNull();
    expect(mockNotify).not.toHaveBeenCalled();
});

test('an unmounted action aborts transport and ignores an eventual committed response', async () => {
    let settle!: (value: unknown) => void;
    fetchMock.mockImplementation(
        () =>
            new Promise((resolve) => {
                settle = resolve;
            }),
    );
    const view = mount(18);
    click(savedButton(view.host));
    const signal = required(fetchMock.mock.calls[0])[0].signal;
    act(() => required(mounted[0]).root.unmount());
    mounted.splice(0, 1);
    view.host.remove();
    expect(signal?.aborted).toBe(true);
    act(() => settle({ item_id: 18, is_bookmarked: false }));
    await flush();
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(mockNotify).not.toHaveBeenCalled();
});

const openCompactMenu = (host: HTMLElement, title: string) =>
    click(host.querySelector<HTMLButtonElement>(`button[aria-label="Actions for ${title}"]`));

test('the compact menu offers the recommendation destination', () => {
    const view = mount(20, 1, true, {
        is_recommendation: true,
        capabilities: { read_content: true },
        assets: [
            {
                version_role: 'main',
                readiness_status: 'ready',
                is_primary: true,
                source_type: 'url',
                url: 'https://provider.example/course',
            },
        ],
    });
    openCompactMenu(view.host, 'Saved book 20');
    const link = Array.from(document.querySelectorAll<HTMLAnchorElement>('a')).find(
        (anchor) => anchor.textContent?.trim() === 'View Resource',
    );
    expect(link?.getAttribute('href')).toBe('https://provider.example/course');
});

test('the compact menu offers Downloads to a signed-in member with readable files', () => {
    const view = mount(21, 1, true, {
        capabilities: { read_content: true },
        assets: [
            {
                id: 5,
                version_role: 'main',
                readiness_status: 'ready',
                source_type: 'local_file',
                file_type: 'application/pdf',
                url: 'https://library.example/file.pdf',
            },
        ],
    });
    openCompactMenu(view.host, 'Saved book 21');
    const link = Array.from(document.querySelectorAll<HTMLAnchorElement>('a')).find(
        (anchor) => anchor.textContent?.trim() === 'Downloads',
    );
    expect(link?.getAttribute('href')).toContain('#download-section');
});

test('a malformed file projection is explained on the card', () => {
    const view = mount(22, 1, true, {
        capabilities: { read_content: true },
        assets: [{ id: 1 }],
    });
    expect(
        Array.from(view.host.querySelectorAll('[role="status"]')).map((node) =>
            node.textContent?.trim(),
        ),
    ).toContain('Some file actions are unavailable.');
});
