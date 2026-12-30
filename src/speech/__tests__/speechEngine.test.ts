import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import type { SpeechAnswer, SpeechRequest } from '../speech.worker';
import { isLoaded, replaceSpeechWorker, speakNote, type SpeechWorker } from '../speechEngine';
import type { SpeechOffer, SpeechPack } from '../speechOffer';

jest.mock('../browserParts', () => ({ makeSpeechWorker: () => undefined }));

const first: SpeechPack = { id: 'en-ru-uk', url: '/a.bin', bytes: 2, languages: ['en'] };
const second: SpeechPack = { id: 'fr-de', url: '/b.bin', bytes: 3, languages: ['de', 'fr'] };
const offer: SpeechOffer = { detector: { url: '/d.bin', bytes: 1 }, packs: [first, second] };

class FakeWorker implements SpeechWorker {
    sent: SpeechRequest[] = [];
    ended = false;
    onmessage: SpeechWorker['onmessage'] = null;
    onerror: SpeechWorker['onerror'] = null;
    postMessage(message: SpeechRequest) {
        this.sent.push(message);
    }
    terminate() {
        this.ended = true;
    }
    say(data: SpeechAnswer) {
        this.onmessage?.({ data } as MessageEvent<SpeechAnswer>);
    }
}

describe('speakNote', () => {
    let workers: FakeWorker[];
    const latest = () => workers[workers.length - 1] as FakeWorker;

    beforeEach(() => {
        jest.useFakeTimers();
        workers = [];
        replaceSpeechWorker(() => {
            const worker = new FakeWorker();
            workers.push(worker);
            return worker;
        });
    });
    afterEach(() => {
        replaceSpeechWorker(null);
        jest.useRealTimers();
    });

    it('gives the sound to the worker and the text back', async () => {
        const progress = jest.fn();
        const note = speakNote(offer, first, 'en', progress);
        const id = latest().sent[0]?.id ?? 0;
        expect(latest().sent.map(({ type }) => type)).toEqual(['load', 'begin']);
        expect(latest().sent[0]).toMatchObject({ known: ['/d.bin', '/a.bin', '/b.bin'] });

        latest().say({ type: 'progress', id, bytes: 2 });
        expect(progress).toHaveBeenCalledWith(2);
        latest().say({ type: 'loaded', id });
        await note.ready;
        expect(isLoaded(first)).toBe(true);

        note.hear(new Float32Array(4));
        const text = note.finish();
        expect(latest().sent.map(({ type }) => type)).toEqual(['load', 'begin', 'sound', 'finish']);
        latest().say({ type: 'text', id, text: 'Hello.' });
        await expect(text).resolves.toBe('Hello.');
    });

    it('lets the worker go a minute after the last note', async () => {
        const note = speakNote(offer, first, 'en');
        const id = latest().sent[0]?.id ?? 0;
        latest().say({ type: 'loaded', id });
        const text = note.finish();
        latest().say({ type: 'text', id, text: '' });
        await text;
        jest.advanceTimersByTime(59000);
        expect(latest().ended).toBe(false);
        jest.advanceTimersByTime(2000);
        expect(latest().ended).toBe(true);
        expect(isLoaded(first)).toBe(false);
    });

    it('ends a download that nobody waits for any more', () => {
        speakNote(offer, first, 'en').drop();
        expect(latest().ended).toBe(true);
    });

    it('drops only the note when the pack is there', () => {
        const note = speakNote(offer, first, 'en');
        const id = latest().sent[0]?.id ?? 0;
        latest().say({ type: 'loaded', id });
        note.drop();
        note.hear(new Float32Array(4));
        // Nothing was said, so there is nothing in the queue.
        expect(latest().ended).toBe(false);
        expect(latest().sent.map(({ type }) => type)).toEqual(['load', 'begin', 'drop']);
    });

    it('ends the worker with a note that was given up, so that nobody waits behind its sound', () => {
        const note = speakNote(offer, first, 'en');
        latest().say({ type: 'loaded', id: latest().sent[0]?.id ?? 0 });
        note.hear(new Float32Array(4));
        note.drop();
        expect(latest().ended).toBe(true);
        speakNote(offer, first, 'en');
        expect(workers).toHaveLength(2);
    });

    it('hands over what was written when the program fails, and uses it no more', async () => {
        const note = speakNote(offer, first, 'en');
        const id = latest().sent[0]?.id ?? 0;
        latest().say({ type: 'loaded', id });
        note.hear(new Float32Array(4));
        latest().say({ type: 'failed', id, reason: 'broken', text: 'As far as' });
        await expect(note.text).rejects.toMatchObject({ reason: 'broken', text: 'As far as' });
        expect(latest().ended).toBe(true);
        expect(isLoaded(first)).toBe(false);
    });

    it('takes another worker for another pack', () => {
        const note = speakNote(offer, first, 'en');
        latest().say({ type: 'loaded', id: latest().sent[0]?.id ?? 0 });
        note.drop();
        speakNote(offer, second, 'de');
        expect(workers).toHaveLength(2);
        expect(workers[0]?.ended).toBe(true);
    });

    it('says why there is no text', async () => {
        const note = speakNote(offer, first, 'en');
        const text = note.finish();
        latest().say({
            type: 'failed',
            id: latest().sent[0]?.id ?? 0,
            reason: 'unreachable',
            text: '',
        });
        await expect(note.ready).rejects.toMatchObject({ reason: 'unreachable' });
        await expect(text).rejects.toMatchObject({ reason: 'unreachable' });
    });

    it('answers every note when the worker falls over, and starts anew', async () => {
        const note = speakNote(offer, first, 'en');
        latest().onerror?.({} as ErrorEvent);
        await expect(note.ready).rejects.toMatchObject({ reason: 'broken' });
        speakNote(offer, first, 'en');
        expect(workers).toHaveLength(2);
    });
});
