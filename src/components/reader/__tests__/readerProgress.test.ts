import { describe, expect, jest, it, beforeEach, afterEach } from '@jest/globals';
import { createProgressWriter } from '../readerProgress';
import type { PendingReaderProgress } from '../readerProgressRecords';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing reader progress fixture value.');
    return value;
}

const value = (page: number): PendingReaderProgress => ({
    item_id: 1,
    version_id: 2,
    format: 'pdf',
    locator: { page },
    progress_percent: page,
    observed_at: Date.now(),
});
describe('reader progress delivery', () => {
    beforeEach(() => {
        jest.useFakeTimers();
    });
    afterEach(() => {
        jest.useRealTimers();
    });
    it('flushes the latest position immediately on departure', async () => {
        const send = jest
            .fn<(pending: PendingReaderProgress) => Promise<void>>()
            .mockResolvedValue(undefined);
        const persist = jest.fn();
        const writer = createProgressWriter(send, persist, jest.fn());
        writer.update(value(2));
        writer.update(value(3));
        await writer.flush();
        expect(send).toHaveBeenCalledTimes(1);
        expect(required(send.mock.calls[0])[0].locator).toEqual({ page: 3 });
        expect(persist).toHaveBeenLastCalledWith(null);
    });
    it('serializes writes while retaining a newer unsaved location', async () => {
        let resolve: (() => void) | undefined;
        const send = jest
            .fn<(pending: PendingReaderProgress) => Promise<void>>()
            .mockImplementationOnce(
                () =>
                    new Promise<void>((r) => {
                        resolve = r;
                    }),
            )
            .mockResolvedValue(undefined);
        const persist = jest.fn();
        const writer = createProgressWriter(send, persist, jest.fn());
        writer.update(value(2));
        const first = writer.flush();
        writer.update(value(4));
        await writer.flush();
        expect(send).toHaveBeenCalledTimes(1);
        required(resolve)();
        await first;
        await Promise.resolve();
        expect(send).toHaveBeenCalledTimes(2);
        expect(required(send.mock.calls[1])[0].locator).toEqual({ page: 4 });
    });
    it('retains failed writes and retries them on flush', async () => {
        const send = jest
            .fn<(pending: PendingReaderProgress) => Promise<void>>()
            .mockRejectedValueOnce(new Error('offline'))
            .mockResolvedValue(undefined);
        const persist = jest.fn();
        const writer = createProgressWriter(send, persist, jest.fn());
        writer.update(value(5));
        await writer.flush();
        expect(persist).not.toHaveBeenCalledWith(null);
        await writer.flush();
        expect(send).toHaveBeenCalledTimes(2);
        expect(persist).toHaveBeenLastCalledWith(null);
    });
    it('does not postpone saving indefinitely during rapid navigation', async () => {
        const send = jest
            .fn<(pending: PendingReaderProgress) => Promise<void>>()
            .mockResolvedValue(undefined);
        const writer = createProgressWriter(send, jest.fn(), jest.fn());
        for (let i = 0; i < 5; i++) {
            writer.update(value(i));
            jest.advanceTimersByTime(1000);
        }
        await Promise.resolve();
        expect(send).toHaveBeenCalledTimes(1);
    });
});
