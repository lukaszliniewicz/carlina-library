import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import AccountsList from '../AccountsList';
import {
    inOrder,
    peopleClient,
    type Account,
    type Accounts,
    type Choice,
    type Choices,
    type PeopleClient,
} from '../peopleClient';
import { reachSentence } from '../reachWords';

const mockFetch = jest.fn<(options: { path: string }) => Promise<unknown>>();
jest.mock('@wordpress/api-fetch', () => ({
    __esModule: true,
    default: (options: { path: string }) => mockFetch(options),
}));
const mockSettings = { catalogue_visibility: 'members_only' };
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const account = (more: Partial<Account> = {}): Account => ({
    id: 4,
    name: 'Anna',
    login: 'anna',
    role: 'subscriber',
    role_label: 'Reader',
    sees_all_by_role: false,
    reach: null,
    photo: null,
    chooses_password: false,
    can_be_changed: false,
    ...more,
});
const choice = (id: number, name: string, more: Partial<Choice> = {}): Choice => ({
    id,
    name,
    parent: 0,
    depth: 0,
    hidden: false,
    ...more,
});
const choices: Choices = {
    collections: [
        choice(1, 'Family shelf'),
        choice(4, 'Bedtime', { parent: 1, depth: 1 }),
        choice(3, 'Presents', { hidden: true }),
    ],
    categories: [choice(25, 'Children')],
};
const people = (accounts: Account[], total = accounts.length) => ({
    accounts: jest
        .fn<PeopleClient['accounts']>()
        .mockResolvedValue({ accounts, total, page: 1, per_page: 50 }),
    limit: jest.fn<PeopleClient['limit']>(),
    create: jest.fn<PeopleClient['create']>(),
    setRole: jest.fn<PeopleClient['setRole']>(),
    setPassword: jest.fn<PeopleClient['setPassword']>(),
    close: jest.fn<PeopleClient['close']>(),
    choices: jest.fn<PeopleClient['choices']>().mockResolvedValue(choices),
});

let root: Root;
let host: HTMLDivElement;
beforeEach(() => {
    mockFetch.mockReset();
    mockSettings.catalogue_visibility = 'members_only';
    host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});
const show = (what: React.ReactNode) => act(async () => root.render(what));
const press = (name: string) =>
    act(async () =>
        [...host.querySelectorAll('button')]
            .find((each) => (each.getAttribute('aria-label') ?? each.textContent) === name)!
            .click(),
    );
const field = (label: string) =>
    [...host.querySelectorAll('label')].find((each) => each.textContent!.startsWith(label))!
        .control as HTMLInputElement;
const tick = (label: string) => act(async () => field(label).click());

test('the list says what each account sees, and only those who can be limited have a button', async () => {
    const reach = {
        collections: [1, 2, 3, 4].map((id) => ({ id, name: `Shelf ${id}` })),
        categories: [{ id: 25, name: 'Children' }],
    };
    await show(
        <AccountsList
            client={people([
                account(),
                account({ id: 5, name: 'Ben', reach }),
                // A limit from before somebody became a librarian does not count any more.
                account({ id: 6, name: 'Cleo', sees_all_by_role: true, reach }),
            ])}
        />,
    );
    const rows = [...host.querySelectorAll('li')].map((each) => each.textContent);
    expect(rows).toEqual([
        'Annaanna, Reader, sees everythingChange',
        'Benanna, Reader, sees only Shelf 1, Shelf 2, Shelf 3 and 2 moreChange',
        'Cleoanna, Reader, sees everything',
    ]);
    expect(reachSentence({ collections: [], categories: [] })).toBe(
        'sees only what is shared with them',
    );
    expect(host.querySelector('[role="search"]')).toBeNull();
});

