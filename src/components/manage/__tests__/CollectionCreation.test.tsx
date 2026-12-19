import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import CollectionManager from '../CollectionManager';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing CollectionCreation fixture value.');
    return value;
}

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
let mockSettings = { user_id: 7, is_logged_in: true, rest_nonce: 'nonce1' };
const mockNotify = jest.fn();
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify, confirm: jest.fn() }),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/EditCollectionModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/EmbedCollectionModal', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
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
        for (let n = 0; n < 12; n++) await Promise.resolve();
    });
const changeText = (element: HTMLInputElement | HTMLTextAreaElement, value: string) =>
    act(() => {
        const prototype =
            element instanceof HTMLTextAreaElement
                ? HTMLTextAreaElement.prototype
                : HTMLInputElement.prototype;
        Object.getOwnPropertyDescriptor(prototype, 'value')?.set?.call(element, value);
        element.dispatchEvent(new Event('input', { bubbles: true }));
    });
const titleInput = (host: HTMLElement) =>
    host.querySelector<HTMLInputElement>('input[placeholder="Collection Title"]')!;
const button = (host: HTMLElement, name: string) => {
    const match = Array.from(host.querySelectorAll('button')).find(
        (entry) => entry.textContent === name,
    );
    if (!match) throw new Error(`Missing ${name} button.`);
    return match;
};
const click = (element: HTMLElement) =>
    act(() => element.dispatchEvent(new MouseEvent('click', { bubbles: true })));
beforeEach(() => {
    mockSettings = { user_id: 7, is_logged_in: true, rest_nonce: 'nonce1' };
    mockNotify.mockReset();
    fetchMock.mockReset().mockResolvedValue([]);
});
afterEach(() => {
    for (const { root, host } of mounted.splice(0)) {
        act(() => root.unmount());
        host.remove();
    }
});

