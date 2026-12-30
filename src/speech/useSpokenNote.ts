/** One note that somebody speaks: from the press on the microphone until its text is there. */
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import type { SpeechFailure } from './speech.worker';
import { takeMicrophone, type Microphone } from './speaking';
import type { ServerFailure } from './serverNote';
import {
    BY_SERVER,
    letGoTo,
    mayGoTo,
    MOST_SECONDS,
    packFor,
    type SpeechOffer,
    type SpeechPack,
    type SpeechServer,
    type SpeechWays,
} from './speechOffer';
import type { Listening, SpokenNote } from './studio';

/** Why there is no text, or not all of it. The screen has a sentence for each. */
export type SpokenProblem =
    | 'not-allowed'
    | 'no-microphone'
    | 'elsewhere'
    | 'unreachable'
    | 'forbidden'
    | 'broken'
    | 'cut-short'
    | 'nothing'
    | 'nothing-heard'
    | ServerFailure;

export type SpokenStep =
    /** `ready`: the pack has just been loaded, and somebody can speak. */
    | { is: 'quiet'; problem?: SpokenProblem; ready?: boolean }
    /** The pack is not in this browser yet. Says how much will be loaded, and asks. */
    | { is: 'asking'; bytes: number }
    | { is: 'loading'; part: number }
    /** What is said here goes to a server. Says to which one, and asks. */
    | { is: 'agreeing'; host: string }
    /** Until it listens. `browser`: it may be asking whether the page may use the microphone. */
    | { is: 'waiting'; browser: boolean }
    /** `reminded`: somebody tried to go on to something that would close the note. */
    | { is: 'listening'; seconds: number; most: number; reminded: boolean }
    | { is: 'writing' }
    /**
     * The server did not take it. What was said is still here, and can be sent again.
     * `server`: it would go to this one now, and somebody has to agree first.
     */
    | { is: 'unsent'; problem: SpokenProblem; server?: SpeechServer; reminded: boolean };

const problemOf = (error: unknown): SpokenProblem => {
    if (error instanceof Error && 'reason' in error)
        return error.reason as SpeechFailure | ServerFailure;
    const name = error instanceof Error || error instanceof DOMException ? error.name : '';
    // The part of the page that does this could not be fetched.
    if (name === 'ChunkLoadError') return 'unreachable';
    if (name === 'NotAllowedError' || name === 'SecurityError') return 'not-allowed';
    if (name === 'NotFoundError' || name === 'NotReadableError' || name === 'OverconstrainedError')
        return 'no-microphone';
    return 'broken';
};

/** The server that a recording would go to now, if the library named another one. */
const serverOf = (error: unknown): { server?: SpeechServer } =>
    error instanceof Error && 'server' in error && error.server
        ? { server: error.server as SpeechServer }
        : {};

const studio = () => import(/* webpackChunkName: "library-speech" */ './studio');

interface Run {
    controller: AbortController;
    microphone: Microphone;
    note: SpokenNote | null;
    listening: Listening | null;
    clock: number;
    finishing: boolean;
    /** Can be sent again when it did not arrive. */
    byServer: boolean;
}

/** One way to have a note written down. */
interface Way {
    note: (studio: typeof import('./studio')) => SpokenNote;
    seconds: number;
    byServer: boolean;
}

const onDevice = (offer: SpeechOffer, pack: SpeechPack, language: string): Way => ({
    note: ({ speakNote }) => speakNote(offer, pack, language),
    seconds: MOST_SECONDS,
    byServer: false,
});

