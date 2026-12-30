import { act, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import { ReaderNoteComposer } from '../../components/reader/ReaderNote';
import { isSpeaking } from '../speaking';
import type { SpeechWays } from '../speechOffer';

jest.mock('../../components/reader/readerNoteField');

Reflect.set(globalThis, 'IS_REACT_ACT_ENVIRONMENT', true);

const mockText = jest.fn<() => Promise<string>>();
const mockKept = jest.fn<() => Promise<boolean>>();
jest.mock('../studio', () => ({
    listen: () => Promise.resolve({ finish: () => Promise.resolve(), drop: () => undefined }),
    speakNote: () => ({
        ready: Promise.resolve(),
        text: new Promise(() => undefined),
        hear: () => undefined,
        finish: () => mockText(),
        drop: () => undefined,
    }),
    sendNote: () => ({
        ready: Promise.resolve(),
        text: new Promise(() => undefined),
        hear: () => undefined,
        finish: () => mockText(),
        drop: () => undefined,
    }),
    isLoaded: () => false,
    areKept: () => mockKept(),
}));
let mockOffer: SpeechWays | null = null;
jest.mock('../speechOffer', () => ({
    ...jest.requireActual<typeof import('../speechOffer')>('../speechOffer'),
    speechHere: () => mockOffer,
}));

let root: Root;
let host: HTMLDivElement;
const onCancel = jest.fn();
const onSubmit = jest.fn();

function Note({ text }: { text: string }) {
    const [value, setValue] = useState(text);
    return (
        <ReaderNoteComposer
            value={value}
            onChange={setValue}
            onSubmit={onSubmit}
            onCancel={onCancel}
            savedValue={text}
        />
    );
}

const button = (label: string) => {
    const found = [...host.querySelectorAll('button')].find(
        (each) => (each.getAttribute('aria-label') ?? each.textContent) === label,
    );
    if (!found) throw new Error(`No button "${label}"`);
    return found;
};
const press = (label: string) => act(async () => button(label).click());
const field = () => host.querySelector('textarea') as HTMLTextAreaElement;
const show = (text = '') => act(async () => root.render(<Note text={text} />));

describe('speaking in a note', () => {
    beforeEach(() => {
        jest.clearAllMocks();
        window.localStorage.clear();
        mockOffer = {
            device: {
                detector: { url: '/d.bin', bytes: 1900000 },
                packs: [
                    { id: 'en-ru-uk', url: '/a.bin', bytes: 36100000, languages: ['en', 'ru'] },
                ],
            },
            server: null,
        };
        mockText.mockResolvedValue('spoken words');
        mockKept.mockResolvedValue(true);
        window.freeLibrarySettings = {
            user_id: 7,
        } as unknown as typeof window.freeLibrarySettings;
        host = document.createElement('div');
        document.body.appendChild(host);
        root = createRoot(host);
    });
    afterEach(() => {
        act(() => root.unmount());
        host.remove();
    });

    it('has no microphone where nothing is offered', async () => {
        mockOffer = null;
        await show();
        expect(host.querySelector('select')).toBeNull();
        expect(() => button('Speak your note')).toThrow();
    });

    it('puts what was said where the cursor is', async () => {
        await show('Before after');
        field().setSelectionRange(6, 6);
        await press('Speak your note');
        expect(host.querySelector('[role="timer"]')?.textContent).toBe('0:00 / 5:00');
        await press('Stop, and write it down');
        expect(field().value).toBe('Before spoken words after');
    });

    it('says how much is loaded first, and waits for a yes', async () => {
        mockKept.mockResolvedValue(false);
        await show();
        await press('Speak your note');
        expect(host.querySelector('[role="status"]')?.textContent).toContain('38 MB');
        await press('Not now');
        expect(host.querySelector('[role="status"]')?.textContent).toBe('');
        await press('Speak your note');
        await press('Load');
        expect(host.querySelector('[role="status"]')?.textContent).toContain('Ready.');
        expect(isSpeaking()).toBe(false);
    });

    it('asks before it closes a note that is being spoken, and then lets go', async () => {
        await show();
        await press('Speak your note');
        await press('Cancel');
        expect(onCancel).not.toHaveBeenCalled();
        expect(host.textContent).toContain('Discard');
        expect(isSpeaking()).toBe(true);
        await press('Discard');
        expect(onCancel).toHaveBeenCalledTimes(1);
        expect(isSpeaking()).toBe(false);
    });

    it('does not save half of what somebody is saying', async () => {
        await show('Some text');
        await press('Speak your note');
        await act(async () => {
            field().dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Enter', ctrlKey: true, bubbles: true }),
            );
        });
        expect(onSubmit).not.toHaveBeenCalled();
    });

    it('names the server, asks, and keeps what it did not take', async () => {
        mockOffer = {
            device: null,
            server: { id: 'a1', host: 'speech.example.org', seconds: 120 },
        };
        const status = () => host.querySelector('[role="status"]')?.textContent;
        const label = 'Speak your note, and have speech.example.org write it down';
        await show('Typed.');
        field().setSelectionRange(6, 6);
        expect(host.querySelector('select')).toBeNull();
        await press(label);
        expect(status()).toContain('sent to speech.example.org');
        button('Agree and speak').focus();
        await press('Agree and speak');
        expect(host.ownerDocument.activeElement).toBe(button('Stop, and write it down'));
        mockText.mockRejectedValueOnce(Object.assign(new Error('no'), { reason: 'server' }));
        await press('Stop, and write it down');
        expect(status()).toContain('What you said is still here.');
        await press('Cancel');
        expect(onCancel).not.toHaveBeenCalled();
        await press('Keep editing');
        await press('Try again');
        expect(field().value).toBe('Typed. spoken words');
        expect(status()).toBe('');
    });

    it('names the new server when the library has another one', async () => {
        const server = { id: 'a1', host: 'speech.example.org', seconds: 120 };
        const other = { id: 'b2', host: 'other.example.org', seconds: 120 };
        window.localStorage.setItem('freeLibrarySpeechServer:7', 'a1');
        mockOffer = { device: null, server };
        await show();
        await press('Speak your note, and have speech.example.org write it down');
        mockText.mockImplementationOnce(async () => {
            mockOffer = { device: null, server: other };
            throw Object.assign(new Error('changed'), { reason: 'server-changed', server: other });
        });
        await press('Stop, and write it down');
        expect(host.querySelector('[role="status"]')?.textContent).toContain(
            'It would go to other.example.org now.',
        );
        await press('Agree and send');
        expect(field().value).toBe('spoken words');
        expect(button('Speak your note, and have other.example.org write it down')).toBeTruthy();
    });

    it('opens a note that is there with the cursor at its end', async () => {
        await act(async () =>
            root.render(
                <ReaderNoteComposer
                    value="Typed before."
                    onChange={() => undefined}
                    onSubmit={onSubmit}
                    onCancel={onCancel}
                    focusOnMount
                />,
            ),
        );
        expect(host.ownerDocument.activeElement).toBe(field());
        expect(field().selectionStart).toBe(13);
    });

    it('keeps the focus on the microphone, from the question to the end', async () => {
        mockKept.mockResolvedValue(false);
        await show();
        await press('Speak your note');
        button('Load').focus();
        await press('Load');
        expect(host.ownerDocument.activeElement).toBe(button('Speak your note'));
        mockKept.mockResolvedValue(true);
        await press('Speak your note');
        expect(host.ownerDocument.activeElement).toBe(button('Stop, and write it down'));
    });

    it('takes the focus from the choice of language, which goes', async () => {
        await show();
        host.querySelector('select')?.focus();
        await press('Speak your note');
        expect(host.ownerDocument.activeElement).toBe(button('Stop, and write it down'));
    });

    it('leaves the focus with somebody who writes somewhere else by now', async () => {
        const search = document.createElement('input');
        document.body.appendChild(search);
        await show();
        await press('Speak your note');
        search.focus();
        await press('Stop, and write it down');
        await act(() => new Promise((resolve) => requestAnimationFrame(() => resolve(undefined))));
        expect(field().value).toBe('spoken words');
        expect(host.ownerDocument.activeElement).toBe(search);
        search.remove();
    });

    it('remembers the language somebody speaks', async () => {
        await show();
        const select = host.querySelector('select') as HTMLSelectElement;
        await act(async () => {
            select.value = 'ru';
            select.dispatchEvent(new Event('change', { bubbles: true }));
        });
        expect(window.localStorage.getItem('freeLibrarySpeechLanguage:7')).toBe('ru');
    });
});
