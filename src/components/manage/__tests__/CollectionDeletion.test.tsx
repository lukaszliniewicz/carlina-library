import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import CollectionManager from '../CollectionManager';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing CollectionDeletion fixture value.');
    return value;
}

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
let mockSettings = {
    user_id: 7,
    is_logged_in: true,
    rest_nonce: 'nonce1',
    rest_url: '/rest-one/',
};
const mockNotify = jest.fn();
const mockConfirm = jest.fn<() => Promise<boolean>>();
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify, confirm: mockConfirm }),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/EditCollectionModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/EmbedCollectionModal', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
const row = { id: '17', parent_id: '0', title: 'Selected collection' };
const mounted: Array<{ root: ReturnType<typeof createRoot>; host: HTMLElement }> = [];
const mount = () => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    mounted.push({ root, host });
    const render = () => act(() => root.render(<CollectionManager />));
    render();
    return { host, render };
};
const flush = () =>
    act(async () => {
        for (let n = 0; n < 16; n++) await Promise.resolve();
    });
const click = (element: HTMLElement) =>
    act(() => element.dispatchEvent(new MouseEvent('click', { bubbles: true })));
const remove = (host: HTMLElement) =>
    host.querySelector<HTMLButtonElement>('button[title="Delete"]')!;
const button = (host: HTMLElement, label: string) => {
    const value = Array.from(host.querySelectorAll('button')).find(
        (entry) => entry.textContent === label,
    );
    if (!value) throw new Error(`Missing ${label} button.`);
    return value;
};
const deletes = () => fetchMock.mock.calls.filter(([request]) => request.method === 'DELETE');
const reads = () => fetchMock.mock.calls.filter(([request]) => !request.method);
beforeEach(() => {
    mockSettings = { user_id: 7, is_logged_in: true, rest_nonce: 'nonce1', rest_url: '/rest-one/' };
    mockNotify.mockReset();
    mockConfirm.mockReset().mockResolvedValue(true);
    fetchMock
        .mockReset()
        .mockImplementation(async ({ method }) => (method === 'DELETE' ? { id: 17 } : [row]));
});
afterEach(() => {
    for (const { root, host } of mounted.splice(0)) {
        act(() => root.unmount());
        host.remove();
    }
});

test('deletion reserves confirmation and submits one exact canonical operation before refreshing', async () => {
    let confirm!: (value: boolean) => void;
    let complete!: (value: unknown) => void;
    mockConfirm.mockImplementation(
        () =>
            new Promise((resolve) => {
                confirm = resolve;
            }),
    );
    fetchMock.mockImplementation(async ({ method }) =>
        method === 'DELETE'
            ? new Promise((resolve) => {
                  complete = resolve;
              })
            : [row],
    );
    const view = mount();
    await flush();
    act(() => {
        remove(view.host).dispatchEvent(new MouseEvent('click', { bubbles: true }));
        remove(view.host).dispatchEvent(new MouseEvent('click', { bubbles: true }));
    });
    expect(mockConfirm).toHaveBeenCalledTimes(1);
    expect(deletes()).toHaveLength(0);
    confirm(true);
    await flush();
    expect(deletes()).toHaveLength(1);
    expect(required(deletes()[0])[0]).toEqual({ path: 'collections/17', method: 'DELETE' });
    expect(remove(view.host).disabled).toBe(true);
    expect(reads()).toHaveLength(1);
    complete({ id: 17 });
    await flush();
    expect(reads()).toHaveLength(2);
    expect(remove(view.host).disabled).toBe(false);
    expect(mockNotify).not.toHaveBeenCalled();
});

test.each(['principal', 'nonce', 'endpoint', 'logout'])(
    'a changed %s cancels pending confirmation without a deletion',
    async (change) => {
        let confirm!: (value: boolean) => void;
        mockConfirm.mockImplementation(
            () =>
                new Promise((resolve) => {
                    confirm = resolve;
                }),
        );
        const view = mount();
        await flush();
        click(remove(view.host));
        mockSettings = {
            ...mockSettings,
            ...(change === 'principal' ? { user_id: 8 } : {}),
            ...(change === 'nonce' ? { rest_nonce: 'nonce2' } : {}),
            ...(change === 'endpoint' ? { rest_url: '/rest-two/' } : {}),
            ...(change === 'logout' ? { is_logged_in: false } : {}),
        };
        view.render();
        await flush();
        confirm(true);
        await flush();
        expect(deletes()).toHaveLength(0);
        expect(mockNotify).not.toHaveBeenCalled();
    },
);