test('an account is limited to what is ticked, and what lies beneath comes with it', async () => {
    const client = people([account()]);
    client.limit.mockResolvedValue(
        account({
            reach: {
                collections: [{ id: 1, name: 'Family shelf' }],
                categories: [{ id: 25, name: 'Children' }],
            },
        }),
    );
    await show(<AccountsList client={client} />);
    await press('Change what Anna sees');
    expect(client.choices).not.toHaveBeenCalled();
    expect(host.ownerDocument.activeElement).toBe(field('Everything in the library'));
    await tick('Only what I choose');
    expect(field('Bedtime').disabled).toBe(false);
    await tick('Family shelf');
    expect([field('Bedtime').checked, field('Bedtime').disabled]).toEqual([true, true]);
    expect(host.textContent).toContain('Bedtime (comes with Family shelf)');
    await tick('Children');
    expect(host.textContent).not.toContain('but not its name');
    await tick('Presents');
    expect(host.textContent).toContain('but not its name');
    await tick('Presents');
    // Looking at the other answer loses nothing.
    await tick('Everything in the library');
    await tick('Only what I choose');
    await press('Save');
    expect(client.limit).toHaveBeenCalledWith(4, { collections: [1], categories: [25] });
    expect(host.querySelector('form')).toBeNull();
    expect(host.textContent).toContain('Saved: Anna sees only Family shelf, Children.');
    expect(host.querySelector('li')!.textContent).toContain('sees only Family shelf, Children');
});

test('a save that ends later leaves another open choice alone, and is not undone by an older read', async () => {
    const client = people([account(), account({ id: 5, name: 'Ben', login: 'ben' })], 60);
    let save!: (saved: Account) => void;
    client.limit.mockReturnValueOnce(new Promise((resolve) => (save = resolve)));
    await show(<AccountsList client={client} />);
    let answer!: (found: Accounts) => void;
    client.accounts.mockReturnValueOnce(new Promise((resolve) => (answer = resolve)));
    await press('Next');
    await press('Change what Anna sees');
    await press('Save');
    await press('Change what Ben sees');
    const limited = account({ reach: { collections: [{ id: 1, name: 'Shelf' }], categories: [] } });
    await act(async () => save(limited));
    expect(host.querySelector('form[aria-label="What Ben sees"]')).not.toBeNull();
    expect(host.textContent).toContain('sees only Shelf');
    await act(async () => answer({ accounts: [account()], total: 60, page: 2, per_page: 50 }));
    expect(host.querySelector('li')?.textContent).toContain('sees only Shelf');
});

test('what is being saved cannot be changed, and does not close the form when it is opened again', async () => {
    const client = people([account(), account({ id: 5, name: 'Ben', login: 'ben' })]);
    let save!: (saved: Account) => void;
    client.limit.mockReturnValueOnce(new Promise((resolve) => (save = resolve)));
    await show(<AccountsList client={client} />);
    await press('Change what Anna sees');
    await press('Save');
    expect(field('Only what I choose').matches(':disabled')).toBe(true);
    await press('Change what Ben sees');
    await press('Change what Anna sees');
    await tick('Only what I choose');
    await tick('Family shelf');
    await act(async () => save(account()));
    expect(field('Family shelf').checked).toBe(true);
});

test('what is no longer there is shown until it is taken out', async () => {
    const client = people([
        account({ reach: { collections: [{ id: 77, name: 'Old shelf' }], categories: [] } }),
    ]);
    client.limit.mockResolvedValueOnce(account({ reach: { collections: [], categories: [] } }));
    await show(<AccountsList client={client} />);
    await press('Change what Anna sees');
    await tick('No longer there');
    expect(host.textContent).not.toContain('No longer there');
    await press('Save');
    expect(client.limit).toHaveBeenCalledWith(4, { collections: [], categories: [] });
});

test('the keyboard goes back to the button, also inside a shadow root', async () => {
    const shadow = host.attachShadow({ mode: 'open' });
    act(() => root.unmount());
    root = createRoot(shadow.appendChild(document.createElement('div')));
    await show(<AccountsList client={people([account()])} />);
    const button = (name: string) =>
        [...shadow.querySelectorAll('button')].find(
            (each) => (each.getAttribute('aria-label') ?? each.textContent) === name,
        )!;
    await act(async () => button('Change what Anna sees').click());
    await act(async () => button('Cancel').click());
    await act(() => new Promise<void>((done) => window.requestAnimationFrame(() => done())));
    expect(shadow.activeElement).toBe(button('Change what Anna sees'));
});

