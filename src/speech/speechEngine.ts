/** The page's side of the worker. There is one worker, with one language pack, and it goes when nobody speaks. */
import { makeSpeechWorker } from './browserParts';
import type { SpeechAnswer, SpeechFailure, SpeechRequest } from './speech.worker';
import type { SpeechOffer, SpeechPack } from './speechOffer';

export interface SpeechWorker {
    postMessage: (message: SpeechRequest, transfer?: Transferable[]) => void;
    terminate: () => void;
    onmessage: ((event: MessageEvent<SpeechAnswer>) => void) | null;
    onerror: ((event: ErrorEvent) => void) | null;
}

export class SpeechError extends Error {
    constructor(
        readonly reason: SpeechFailure,
        /** What was written down until then. */
        readonly text = '',
    ) {
        super(reason);
    }
}

/** One note that is being spoken. */
export interface SpokenNote {
    /** Settles once the pack is there and can be used. Sound may be given before. */
    ready: Promise<void>;
    hear: (sound: Float32Array) => void;
    /** What was said, once it is finished, or why it broke off. */
    text: Promise<string>;
    finish: () => Promise<string>;
    /** Forget it. */
    drop: () => void;
}

interface Waiting {
    onProgress: (bytes: number) => void;
    loaded: () => void;
    text: (text: string) => void;
    failed: (reason: SpeechFailure, text: string) => void;
}

/** The pack takes some 100 MB of memory, so it does not stay for long. */
const IDLE = 60000;

const makeWorker = (): SpeechWorker => makeSpeechWorker() as unknown as SpeechWorker;

let make = makeWorker;
let current: { worker: SpeechWorker; pack: string; loaded: boolean } | null = null;
const waiting = new Map<number, Waiting>();
let next = 1;
let idle = 0;

const close = () => {
    window.clearTimeout(idle);
    current?.worker.terminate();
    current = null;
};

const rest = () => {
    window.clearTimeout(idle);
    if (waiting.size === 0) idle = window.setTimeout(close, IDLE);
};

const failAll = (reason: SpeechFailure) => {
    const all = [...waiting.values()];
    waiting.clear();
    close();
    all.forEach((note) => note.failed(reason, ''));
};

const workerFor = (pack: SpeechPack) => {
    window.clearTimeout(idle);
    if (current?.pack === pack.id) return current;
    if (current) failAll('broken');
    const worker = make();
    worker.onmessage = ({ data }) => {
        const note = waiting.get(data.id);
        if (data.type === 'loaded' && current) current.loaded = true;
        if (!note) return;
        if (data.type === 'progress') note.onProgress(data.bytes);
        else if (data.type === 'loaded') note.loaded();
        else if (data.type === 'text') note.text(data.text);
        else {
            note.failed(data.reason, data.text);
            // Whether a program that failed can still be used is anybody's guess.
            if (data.reason === 'broken') failAll('broken');
        }
    };
    // The worker itself did not start, or fell over.
    worker.onerror = () => failAll('broken');
    current = { worker, pack: pack.id, loaded: false };
    return current;
};

/** Whether this pack can be used at once, without loading anything from the library. */
export const isLoaded = (pack: SpeechPack): boolean => current?.pack === pack.id && current.loaded;

export const speakNote = (
    offer: SpeechOffer,
    pack: SpeechPack,
    language: string,
    onProgress: (bytes: number) => void = () => undefined,
): SpokenNote => {
    const { worker } = workerFor(pack);
    const id = next;
    next += 1;
    const over = () => {
        waiting.delete(id);
        rest();
    };
    let written: (text: string) => void = () => undefined;
    let refused: (error: Error) => void = () => undefined;
    const text = new Promise<string>((resolve, reject) => {
        written = resolve;
        refused = reject;
    });
    // Whoever waits for the text hears of it; nobody has to.
    text.catch(() => undefined);
    const ready = new Promise<void>((resolve, reject) => {
        waiting.set(id, {
            onProgress,
            loaded: resolve,
            text: (words) => {
                over();
                written(words);
            },
            failed: (reason, soFar) => {
                over();
                const error = new SpeechError(reason, soFar);
                reject(error);
                refused(error);
            },
        });
    });
    ready.catch(() => undefined);
    let heard = false;
    const known = [offer.detector.url, ...offer.packs.map((each) => each.url)];
    worker.postMessage({ type: 'load', id, pack, detector: offer.detector, known });
    worker.postMessage({ type: 'begin', id, language });
    return {
        ready,
        text,
        hear: (sound) => {
            if (!waiting.has(id)) return;
            heard = true;
            worker.postMessage({ type: 'sound', id, sound }, [sound.buffer]);
        },
        finish: () => {
            if (waiting.has(id)) worker.postMessage({ type: 'finish', id });
            return text;
        },
        drop: () => {
            if (!waiting.has(id)) return;
            over();
            // A worker reads this only after all that waits for it, and on a slow device that can be minutes of sound.
            // So it goes, and the pack comes out of the browser's store next time. Nor is half a download kept up.
            if (waiting.size === 0 && (heard || !current?.loaded)) close();
            else worker.postMessage({ type: 'drop', id });
        },
    };
};

/** For tests: another worker, and nothing left of the last one. */
export const replaceSpeechWorker = (other: (() => SpeechWorker) | null): void => {
    waiting.clear();
    close();
    make = other ?? makeWorker;
};
