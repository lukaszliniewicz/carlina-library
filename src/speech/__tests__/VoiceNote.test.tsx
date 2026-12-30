import { act, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import { ReaderNoteComposer } from '../../components/reader/ReaderNote';
import { isSpeaking } from '../speaking';
import type { SpeechOffer } from '../speechOffer';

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
    isLoaded: () => false,
    areKept: () => mockKept(),
}));
let mockOffer: SpeechOffer | null = null;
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
        mockOffer = {
            detector: { url: '/d.bin', bytes: 1900000 },
            packs: [{ id: 'en-ru-uk', url: '/a.bin', bytes: 36100000, languages: ['en', 'ru'] }],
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
        expect(host.querySelector('[role="timer"]')?.textContent).toBe('0:00');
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
