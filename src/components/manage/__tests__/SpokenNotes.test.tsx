import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { libraryRestTransport } from '../../../utils/libraryRestTransport';
import SpokenNotes from '../SpokenNotes';

jest.mock('../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
Reflect.set(globalThis, 'IS_REACT_ACT_ENVIRONMENT', true);

const transport = jest.mocked(libraryRestTransport);
const answer = (data: unknown, status = 200) => ({
    ok: status < 400,
    status,
    data,
    headers: new Headers(),
});
const packs = [
    { id: 'en-ru-uk', bytes: 36000000, languages: ['en', 'ru', 'uk'], here: false },
    { id: 'ja', bytes: 34000000, languages: ['ja'], here: true },
];

let root: Root;
let host: HTMLDivElement;

beforeEach(async () => {
    window.freeLibrarySettings = {
        rest_url: '/wp-json/free-library/v1/',
        rest_nonce: 'n',
    } as unknown as typeof window.freeLibrarySettings;
    transport.mockReset();
    transport.mockResolvedValueOnce(answer({ packs }));
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    await act(async () => root.render(<SpokenNotes id="settings" />));
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

const buttons = () => [...host.querySelectorAll('button')];
const press = (index: number) => act(async () => buttons()[index]?.click());
const said = () => host.querySelector('[role="status"]')?.textContent;

test('gets a pack piece by piece until it is whole', async () => {
    transport
        .mockResolvedValueOnce(
            answer({ id: 'en-ru-uk', complete: false, received_bytes: 8, total_bytes: 20 }),
        )
        .mockResolvedValueOnce(
            answer({ id: 'en-ru-uk', complete: false, received_bytes: 16, total_bytes: 20 }),
        )
        .mockResolvedValueOnce(
            answer({ id: 'en-ru-uk', complete: true, received_bytes: 20, total_bytes: 20 }),
        );
    expect(buttons().map((button) => button.textContent)).toEqual(['Get', 'Remove']);
    await press(0);
    expect(transport.mock.calls.slice(1).map(([{ method, path }]) => `${method} ${path}`)).toEqual([
        'POST speech-models/en-ru-uk',
        'POST speech-models/en-ru-uk',
        'POST speech-models/en-ru-uk',
    ]);
    expect(buttons().map((button) => button.textContent)).toEqual(['Remove', 'Remove']);
    expect(said()).toContain('Here now');
});

test('stops when a pack does not come any closer', async () => {
    transport.mockResolvedValue(
        answer({ id: 'en-ru-uk', complete: false, received_bytes: 8, total_bytes: 20 }),
    );
    await press(0);
    expect(transport).toHaveBeenCalledTimes(3);
    expect(said()).toContain('did not answer as expected');
    expect(buttons()[0]?.textContent).toBe('Get');
});

test('says in the words of the library why a pack could not be fetched', async () => {
    transport.mockResolvedValueOnce(
        answer({ code: 'speech_model_no_room', message: 'There is no room for it.' }, 507),
    );
    await press(0);
    expect(said()).toBe('There is no room for it.');
    expect(buttons()[0]?.disabled).toBe(false);
});

test('removes a pack', async () => {
    transport.mockResolvedValueOnce(answer({ removed: true }));
    await press(1);
    expect(transport.mock.calls[1]?.[0]).toMatchObject({
        method: 'DELETE',
        path: 'speech-models/ja',
    });
    expect(buttons()[1]?.textContent).toBe('Get');
});
