import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import { heldBySpeech, isSpeaking } from '../speaking';
import type { SpeechWays } from '../speechOffer';
import type { Listening, SpokenNote } from '../studio';
import { useSpokenNote } from '../useSpokenNote';

Reflect.set(globalThis, 'IS_REACT_ACT_ENVIRONMENT', true);

const mockListen =
    jest.fn<
        (
            onSound: (sound: Float32Array) => void,
            onEnded: () => void,
            signal: AbortSignal,
        ) => Promise<Listening>
    >();
const mockSpeakNote = jest.fn<(...args: unknown[]) => SpokenNote>();
const mockSendNote = jest.fn<(...args: unknown[]) => SpokenNote>();
const mockIsLoaded = jest.fn<() => boolean>();
const mockAreKept = jest.fn<() => Promise<boolean>>();

jest.mock('../studio', () => ({
    listen: (...args: Parameters<typeof mockListen>) => mockListen(...args),
    speakNote: (...args: unknown[]) => mockSpeakNote(...args),
    sendNote: (...args: unknown[]) => mockSendNote(...args),
    isLoaded: () => mockIsLoaded(),
    areKept: () => mockAreKept(),
}));

const ways: SpeechWays = {
    device: {
        detector: { url: '/d.bin', bytes: 1000000 },
        packs: [{ id: 'en-ru-uk', url: '/a.bin', bytes: 9000000, languages: ['en'] }],
    },
    server: { id: 'a1', host: 'speech.example.org', seconds: 120 },
};

let roots: Root[] = [];

/** The hook on a page of its own, and what it says now. */
const start = (onText: (text: string) => void, language = 'en') => {
    const result = {} as { current: ReturnType<typeof useSpokenNote> };
    const Note = () => {
        result.current = useSpokenNote(ways, language, onText);
        return null;
    };
    const root = createRoot(document.createElement('div'));
    roots.push(root);
    act(() => root.render(<Note />));
    return { result, unmount: () => act(() => root.unmount()) };
};

const refusal = (name: string) => Object.assign(new Error(name), { name });

