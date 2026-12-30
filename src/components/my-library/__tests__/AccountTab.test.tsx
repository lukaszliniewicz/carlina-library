import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import AccountTab from '../AccountTab';
import { accountClient, type AccountClient, type OwnAccount } from '../accountClient';

const mockTransport = jest.fn<(request: Record<string, unknown>) => Promise<unknown>>();
jest.mock('../../../utils/libraryRestTransport', () => ({
    libraryRestTransport: (request: Record<string, unknown>) => mockTransport(request),
}));
const mockSettings = { rest_url: 'https://books.example.org/wp-json/', rest_nonce: 'n' };
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const account = (more: Partial<OwnAccount> = {}): OwnAccount => ({
    login: 'anna',
    name: 'Anna',
    email: '',
    photo: null,
    elsewhere: 0,
    connections: [],
    ...more,
});
const own = (first: OwnAccount) => ({
    read: jest.fn<AccountClient['read']>().mockResolvedValue(first),
    change: jest.fn<AccountClient['change']>(),
    setPhoto: jest.fn<AccountClient['setPhoto']>(),
    removePhoto: jest.fn<AccountClient['removePhoto']>(),
    logOutElsewhere: jest.fn<AccountClient['logOutElsewhere']>(),
    disconnect: jest.fn<AccountClient['disconnect']>(),
});

let root: Root;
let host: HTMLDivElement;
beforeEach(() => {
    window.sessionStorage.clear();
    host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});
const show = (client: AccountClient) =>
    act(async () => root.render(<AccountTab client={client} />));
const section = (title: string) =>
    [...host.querySelectorAll('section')].find(
        (each) => each.querySelector('h3')!.textContent === title,
    )!;
const press = (name: string) =>
    act(async () =>
        [...host.querySelectorAll('button')]
            .find((each) => (each.getAttribute('aria-label') ?? each.textContent) === name)!
            .click(),
    );
const field = (within: string, label: string) =>
    [...section(within).querySelectorAll('label')].find((each) => each.textContent === label)!
        .control as HTMLInputElement;