test('a settled old-principal deletion cannot refresh or notify the new principal', async () => {
    let complete!: (value: unknown) => void;
    fetchMock.mockImplementation(async ({ method }) =>
        method === 'DELETE'
            ? new Promise((resolve) => {
                  complete = resolve;
              })
            : [row],
    );
    const view = mount();
    await flush();
    click(remove(view.host));
    await flush();
    mockSettings = { ...mockSettings, user_id: 8, rest_nonce: 'nonce2' };
    view.render();
    await flush();
    const readCount = reads().length;
    expect(remove(view.host).disabled).toBe(true);
    complete({ id: 17 });
    await flush();
    expect(reads()).toHaveLength(readCount);
    expect(mockNotify).not.toHaveBeenCalled();
    expect(remove(view.host).disabled).toBe(false);
});

test.each([
    {},
    { id: '17' },
    { id: 19 },
    { id: 17, code: 'db_error' },
    { id: 17, transaction_outcome: 'unverified' },
])('an unproved success holds deletion for explicit review (%j)', async (reply) => {
    fetchMock.mockImplementation(async ({ method }) => (method === 'DELETE' ? reply : [row]));
    const view = mount();
    await flush();
    click(remove(view.host));
    await flush();
    expect(view.host.textContent).toContain('Review the collection list before another deletion.');
    expect(remove(view.host).disabled).toBe(true);
    expect(reads()).toHaveLength(1);
    click(remove(view.host));
    await flush();
    expect(deletes()).toHaveLength(1);
    expect(mockNotify).toHaveBeenCalledWith(
        expect.stringContaining('could not be confirmed'),
        'error',
    );
});

test('only a successful read begun after uncertainty releases the review hold', async () => {
    let failRead = false;
    fetchMock.mockImplementation(async ({ method }) => {
        if (method === 'DELETE') throw new Error('Unknown transport result.');
        if (failRead) throw new Error('Selected read failure.');
        return [row];
    });
    const view = mount();
    await flush();
    click(remove(view.host));
    await flush();
    failRead = true;
    click(button(view.host, 'Refresh collections'));
    await flush();
    expect(view.host.textContent).toContain('Review the collection list before another deletion.');
    expect(view.host.textContent).toContain('Could not load collections.');
    failRead = false;
    click(button(view.host, 'Refresh collections'));
    await flush();
    expect(view.host.textContent).not.toContain(
        'Review the collection list before another deletion.',
    );
    expect(remove(view.host).disabled).toBe(false);
    expect(deletes()).toHaveLength(1);
});

test('an exact committed cache failure refreshes without offering an unverified retry', async () => {
    fetchMock.mockImplementation(async ({ method }) => {
        if (method === 'DELETE')
            throw {
                code: 'collection_delete_committed_cache_failed',
                data: { status: 500, delete_committed: true, id: 17 },
            };
        return [row];
    });
    const view = mount();
    await flush();
    click(remove(view.host));
    await flush();
    expect(reads()).toHaveLength(2);
    expect(view.host.textContent).not.toContain(
        'Review the collection list before another deletion.',
    );
    expect(mockNotify).toHaveBeenCalledWith(
        expect.stringContaining('was deleted, but the catalogue refresh'),
        'info',
    );
});

test.each([
    { status: 500, delete_committed: true, id: '17' },
    { status: 500, delete_committed: true, id: 19 },
    { status: 500, delete_committed: true, id: 17, transaction_outcome: 'rolled_back' },
])('a contradictory or wrong cache receipt stays unverified (%j)', async (data) => {
    fetchMock.mockImplementation(async ({ method }) => {
        if (method === 'DELETE') throw { code: 'collection_delete_committed_cache_failed', data };
        return [row];
    });
    const view = mount();
    await flush();
    click(remove(view.host));
    await flush();
    expect(reads()).toHaveLength(1);
    expect(remove(view.host).disabled).toBe(true);
    expect(view.host.textContent).toContain('Review the collection list before another deletion.');
});