describe('useSpokenNote', () => {
    const listening = { finish: jest.fn<() => Promise<void>>(), drop: jest.fn() };
    const note = {
        ready: Promise.resolve(),
        text: new Promise<string>(() => undefined),
        hear: jest.fn(),
        finish: jest.fn<() => Promise<string>>(),
        drop: jest.fn(),
    };
    const onText = jest.fn();

    beforeEach(() => {
        jest.clearAllMocks();
        listening.finish.mockResolvedValue(undefined);
        note.ready = Promise.resolve();
        note.text = new Promise<string>(() => undefined);
        note.finish.mockResolvedValue('What I said.');
        mockListen.mockResolvedValue(listening);
        mockSpeakNote.mockReturnValue(note);
        mockSendNote.mockReturnValue(note);
        window.localStorage.clear();
        mockIsLoaded.mockReturnValue(true);
        mockAreKept.mockResolvedValue(true);
    });
    afterEach(() => {
        act(() => roots.forEach((root) => root.unmount()));
        roots = [];
        jest.useRealTimers();
    });

    it('listens after one press and hands over the text after the next', async () => {
        const { result } = start(onText);
        await act(() => result.current.press());
        expect(result.current.step).toEqual({
            is: 'listening',
            seconds: 0,
            most: 300,
            reminded: false,
        });
        expect(result.current.busy).toBe(true);
        expect(isSpeaking()).toBe(true);

        await act(() => result.current.press());
        expect(onText).toHaveBeenCalledWith('What I said.');
        expect(result.current.step).toEqual({ is: 'quiet' });
        expect(isSpeaking()).toBe(false);
    });

    it('asks before anything is loaded, and does not listen on its own afterwards', async () => {
        mockIsLoaded.mockReturnValue(false);
        mockAreKept.mockResolvedValue(false);
        const { result } = start(onText);
        await act(() => result.current.press());
        expect(result.current.step).toEqual({ is: 'asking', bytes: 10000000 });
        expect(mockSpeakNote).not.toHaveBeenCalled();

        await act(() => result.current.load());
        expect(result.current.step).toEqual({ is: 'quiet', ready: true });
        expect(mockListen).not.toHaveBeenCalled();
        expect(isSpeaking()).toBe(false);
    });

    it('switches everything off when the note goes, and forgets what was said', async () => {
        const { result, unmount } = start(onText);
        await act(() => result.current.press());
        unmount();
        expect(listening.drop).toHaveBeenCalled();
        expect(note.drop).toHaveBeenCalled();
        expect(mockListen.mock.calls[0]?.[2].aborted).toBe(true);
        expect(isSpeaking()).toBe(false);
        expect(onText).not.toHaveBeenCalled();
    });

    it('drops a text that comes after the note was given up', async () => {
        let say: (text: string) => void = () => undefined;
        note.finish.mockReturnValue(
            new Promise((resolve) => {
                say = resolve;
            }),
        );
        const { result } = start(onText);
        await act(() => result.current.press());
        await act(async () => void result.current.press());
        expect(result.current.step).toEqual({ is: 'writing' });
        act(() => result.current.cancel());
        await act(async () => say('Too late.'));
        expect(onText).not.toHaveBeenCalled();
        expect(result.current.step).toEqual({ is: 'quiet' });
    });

    it('listens to nothing when the note goes before the pack was looked for', async () => {
        let answer: (kept: boolean) => void = () => undefined;
        mockIsLoaded.mockReturnValue(false);
        mockAreKept.mockReturnValue(
            new Promise((resolve) => {
                answer = resolve;
            }),
        );
        const { result, unmount } = start(onText);
        await act(async () => void result.current.press());
        expect(result.current.step).toEqual({ is: 'waiting', browser: false });
        unmount();
        await act(async () => answer(true));
        expect(mockListen).not.toHaveBeenCalled();
        expect(mockSpeakNote).not.toHaveBeenCalled();
        expect(isSpeaking()).toBe(false);
    });

    it('takes two quick presses for one', async () => {
        const { result } = start(onText);
        await act(async () => {
            void result.current.press();
            void result.current.press();
        });
        expect(result.current.step.is).toBe('listening');
        expect(mockListen).toHaveBeenCalledTimes(1);
    });

    it('says that it still listens when something would close it', async () => {
        const { result } = start(onText);
        expect(heldBySpeech()).toBe(false);
        await act(() => result.current.press());
        act(() => expect(heldBySpeech()).toBe(true));
        expect(result.current.step).toMatchObject({ is: 'listening', reminded: true });
        await act(() => result.current.press());
        expect(heldBySpeech()).toBe(false);
    });

    it('holds nothing up while a language is only being loaded', async () => {
        note.ready = new Promise(() => undefined);
        const { result } = start(onText);
        await act(async () => void result.current.load());
        expect(result.current.step).toEqual({ is: 'loading', part: 0 });
        expect(isSpeaking()).toBe(false);
    });

    it('keeps what was understood when writing breaks off', async () => {
        let breakOff: (error: Error) => void = () => undefined;
        note.text = new Promise((_resolve, reject) => {
            breakOff = reject;
        });
        const { result } = start(onText);
        await act(() => result.current.press());
        await act(async () =>
            breakOff(Object.assign(new Error('broken'), { reason: 'broken', text: 'As far as' })),
        );
        expect(onText).toHaveBeenCalledWith('As far as');
        expect(result.current.step).toEqual({ is: 'quiet', problem: 'cut-short' });
        expect(listening.drop).toHaveBeenCalled();
        expect(isSpeaking()).toBe(false);
    });

    it('sends nothing to a server before somebody agrees, and asks once', async () => {
        const { result } = start(onText, 'server');
        await act(() => result.current.press());
        expect(result.current.step).toEqual({ is: 'agreeing', host: 'speech.example.org' });
        expect(isSpeaking()).toBe(false);
        act(() => result.current.cancel());
        await act(() => result.current.press());
        expect(result.current.step.is).toBe('agreeing');
        expect(mockListen).not.toHaveBeenCalled();

        await act(() => result.current.agree());
        expect(result.current.step.is).toBe('listening');
        await act(() => result.current.press());
        expect(onText).toHaveBeenCalledWith('What I said.');
        expect(mockSpeakNote).not.toHaveBeenCalled();

        await act(() => result.current.press());
        expect(result.current.step.is).toBe('listening');
    });

    it('keeps what was said when the server does not take it', async () => {
        window.localStorage.setItem('freeLibrarySpeechServer:0', 'a1');
        note.finish.mockRejectedValueOnce(
            Object.assign(new Error('busy'), { reason: 'server-busy' }),
        );
        const { result } = start(onText, 'server');
        await act(() => result.current.press());
        await act(() => result.current.press());
        expect(result.current.step).toEqual({
            is: 'unsent',
            problem: 'server-busy',
            reminded: false,
        });
        expect(result.current.busy).toBe(true);
        act(() => expect(heldBySpeech()).toBe(true));
        // Whoever tried to go on hears why that does not work.
        expect(result.current.step).toMatchObject({ is: 'unsent', reminded: true });
        expect(note.drop).not.toHaveBeenCalled();

        await act(() => result.current.sendAgain());
        expect(onText).toHaveBeenCalledWith('What I said.');
        expect(result.current.step).toEqual({ is: 'quiet' });
        expect(listening.finish).toHaveBeenCalledTimes(1);
        expect(isSpeaking()).toBe(false);
    });

    it('asks again before anything goes to another server', async () => {
        window.localStorage.setItem('freeLibrarySpeechServer:0', 'a1');
        const other = { id: 'b2', host: 'other.example.org', seconds: 120 };
        note.finish.mockRejectedValueOnce(
            Object.assign(new Error('changed'), { reason: 'server-changed', server: other }),
        );
        const { result } = start(onText, 'server');
        await act(() => result.current.press());
        await act(() => result.current.press());
        expect(result.current.step).toMatchObject({ is: 'unsent', server: other });
        expect(window.localStorage.getItem('freeLibrarySpeechServer:0')).toBe('a1');

        await act(() => result.current.sendAgain());
        expect(window.localStorage.getItem('freeLibrarySpeechServer:0')).toBe('b2');
        expect(onText).toHaveBeenCalledWith('What I said.');
    });

    it('throws away what could not be sent when somebody says so', async () => {
        window.localStorage.setItem('freeLibrarySpeechServer:0', 'a1');
        note.finish.mockRejectedValue(Object.assign(new Error('no'), { reason: 'server-spent' }));
        const { result } = start(onText, 'server');
        await act(() => result.current.press());
        await act(() => result.current.press());
        act(() => result.current.cancel());
        expect(note.drop).toHaveBeenCalled();
        expect(result.current.step).toEqual({ is: 'quiet' });
        await act(() => result.current.sendAgain());
        expect(note.finish).toHaveBeenCalledTimes(1);
    });

    it('stops when the time of the server is up', async () => {
        jest.useFakeTimers();
        window.localStorage.setItem('freeLibrarySpeechServer:0', 'a1');
        const { result } = start(onText, 'server');
        await act(() => result.current.press());
        jest.setSystemTime(Date.now() + 121000);
        await act(() => jest.advanceTimersByTimeAsync(300));
        expect(onText).toHaveBeenCalledWith('What I said.');
    });

    it('lets only one note have the microphone', async () => {
        const first = start(onText);
        const second = start(onText);
        await act(() => first.result.current.press());
        await act(() => second.result.current.press());
        expect(second.result.current.step).toEqual({ is: 'quiet', problem: 'elsewhere' });
        expect(first.result.current.step.is).toBe('listening');
    });

    it('keeps what was said until the device ended it', async () => {
        const { result } = start(onText);
        await act(() => result.current.press());
        await act(async () => mockListen.mock.calls[0]?.[1]());
        expect(onText).toHaveBeenCalledWith('What I said.');
    });

    it('stops by itself after five minutes', async () => {
        jest.useFakeTimers();
        const { result } = start(onText);
        await act(() => result.current.press());
        jest.setSystemTime(Date.now() + 301000);
        await act(() => jest.advanceTimersByTimeAsync(300));
        expect(onText).toHaveBeenCalledTimes(1);
    });

    it.each([
        ['NotAllowedError', 'not-allowed'],
        ['NotFoundError', 'no-microphone'],
        ['ChunkLoadError', 'unreachable'],
        ['TypeError', 'broken'],
    ])('says what stood in the way: %s', async (name, problem) => {
        mockListen.mockRejectedValue(refusal(name));
        const { result } = start(onText);
        await act(() => result.current.press());
        expect(result.current.step).toEqual({ is: 'quiet', problem });
        expect(note.drop).toHaveBeenCalled();
        expect(isSpeaking()).toBe(false);
    });

    it('says when nothing was understood', async () => {
        note.finish.mockResolvedValue('');
        const { result } = start(onText);
        await act(() => result.current.press());
        await act(() => result.current.press());
        expect(result.current.step).toEqual({ is: 'quiet', problem: 'nothing' });
        expect(onText).not.toHaveBeenCalled();
    });
});
