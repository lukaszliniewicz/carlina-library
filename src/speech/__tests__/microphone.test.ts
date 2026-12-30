import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import { listen } from '../microphone';

jest.mock('../browserParts', () => ({ listenerAddress: () => '/listener.js' }));

class FakePort {
    onmessage: ((event: { data: Float32Array | null }) => void) | null = null;
    /** The listener hands over what it still has, and then says that this was all. */
    postMessage() {
        this.say(Float32Array.of(0.5));
        this.say(null);
    }
    say(data: Float32Array | null) {
        this.onmessage?.({ data });
    }
}

let loading: Promise<void> = Promise.resolve();
const nodes: Array<{ port: FakePort }> = [];
const contexts: FakeContext[] = [];
class FakeContext extends EventTarget {
    state = 'running';
    audioWorklet = { addModule: jest.fn(() => loading) };
    close = jest.fn(() => Promise.resolve());
    constructor() {
        super();
        contexts.push(this);
    }
    createMediaStreamSource() {
        return { connect: () => undefined };
    }
}

describe('listen', () => {
    const asked: unknown[] = [];
    let tracks: Array<EventTarget & { stop: jest.Mock }>;
    const onSound = jest.fn((sound: Float32Array) => {
        // As the page does it: the sound goes on to the worker, and is gone from here.
        (sound.buffer as ArrayBuffer).transfer();
    });
    const onEnded = jest.fn();
    const start = (signal = new AbortController().signal) => listen(onSound, onEnded, signal);
    const seconds = (length: number, value: number) => new Float32Array(length * 16000).fill(value);
    const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

    beforeEach(() => {
        jest.clearAllMocks();
        loading = Promise.resolve();
        nodes.length = 0;
        contexts.length = 0;
        asked.length = 0;
        tracks = [];
        Object.defineProperty(navigator, 'mediaDevices', {
            configurable: true,
            value: {
                getUserMedia: ({ audio }: { audio: unknown }) => {
                    asked.push(audio);
                    const track = Object.assign(new EventTarget(), { stop: jest.fn() });
                    tracks.push(track);
                    return Promise.resolve({ getTracks: () => [track] });
                },
            },
        });
        Object.assign(globalThis, {
            AudioContext: FakeContext,
            AudioWorkletNode: class {
                port = new FakePort();
                constructor() {
                    nodes.push(this);
                }
            },
        });
    });
    afterEach(() => {
        Reflect.deleteProperty(navigator, 'mediaDevices');
    });

    it('keeps the microphone as it is while there is something to hear', async () => {
        await start();
        nodes[0]?.port.say(seconds(1, 0));
        nodes[0]?.port.say(seconds(1, 0.2));
        await flush();
        expect(asked).toHaveLength(1);
        expect(asked[0]).toMatchObject({ autoGainControl: false });
        expect(onSound).toHaveBeenCalledTimes(2);
    });

    it('opens a mute one again, with the improvements of the browser', async () => {
        const listening = await start();
        nodes[0]?.port.say(seconds(1, 0));
        nodes[0]?.port.say(seconds(1, 0));
        await flush();
        expect(asked).toHaveLength(2);
        expect(asked[1]).toBe(true);
        expect(tracks[0]?.stop).toHaveBeenCalled();
        nodes[1]?.port.say(seconds(1, 0.3));
        expect(onSound).toHaveBeenCalledTimes(3);
        expect(onEnded).not.toHaveBeenCalled();
        listening.drop();
        expect(tracks[1]?.stop).toHaveBeenCalled();
    });

    it('takes the end of the last word along, and switches off', async () => {
        const listening = await start();
        await listening.finish();
        expect(onSound).toHaveBeenCalledTimes(1);
        expect(tracks[0]?.stop).toHaveBeenCalled();
        expect(contexts[0]?.close).toHaveBeenCalled();
    });

    it('says when the device ends it, and not when we do', async () => {
        const listening = await start();
        tracks[0]?.dispatchEvent(new Event('ended'));
        expect(onEnded).toHaveBeenCalledTimes(1);
        listening.drop();
        tracks[0]?.dispatchEvent(new Event('ended'));
        expect(onEnded).toHaveBeenCalledTimes(1);
    });

    it('switches off at once when the note went while the listener was still being loaded', async () => {
        loading = new Promise(() => undefined);
        const controller = new AbortController();
        void start(controller.signal);
        await flush();
        expect(tracks[0]?.stop).not.toHaveBeenCalled();
        controller.abort();
        expect(tracks[0]?.stop).toHaveBeenCalled();
        expect(contexts[0]?.close).toHaveBeenCalled();
    });

    it('switches a second one off as well when it comes too late', async () => {
        const listening = await start();
        loading = new Promise(() => undefined);
        nodes[0]?.port.say(seconds(2, 0));
        await flush();
        listening.drop();
        expect(tracks[1]?.stop).toHaveBeenCalled();
        expect(contexts[1]?.close).toHaveBeenCalled();
    });

    it('switches off at once when the note went while the browser was still asking', async () => {
        const controller = new AbortController();
        const started = start(controller.signal);
        controller.abort();
        await expect(started).rejects.toMatchObject({ name: 'AbortError' });
        expect(tracks[0]?.stop).toHaveBeenCalled();
    });
});
