import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { MemoryRouter } from 'react-router-dom';
import PrivateWorks from '../PrivateWorks';
import type {
    PrivateWork,
    PrivateWorks as Answer,
    PrivateWorksClient,
} from '../privateWorksClient';

const mockConfirm = jest.fn<(options: { message: string }) => Promise<boolean>>();
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: () => undefined, confirm: mockConfirm }),
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const work = (id: number, more: Partial<PrivateWork> = {}): PrivateWork => ({
    id,
    title: `Diary ${id}`,
    owner: { id: 7, name: 'Ben' },
    added: '2026-12-20T10:00:00Z',
    people: 0,
    link: false,
    mine: false,
    draft: false,
    slug: null,
    ...more,
});
const page = (works: PrivateWork[], more: Partial<Answer> = {}): Answer => ({
    works,
    total: works.length,
    per_page: 50,
    owners: works.length ? [{ id: 7, name: 'Ben', works: works.length }] : [],
    without_owner: { works: 0, collections: 0 },
    ...more,
});
const server = (answer: Answer) => ({
    list: jest.fn<PrivateWorksClient['list']>().mockResolvedValue(answer),
    letIn: jest.fn<PrivateWorksClient['letIn']>(),
    takeOver: jest.fn<PrivateWorksClient['takeOver']>(),
});

let host: HTMLDivElement;
let root: Root;
const settle = () =>
    act(async () => {
        await new Promise((done) => window.setTimeout(done, 30));
    });
const show = async (client: PrivateWorksClient) => {
    await act(async () =>
        root.render(
            <MemoryRouter>
                <PrivateWorks me={1} client={client} />
            </MemoryRouter>,
        ),
    );
    await settle();
};
const press = async (name: string) => {
    const button = [...host.querySelectorAll('button')].find(
        (each) => (each.getAttribute('aria-label') ?? each.textContent)?.trim() === name,
    );
    if (!button) throw new Error(`No button "${name}" in: ${host.textContent}`);
    await act(async () => button.click());
    await settle();
};

beforeEach(() => {
    host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
    mockConfirm.mockReset().mockResolvedValue(true);
});
afterEach(async () => {
    await act(async () => root.unmount());
    host.remove();
});

test('titles are shown only to whoever asks for them', async () => {
    await show(server(page([work(1), work(2)])));
    expect(host.textContent).toContain('2 private items');
    expect(host.textContent).not.toContain('Diary');
    await press('Show the titles');
    expect(host.textContent).toContain('Diary 1');
    expect(host.textContent).toContain('Ben, ');
});

test('whoever lets themselves in is told that the owner sees it, and then has the way there', async () => {
    const client = server(page([work(1), work(2, { people: 2, link: true })]));
    const opened = work(1, { people: 1, slug: 'work-12ab' });
    client.letIn.mockImplementation(async () => {
        client.list.mockResolvedValue(page([opened, work(2, { people: 2, link: true })]));
        return opened;
    });
    await show(client);
    await press('Show the titles');
    expect(host.textContent).toContain('shared with 2 people, shared by a link');

    mockConfirm.mockResolvedValueOnce(false);
    await press('Let me into Diary 1');
    expect(mockConfirm.mock.lastCall![0].message).toContain('Ben will find your name');
    expect(client.letIn).not.toHaveBeenCalled();

    await press('Let me into Diary 1');
    expect(client.letIn).toHaveBeenCalledWith(1);
    const link = host.querySelector<HTMLAnchorElement>('a[href="/item/work-12ab"]');
    expect(link?.getAttribute('aria-label')).toBe('Open Diary 1');
    expect(host.ownerDocument.activeElement).toBe(link);
    expect(host.textContent).toContain('shared with 1 person');
});

test('the list that opens takes the place of the button, and an older one changes nothing back', async () => {
    const client = server(page([work(1)]));
    await show(client);
    await press('Show the titles');
    const whose = host.querySelector('select')!;
    expect(host.ownerDocument.activeElement).toBe(whose);

    // Asked for before she let herself in, and answered after it.
    let late: (answer: Answer) => void = () => undefined;
    client.list.mockImplementationOnce(() => new Promise((resolve) => (late = resolve)));
    await act(async () => {
        whose.value = '7';
        whose.dispatchEvent(new Event('change', { bubbles: true }));
    });
    const open = work(1, { people: 1, slug: 'work-12ab' });
    client.letIn.mockResolvedValue(open);
    client.list.mockResolvedValue(page([open]));
    await press('Let me into Diary 1');
    await act(async () => late(page([work(1)])));
    await settle();
    expect(client.list).toHaveBeenLastCalledWith(7, '', 1);
    expect(host.querySelector('a[href="/item/work-12ab"]')).not.toBeNull();
});

test('what accounts that are gone have left can be taken over', async () => {
    const left = page([work(3, { owner: null })], {
        owners: [],
        without_owner: { works: 1, collections: 2 },
    });
    const client = server(left);
    client.takeOver.mockResolvedValue({ works: 1, collections: 2 });
    await show(client);
    expect(host.textContent).toContain('have left 1 private item and 2 private collections.');
    await press('Show the titles');
    // There is nobody whose name could be told, so it is taken over first.
    expect(host.textContent).toContain('Diary 3');
    expect(host.textContent).not.toContain('Let me in');

    client.list.mockResolvedValue(page([]));
    await press('Take them over');
    expect(client.takeOver).toHaveBeenCalledWith(1);
    expect(host.querySelector('[role="status"]')?.textContent).toBe(
        'Yours now: 1 private item and 2 private collections.',
    );
    expect(host.textContent).not.toContain('Accounts that are gone have left');
});

test('a draft is named, and nobody is let into it', async () => {
    await show(server(page([work(4, { draft: true })])));
    await press('Show the titles');
    expect(host.textContent).toContain('a draft');
    expect(host.textContent).not.toContain('Let me in');
});

test('one looks at the works of one person, and a refusal is told', async () => {
    const client = server(page([work(1)]));
    client.letIn.mockRejectedValue({ message: 'This item is not private any more.' });
    await show(client);
    await press('Show the titles');
    const whose = host.querySelector('select')!;
    await act(async () => {
        whose.value = '7';
        whose.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await settle();
    expect(client.list).toHaveBeenLastCalledWith(7, '', 1);
    await press('Let me into Diary 1');
    expect(host.querySelector('[role="alert"]')?.textContent).toBe(
        'This item is not private any more.',
    );
});
