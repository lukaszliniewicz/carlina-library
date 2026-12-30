/** Adding somebody, and what an administrator changes in an account. */
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import AccountsList from '../AccountsList';
import { peopleClient, type Account, type PeopleClient } from '../peopleClient';
import { madeUpPassword } from '../passwords';

const mockFetch = jest.fn<(options: Record<string, unknown>) => Promise<unknown>>();
jest.mock('@wordpress/api-fetch', () => ({
    __esModule: true,
    default: (options: Record<string, unknown>) => mockFetch(options),
}));
const mockSettings: { catalogue_visibility: string; own_works?: boolean } = {
    catalogue_visibility: 'members_only',
};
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
    can_be_changed: true,
    ...more,
});
const people = (accounts: Account[]) => ({
    accounts: jest
        .fn<PeopleClient['accounts']>()
        .mockResolvedValue({ accounts, total: accounts.length, page: 1, per_page: 50 }),
    limit: jest.fn<PeopleClient['limit']>(),
    create: jest.fn<PeopleClient['create']>(),
    setRole: jest.fn<PeopleClient['setRole']>(),
    setPassword: jest.fn<PeopleClient['setPassword']>(),
    close: jest.fn<PeopleClient['close']>(),
    choices: jest
        .fn<PeopleClient['choices']>()
        .mockResolvedValue({ collections: [], categories: [] }),
});

let root: Root;
let host: HTMLDivElement;
beforeEach(() => {
    host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});
const show = (client: PeopleClient) =>
    act(async () =>
        root.render(<AccountsList client={client} adding address="https://books.example.org/" />),
    );
const button = (name: string) =>
    [...host.querySelectorAll('button')].find(
        (each) => (each.getAttribute('aria-label') ?? each.textContent) === name,
    )!;
const press = (name: string) => act(async () => button(name).click());
const field = (label: string) =>
    [...host.querySelectorAll('label')].find((each) => each.textContent!.startsWith(label))!
        .control as HTMLInputElement;
