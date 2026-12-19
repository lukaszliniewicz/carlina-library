import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import CollectionManager from '../CollectionManager';

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
const mockSettings = {
    user_id: 7,
    is_logged_in: true,
    rest_nonce: 'nonce1',
    rest_url: '/rest-one/',
};
const mockNotify = jest.fn();
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify, confirm: jest.fn() }),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/EditCollectionModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/EmbedCollectionModal', () => ({
    __esModule: true,
    default: () => null,
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
const mounted: Array<{ root: ReturnType<typeof createRoot>; host: HTMLElement }> = [];
const flush = () =>
    act(async () => {
        for (let n = 0; n < 24; n++) await Promise.resolve();
    });
const row = (id: number) => ({ id: String(id), parent_id: '0', title: `Collection ${id}` });
const pagedReply = (rows: unknown[], totalPages: number) => ({
    ok: true,
    headers: {
        get: (name: string) => (name === 'X-WP-TotalPages' ? String(totalPages) : null),
    },
    json: async () => rows,
});

beforeEach(() => {
    mockNotify.mockReset();
    fetchMock.mockReset();
});
afterEach(() => {
    for (const { root, host } of mounted.splice(0)) {
        act(() => root.unmount());
        host.remove();
    }
});

test('reads every reported collection page instead of stopping at the first 100', async () => {
    const firstPage = Array.from({ length: 100 }, (_, index) => row(index + 1));
    const secondPage = Array.from({ length: 50 }, (_, index) => row(101 + index));
    fetchMock.mockImplementation(async (options) => {
        const page = Number(new URLSearchParams(options.path?.split('?')[1]).get('page'));
        if (page === 1) return pagedReply(firstPage, 2);
        if (page === 2) return pagedReply(secondPage, 2);
        throw new Error(`Unexpected path ${options.path}`);
    });
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    mounted.push({ root, host });
    act(() => root.render(<CollectionManager />));
    await flush();

    expect(fetchMock.mock.calls.map(([options]) => options.path)).toEqual([
        'collections?per_page=100&page=1',
        'collections?per_page=100&page=2',
    ]);
    expect(host.textContent).toContain('Collection 1');
    expect(host.textContent).toContain('Collection 100');
    expect(host.textContent).toContain('Collection 101');
    expect(host.textContent).toContain('Collection 150');
    expect(host.querySelectorAll('button[title="Edit"]')).toHaveLength(150);
});

test('exceeding the page bound reports an error instead of showing a silent subset', async () => {
    fetchMock.mockImplementation(async (options) => {
        const page = Number(new URLSearchParams(options.path?.split('?')[1]).get('page'));
        return pagedReply([row(page)], 21);
    });
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    mounted.push({ root, host });
    act(() => root.render(<CollectionManager />));
    await flush();

    expect(host.textContent).toContain('Could not load collections.');
    expect(host.textContent).not.toContain('Collection 1');
});