test('Management submits one canonical creation and clears only its acknowledged draft', async () => {
    let resolvePost!: (value: unknown) => void;
    fetchMock.mockImplementation(({ method }) =>
        method === 'POST'
            ? new Promise((resolve) => {
                  resolvePost = resolve;
              })
            : Promise.resolve([{ id: '9', parent_id: '0', title: 'Parent' }]),
    );
    const view = mount();
    await flush();
    changeText(titleInput(view.host), 'A new collection');
    changeText(view.host.querySelector('textarea')!, 'A description');
    const select = view.host.querySelector('select')!;
    act(() => {
        select.value = '9';
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
    const submit = button(view.host, 'Add Collection');
    act(() => {
        submit.dispatchEvent(new MouseEvent('click', { bubbles: true }));
        submit.dispatchEvent(new MouseEvent('click', { bubbles: true }));
    });
    const posts = fetchMock.mock.calls.filter(([request]) => request.method === 'POST');
    expect(posts).toHaveLength(1);
    expect(required(posts[0])[0].data).toEqual({
        title: 'A new collection',
        description: 'A description',
        parent_id: 9,
        visibility: 'public',
        display_mode: 'items',
    });
    expect(titleInput(view.host).disabled).toBe(true);
    expect(select.disabled).toBe(true);
    resolvePost({ id: 42 });
    await flush();
    expect(titleInput(view.host).value).toBe('');
    expect(select.value).toBe('0');
    expect(view.host.querySelector('textarea')?.value).toBe('');
    expect(fetchMock.mock.calls.filter(([request]) => request.method !== 'POST')).toHaveLength(2);
});

test('an uncertain Management result preserves the form until explicit discard', async () => {
    fetchMock.mockImplementation(async ({ method }) => (method === 'POST' ? {} : []));
    const view = mount();
    await flush();
    changeText(titleInput(view.host), 'Unconfirmed collection');
    click(button(view.host, 'Add Collection'));
    await flush();
    expect(titleInput(view.host).value).toBe('Unconfirmed collection');
    expect(button(view.host, 'Add Collection').disabled).toBe(true);
    expect(view.host.textContent).toContain('Review the collection list before starting another.');
    expect(fetchMock.mock.calls.filter(([request]) => request.method === 'POST')).toHaveLength(1);
    click(button(view.host, 'Discard draft'));
    expect(titleInput(view.host).value).toBe('');
    expect(view.host.textContent).not.toContain(
        'Review the collection list before starting another.',
    );
});

test.each(['cache', 'read'])(
    'a confirmed %s follow-up failure clears the saved Management draft and reports the incomplete follow-up',
    async (followup) => {
        fetchMock.mockImplementation(async ({ method }) => {
            if (method === 'POST')
                throw {
                    code: `collection_creation_committed_${followup}_failed`,
                    data: { status: 500, creation_committed: true, id: 42 },
                };
            return [];
        });
        const view = mount();
        await flush();
        changeText(titleInput(view.host), 'Saved collection');
        click(button(view.host, 'Add Collection'));
        await flush();
        expect(titleInput(view.host).value).toBe('');
        expect(mockNotify).toHaveBeenCalledWith(
            expect.stringContaining('The collection was created, but'),
            'info',
        );
        expect(view.host.textContent).not.toContain(
            'Review the collection list before starting another.',
        );
        expect(fetchMock.mock.calls.filter(([request]) => request.method === 'POST')).toHaveLength(
            1,
        );
    },
);

test('credential replacement aborts the list read and cannot show the earlier private list', async () => {
    const reads: Array<{
        resolve: (value: unknown) => void;
        signal: AbortSignal | null | undefined;
    }> = [];
    fetchMock.mockImplementation(
        ({ signal }) => new Promise((resolve) => reads.push({ resolve, signal })),
    );
    const view = mount();
    changeText(titleInput(view.host), 'Old private draft');
    mockSettings = { ...mockSettings, rest_nonce: 'nonce2' };
    view.render();
    expect(required(reads[0]).signal?.aborted).toBe(true);
    expect(titleInput(view.host).value).toBe('');
    required(reads[0]).resolve([{ id: 1, parent_id: 0, title: 'Old private collection' }]);
    await flush();
    expect(view.host.textContent).not.toContain('Old private collection');
    required(reads[1]).resolve([{ id: 2, parent_id: 0, title: 'Current collection' }]);
    await flush();
    expect(view.host.textContent).toContain('Current collection');
});

test('a new principal draft is untouched by an older successful POST', async () => {
    let resolvePost!: (value: unknown) => void;
    fetchMock.mockImplementation(({ method }) =>
        method === 'POST'
            ? new Promise((resolve) => {
                  resolvePost = resolve;
              })
            : Promise.resolve([]),
    );
    const view = mount();
    await flush();
    changeText(titleInput(view.host), 'Old submitted draft');
    click(button(view.host, 'Add Collection'));
    mockSettings = { ...mockSettings, user_id: 8 };
    view.render();
    await flush();
    changeText(titleInput(view.host), 'Replacement draft');
    resolvePost({ id: 42 });
    await flush();
    expect(titleInput(view.host).value).toBe('Replacement draft');
    expect(mockNotify).not.toHaveBeenCalled();
});

test.each([
    { label: 'invalid identity', rows: [{ id: 0, title: 'Invalid identity', parent_id: 0 }] },
    {
        label: 'duplicate identity',
        rows: [
            { id: 1, title: 'First', parent_id: 0 },
            { id: 1, title: 'Duplicate', parent_id: 0 },
        ],
    },
    {
        label: 'oversized page',
        rows: Array.from({ length: 101 }, (_, index) => ({
            id: index + 1,
            title: 'Beyond selected page bound',
            parent_id: 0,
        })),
    },
])('a $label makes the list unavailable rather than empty', async ({ rows }) => {
    fetchMock.mockResolvedValue(rows);
    const view = mount();
    await flush();
    expect(view.host.textContent).toContain('Could not load collections.');
    expect(view.host.textContent).not.toContain('No collections found.');
    expect(button(view.host, 'Retry')).toBeDefined();
});

test('a post-creation list failure preserves the creation acknowledgement and exposes read failure', async () => {
    let reads = 0;
    fetchMock.mockImplementation(async ({ method }) => {
        if (method === 'POST') return { id: 42 };
        if (++reads > 1) throw new Error('Synthetic read failure');
        return [];
    });
    const view = mount();
    await flush();
    changeText(titleInput(view.host), 'Created collection');
    click(button(view.host, 'Add Collection'));
    await flush();
    expect(titleInput(view.host).value).toBe('');
    expect(view.host.textContent).toContain('Could not load collections.');
    expect(mockNotify).toHaveBeenCalledWith('The collection list could not be refreshed.', 'error');
    expect(view.host.textContent).not.toContain(
        'Review the collection list before starting another.',
    );
});
