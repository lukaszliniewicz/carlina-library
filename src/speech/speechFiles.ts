/** The files of a language pack: from the library once, and from then on out of the browser's own store. */
import type { SpeechFile } from './speechOffer';

const STORE = 'free-library-speech-v1';

/** What stands in the way of a file, in a word the screen has a sentence for. */
export class SpeechFileError extends Error {
    constructor(readonly reason: 'unreachable' | 'broken') {
        super(reason);
    }
}

const openStore = async (): Promise<Cache | null> => {
    try {
        return await caches.open(STORE);
    } catch {
        // A private window may refuse, and then the pack is loaded again next time.
        return null;
    }
};

/** Whether every one of these files is in the browser already. */
export const areKept = async (files: readonly SpeechFile[]): Promise<boolean> => {
    const store = await openStore();
    if (!store) return false;
    const found = await Promise.all(files.map((file) => store.match(file.url)));
    return found.every(Boolean);
};

const receive = async (
    file: SpeechFile,
    onBytes: (bytes: number) => void,
): Promise<Uint8Array<ArrayBuffer>> => {
    let response: Response;
    try {
        response = await fetch(file.url, { credentials: 'same-origin' });
    } catch {
        throw new SpeechFileError('unreachable');
    }
    if (!response.ok || !response.body) throw new SpeechFileError('unreachable');
    const whole = new Uint8Array(file.bytes);
    let length = 0;
    const reader = response.body.getReader();
    try {
        for (;;) {
            const { done, value } = await reader.read();
            if (done) break;
            // Longer than said: a page of an error, or something in between unpacked it.
            if (length + value.length > whole.length) throw new SpeechFileError('broken');
            whole.set(value, length);
            length += value.length;
            onBytes(length);
        }
    } catch (error) {
        void reader.cancel().catch(() => undefined);
        throw error instanceof SpeechFileError ? error : new SpeechFileError('unreachable');
    }
    if (length !== whole.length) throw new SpeechFileError('broken');
    return whole;
};

const unpack = async (bytes: Uint8Array<ArrayBuffer>): Promise<Uint8Array> => {
    try {
        const plain = new Blob([bytes]).stream().pipeThrough(new DecompressionStream('gzip'));
        return new Uint8Array(await new Response(plain).arrayBuffer());
    } catch {
        throw new SpeechFileError('broken');
    }
};

/** Take out of the store what is no longer offered: packs that were removed, and those of an earlier version. */
const tidy = async (store: Cache, known: readonly string[]): Promise<void> => {
    try {
        const addresses = known.map((url) => new URL(url, self.location.href).toString());
        for (const request of await store.keys())
            if (!addresses.includes(request.url)) await store.delete(request);
    } catch {
        // It is only room, and there is another time.
    }
};

/** One file, unpacked. `known` are the addresses that are still offered; what else is in the store goes. */
export const speechFile = async (
    file: SpeechFile,
    known: readonly string[],
    onBytes: (bytes: number) => void,
): Promise<Uint8Array> => {
    const store = await openStore();
    if (store) await tidy(store, known);
    const kept = await store?.match(file.url).catch(() => undefined);
    if (kept) {
        const bytes = new Uint8Array(await kept.arrayBuffer());
        if (bytes.length === file.bytes) {
            onBytes(bytes.length);
            return unpack(bytes);
        }
        await store?.delete(file.url).catch(() => false);
    }
    const bytes = await receive(file, onBytes);
    const plain = await unpack(bytes);
    try {
        await store?.put(file.url, new Response(bytes));
    } catch {
        // No room: the pack serves until the page is left, and is loaded again next time.
    }
    return plain;
};