test('proved child refusal stays a refusal and explains the existing hierarchy rule', async () => {
    fetchMock.mockImplementation(async ({ method }) => {
        if (method === 'DELETE')
            throw {
                code: 'has_children',
                data: { status: 400, transaction_outcome: 'rolled_back' },
            };
        return [row];
    });
    const view = mount();
    await flush();
    click(remove(view.host));
    await flush();
    expect(mockNotify).toHaveBeenCalledWith(expect.stringContaining('subcollections'), 'error');
    expect(view.host.textContent).not.toContain(
        'Review the collection list before another deletion.',
    );
    expect(remove(view.host).disabled).toBe(false);
    expect(reads()).toHaveLength(1);
});

test('a failed list refresh after acknowledged deletion reports the saved outcome', async () => {
    let acknowledged = false;
    fetchMock.mockImplementation(async ({ method }) => {
        if (method === 'DELETE') {
            acknowledged = true;
            return { id: 17 };
        }
        if (acknowledged) throw new Error('Selected list read failure.');
        return [row];
    });
    const view = mount();
    await flush();
    click(remove(view.host));
    await flush();
    expect(mockNotify).toHaveBeenCalledWith(
        expect.stringContaining('was deleted, but the collection list'),
        'error',
    );
    expect(view.host.textContent).toContain('Could not load collections.');
    expect(view.host.textContent).not.toContain(
        'Review the collection list before another deletion.',
    );
    expect(deletes()).toHaveLength(1);
});

test('an absent confirmation provider stays fail-closed', async () => {
    mockConfirm.mockResolvedValue(false);
    const view = mount();
    await flush();
    click(remove(view.host));
    await flush();
    expect(deletes()).toHaveLength(0);
    expect(remove(view.host).disabled).toBe(false);
});

test('a list read begun before an uncertain deletion cannot clear the later review hold', async () => {
    let rejectDelete!: (reason: unknown) => void;
    let finishOldRead!: (value: unknown) => void;
    let creating = false;
    fetchMock.mockImplementation(async ({ method }) => {
        if (method === 'DELETE')
            return new Promise((_, reject) => {
                rejectDelete = reject;
            });
        if (method === 'POST') {
            creating = true;
            return { id: 44 };
        }
        if (creating) {
            creating = false;
            return new Promise((resolve) => {
                finishOldRead = resolve;
            });
        }
        return [row];
    });
    const view = mount();
    await flush();
    click(remove(view.host));
    await flush();
    const input = view.host.querySelector<HTMLInputElement>(
        'input[placeholder="Collection Title"]',
    )!;
    act(() => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(
            input,
            'Independent creation',
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    click(button(view.host, 'Add Collection'));
    await flush();
    rejectDelete(new Error('Unknown deletion completion.'));
    await flush();
    finishOldRead([row]);
    await flush();
    expect(view.host.textContent).toContain('Review the collection list before another deletion.');
    expect(remove(view.host).disabled).toBe(true);
    click(button(view.host, 'Refresh collections'));
    await flush();
    expect(remove(view.host).disabled).toBe(false);
    expect(deletes()).toHaveLength(1);
});

test('a target removed by a newer list during confirmation is not submitted', async () => {
    let confirm!: (value: boolean) => void;
    let created = false;
    mockConfirm.mockImplementation(
        () =>
            new Promise((resolve) => {
                confirm = resolve;
            }),
    );
    fetchMock.mockImplementation(async ({ method }) => {
        if (method === 'POST') {
            created = true;
            return { id: 44 };
        }
        return created ? [] : [row];
    });
    const view = mount();
    await flush();
    click(remove(view.host));
    const input = view.host.querySelector<HTMLInputElement>(
        'input[placeholder="Collection Title"]',
    )!;
    act(() => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(
            input,
            'Independent creation',
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    click(button(view.host, 'Add Collection'));
    await flush();
    confirm(true);
    await flush();
    expect(deletes()).toHaveLength(0);
    expect(view.host.textContent).toContain('No collections found.');
});
