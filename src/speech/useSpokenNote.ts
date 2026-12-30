/** One note that somebody speaks: from the press on the microphone until its text is there. */
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import type { SpeechFailure } from './speech.worker';
import { takeMicrophone, type Microphone } from './speaking';
import { MOST_SECONDS, packFor, type SpeechOffer, type SpeechPack } from './speechOffer';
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
    | 'nothing';

export type SpokenStep =
    /** `ready`: the pack has just been loaded, and somebody can speak. */
    | { is: 'quiet'; problem?: SpokenProblem; ready?: boolean }
    /** The pack is not in this browser yet. Says how much will be loaded, and asks. */
    | { is: 'asking'; bytes: number }
    | { is: 'loading'; part: number }
    /** Until it listens. `browser`: it may be asking whether the page may use the microphone. */
    | { is: 'waiting'; browser: boolean }
    /** `reminded`: somebody tried to go on to something that would close the note. */
    | { is: 'listening'; seconds: number; reminded: boolean }
    | { is: 'writing' };

const problemOf = (error: unknown): SpokenProblem => {
    if (error instanceof Error && 'reason' in error) return error.reason as SpeechFailure;
    const name = error instanceof Error || error instanceof DOMException ? error.name : '';
    // The part of the page that does this could not be fetched.
    if (name === 'ChunkLoadError') return 'unreachable';
    if (name === 'NotAllowedError' || name === 'SecurityError') return 'not-allowed';
    if (name === 'NotFoundError' || name === 'NotReadableError' || name === 'OverconstrainedError')
        return 'no-microphone';
    return 'broken';
};

const studio = () => import(/* webpackChunkName: "library-speech" */ './studio');

interface Run {
    controller: AbortController;
    microphone: Microphone;
    note: SpokenNote | null;
    listening: Listening | null;
    clock: number;
    finishing: boolean;
}

export function useSpokenNote(
    offer: SpeechOffer | null,
    language: string,
    onText: (text: string) => void,
) {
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
            setStep((now) => (now.is === 'listening' ? { ...now, reminded: true } : now)),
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
        };
        run.current = mine;
        return mine;
    }, []);

    const finish = useCallback(async () => {
        const mine = run.current;
        if (!mine?.listening || !mine.note || mine.finishing) return;
        mine.finishing = true;
        window.clearInterval(mine.clock);
        setStep({ is: 'writing' });
        try {
            await mine.listening.finish();
            const text = await mine.note.finish();
            if (run.current !== mine) return;
            end();
            setStep(text ? { is: 'quiet' } : { is: 'quiet', problem: 'nothing' });
            if (text) latestText.current(text);
        } catch (error) {
            fail(mine, error);
        }
    }, [end, fail]);

    const speak = useCallback(
        async (mine: Run, pack: SpeechPack, speakable: SpeechOffer) => {
            const { listen, speakNote } = await studio();
            if (run.current !== mine) return;
            mine.microphone.speaks();
            setStep({ is: 'waiting', browser: true });
            // The pack is unpacked while the browser asks and somebody begins to speak.
            const note = speakNote(speakable, pack, language);
            mine.note = note;
            note.text.catch((error: unknown) => fail(mine, error));
            const listening = await listen(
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
            setStep({ is: 'listening', seconds: 0, reminded: false });
            mine.clock = window.setInterval(() => {
                const seconds = Math.floor((Date.now() - since) / 1000);
                if (seconds >= MOST_SECONDS) void finish();
                else setStep((now) => (now.is === 'listening' ? { ...now, seconds } : now));
            }, 250);
        },
        [language, fail, finish],
    );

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
        const pack = offer && packFor(offer, language);
        const mine = pack ? begin() : null;
        if (!offer || !pack || !mine) return;
        setStep({ is: 'waiting', browser: false });
        try {
            const { areKept, isLoaded } = await studio();
            const here = isLoaded(pack) || (await areKept([offer.detector, pack]));
            if (run.current !== mine) return;
            if (here) await speak(mine, pack, offer);
            else {
                end();
                setStep({ is: 'asking', bytes: pack.bytes + offer.detector.bytes });
            }
        } catch (error) {
            fail(mine, error);
        }
    }, [offer, language, begin, end, fail, finish, speak]);

    return {
        step,
        /** Something would be lost if the note went now. */
        busy: step.is === 'listening' || step.is === 'writing',
        press,
        load,
        cancel,
    };
}
