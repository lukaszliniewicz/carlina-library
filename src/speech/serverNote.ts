/** A note that a server writes down (ADR-0235): kept in memory while somebody speaks, and sent when they are done. */
import apiFetch from '@wordpress/api-fetch';
import { isRecord } from '../utils/records';
import type { SpokenNote } from './speechEngine';
import { nowOffers, type SpeechServer } from './speechOffer';

/** What the listener makes, and what the library takes. */
const RATE = 16000;

/** Quieter than this all the way through, nobody spoke, and nothing is sent. */
const SILENT = 0.003;

export type ServerFailure = 'server' | 'server-busy' | 'server-spent' | 'server-changed';

class ServerError extends Error {
    /** `server`: the one that it would go to now, when nobody has agreed to that yet. */
    constructor(
        readonly reason: ServerFailure,
        readonly server?: SpeechServer,
    ) {
        super(reason);
    }
}

/** Pieces of sound as one WAV file: one channel, 16 bits. */
export const wavOf = (pieces: readonly Float32Array[], most: number): ArrayBuffer => {
    const length = Math.min(
        most,
        pieces.reduce((sum, piece) => sum + piece.length, 0),
    );
    const whole = new ArrayBuffer(44 + length * 2);
    const view = new DataView(whole);
    const word = (at: number, text: string) =>
        [...text].forEach((letter, index) => view.setUint8(at + index, letter.charCodeAt(0)));
    word(0, 'RIFF');
    view.setUint32(4, 36 + length * 2, true);
    word(8, 'WAVEfmt ');
    view.setUint32(16, 16, true);
    view.setUint16(20, 1, true);
    view.setUint16(22, 1, true);
    view.setUint32(24, RATE, true);
    view.setUint32(28, RATE * 2, true);
    view.setUint16(32, 2, true);
    view.setUint16(34, 16, true);
    word(36, 'data');
    view.setUint32(40, length * 2, true);
    let at = 0;
    for (const piece of pieces)
        for (const value of piece) {
            if (at === length) return whole;
            view.setInt16(44 + at * 2, Math.round(Math.max(-1, Math.min(1, value)) * 32767), true);
            at += 1;
        }
    return whole;
};

const isServer = (value: unknown): value is SpeechServer =>
    isRecord(value) &&
    typeof value.id === 'string' &&
    typeof value.host === 'string' &&
    typeof value.seconds === 'number';

const failureOf = (error: unknown): ServerError => {
    const { code, data } = isRecord(error) ? error : {};
    if (code === 'speech_service_changed' && isRecord(data) && isServer(data.service))
        return new ServerError('server-changed', data.service);
    if (code === 'speech_service_busy' || code === 'speech_service_server_busy')
        return new ServerError('server-busy');
    return new ServerError(code === 'speech_service_spent' ? 'server-spent' : 'server');
};

/** With WordPress's own way to send: it gets a new key for a page that has been open for a day, and repeats. */
const send = async (sound: ArrayBuffer, to: SpeechServer, signal: AbortSignal): Promise<string> => {
    const answer = await apiFetch<unknown>({
        path: `speech?service=${encodeURIComponent(to.id)}`,
        method: 'POST',
        headers: { 'Content-Type': 'audio/wav' },
        body: new Blob([sound]),
        signal,
    }).catch((error: unknown) => {
        throw failureOf(error);
    });
    if (!isRecord(answer) || typeof answer.text !== 'string') throw new ServerError('server');
    return answer.text;
};

/** `finish` can be asked again after it failed: what was said is still here. */
export const sendNote = (server: SpeechServer): SpokenNote => {
    const pieces: Float32Array[] = [];
    const life = new AbortController();
    let loudest = 0;
    let to = server;
    return {
        ready: Promise.resolve(),
        // Nothing breaks off on the way: it is written in one go, at the end.
        text: new Promise(() => undefined),
        hear: (sound) => {
            pieces.push(sound);
            for (const value of sound) loudest = Math.max(loudest, Math.abs(value));
        },
        finish: async () => {
            if (loudest < SILENT) return '';
            try {
                return await send(wavOf(pieces, server.seconds * RATE), to, life.signal);
            } catch (error) {
                if (error instanceof ServerError && error.server) {
                    to = error.server;
                    nowOffers(to);
                }
                throw error;
            }
        },
        drop: () => {
            life.abort();
            pieces.length = 0;
        },
    };
};
