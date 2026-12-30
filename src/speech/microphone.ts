/** The microphone of this device, as sound of 16 kHz with one channel. Nothing is kept here. */
import { listenerAddress } from './browserParts';

/** Below this, a microphone is mute rather than quiet. */
const MUTE = 0.001;
/** One and a half seconds. */
const SAMPLES_TO_JUDGE = 24000;

export interface Listening {
    /** Take what is still on its way, then switch the microphone off. */
    finish: () => Promise<void>;
    /** Switch the microphone off at once. */
    drop: () => void;
}

interface Opened {
    context: AudioContext;
    stream: MediaStream;
    node: AudioWorkletNode;
    close: () => void;
}

const stopped = () => new DOMException('Stopped.', 'AbortError');

/** Open the microphone. The signal switches it off at any moment, also while the rest is still being loaded. */
const open = async (asItIs: boolean, signal: AbortSignal): Promise<Opened> => {
    const stream = await navigator.mediaDevices.getUserMedia({
        audio: asItIs
            ? { echoCancellation: false, noiseSuppression: false, autoGainControl: false }
            : true,
    });
    let context: AudioContext | null = null;
    const close = () => {
        signal.removeEventListener('abort', close);
        stream.getTracks().forEach((track) => track.stop());
        if (context && context.state !== 'closed') void context.close().catch(() => undefined);
    };
    signal.addEventListener('abort', close);
    try {
        if (signal.aborted) throw stopped();
        context = new AudioContext();
        await context.audioWorklet.addModule(listenerAddress());
        if (signal.aborted) throw stopped();
        const node = new AudioWorkletNode(context, 'carlina-listener');
        context.createMediaStreamSource(stream).connect(node);
        if (context.state === 'suspended') await context.resume();
        if (signal.aborted) throw stopped();
        return { context, stream, node, close };
    } catch (error) {
        close();
        throw error;
    }
};

/**
 * Listen until told otherwise. The packs were trained on sound as it is, so it is asked for without the browser's
 * improvements; where that gives nothing at all, with them.
 *
 * @param onSound Gets each piece.
 * @param onEnded Called when the device ends it: pulled out, taken by a call, no longer allowed.
 * @param signal  Stops it, also while the browser still asks whether it may.
 */
export const listen = async (
    onSound: (sound: Float32Array) => void,
    onEnded: () => void,
    signal: AbortSignal,
): Promise<Listening> => {
    const life = new AbortController();
    const drop = () => {
        signal.removeEventListener('abort', drop);
        life.abort();
    };
    signal.addEventListener('abort', drop);
    if (signal.aborted) drop();
    let opened = await open(true, life.signal);
    let heard = 0;
    let loudest = 0;
    let judged = false;

    const judge = (sound: Float32Array) => {
        heard += sound.length;
        for (const value of sound) loudest = Math.max(loudest, Math.abs(value));
        if (heard < SAMPLES_TO_JUDGE) return;
        judged = true;
        if (loudest < MUTE) void again();
    };
    const attach = (now: Opened) => {
        now.node.port.onmessage = (event: MessageEvent<Float32Array | null>) => {
            const sound = event.data;
            if (!sound || opened !== now || life.signal.aborted) return;
            if (!judged) judge(sound);
            // Last, for whoever gets it may pass it on, and then it is gone from here.
            onSound(sound);
        };
        const ended = () => {
            if (!life.signal.aborted && opened === now) onEnded();
        };
        now.stream.getTracks().forEach((track) => track.addEventListener('ended', ended));
        now.context.addEventListener('statechange', () => {
            if (now.context.state !== 'running') ended();
        });
    };
    const again = async () => {
        const mute = opened;
        try {
            const next = await open(false, life.signal);
            opened = next;
            attach(next);
            mute.close();
        } catch {
            // Then it stays with the one it has.
        }
    };
    attach(opened);

    return {
        drop,
        finish: async () => {
            // A moment longer, so that the end of the last word is there too.
            await new Promise((resolve) => window.setTimeout(resolve, 250));
            if (life.signal.aborted) return;
            const { node } = opened;
            await new Promise<void>((resolve) => {
                const late = window.setTimeout(resolve, 500);
                node.port.onmessage = (event: MessageEvent<Float32Array | null>) => {
                    if (event.data) {
                        onSound(event.data);
                        return;
                    }
                    window.clearTimeout(late);
                    resolve();
                };
                node.port.postMessage('finish');
            });
            drop();
        },
    };
};
