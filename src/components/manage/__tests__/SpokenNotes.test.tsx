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
    expect(transport.mock.calls.filter(([{ method }]) => method === 'POST')).toHaveLength(2);
    expect(said()).toContain('did not answer as expected');
    expect(buttons()[0]?.textContent).toBe('Get');
});

test('says in the words of the library why a pack could not be fetched', async () => {
    transport.mockResolvedValueOnce(
        answer({ code: 'speech_model_no_room', message: 'There is no room for it.' }, 507),
    );
    await press(0);
    expect(said()).toBe('There is no room for it.');
    expect(buttons()[0]?.getAttribute('aria-disabled')).toBe('false');
});

test('tells somebody who does not see it that a pack is on its way, and how far it is', async () => {
    let next: (value: ReturnType<typeof answer>) => void = () => undefined;
    const later = () =>
        transport.mockReturnValueOnce(
            new Promise((resolve) => {
                next = resolve;
            }),
        );
    later();
    buttons()[0]?.focus();
    await press(0);
    expect(said()).toContain('Getting English');
    const bar = () => host.querySelector('[role="progressbar"]');
    expect(bar()?.getAttribute('aria-valuenow')).toBe('0');
    expect(host.ownerDocument.activeElement).toBe(buttons()[0]);
    // A second press while it is on its way asks for nothing.
    await press(1);
    expect(transport).toHaveBeenCalledTimes(2);
    const received = answer({
        id: 'en-ru-uk',
        complete: false,
        received_bytes: 8,
        total_bytes: 20,
    });
    const last = next;
    later();
    await act(async () => last(received));
    expect(bar()?.getAttribute('aria-valuenow')).toBe('40');
    await act(async () =>
        next(answer({ id: 'en-ru-uk', complete: true, received_bytes: 20, total_bytes: 20 })),
    );
    expect(bar()).toBeNull();
    expect(said()).toContain('Here now');
});

test('looks again what is there when removing went only half way', async () => {
    transport
        .mockResolvedValueOnce(
            answer({ code: 'speech_model_files_left', message: 'Its files are still there.' }, 500),
        )
        .mockResolvedValueOnce(answer({ packs: packs.map((pack) => ({ ...pack, here: false })) }));
    await press(1);
    expect(said()).toBe('Its files are still there.');
    expect(buttons().map((button) => button.textContent)).toEqual(['Get', 'Get']);
});

test('can be used again after an error, whatever becomes of that second look', async () => {
    transport
        .mockResolvedValueOnce(answer({ message: 'Not reached.' }, 502))
        .mockReturnValueOnce(new Promise(() => undefined))
        .mockResolvedValueOnce(answer({ id: 'ja', removed: true }))
        .mockResolvedValueOnce(answer({ packs: packs.map((pack) => ({ ...pack, here: false })) }));
    await press(0);
    expect(buttons()[0]?.getAttribute('aria-disabled')).toBe('false');
    await press(1);
    expect(said()).toContain('Removed');
    // The look that the second press outdated is made up for.
    expect(transport).toHaveBeenCalledTimes(5);
    expect(buttons().map((button) => button.textContent)).toEqual(['Get', 'Get']);
});

test('removes a pack', async () => {
    transport.mockResolvedValueOnce(answer({ id: 'ja', removed: true }));
    await press(1);
    expect(transport.mock.calls[1]?.[0]).toMatchObject({
        method: 'DELETE',
        path: 'speech-models/ja',
    });
    expect(buttons()[1]?.textContent).toBe('Get');
});
