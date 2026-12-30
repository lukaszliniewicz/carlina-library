import { expect, test } from '@jest/globals';
import type { ReaderPdfFile } from '../../useReaderPdfFile';
import { readDjvuFile, wasReported } from '../djvuSource';

interface Range {
    length: number;
    initialData: Uint8Array;
    listener?: ((begin: number, chunk: Uint8Array | null) => void) | undefined;
    addRangeListener: (listener: Range['listener']) => void;
    requestDataRange: (begin: number, end: number) => void;
    onFailure?: () => void;
}
const CHUNK = 512 * 1024;
const source = (length: number) => {
    const asked: number[] = [];
    const range: Range = {
        length,
        initialData: new Uint8Array([7, 7]),
        addRangeListener: (listener) => {
            range.listener = listener;
        },
        requestDataRange: (begin) => void asked.push(begin),
    };
    const seen: number[] = [];
    const read = (signal = new AbortController().signal) =>
        readDjvuFile({ range } as unknown as ReaderPdfFile, signal, ({ loaded }) =>
            seen.push(loaded),
        );
    return { range, asked, seen, read };
};

test('a large file is read range by range', async () => {
    const { range, asked, seen, read } = source(CHUNK + 10);
    const pending = read();
    range.listener!(2, new Uint8Array(CHUNK).fill(1));
    await new Promise((done) => setTimeout(done, 0));
    range.listener!(CHUNK + 2, new Uint8Array(8).fill(2));
    const bytes = await pending;
    expect(asked).toEqual([2, CHUNK + 2]);
    expect(seen).toEqual([2, CHUNK + 2, CHUNK + 10]);
    expect([bytes[1], bytes[2], bytes[CHUNK + 1], bytes[CHUNK + 9]]).toEqual([7, 1, 1, 2]);
});

test('a range that fails for good ends the reading, and is not reported twice', async () => {
    const { range, read } = source(CHUNK);
    const ended = read().catch((error: unknown) => error);
    range.onFailure!();
    expect(wasReported(await ended)).toBe(true);
});

test('who stops reading is not told of a failure', async () => {
    const controller = new AbortController();
    const { read } = source(CHUNK);
    const ended = read(controller.signal).catch((error: unknown) => error);
    controller.abort();
    const error = await ended;
    expect((error as Error).name).toBe('AbortException');
    expect(wasReported(error)).toBe(false);
});
