/** Connecting and disconnecting a reading app, as a member sees it. */
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import ReadingAppsTab from '../ReadingAppsTab';

const mockSettings = { rest_url: 'https://library.test/wp-json/free-library/v1/', rest_nonce: 'n' };
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
const mockConfirm = jest.fn<(options: unknown) => Promise<boolean>>();
const mockNotify = jest.fn();
const mockNotifications = { confirm: mockConfirm, notify: mockNotify };
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => mockNotifications,
}));
type Request = { path: string; method: string; data?: Record<string, unknown> };
const mockTransport = jest.fn<(options: Request) => Promise<{ ok: boolean; data: unknown }>>();
jest.mock('../../../utils/libraryRestTransport', () => ({
    libraryRestTransport: (options: Request) => mockTransport(options),
}));

const kobo = { id: 3, name: 'Kobo', created_at: '2026-12-20T09:00:00Z', last_used_at: null };
const page = (more: Record<string, unknown> = {}) => ({
    apps: [kobo],
    user_name: 'anna',
    limit: 20,
    addresses: {
        catalogue: 'https://library.test/library/opds/',
        public: null,
        position: 'https://library.test/library/sync/',
    },
    encrypted: true,
    available: true,
    ...more,
});
const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;
let answers: Record<string, { ok: boolean; data: unknown }>;
const written: string[] = [];

const open = async (state: unknown = page()) => {
    answers = { ...answers, 'GET reading-apps': { ok: true, data: state } };
    root = createRoot(host);
    await act(async () => root.render(<ReadingAppsTab />));
};
const button = (name: string) => {
    const found = [...host.querySelectorAll('button')].find(
        (each) => (each.getAttribute('aria-label') ?? each.textContent) === name,
    );
    if (!found) throw new Error(`No button "${name}" in: ${host.textContent}`);
    return found;
};
const press = (name: string) => act(async () => button(name).click());
const type = (value: string) =>
    act(async () => {
        const field = host.querySelector('input') as HTMLInputElement;
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(
            field,
            value,
        );
        field.dispatchEvent(new Event('input', { bubbles: true }));
    });

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    host = document.body.appendChild(document.createElement('div'));
    answers = {};
    written.length = 0;
    mockConfirm.mockReset().mockResolvedValue(true);
    mockNotify.mockReset();
    mockTransport
        .mockReset()
        .mockImplementation(async ({ method, path }) => answers[`${method} ${path}`]!);
    Object.defineProperty(navigator, 'clipboard', {
        configurable: true,
        value: { writeText: async (text: string) => void written.push(text) },
    });
});
afterEach(async () => {
    await act(async () => root.unmount());
    host.remove();
});

test('a new app gets its three entries once, and the password is copied without spaces', async () => {
    answers['POST reading-apps'] = {
        ok: true,
        data: {
            app: { id: 4, name: 'Phone', created_at: '2026-12-23T02:00:00Z', last_used_at: null },
            password: 'abcdefgh23456789',
        },
    };
    await open();
    await press('Connect an app');
    await type('  Phone ');
    await press('Connect');
    expect(mockTransport).toHaveBeenLastCalledWith(
        expect.objectContaining({ method: 'POST', data: { name: 'Phone' } }),
    );
    expect(host.textContent).toContain('Enter this in Phone');
    expect(host.textContent).toContain('https://library.test/library/opds/');
    expect(host.textContent).toContain('anna');
    await press('Copy: Password');
    expect(written).toEqual(['abcdefgh23456789']);
    await press('Done');
    expect(host.textContent).not.toContain('abcd');
    expect(host.ownerDocument.activeElement).toBe(button('Connect an app'));
    expect(host.querySelectorAll('[aria-label^="Disconnect: "]')).toHaveLength(2);
});

test('disconnecting asks first and then takes the app off the list', async () => {
    answers['DELETE reading-apps/3'] = { ok: true, data: { deleted: true } };
    await open();
    mockConfirm.mockResolvedValueOnce(false);
    await press('Disconnect: Kobo');
    expect(host.textContent).toContain('Kobo');
    expect(mockTransport).toHaveBeenCalledTimes(1);
    await press('Disconnect: Kobo');
    expect(host.querySelectorAll('li')).toHaveLength(0);
    expect(host.ownerDocument.activeElement).toBe(button('Connect an app'));
});

test('an app that is already gone counts as disconnected', async () => {
    answers['DELETE reading-apps/3'] = {
        ok: false,
        data: { code: 'reading_app_not_found', message: 'There is no such app.' },
    };
    await open();
    await press('Disconnect: Kobo');
    expect(host.querySelectorAll('li')).toHaveLength(0);
    expect(mockNotify).not.toHaveBeenCalled();
});

test('at the limit the keyboard goes to the list instead', async () => {
    answers['POST reading-apps'] = {
        ok: true,
        data: { app: { ...kobo, id: 4, name: 'Phone' }, password: 'abcdefgh23456789' },
    };
    await open(page({ limit: 2 }));
    await press('Connect an app');
    await type('Phone');
    await press('Connect');
    await press('Done');
    expect(button('Connect an app').disabled).toBe(true);
    expect(host.ownerDocument.activeElement).toBe(button('Disconnect: Kobo'));
});

test('a refusal is said in the words of the server and nothing is lost', async () => {
    answers['POST reading-apps'] = { ok: false, data: { message: 'Too many apps.' } };
    await open();
    await press('Connect an app');
    await type('Tablet');
    await press('Connect');
    expect(mockNotify).toHaveBeenCalledWith('Too many apps.', 'error');
    expect(host.querySelector('input')?.value).toBe('Tablet');
});

test('the public address shows only where there is one', async () => {
    await open();
    expect(host.textContent).not.toContain('Without a password');
    await act(async () => root.unmount());
    await open(
        page({
            addresses: {
                catalogue: 'https://library.test/library/opds/',
                public: 'https://library.test/library/opds/public/',
                position: 'https://library.test/library/sync/',
            },
        }),
    );
    expect(host.textContent).toContain('https://library.test/library/opds/public/');
});

test('the address for keeping a place shows once an app is connected', async () => {
    await open();
    expect(host.textContent).toContain('https://library.test/library/sync/');
    await act(async () => root.unmount());
    await open(page({ apps: [] }));
    expect(host.textContent).not.toContain('https://library.test/library/sync/');
});

test('a site without such addresses says so and offers no connection', async () => {
    await open(
        page({
            apps: [],
            available: false,
            addresses: { catalogue: null, public: null, position: null },
        }),
    );
    expect(host.textContent).toContain('no address that apps can use');
    expect(() => button('Connect an app')).toThrow();
});

test('an unexpected answer is an error with another try', async () => {
    await open({ apps: 'none' });
    expect(host.querySelector('[role="alert"]')).not.toBeNull();
    answers['GET reading-apps'] = { ok: true, data: page() };
    await press('Try again');
    expect(host.textContent).toContain('Kobo');
});