const tick = (label: string) => act(async () => field(label).click());
const type = (label: string, text: string) =>
    act(async () => {
        const input = field(label);
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input,
            text,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
const refusal = () => host.querySelector('[role="alert"]')?.textContent;
const PASSWORD = /^(?:[bdfghjkmnprstvwz][aeiu]){2}(?:-(?:[bdfghjkmnprstvwz][aeiu]){2}){4}$/;

test('a password that is made up can be read out, and is another one each time', () => {
    const some = Array.from({ length: 50 }, madeUpPassword);
    for (const each of some) expect(each).toMatch(PASSWORD);
    expect(new Set(some).size).toBe(50);
});

test('somebody is added, and what they need is shown once', async () => {
    const client = people([account({ can_be_changed: false })]);
    client.create.mockResolvedValue(
        account({ id: 9, name: 'Ben', login: 'ben', chooses_password: true }),
    );
    await show(client);
    await press('Add somebody');
    expect(host.ownerDocument.activeElement).toBe(field('Name'));
    await type('Name', ' Ben ');
    await type('User name', 'ben');
    await press('Make one up');
    const password = field('Password').value;
    expect(password).toMatch(PASSWORD);
    await press('Make the account');
    expect(client.create).toHaveBeenCalledWith({
        display_name: 'Ben',
        login: 'ben',
        email: '',
        password,
        role: 'subscriber',
        reach: null,
        choose: true,
    });
    const given = host.querySelector('textarea')!;
    expect(given.value).toBe(
        `The library: https://books.example.org/\nUser name: ben\nPassword: ${password}`,
    );
    expect(host.ownerDocument.activeElement).toBe(given);
    expect(client.accounts).toHaveBeenCalledTimes(2);
    await press('Done');
    expect(host.innerHTML).not.toContain(password);
});

test('a refusal stands at its field and keeps what was typed', async () => {
    const client = people([account()]);
    client.create.mockRejectedValueOnce({
        message: 'Look at these fields.',
        data: { fields: { login: 'This user name is taken.' } },
    });
    await show(client);
    await press('Add somebody');
    await type('Name', 'Ben');
    await type('User name', 'anna');
    await type('Password', 'long enough for it');
    await press('Make the account');
    expect(host.textContent).toContain('This user name is taken.');
    expect(host.ownerDocument.activeElement).toBe(field('User name'));
    expect([field('Name').value, field('Password').value]).toEqual(['Ben', 'long enough for it']);
    expect(refusal()).toBeUndefined();
});

test('a role is saved once another one is chosen', async () => {
    const client = people([account()]);
    client.setRole.mockResolvedValue(
        account({ role: 'editor', role_label: 'Librarian', sees_all_by_role: true }),
    );
    await show(client);
    await press('Change the account of Anna');
    expect(button('Save the role').disabled).toBe(true);
    await tick('Librarian');
    await press('Save the role');
    expect(client.setRole).toHaveBeenCalledWith(4, 'editor');
    expect(host.textContent).toContain('Saved: Anna, Librarian.');
    // What somebody sees is no question for librarians.
    await press('Change the account of Anna');
    expect(host.textContent).not.toContain('What they see');
});

test('a new password is passed on, and programs are disconnected only when asked', async () => {
    const client = people([account()]);
    client.setPassword.mockRejectedValueOnce({
        data: { fields: { password: 'Use at least 12 characters.' } },
    });
    client.setPassword.mockResolvedValueOnce(account({ chooses_password: true }));
    await show(client);
    await press('Change the account of Anna');
    await type('Password', 'another one here');
    await press('Set this password');
    expect(refusal()).toBe('Use at least 12 characters.');
    expect(client.setPassword).toHaveBeenLastCalledWith(4, 'another one here', true, false);
    await tick('Also disconnect');
    await tick('They choose their own');
    await press('Set this password');
    expect(client.setPassword).toHaveBeenLastCalledWith(4, 'another one here', false, true);
    expect(host.querySelector('textarea')!.value).toContain('Password: another one here');
    expect(host.querySelector('li')!.textContent).toContain('has not chosen a password yet');
});

test('an account is closed after a yes, and what was handed over is said', async () => {
    const client = people([account()]);
    client.close.mockResolvedValue({ works: 12, collections: 1 });
    await show(client);
    await press('Change the account of Anna');
    const close = () =>
        [...host.querySelectorAll('button')].find(
            (each) => each.textContent === 'Close the account',
        )!;
    expect(close().disabled).toBe(true);
    await tick('Yes, close this account');
    await act(async () => close().click());
    expect(client.close).toHaveBeenCalledWith(4);
    expect(host.textContent).toContain(
        'The account of Anna is closed. Now yours: 12 works, 1 collection.',
    );
});

test('each password stays until it is passed on', async () => {
    const client = people([account(), account({ id: 5, name: 'Ben', login: 'ben' })]);
    client.setPassword.mockImplementation((id) =>
        Promise.resolve(id === 4 ? account() : account({ id: 5, name: 'Ben', login: 'ben' })),
    );
    await show(client);
    for (const [name, password] of [
        ['Anna', 'the first for Anna'],
        ['Ben', 'one for Ben to use'],
        ['Anna', 'the second for Anna'],
    ] as const) {
        await press(`Change the account of ${name}`);
        await type('Password', password);
        await press('Set this password');
    }
    const shown = () => host.querySelector('textarea')?.value ?? '';
    expect(shown()).toContain('the second for Anna');
    await press('Done');
    expect(shown()).toContain('one for Ben to use');
    await press('Done');
    expect(shown()).toBe('');
});

test('after the last account of the last page there is a page before it', async () => {
    const client = people([account()]);
    client.accounts.mockResolvedValue({ accounts: [account()], total: 51, page: 1, per_page: 50 });
    await show(client);
    await press('Next');
    expect(client.accounts).toHaveBeenLastCalledWith(2, '');
    client.close.mockResolvedValue({ works: 0, collections: 0 });
    await press('Change the account of Anna');
    await tick('Yes, close this account');
    client.accounts.mockImplementation((page) =>
        Promise.resolve({
            accounts: page === 1 ? [account({ id: 7, name: 'Cleo' })] : [],
            total: 50,
            page,
            per_page: 50,
        }),
    );
    await act(async () =>
        [...host.querySelectorAll('button')]
            .find((each) => each.textContent === 'Close the account')!
            .click(),
    );
    expect(client.accounts).toHaveBeenLastCalledWith(1, '');
    expect(host.textContent).toContain('Cleo');
});

test('where people keep books of their own, the screens say what becomes of them', async () => {
    const before = window.freeLibrarySettings;
    mockSettings.own_works = true;
    window.freeLibrarySettings = { ...before, own_works: true } as typeof before;
    try {
        await show(people([account()]));
        await press('Change the account of Anna');
        expect(host.textContent).toContain('Also adds books of their own');
        expect(host.textContent).toContain('except what others keep to themselves');
        expect(host.textContent).toContain('Private ones stay private, and you can open them');
        expect(host.textContent).not.toContain('Also suggests works');
    } finally {
        delete mockSettings.own_works;
        window.freeLibrarySettings = before;
    }
});

test('nobody is added or changed where accounts are looked after elsewhere', async () => {
    await act(async () =>
        root.render(<AccountsList client={people([account({ can_be_changed: false })])} />),
    );
    expect(button('Add somebody')).toBeUndefined();
    await press('Change what Anna sees');
    expect(host.textContent).not.toContain('New password');
});

test('the requests say what the server expects', async () => {
    mockFetch.mockResolvedValue(account());
    await peopleClient.setRole(4, 'contributor');
    await peopleClient.setPassword(4, 'p', true, false);
    mockFetch.mockResolvedValueOnce({ works: 0, collections: 0 });
    await peopleClient.close(4);
    expect(mockFetch.mock.calls.map(([call]) => call)).toEqual([
        { path: 'accounts/4/role', method: 'PUT', data: { role: 'contributor' } },
        {
            path: 'accounts/4/password',
            method: 'PUT',
            data: { password: 'p', choose: true, disconnect: false },
        },
        { path: 'accounts/4', method: 'DELETE' },
    ]);
});
