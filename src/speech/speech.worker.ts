// The Web Worker that turns speech into text. It holds one language pack. What somebody says comes in here in small
// pieces, is written down while they go on speaking, and is gone with the text.
import { SpeechFileError, speechFile } from './speechFiles';
import type { SpeechFile } from './speechOffer';
import { Tinyasr } from './tinyasr';

export type SpeechFailure = 'unreachable' | 'broken' | 'forbidden';

export type SpeechRequest =
    | { type: 'load'; id: number; pack: SpeechFile; detector: SpeechFile; known: string[] }
    | { type: 'begin'; id: number; language: string }
    | { type: 'sound'; id: number; sound: Float32Array }
    | { type: 'finish'; id: number }
    | { type: 'drop'; id: number };

export type SpeechAnswer =
    | { type: 'progress'; id: number; bytes: number }
    | { type: 'loaded'; id: number }
    | { type: 'text'; id: number; text: string }
    /** `text`: what was written down until then. */
    | { type: 'failed'; id: number; reason: SpeechFailure; text: string };

interface WorkerScope {
    onmessage: ((event: MessageEvent<SpeechRequest>) => void) | null;
    postMessage: (message: SpeechAnswer) => void;
}

const scope = self as unknown as WorkerScope;

/** A site that forbids WebAssembly says so in the browser's own words. */
const forbids = (error: unknown): boolean =>
    error instanceof Error &&
    (error.name === 'CompileError' ||
        /wasm-unsafe-eval|unsafe-eval|Content Security Policy|CSP/i.test(error.message));

let program: Tinyasr | null = null;
/** The note that failed last: what is still in the queue for it is not worked on. */
let failed = 0;

const load = async (request: Extract<SpeechRequest, { type: 'load' }>) => {
    if (program) return;
    const got = { pack: 0, detector: 0 };
    const report = (which: keyof typeof got) => (bytes: number) => {
        got[which] = bytes;
        scope.postMessage({ type: 'progress', id: request.id, bytes: got.pack + got.detector });
    };
    const started = fetch(
        new URL('../vendor/tinyasr/tinyasr.wasm', import.meta.url).toString(),
    ).then(async (response) => {
        if (!response.ok) throw new SpeechFileError('unreachable');
        return Tinyasr.start(await response.arrayBuffer());
    });
    const [next, detector, pack] = await Promise.all([
        started,
        speechFile(request.detector, request.known, report('detector')),
        speechFile(request.pack, request.known, report('pack')),
    ]);
    next.load(pack, detector);
    program = next;
};

const work = async (request: SpeechRequest) => {
    if (request.id === failed) return;
    try {
        switch (request.type) {
            case 'drop':
                program?.drop();
                break;
            case 'load':
                await load(request);
                scope.postMessage({ type: 'loaded', id: request.id });
                break;
            case 'begin':
                program?.begin(request.language);
                break;
            case 'sound':
                program?.hear(request.sound);
                break;
            case 'finish':
                scope.postMessage({
                    type: 'text',
                    id: request.id,
                    text: program?.finish() ?? '',
                });
                break;
        }
    } catch (error) {
        const reason: SpeechFailure = forbids(error)
            ? 'forbidden'
            : error instanceof SpeechFileError
              ? error.reason
              : error instanceof TypeError
                ? 'unreachable'
                : 'broken';
        failed = request.id;
        const text = request.type === 'load' ? '' : (program?.text ?? '');
        scope.postMessage({ type: 'failed', id: request.id, reason, text });
    }
};

let queue: Promise<void> = Promise.resolve();
scope.onmessage = (event) => {
    queue = queue.then(() => work(event.data));
};