test('a limit is taken away, and a refusal keeps what was entered', async () => {
    const client = people([
        account({ reach: { collections: [{ id: 4, name: 'Bedtime' }], categories: [] } }),
    ]);
    client.limit.mockRejectedValueOnce({ message: 'This account is no longer there.' });
    await show(<AccountsList client={client} />);
    await press('Change what Anna sees');
    expect(field('Bedtime').checked).toBe(true);
    await tick('Everything in the library');
    await press('Save');
    expect(client.limit).toHaveBeenCalledWith(4, null);
    expect(host.querySelector('[role="alert"]')!.textContent).toBe(
        'This account is no longer there.',
    );
    expect(field('Everything in the library').checked).toBe(true);
    client.limit.mockResolvedValueOnce(account());
    await press('Save');
    expect(host.textContent).toContain('Saved: Anna sees everything.');
});

test('where the catalogue is open to everybody, the screen says what a choice counts for', async () => {
    const client = people([account({ reach: { collections: [], categories: [] } })]);
    await show(<AccountsList client={client} />);
    await press('Change what Anna sees');
    expect(host.textContent).not.toContain('open to everybody');
    mockSettings.catalogue_visibility = 'public';
    await press('Cancel');
    await press('Change what Anna sees');
    expect(host.textContent).toContain('open to everybody');
});

test('what cannot be read is said, and never shown as no limit', async () => {
    const client = people([account({ reach: { collections: [], categories: [] } })]);
    client.choices.mockRejectedValueOnce(new Error('gone'));
    await show(<AccountsList client={client} />);
    await press('Change what Anna sees');
    expect(host.textContent).toContain('could not be read just now');
    await press('Try again');
    expect(field('Family shelf')).toBeTruthy();

    const answered = (reach: unknown) => ({ accounts: [{ ...account(), reach }], total: 1 });
    for (const reach of [
        undefined,
        [],
        { collections: [] },
        { collections: [1], categories: [] },
    ]) {
        mockFetch.mockResolvedValueOnce(answered(reach));
        await expect(peopleClient.accounts(1, '')).rejects.toThrow('Unexpected answer');
    }
    mockFetch.mockResolvedValueOnce(answered(null));
    await expect(peopleClient.accounts(2, 'a&b')).resolves.toBeTruthy();
    expect(mockFetch.mock.lastCall![0].path).toBe('accounts?page=2&search=a%26b');
});

test('every collection is read, in the order of what holds what', async () => {
    const row = (id: number, parent = 0) => ({
        id: String(id),
        title: `C${id}`,
        parent_id: parent,
    });
    mockFetch.mockImplementation(async ({ path }) =>
        path.startsWith('taxonomies')
            ? [
                  { id: 1, name: 'One', parent: 2 },
                  { id: 2, name: 'Two', parent: 0 },
              ]
            : path.endsWith('page=1')
              ? Array.from({ length: 200 }, (_, index) => row(index + 1))
              : [{ ...row(201, 1), visibility: 'private' }],
    );
    const all = await peopleClient.choices();
    expect(all.collections).toHaveLength(201);
    expect(all.collections[1]).toEqual({
        id: 201,
        name: 'C201',
        parent: 1,
        depth: 1,
        hidden: true,
    });
    expect(all.categories.map(({ id, depth }) => [id, depth])).toEqual([
        [2, 0],
        [1, 1],
    ]);
    // Holders that are gone or hold each other lose nobody.
    const loose = [
        choice(1, 'A', { parent: 9 }),
        choice(2, 'B', { parent: 3 }),
        choice(3, 'C', { parent: 2 }),
    ];
    expect(inOrder(loose).map(({ id, depth }) => [id, depth])).toEqual([
        [1, 0],
        [2, 0],
        [3, 1],
    ]);
});