const type = (within: string, label: string, text: string) =>
    act(async () => {
        const input = field(within, label);
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input,
            text,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
const NAME = 'Name and mail address';

test('a new name needs no password, a new address does', async () => {
    const client = own(account());
    await show(client);
    client.change.mockResolvedValueOnce(account({ name: 'Anna B' }));
    await type(NAME, 'Your name', 'Anna B');
    await press('Save');
    expect(client.change).toHaveBeenLastCalledWith({ display_name: 'Anna B' });
    expect(section(NAME).textContent).toContain('Saved.');

    await type(NAME, 'Mail address', 'anna@example.org');
    await type(NAME, 'Your present password', 'wrong');
    client.change.mockRejectedValueOnce({
        data: { fields: { password: 'This is not your present password.' } },
    });
    await press('Save');
    expect(client.change).toHaveBeenLastCalledWith({
        display_name: 'Anna B',
        email: 'anna@example.org',
        password: 'wrong',
    });
    expect(section(NAME).querySelector('[role="alert"]')!.textContent).toBe(
        'This is not your present password.',
    );
    expect(section('Password').querySelector('[role="alert"]')).toBeNull();
});

test('a new password that is refused is said at its field, and what was typed can be read', async () => {
    const client = own(account());
    await show(client);
    await type('Password', 'Your present password', 'the old one');
    await type('Password', 'New password', 'the old one 2');
    client.change.mockRejectedValueOnce({
        data: { fields: { new_password: 'Use at least 12 characters.' } },
    });
    await press('Change the password');
    expect(client.change).toHaveBeenCalledWith({
        new_password: 'the old one 2',
        password: 'the old one',
    });
    expect(field('Password', 'New password').getAttribute('aria-invalid')).toBe('true');
    expect(field('Password', 'New password').type).toBe('password');
    await act(async () => field('Password', 'Show what I type').click());
    expect(field('Password', 'New password').type).toBe('text');
});

test('after a new password the page that is loaded again says so, once', async () => {
    window.sessionStorage.setItem('free_library_new_password', '1');
    await show(own(account()));
    expect(section('Password').textContent).toContain('Your password is new.');
    act(() => root.unmount());
    root = createRoot(host);
    await show(own(account()));
    expect(section('Password').textContent).not.toContain('Your password is new.');
});

test('a picture is sent and can be taken away', async () => {
    const client = own(account());
    await show(client);
    const file = new File(['x'], 'me.jpg', { type: 'image/jpeg' });
    const input = host.querySelector<HTMLInputElement>('input[type="file"]')!;
    Object.defineProperty(input, 'files', { value: [file] });
    client.setPhoto.mockResolvedValueOnce(account({ photo: 'https://books.example.org/a.jpg' }));
    await act(async () => input.dispatchEvent(new Event('change', { bubbles: true })));
    expect(client.setPhoto).toHaveBeenCalledWith(file);
    expect(section('Picture').querySelector('img')!.src).toBe('https://books.example.org/a.jpg');
    client.removePhoto.mockResolvedValueOnce(account());
    await press('Remove it');
    expect(section('Picture').querySelector('img')).toBeNull();
});

test('what is connected can be disconnected, and other browsers logged out', async () => {
    const app = {
        kind: 'app' as const,
        id: '3',
        name: 'KOReader',
        created: null,
        last_used: null,
    };
    const client = own(account({ elsewhere: 2, connections: [app] }));
    await show(client);
    const connected = 'Connected to your account';
    expect(section(connected).textContent).toContain('KOReadernot used yet');
    client.disconnect.mockRejectedValueOnce(new Error('Unexpected answer'));
    await press('Disconnect KOReader');
    expect(section(connected).querySelector('[role="alert"]')!.textContent).toBe(
        'That did not work. Try again in a moment.',
    );
    client.disconnect.mockResolvedValueOnce(account({ elsewhere: 2 }));
    await press('Disconnect KOReader');
    expect(client.disconnect).toHaveBeenLastCalledWith(app);
    expect(section(connected).textContent).toContain('KOReader is disconnected.');
    client.logOutElsewhere.mockResolvedValueOnce(account());
    await press('Log out there');
    expect(section(connected).textContent).toContain('You are logged out everywhere else.');
});

test('an account that cannot be read is asked for again', async () => {
    const client = own(account());
    client.read.mockRejectedValueOnce(new Error('gone'));
    await show(client);
    expect(host.textContent).toContain('could not be read just now');
    await press('Try again');
    expect(field(NAME, 'Your name').value).toBe('Anna');
});

test('the client passes on why something was refused, and trusts no other answer', async () => {
    const client = accountClient(mockSettings);
    mockTransport.mockResolvedValueOnce({ ok: true, data: account() });
    await expect(client.disconnect({ kind: 'app', id: '3' } as never)).resolves.toEqual(account());
    expect(mockTransport).toHaveBeenLastCalledWith(
        expect.objectContaining({ path: 'account/connections/app/3', method: 'DELETE' }),
    );
    const refusal = { code: 'account_tries', message: 'Later.' };
    mockTransport.mockResolvedValueOnce({ ok: false, data: refusal });
    await expect(client.change({ display_name: 'A' })).rejects.toBe(refusal);
    mockTransport.mockResolvedValueOnce({ ok: true, data: { login: 'anna' } });
    await expect(client.read()).rejects.toThrow('Unexpected answer');
});

test('what is saved is saved, also when the server cannot say what is connected', async () => {
    const app = {
        kind: 'app' as const,
        id: '3',
        name: 'Reader on the tablet',
        created: null,
        last_used: null,
    };
    const client = own(account({ connections: [app] }));
    await show(client);
    client.change.mockResolvedValueOnce({ ...account({ name: 'Anna B' }), connections: null });
    await type(NAME, 'Your name', 'Anna B');
    await press('Save');
    expect(section(NAME).textContent).toContain('Saved.');
    expect(host.textContent).toContain('Reader on the tablet');
    client.disconnect.mockResolvedValueOnce({ ...account(), connections: null });
    await press('Disconnect Reader on the tablet');
    expect(host.textContent).toContain('Reader on the tablet is disconnected.');
    expect(host.textContent).toContain('No reading app or assistant is connected.');
});
