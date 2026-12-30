import { beforeEach, expect, it, jest } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import { sendNote, wavOf } from '../serverNote';

jest.mock('@wordpress/api-fetch', () => jest.fn());
const mockFetch = jest.mocked(apiFetch);
const server = { id: 'a1', host: 'speech.example.org', seconds: 120 };
const speech = () => new Float32Array([0.5, -0.5, 0.25]);

beforeEach(() => {
    mockFetch.mockReset();
    window.freeLibrarySettings = {
        speech_service: server,
    } as unknown as typeof window.freeLibrarySettings;
});

it('makes the one kind of WAV that the library takes', () => {
    const view = new DataView(wavOf([new Float32Array([0, 1]), new Float32Array([-1, 2])], 100));
    const text = (at: number) =>
        String.fromCharCode(...new Uint8Array(view.buffer.slice(at, at + 4)));
    expect([0, 8, 12, 36].map(text)).toEqual(['RIFF', 'WAVE', 'fmt ', 'data']);
    expect([4, 16, 24, 28, 40].map((at) => view.getUint32(at, true))).toEqual([
        44, 16, 16000, 32000, 8,
    ]);
    expect([20, 22, 32, 34].map((at) => view.getUint16(at, true))).toEqual([1, 1, 2, 16]);
    expect([44, 46, 48, 50].map((at) => view.getInt16(at, true))).toEqual([
        0, 32767, -32767, 32767,
    ]);
    expect(wavOf([new Float32Array(50)], 20).byteLength).toBe(44 + 40);
});

it('sends what was said, once it is finished', async () => {
    mockFetch.mockResolvedValue({ text: 'What I said.' });
    const note = sendNote(server);
    note.hear(speech());
    note.hear(speech());
    expect(mockFetch).not.toHaveBeenCalled();
    expect(await note.finish()).toBe('What I said.');
    const sent = mockFetch.mock.calls[0]?.[0];
    expect(sent).toMatchObject({
        method: 'POST',
        path: 'speech?service=a1',
        headers: { 'Content-Type': 'audio/wav' },
    });
    expect((sent?.body as Blob).size).toBe(44 + 12);
});

it('sends nothing when nobody spoke', async () => {
    const note = sendNote(server);
    note.hear(new Float32Array(1000).fill(0.001));
    expect(await note.finish()).toBe('');
    expect(mockFetch).not.toHaveBeenCalled();
});

it('says why, and can be asked again', async () => {
    const note = sendNote(server);
    note.hear(speech());
    const failsWith = async (reason: string) =>
        expect(note.finish()).rejects.toMatchObject({ reason });
    mockFetch.mockRejectedValueOnce({ code: 'speech_service_busy' });
    await failsWith('server-busy');
    mockFetch.mockRejectedValueOnce({ code: 'speech_service_spent' });
    await failsWith('server-spent');
    mockFetch.mockRejectedValueOnce({ code: 'speech_service_silent' });
    await failsWith('server');
    mockFetch.mockResolvedValueOnce('The page of an error');
    await failsWith('server');
    mockFetch.mockResolvedValueOnce({ text: 'At last.' });
    expect(await note.finish()).toBe('At last.');
    expect(mockFetch.mock.calls.at(-1)?.[0].body).toHaveProperty('size', 44 + 6);
});

it('hears of another server, and sends to that one the next time it is asked', async () => {
    const other = { id: 'b2', host: 'other.example.org', seconds: 120 };
    const note = sendNote(server);
    note.hear(speech());
    mockFetch.mockRejectedValueOnce({
        code: 'speech_service_changed',
        data: { status: 409, service: other },
    });
    await expect(note.finish()).rejects.toMatchObject({ reason: 'server-changed', server: other });
    expect(window.freeLibrarySettings.speech_service).toEqual(other);
    mockFetch.mockResolvedValueOnce({ text: 'Sent.' });
    expect(await note.finish()).toBe('Sent.');
    expect(mockFetch.mock.calls.map(([sent]) => sent.path)).toEqual([
        'speech?service=a1',
        'speech?service=b2',
    ]);
});

it('ends the sending when the note goes', async () => {
    mockFetch.mockReturnValue(new Promise(() => undefined));
    const note = sendNote(server);
    note.hear(speech());
    void note.finish();
    const signal = mockFetch.mock.calls[0]?.[0].signal;
    expect(signal?.aborted).toBe(false);
    note.drop();
    expect(signal?.aborted).toBe(true);
});
