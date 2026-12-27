import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { ShareLinks } from '../ShareLinks';
import type { ObjectLinks, ShareLink, ShareLinksClient } from '../shareLinksClient';

const mockConfirm = jest.fn<() => Promise<boolean>>();
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ confirm: () => mockConfirm() }),
}));
(globalThis as any).IS_REACT_ACT_ENVIRONMENT = true;

const link = (changes: Partial<ShareLink> = {}): ShareLink => ({
    id: 'one',
    type: 'item',
    object_id: 5,
    title: 'A book',
    name: 'Anna',
    by_name: 'Me',
    mine: true,
    created_at: '2026-12-01T10:00:00Z',
    ends_at: null,
    last_day: null,
    ended_at: null,
    last_used_at: null,
    state: 'open',
    ...changes,
});
const has = (changes: Partial<ObjectLinks> = {}): ObjectLinks => ({
    links: [],
    earlier: false,
    may_create: true,
    visible: null,
    ...changes,
});
const client = {
    of: jest.fn<ShareLinksClient['of']>(),
    all: jest.fn<ShareLinksClient['all']>(),
    create: jest.fn<ShareLinksClient['create']>(),
    end: jest.fn<ShareLinksClient['end']>(),
    endEarlier: jest.fn<ShareLinksClient['endEarlier']>(),
};
const clipboard = jest.fn<(value: string) => Promise<void>>();
let root: Root;
const render = async (id = 5) => {
    await act(async () => root.render(<ShareLinks type="item" id={id} client={client} />));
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
    mockConfirm.mockResolvedValue(true);
    client.of.mockResolvedValue(has());
    Object.defineProperty(navigator, 'clipboard', {
        configurable: true,
        value: { writeText: clipboard },
    });
});
afterEach(() => act(() => root.unmount()));

test('a new link shows its address once, to be copied', async () => {
    client.create.mockResolvedValue({
        link: link(),
        url: 'https://library.example/shared#fl_new',
    });
    await render();
    await press('New link');
    const name = document.querySelector<HTMLInputElement>('input[placeholder]')!;
    await act(async () => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            name,
            ' Anna ',
        );
        name.dispatchEvent(new Event('input', { bubbles: true }));
    });
    await act(async () => document.querySelector<HTMLInputElement>('[type="checkbox"]')!.click());
    await press('Make the link');
    expect(client.create).toHaveBeenCalledWith({
        type: 'item',
        id: 5,
        name: 'Anna',
        ends_on: null,
    });
    expect(document.querySelector<HTMLInputElement>('input[readonly]')?.value).toBe(
        'https://library.example/shared#fl_new',
    );
    await press('Copy');
    expect(clipboard).toHaveBeenCalledWith('https://library.example/shared#fl_new');
    await press('New link');
    expect(document.querySelector('input[readonly]')).toBeNull();
});

test('an address made for one work does not turn up under another', async () => {
    let answer!: (value: { link: ShareLink; url: string }) => void;
    client.create.mockReturnValue(new Promise((resolve) => (answer = resolve)));
    await render();
    await press('New link');
    await press('Make the link');
    await render(6);
    await act(async () => answer({ link: link(), url: 'https://library.example/shared#fl_old' }));
    expect(document.querySelector('input[readonly]')).toBeNull();
});

test('a link ends only after the question, and so does the earlier one', async () => {
    client.of.mockResolvedValue(has({ links: [link()], earlier: true }));
    mockConfirm.mockResolvedValueOnce(false);
    await render();
    await press('End the link: Anna');
    expect(client.end).not.toHaveBeenCalled();
    await press('End the link: Anna');
    expect(client.end).toHaveBeenCalledWith('one');
    expect(text()).toContain('The link has ended.');
    await press('End the earlier link');
    expect(client.endEarlier).toHaveBeenCalledWith('item', 5);
});

test('a refusal is shown in the words of the server', async () => {
    client.create.mockRejectedValue({ message: 'You may not share this.' });
    await render();
    await press('New link');
    await press('Make the link');
    expect(document.querySelector('[role="alert"]')?.textContent).toBe('You may not share this.');
});

test.each([
    [
        'the server knows nothing to share',
        () => client.of.mockRejectedValue({ data: { status: 404 } }),
    ],
    [
        'the person may not make a link and there is none',
        () => client.of.mockResolvedValue(has({ may_create: false })),
    ],
])('nothing is shown when %s', async (_why, arrange) => {
    arrange();
    await render();
    expect(document.getElementById('test-root')!.innerHTML).toBe('');
});
