import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import ConnectAssistant from '../ConnectAssistant';

interface Call {
    restUrl: string;
    method: string;
    path: string;
    data?: unknown;
}
const mockSettings = {
    rest_url: 'https://library.test/wp-json/free-library/v1/',
    rest_nonce: 'nonce',
};
const mockConfirm = jest.fn<(options: unknown) => Promise<boolean>>();
const mockNotify = jest.fn();
const mockCalls: Call[] = [];
type Answer = { status?: number; data: unknown };
let mockAnswer: (call: Call) => Answer | Promise<Answer>;

jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../contexts/NotificationsContext', () => {
    const value = {
        notify: (...said: unknown[]) => mockNotify(...said),
        confirm: (options: unknown) => mockConfirm(options),
    };
    return { useNotifications: () => value };
});
jest.mock('../../../utils/libraryRestTransport', () => ({
    libraryRestTransport: async ({ restUrl, method, path, data }: Call) => {
        const call = { restUrl, method, path, ...(data === undefined ? {} : { data }) };
        mockCalls.push(call);
        const { status = 200, data: body } = await mockAnswer(call);
        return { ok: status < 400, status, data: body, headers: { get: () => null } };
    },
}));

const MARK = '6f0c2a52-7d0e-4c0b-9a55-3b1f6f2f8c11';
const password = (uuid: string, name: string, app = MARK) => ({
    uuid,
    app_id: app,
    name,
    created: '2026-12-28T10:00:00',
    last_used: null,
});
let host: HTMLElement;
let root: Root;
const buttons = () => Array.from(host.querySelectorAll('button'));
const press = (text: string) =>
    act(async () => {
        buttons()
            .find((each) => each.textContent === text)
            ?.click();
    });
const enter = (value: string) =>
    act(async () => {
        const field = host.querySelector('input') as HTMLInputElement;
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(
            field,
            value,
        );
        field.dispatchEvent(new Event('input', { bubbles: true }));
    });
const show = () => act(async () => root.render(<ConnectAssistant />));
const shown = () => Array.from(host.querySelectorAll('pre')).map((each) => each.textContent ?? '');

beforeEach(() => {
    (globalThis as Record<string, unknown>).IS_REACT_ACT_ENVIRONMENT = true;
    mockCalls.length = 0;
    mockConfirm.mockReset();
    mockNotify.mockReset();
    mockAnswer = ({ method, path }) => {
        if (path.startsWith('users/me?')) return { data: { username: 'zoë' } };
        if (method === 'POST')
            return {
                status: 201,
                data: { ...password('new', 'Laptop'), password: 'abcd efgh ijkl' },
            };
        if (method === 'DELETE') return { data: { deleted: true } };
        return {
            data: [password('one', 'Desk'), password('two', 'Something else', 'another-mark')],
        };
    };
    host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
});
afterEach(async () => {
    await act(async () => root.unmount());
    host.remove();
});

test('lists only what was connected here', async () => {
    await show();
    expect(mockCalls[0]).toEqual({
        restUrl: 'https://library.test/wp-json/wp/v2/',
        method: 'GET',
        path: 'users/me/application-passwords',
    });
    expect(host.textContent).toContain('Desk');
    expect(host.textContent).not.toContain('Something else');
});

test('gives every program what it needs, once', async () => {
    await show();
    await enter('Laptop');
    await press('Connect an assistant');
    expect(mockCalls.at(-1)?.data).toEqual({ name: 'Laptop', app_id: MARK });
    const login = `Basic ${Buffer.from('zoë:abcd efgh ijkl', 'utf8').toString('base64')}`;
    const address = 'https://library.test/wp-json/free-library/v1/mcp';
    expect(shown()[0]).toBe(
        `claude mcp add --transport http --scope user library "${address}" --header "Authorization: ${login}"`,
    );
    await press('Codex');
    expect(shown()[0]).toBe(
        `[mcp_servers.library]\nurl = "${address}"\nhttp_headers = { Authorization = "${login}" }`,
    );
    await press('OpenCode');
    expect(shown()[0]).toBe(
        `opencode mcp add library --global --url "${address}" --header "Authorization=${login}"`,
    );
    await press('Antigravity');
    expect(JSON.parse(shown()[0] ?? '')).toEqual({
        mcpServers: { library: { serverUrl: address, headers: { Authorization: login } } },
    });
    await press('Another program');
    expect(shown().slice(0, 2)).toEqual([address, `Authorization: ${login}`]);
    expect(JSON.parse(shown()[2] ?? '')).toEqual({
        mcpServers: { library: { type: 'http', url: address, headers: { Authorization: login } } },
    });
    await press('Done');
    expect(host.textContent).not.toContain('Basic');
    expect(host.textContent).toContain('Laptop');
});

test('keeps an assistant that was connected before the list arrived', async () => {
    const usual = mockAnswer;
    let arrive!: (answer: Answer) => void;
    const list = new Promise<Answer>((resolve) => (arrive = resolve));
    mockAnswer = (call) =>
        call.method === 'GET' && !call.path.startsWith('users/me?') ? list : usual(call);
    await show();
    mockAnswer = usual;
    await enter('Laptop');
    await press('Connect an assistant');
    await act(async () => arrive({ data: [password('one', 'Desk')] }));
    await press('Done');
    expect(host.textContent).toContain('Desk');
    expect(host.textContent).toContain('Laptop');
});

test('shows after a failure what is connected then', async () => {
    const usual = mockAnswer;
    let fail!: (answer: Answer) => void;
    const list = new Promise<Answer>((resolve) => (fail = resolve));
    mockAnswer = (call) =>
        call.method === 'GET' && !call.path.startsWith('users/me?') ? list : usual(call);
    await show();
    mockAnswer = usual;
    await enter('Laptop');
    await press('Connect an assistant');
    await act(async () => fail({ status: 500, data: {} }));
    await press('Try again');
    await press('Done');
    expect(host.textContent).toContain('Desk');
    expect(host.textContent).not.toContain('Laptop');
});

test('takes the keyboard along when a button opened it', async () => {
    await show();
    expect(host.ownerDocument.activeElement).toBe(document.body);
    await act(async () => root.render(<ConnectAssistant focused />));
    expect(host.ownerDocument.activeElement).toBe(host.querySelector('input'));
});

test('disconnects after a question', async () => {
    await show();
    mockConfirm.mockResolvedValueOnce(false);
    await press('Disconnect');
    expect(mockCalls.some(({ method }) => method === 'DELETE')).toBe(false);
    mockConfirm.mockResolvedValueOnce(true);
    await press('Disconnect');
    expect(mockCalls.at(-1)).toMatchObject({
        method: 'DELETE',
        path: 'users/me/application-passwords/one',
    });
    expect(host.textContent).not.toContain('Desk');
});

test('says what WordPress says when it makes no passwords', async () => {
    mockAnswer = () => ({
        status: 501,
        data: { message: 'Application passwords are not available.' },
    });
    await show();
    expect(host.querySelector('[role="alert"]')?.textContent).toContain(
        'Application passwords are not available.',
    );
});
