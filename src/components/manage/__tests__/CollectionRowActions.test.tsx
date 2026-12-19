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
const mount = () => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    mounted.push({ root, host });
    act(() => root.render(<CollectionManager />));
    return { host };
};
const flush = () =>
    act(async () => {
        for (let n = 0; n < 16; n++) await Promise.resolve();
    });

beforeEach(() => {
    mockNotify.mockReset();
    fetchMock
        .mockReset()
        .mockResolvedValue([{ id: '17', parent_id: '0', title: 'Selected collection' }]);
});
afterEach(() => {
    for (const { root, host } of mounted.splice(0)) {
        act(() => root.unmount());
        host.remove();
    }
});

test('collection row actions stay visible on touch and keyboard focus and name the collection', async () => {
    const view = mount();
    await flush();

    const edit = view.host.querySelector<HTMLButtonElement>('button[title="Edit"]');
    const embed = view.host.querySelector<HTMLButtonElement>('button[title="Embed Collection"]');
    const remove = view.host.querySelector<HTMLButtonElement>('button[title="Delete"]');
    expect(edit).not.toBeNull();
    expect(embed).not.toBeNull();
    expect(remove).not.toBeNull();

    const actions = edit!.parentElement!;
    expect(actions.className).toContain('opacity-100');
    expect(actions.className).toContain('md:opacity-0');
    expect(actions.className).toContain('md:group-hover:opacity-100');
    expect(actions.className).toContain('md:group-focus-within:opacity-100');

    for (const [button, label] of [
        [embed!, 'Embed Selected collection'],
        [edit!, 'Edit Selected collection'],
        [remove!, 'Delete Selected collection'],
    ] as const) {
        expect(button.getAttribute('type')).toBe('button');
        expect(button.getAttribute('aria-label')).toBe(label);
    }
});