export function useSpokenNote(
    ways: SpeechWays | null,
    language: string,
    onText: (text: string) => void,
) {
    const offer = ways?.device ?? null;
    const server = language === BY_SERVER ? (ways?.server ?? null) : null;
    const [step, setStep] = useState<SpokenStep>({ is: 'quiet' });
    const run = useRef<Run | null>(null);
    const latestText = useRef(onText);
    latestText.current = onText;

    /** Everything off. What is said later, or comes later, is nobody's. */
    const end = useCallback(() => {
        const mine = run.current;
        run.current = null;
        if (!mine) return;
        window.clearInterval(mine.clock);
        mine.controller.abort();
        mine.listening?.drop();
        mine.note?.drop();
        mine.microphone.giveBack();
    }, []);
    useEffect(() => end, [end]);

    const cancel = useCallback(() => {
        end();
        setStep({ is: 'quiet' });
    }, [end]);

    const fail = useCallback(
        (mine: Run, error: unknown) => {
            if (run.current !== mine) return;
            end();
            const text = error instanceof Error && 'text' in error ? String(error.text) : '';
            setStep({ is: 'quiet', problem: text ? 'cut-short' : problemOf(error) });
            if (text) latestText.current(text);
        },
        [end],
    );

    /** From here on there is something to end, whatever is still being waited for. */
    const begin = useCallback((): Run | null => {
        const microphone = takeMicrophone(() =>
            setStep((now) =>
                now.is === 'listening' || now.is === 'unsent' ? { ...now, reminded: true } : now,
            ),
        );
        if (!microphone) {
            setStep({ is: 'quiet', problem: 'elsewhere' });
            return null;
        }
        const mine: Run = {
            controller: new AbortController(),
            microphone,
            note: null,
            listening: null,
            clock: 0,
            finishing: false,
            byServer: false,
        };
        run.current = mine;
        return mine;
    }, []);

    /** Have it written down, once or, with a server, once more. */
    const writeDown = useCallback(
        async (mine: Run) => {
            if (!mine.note) return;
            setStep({ is: 'writing' });
            try {
                await mine.listening?.finish();
                mine.listening = null;
                const text = await mine.note.finish();
                if (run.current !== mine) return;
                const { byServer } = mine;
                end();
                if (text) {
                    setStep({ is: 'quiet' });
                    latestText.current(text);
                } else setStep({ is: 'quiet', problem: byServer ? 'nothing-heard' : 'nothing' });
            } catch (error) {
                if (run.current !== mine) return;
                if (mine.byServer)
                    setStep({
                        is: 'unsent',
                        problem: problemOf(error),
                        reminded: false,
                        ...serverOf(error),
                    });
                else fail(mine, error);
            }
        },
        [end, fail],
    );

    const finish = useCallback(async () => {
        const mine = run.current;
        if (!mine?.listening || !mine.note || mine.finishing) return;
        mine.finishing = true;
        window.clearInterval(mine.clock);
        await writeDown(mine);
    }, [writeDown]);

    const sendAgain = useCallback(async () => {
        if (!run.current?.finishing) return;
        if (step.is === 'unsent' && step.server) letGoTo(step.server);
        await writeDown(run.current);
    }, [step, writeDown]);

    const speak = useCallback(
        async (mine: Run, way: Way) => {
            const parts = await studio();
            if (run.current !== mine) return;
            mine.microphone.speaks();
            mine.byServer = way.byServer;
            setStep({ is: 'waiting', browser: true });
            // The pack is unpacked while the browser asks and somebody begins to speak.
            const note = way.note(parts);
            mine.note = note;
            note.text.catch((error: unknown) => fail(mine, error));
            const listening = await parts.listen(
                (sound) => note.hear(sound),
                () => void finish(),
                mine.controller.signal,
            );
            if (run.current !== mine) {
                listening.drop();
                return;
            }
            mine.listening = listening;
            const since = Date.now();
            setStep({ is: 'listening', seconds: 0, most: way.seconds, reminded: false });
            mine.clock = window.setInterval(() => {
                const seconds = Math.floor((Date.now() - since) / 1000);
                if (seconds >= way.seconds) void finish();
                else setStep((now) => (now.is === 'listening' ? { ...now, seconds } : now));
            }, 250);
        },
        [fail, finish],
    );

    const speakTo = useCallback(
        async (to: SpeechServer) => {
            const mine = begin();
            if (!mine) return;
            setStep({ is: 'waiting', browser: false });
            try {
                await speak(mine, {
                    note: ({ sendNote }) => sendNote(to),
                    seconds: to.seconds,
                    byServer: true,
                });
            } catch (error) {
                fail(mine, error);
            }
        },
        [begin, fail, speak],
    );

    /** It may go to the server, from now on. */
    const agree = useCallback(async () => {
        if (!server || run.current) return;
        letGoTo(server);
        await speakTo(server);
    }, [server, speakTo]);

    const load = useCallback(async () => {
        const pack = offer && packFor(offer, language);
        const mine = pack && !run.current ? begin() : null;
        if (!offer || !pack || !mine) return;
        const all = pack.bytes + offer.detector.bytes;
        setStep({ is: 'loading', part: 0 });
        try {
            const { speakNote } = await studio();
            if (run.current !== mine) return;
            mine.note = speakNote(offer, pack, language, (bytes) => {
                if (run.current === mine)
                    setStep({ is: 'loading', part: Math.min(1, bytes / all) });
            });
            await mine.note.ready;
            if (run.current !== mine) return;
            end();
            setStep({ is: 'quiet', ready: true });
        } catch (error) {
            fail(mine, error);
        }
    }, [offer, language, begin, end, fail]);

    const press = useCallback(async () => {
        if (run.current) {
            await finish();
            return;
        }
        if (server) {
            if (mayGoTo(server)) await speakTo(server);
            else setStep({ is: 'agreeing', host: server.host });
            return;
        }
        const pack = offer && packFor(offer, language);
        const mine = pack ? begin() : null;
        if (!offer || !pack || !mine) return;
        setStep({ is: 'waiting', browser: false });
        try {
            const { areKept, isLoaded } = await studio();
            const here = isLoaded(pack) || (await areKept([offer.detector, pack]));
            if (run.current !== mine) return;
            if (here) await speak(mine, onDevice(offer, pack, language));
            else {
                end();
                setStep({ is: 'asking', bytes: pack.bytes + offer.detector.bytes });
            }
        } catch (error) {
            fail(mine, error);
        }
    }, [offer, server, language, begin, end, fail, finish, speak, speakTo]);

    return {
        step,
        /** Something would be lost if the note went now. */
        busy: step.is === 'listening' || step.is === 'writing' || step.is === 'unsent',
        press,
        load,
        agree,
        sendAgain,
        cancel,
    };
}
