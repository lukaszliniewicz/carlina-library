import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import LinksManager from '../LinksManager';
import type { AllLinks, ShareLink, ShareLinksClient } from '../../sharing/shareLinksClient';

jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ confirm: () => Promise.resolve(true) }),
}));
(globalThis as any).IS_REACT_ACT_ENVIRONMENT = true;

const link = (number: number, changes: Partial<ShareLink> = {}): ShareLink => ({
    id: `link-${number}`,
    type: 'item',
    object_id: number,
    title: `Work ${number}`,
    name: `Reader ${number}`,
    by_name: 'Grace',
    mine: true,
    created_at: '2026-12-01T10:00:00Z',
    ends_at: null,
    ended_at: null,
    last_used_at: null,
    state: 'open',
    ...changes,
});
const all = (links: ShareLink[], changes: Partial<AllLinks> = {}): AllLinks => ({
    links,
    total: links.length,
    page: 1,
    per_page: 50,
    earlier: null,
    ...changes,
});
const client = {
    of: jest.fn<ShareLinksClient['of']>(),
    all: jest.fn<ShareLinksClient['all']>(),
    create: jest.fn<ShareLinksClient['create']>(),
    end: jest.fn<ShareLinksClient['end']>(),
    endEarlier: jest.fn<ShareLinksClient['endEarlier']>(),
};
let root: Root;
const render = async () => {
    await act(async () => root.render(<LinksManager client={client} />));
};
const button = (label: string) =>
    Array.from(document.querySelectorAll('button')).find(
        (element) => (element.getAttribute('aria-label') ?? element.textContent) === label,
    )!;
const press = (label: string) => act(async () => button(label).click());
const text = () => document.body.textContent;

beforeEach(() => {
    document.body.innerHTML = '<div id="test-root"></div>';
    root = createRoot(document.getElementById('test-root')!);
    jest.resetAllMocks();
});
afterEach(() => act(() => root.unmount()));

test('lists what each link opens, and the ended ones only when asked', async () => {
    client.all.mockResolvedValue(
        all([link(1), link(2, { type: 'list', title: 'Ada', mine: false })], {
            earlier: { items: 1, collections: 1, lists: 0 },
        }),
    );
    await render();
    expect(client.all).toHaveBeenLastCalledWith(1, true);
    expect(text()).toContain('Bookmarks of Ada');
    expect(text()).toContain('made by Grace');
    expect(text()).toContain('2 earlier links still open something.');
    await act(async () => document.querySelector<HTMLInputElement>('[type="checkbox"]')!.click());
    expect(client.all).toHaveBeenLastCalledWith(1, false);
});

test('ending the only link of the last page goes back a page', async () => {
    let total = 51;
    client.all.mockImplementation(async (page) =>
        all(page === 1 ? [link(1)] : total > 50 ? [link(51)] : [], { total, page }),
    );
    client.end.mockImplementation(async () => (total = 50));
    await render();
    await press('Next');
    await press('End the link: Reader 51, Work 51');
    expect(client.end).toHaveBeenCalledWith('link-51');
    expect(client.all).toHaveBeenLastCalledWith(1, true);
    expect(text()).toContain('Work 1');
    expect(text()).not.toContain('No link is open.');
});

test('a failure to read can be tried again', async () => {
    client.all.mockRejectedValueOnce(new Error('down')).mockResolvedValue(all([]));
    await render();
    expect(document.querySelector('[role="alert"]')?.textContent).toContain('could not be read');
    await press('Try again');
    expect(document.querySelector('[role="alert"]')).toBeNull();
    expect(text()).toContain('No link is open.');
});
