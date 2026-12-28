import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import InvitationsManager from '../InvitationsManager';
import InvitedPage from '../InvitedPage';
import type {
    Invitation,
    Invitations,
    InvitationsClient,
    InvitedClient,
} from '../invitationsClient';

const mockConfirm = jest.fn<() => Promise<boolean>>();
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: () => undefined, confirm: mockConfirm }),
}));
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => ({ catalogue_visibility: 'members_only' }),
}));
jest.mock('../../appearance/AppearanceSurface', () => ({
    __esModule: true,
    default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const TOKEN = `fi_${'a'.repeat(43)}`;
const invitation = (more: Partial<Invitation> = {}): Invitation => ({
    id: 4,
    name: 'Anna',
    email: '',
    role: 'subscriber',
    created_at: '2026-03-01T10:00:00Z',
    by_name: 'The owner',
    ends_at: '2026-03-08T10:00:00Z',
    state: 'open',
    used_at: null,
    user_name: null,
    mail: 'none',
    reach: null,
    ...more,
});
const answer = (invitations: Invitation[], more: Partial<Invitations> = {}): Invitations => ({
    invitations,
    total: invitations.length,
    page: 1,
    per_page: 50,
    mail_works: null,
    ...more,
});

let root: Root;
let host: HTMLDivElement;
beforeEach(() => {
    mockConfirm.mockReset();
    host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
    window.location.hash = '';
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});
const show = (what: React.ReactNode) => act(async () => root.render(what));
const press = (name: string) =>
    act(async () =>
        [...host.querySelectorAll('button')].find((each) => each.textContent === name)!.click(),
    );
const field = (label: string) =>
    [...host.querySelectorAll('label')].find((each) => each.textContent!.startsWith(label))!
        .control as HTMLInputElement;
const fill = (label: string, value: string) =>
    act(async () => {
        const input = field(label);
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input,
            value,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });

function manager(invitations: Invitation[], more: Partial<Invitations> = {}) {
    return {
        all: jest.fn<InvitationsClient['all']>().mockResolvedValue(answer(invitations, more)),
        create: jest.fn<InvitationsClient['create']>(),
        end: jest.fn<InvitationsClient['end']>().mockResolvedValue({}),
    };
}

test('an invitation is made for somebody, as a reader unless said otherwise, and its address is shown', async () => {
    const client = manager([]);
    client.create.mockResolvedValue({
        invitation: invitation(),
        url: `https://library.example/invited/#${TOKEN}`,
    });
    await show(<InvitationsManager client={client} />);
    expect(host.textContent).toContain('Nobody has been invited yet.');
    await press('Invite somebody');
    expect(host.ownerDocument.activeElement).toBe(field('Who is it for?'));
    await fill('Who is it for?', ' Anna ');
    await press('Make the invitation');
    expect(client.create).toHaveBeenCalledWith({
        name: 'Anna',
        role: 'subscriber',
        email: '',
        reach: null,
    });
    expect(host.querySelector<HTMLInputElement>('input[readonly]')!.value).toContain(TOKEN);
    expect(host.textContent).toContain('Copy it now: it is not shown again.');
    expect(client.all).toHaveBeenCalledTimes(2);
});

test('what became of the mail is said', async () => {
    const client = manager([], { mail_works: false });
    client.create.mockResolvedValue({
        invitation: invitation({ email: 'anna@example.org', role: 'editor', mail: 'failed' }),
        url: `https://library.example/invited/#${TOKEN}`,
    });
    await show(<InvitationsManager client={client} />);
    await press('Invite somebody');
    expect(host.textContent).toContain('The last mail from this library could not be sent.');
    await fill('Who is it for?', 'Anna');
    await fill('Mail address', 'anna@example.org');
    await act(async () => field('Librarian').click());
    await press('Make the invitation');
    expect(client.create).toHaveBeenCalledWith({
        name: 'Anna',
        role: 'editor',
        email: 'anna@example.org',
        reach: null,
    });
    expect(host.textContent).toContain('The mail could not be sent.');
});

test('what the account sees can be chosen with the invitation, except for a librarian', async () => {
    const client = manager([
        invitation({ reach: { collections: [{ id: 7, name: 'Family shelf' }], categories: [] } }),
    ]);
    client.create.mockResolvedValue({
        invitation: invitation(),
        url: `https://library.example/invited/#${TOKEN}`,
    });
    const shelf = { id: 7, name: 'Family shelf', parent: 0, depth: 0, hidden: false };
    const people = { choices: async () => ({ collections: [shelf], categories: [] }) };
    await show(<InvitationsManager client={client} people={people} />);
    expect(host.textContent).toContain('Reader, sees only Family shelf');
    const invite = async (role: string) => {
        await press('Invite somebody');
        await fill('Who is it for?', 'Anna');
        await act(async () => field('Only what I choose').click());
        await act(async () => field('Family shelf').click());
        await act(async () => field(role).click());
    };
    await invite('Contributor');
    await press('Make the invitation');
    expect(client.create.mock.lastCall![0].reach).toEqual({ collections: [7], categories: [] });
    await invite('Librarian');
    expect(host.textContent).not.toContain('What can they see?');
    await press('Make the invitation');
    expect(client.create.mock.lastCall![0].reach).toBeNull();
});

test('the list says what became of each, and only an open one can be taken back', async () => {
    const client = manager([
        invitation(),
        invitation({
            id: 5,
            name: 'Ben',
            state: 'used',
            used_at: '2026-03-02T10:00:00Z',
            user_name: 'ben',
        }),
        invitation({ id: 6, name: 'Cleo', state: 'over' }),
        invitation({ id: 7, name: 'Dora', state: 'ended' }),
    ]);
    await show(<InvitationsManager client={client} />);
    const rows = [...host.querySelectorAll('li')].map((each) => each.textContent);
    expect(rows[0]).toMatch(/Anna.*Reader, open until/);
    expect(rows[1]).toMatch(/Ben.*used by ben on/);
    expect(rows[2]).toMatch(/Cleo.*ran out on/);
    expect(rows[3]).toMatch(/Dora.*taken back/);
    expect(host.querySelectorAll('li button')).toHaveLength(1);
    mockConfirm.mockResolvedValue(false);
    await press('Take back');
    expect(client.end).not.toHaveBeenCalled();
    mockConfirm.mockResolvedValue(true);
    let shown = () => undefined as void;
    client.all.mockReturnValueOnce(
        new Promise((resolve) => {
            shown = () => resolve(answer([]));
        }),
    );
    await press('Take back');
    expect(client.end).toHaveBeenCalledWith(4);
    // Told once the list shows it.
    expect(host.textContent).not.toContain('The invitation is taken back.');
    await act(async () => shown());
    expect(host.textContent).toContain('The invitation is taken back.');
});

/** A promise and the ways to settle it. */
function later<T>() {
    let resolve!: (value: T) => void;
    let reject!: (reason: unknown) => void;
    const promise = new Promise<T>((yes, no) => ((resolve = yes), (reject = no)));
    return { promise, resolve, reject };
}

test('only the newest page counts, and a read that works takes back what a failed one said', async () => {
    const client = manager([invitation({ name: 'First' })], { total: 150 });
    await show(<InvitationsManager client={client} />);
    const second = later<Invitations>();
    const third = later<Invitations>();
    client.all.mockReturnValueOnce(second.promise).mockReturnValueOnce(third.promise);
    await press('Next');
    await press('Next');
    await act(async () => third.resolve(answer([invitation({ name: 'Third' })], { total: 150 })));
    await act(async () => second.resolve(answer([invitation({ name: 'Second' })], { total: 150 })));
    expect(host.textContent).toContain('Third');
    expect(host.textContent).not.toContain('Second');
    client.all.mockRejectedValueOnce(new Error('down'));
    await press('Previous');
    expect(host.querySelector('[role="alert"]')!.textContent).toContain('could not be read');
    await press('Previous');
    expect(host.querySelector('[role="alert"]')).toBeNull();
});

test('a first read that fails is not waited for any longer', async () => {
    const client = manager([]);
    client.all.mockRejectedValue(new Error('down'));
    await show(<InvitationsManager client={client} />);
    expect(host.querySelector('[role="alert"]')!.textContent).toContain('could not be read');
    expect(host.textContent).not.toContain('Loading invitations');
});

test('no other page is opened while a change is being made', async () => {
    const client = manager([invitation()], { total: 150 });
    await show(<InvitationsManager client={client} />);
    const ending = later<object>();
    client.end.mockReturnValueOnce(ending.promise);
    mockConfirm.mockResolvedValue(true);
    await press('Take back');
    await press('Next');
    expect(host.textContent).toContain('Page 1 of 3');
    await act(async () => ending.resolve({}));
    await press('Next');
    expect(host.textContent).toContain('Page 2 of 3');
    expect(client.all.mock.calls.map(([page]) => page)).toEqual([1, 1, 2]);
});

const welcome = {
    library: 'A shelf',
    name: 'Anna',
    email: 'anna@example.org',
    ends_at: '2026-03-08T10:00:00Z',
};
const invited = () => ({
    read: jest.fn<InvitedClient['read']>().mockResolvedValue(welcome),
    accept: jest.fn<InvitedClient['accept']>().mockResolvedValue('https://library.example/'),
});

test('somebody invited makes their account and goes to the library', async () => {
    window.location.hash = `#${TOKEN}`;
    const client = invited();
    const leave = jest.fn();
    await show(<InvitedPage home="https://library.example/" client={client} leave={leave} />);
    expect(client.read).toHaveBeenCalledWith(TOKEN);
    expect(host.textContent).toContain('Welcome, Anna.');
    expect(field('Mail address').value).toBe('anna@example.org');
    await fill('Name to log in with', 'anna');
    await fill('Password', ' twelve signs ');
    expect(field('Password').type).toBe('password');
    client.accept.mockRejectedValueOnce({
        code: 'invitation_fields',
        data: { fields: { login: 'This name is taken.' } },
    });
    await press('Make my account');
    expect(host.textContent).toContain('This name is taken.');
    expect(host.ownerDocument.activeElement).toBe(field('Name to log in with'));
    expect(leave).not.toHaveBeenCalled();
    await fill('Name to log in with', 'anna2');
    await press('Make my account');
    expect(client.accept).toHaveBeenLastCalledWith(TOKEN, {
        login: 'anna2',
        email: 'anna@example.org',
        password: ' twelve signs ',
        display_name: 'Anna',
    });
    expect(leave).toHaveBeenCalledWith('https://library.example/');
});

test.each([
    ['', null, 'This invitation is not complete'],
    ['#fi_short', null, 'This invitation is not complete'],
    [`#${TOKEN}`, { code: 'invitation_closed' }, 'This invitation is not open any more'],
    [`#${TOKEN}`, { code: 'invitation_logged_in' }, 'You are logged in already'],
    [`#${TOKEN}`, { code: 'fetch_error' }, 'That did not work'],
])('the address %s with %j says why it does not open', async (hash, reason, title) => {
    window.location.hash = hash;
    const client = invited();
    if (reason) client.read.mockRejectedValue(reason);
    await show(<InvitedPage home="https://library.example/" client={client} />);
    expect(host.querySelector('h1')!.textContent).toBe(title);
    expect(host.querySelector('form')).toBeNull();
});

test.each([
    ['is refused', { code: 'invitation_closed' }],
    ['arrives', null],
])('what is said of an earlier invitation does not count when it %s late', async (_, reason) => {
    const other = `fi_${'b'.repeat(43)}`;
    window.location.hash = `#${TOKEN}`;
    const client = invited();
    const first = later<typeof welcome>();
    client.read.mockReturnValueOnce(first.promise);
    await show(<InvitedPage home="https://library.example/" client={client} />);
    client.read.mockResolvedValueOnce({ ...welcome, name: 'Ben', email: 'ben@example.org' });
    await act(async () => {
        window.location.hash = `#${other}`;
        window.dispatchEvent(new HashChangeEvent('hashchange'));
    });
    await act(async () => (reason ? first.reject(reason) : first.resolve(welcome)));
    expect(client.read).toHaveBeenLastCalledWith(other);
    expect(host.textContent).toContain('Welcome, Ben.');
    expect(field('Mail address').value).toBe('ben@example.org');
});
