import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { libraryRestTransport } from '../../../utils/libraryRestTransport';
import SpeechServer from '../SpeechServer';

jest.mock('../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
Reflect.set(globalThis, 'IS_REACT_ACT_ENVIRONMENT', true);

const transport = jest.mocked(libraryRestTransport);
const answer = (data: unknown, status = 200) => ({
    ok: status < 400,
    status,
    data,
    headers: new Headers(),
});
const kept = {
    address: 'http://parakeet:8080/v1',
    model: 'parakeet-tdt',
    has_key: true,
    encrypted: false,
};
const submitted = jest.fn();

let root: Root;
let host: HTMLDivElement;

const show = async (service: unknown) => {
    transport.mockResolvedValueOnce(answer({ service }));
    await act(async () =>
        root.render(
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    submitted();
                }}
            >
                <SpeechServer id="server" />
            </form>,
        ),
    );
};
beforeEach(() => {
    window.freeLibrarySettings = {
        rest_url: '/wp-json/free-library/v1/',
        rest_nonce: 'n',
    } as unknown as typeof window.freeLibrarySettings;
    transport.mockReset();
    submitted.mockReset();
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

const button = (label: string) => {
    const found = [...host.querySelectorAll('button')].find((each) => each.textContent === label);
    if (!found) throw new Error(`No button "${label}"`);
    return found;
};
const press = (label: string) => act(async () => button(label).click());
const type = (name: string, value: string) =>
    act(() => {
        const input = host.querySelector(`#server-${name}`);
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(
            input,
            value,
        );
        input?.dispatchEvent(new Event('input', { bubbles: true }));
    });
const said = () => host.querySelector('[role="status"]')?.textContent;
const last = () => transport.mock.calls.at(-1)?.[0];

test('tries a server, says why it was not kept, and leaves what was typed', async () => {
    await show(null);
    await press('Set a server');
    expect(host.ownerDocument.activeElement).toBe(host.querySelector('#server-address'));
    type('address', 'https://speech.example.org/v1');
    type('model', 'whisper-1');
    type('key', 'sk-1');
    transport.mockResolvedValueOnce(
        answer({ code: 'speech_service_key_refused', message: 'It refused the key.' }, 502),
    );
    await press('Try and keep');
    expect(last()).toMatchObject({
        method: 'PUT',
        path: 'speech-service',
        data: { address: 'https://speech.example.org/v1', model: 'whisper-1', key: 'sk-1' },
    });
    expect(said()).toBe('It refused the key.');
    expect(host.querySelector<HTMLInputElement>('#server-key')?.value).toBe('sk-1');

    transport.mockResolvedValueOnce(
        answer({
            service: {
                address: 'https://speech.example.org/v1',
                model: 'whisper-1',
                has_key: true,
                encrypted: true,
            },
        }),
    );
    // Enter does the same, and the settings around it are not saved with it.
    const enter = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });
    await act(async () => host.querySelector('#server-key')?.dispatchEvent(enter));
    expect(enter.defaultPrevented).toBe(true);
    expect(submitted).not.toHaveBeenCalled();
    expect(said()).toContain('The server answered');
    expect(host.querySelector('#server-key')).toBeNull();
    expect(host.textContent).toContain('https://speech.example.org/v1 with the model whisper-1.');
    expect(host.textContent).not.toContain('not encrypted');
    expect(host.ownerDocument.activeElement).toBe(button('Change the server'));
});

test('keeps the present key when the field stays empty', async () => {
    await show(kept);
    expect(host.textContent).toContain('not encrypted');
    await press('Change the server');
    type('model', 'canary');
    transport.mockResolvedValueOnce(answer({ service: { ...kept, model: 'canary' } }));
    await press('Try and keep');
    expect(last()).toMatchObject({ data: { address: kept.address, model: 'canary', key: null } });
});

test('removes a server', async () => {
    await show(kept);
    transport.mockResolvedValueOnce(answer({ service: null }));
    await press('Remove the server');
    expect(last()).toMatchObject({ method: 'DELETE', path: 'speech-service' });
    expect(host.textContent).not.toContain('parakeet');
    expect(host.ownerDocument.activeElement).toBe(button('Set a server'));
});

test('says when the library does not tell what is set', async () => {
    await show('nonsense');
    expect(said()).toContain('did not answer as expected');
    expect(host.querySelector('button')).toBeNull();
});
