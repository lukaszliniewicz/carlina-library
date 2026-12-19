import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { openReaderPdfRange, ReaderRangeError } from '../readerPdfRangeTransport';

// The bytes of one synthetic PDF, served by a fake asset route.
const file = Uint8Array.from({ length: 2000 }, (_, index) => index % 251);
const fetchDescriptor = Object.getOwnPropertyDescriptor(globalThis, 'fetch');

interface Call {
    url: string;
    range: string;
    credentials: RequestCredentials | undefined;
}
const calls: Call[] = [];
// Links the route still accepts; any other answers 403, as an expired capability does.
let valid = new Set<string>();
let answer: 'range' | 'whole' | 'shifted' | 'missing' = 'range';
let gate: (() => Promise<void>) | null = null;
// The next `times` requests fail: a dropped connection before the headers, a
// server error, a body that breaks off while it is read, or a short body.
type Failure = 'network' | 503 | 'mid-read' | 'short';
let failing: { kind: Failure; times: number } | null = null;

const response = (
    status: number,
    body: Uint8Array,
    contentRange: string | null = null,
    readFails = false,
) =>
    ({
        status,
        body: null,
        headers: new Headers(contentRange ? { 'Content-Range': contentRange } : {}),
        arrayBuffer: async () => {
            if (readFails) throw new TypeError('network error');
            return body.slice().buffer;
        },
    }) as unknown as Response;

const serve = async (input: RequestInfo | URL, init?: RequestInit): Promise<Response> => {
    const url = String(input);
    // jsdom's Headers drops Range; read the record the loader sends.
    const headers = init?.headers;
    const range =
        headers && !Array.isArray(headers) && !(headers instanceof Headers)
            ? headers.Range || ''
            : '';
    calls.push({ url, range, credentials: init?.credentials });
    if (gate) await gate();
    if (init?.signal?.aborted) throw new DOMException('Aborted', 'AbortError');
    const failure = failing && failing.times > 0 ? failing.kind : null;
    if (failing && failure) failing.times--;
    if (failure === 'network') throw new TypeError('Failed to fetch');
    if (failure === 503) return response(503, new Uint8Array());
    if (answer === 'missing') return response(404, new Uint8Array());
    if (!valid.has(url)) return response(403, new Uint8Array());
    if (answer === 'whole') return response(200, file);
    const [, from = '0', to = '0'] = /^bytes=(\d+)-(\d+)$/.exec(range) || [];
    const start = Number(from) + (answer === 'shifted' ? 1 : 0);
    const end = Math.min(Number(to), file.length - 1);
    const body = file.slice(start, end + 1);
    const contentRange = `bytes ${start}-${end}/${file.length}`;
    if (failure === 'short') return response(206, body.slice(0, -1), contentRange);
    return response(206, body, contentRange, failure === 'mid-read');
};

class FakeTransport {
    static created = 0;
    delivered: Array<[number, Uint8Array | null]> = [];
    constructor(
        readonly length: number,
        readonly initialData: Uint8Array | null,
    ) {
        FakeTransport.created++;
    }
    onDataRange = (begin: number, chunk: Uint8Array | null) => {
        this.delivered.push([begin, chunk]);
    };
    requestDataRange = (begin: number, end: number) => {
        throw new Error(`Unhandled range ${begin}-${end}`);
    };
    abort = () => undefined;
}

const settle = async () => {
    for (let turn = 0; turn < 20; turn++) await Promise.resolve();
};
const open = (
    options: {
        url?: string;
        renewAssetUrl?: () => Promise<string>;
        onError?: () => void;
        signal?: AbortSignal;
    } = {},
) =>
    openReaderPdfRange({
        url: options.url ?? '/asset?cap=1',
        renewAssetUrl: options.renewAssetUrl,
        chunkSize: 512,
        loadTransport: async () => FakeTransport,
        onError: options.onError ?? jest.fn(),
        signal: options.signal ?? new AbortController().signal,
    });
const transportOf = (source: Awaited<ReturnType<typeof open>>) => {
    if (!('range' in source)) throw new Error('Expected a range transport');
    return source.range;
};

beforeEach(() => {
    calls.length = 0;
    valid = new Set(['/asset?cap=1']);
    answer = 'range';
    gate = null;
    failing = null;
    FakeTransport.created = 0;
    Object.defineProperty(globalThis, 'fetch', { configurable: true, value: jest.fn(serve) });
});
afterEach(() => {
    jest.useRealTimers();
    if (fetchDescriptor) Object.defineProperty(globalThis, 'fetch', fetchDescriptor);
    else Reflect.deleteProperty(globalThis, 'fetch');
});

test('the first range gives the length; later ranges are fetched with credentials and a Range header', async () => {
    const transport = transportOf(await open());
    expect(calls).toEqual([{ url: '/asset?cap=1', range: 'bytes=0-511', credentials: 'include' }]);
    expect(transport.length).toBe(file.length);
    expect(transport.initialData).toEqual(file.slice(0, 512));

    transport.requestDataRange(1024, 1536);
    transport.requestDataRange(1536, 2000);
    await settle();
    expect(calls.slice(1).map((call) => call.range)).toEqual([
        'bytes=1024-1535',
        'bytes=1536-1999',
    ]);
    expect(transport.delivered).toEqual([
        [1024, file.slice(1024, 1536)],
        [1536, file.slice(1536, 2000)],
    ]);
});

test('an expired link is renewed and the range retried once, without an error', async () => {
    const renew = jest.fn(async () => '/asset?cap=2');
    const onError = jest.fn();
    const transport = transportOf(await open({ renewAssetUrl: renew, onError }));
    valid = new Set(['/asset?cap=2']);

    transport.requestDataRange(512, 1024);
    await settle();
    expect(calls.slice(1).map((call) => call.url)).toEqual(['/asset?cap=1', '/asset?cap=2']);
    expect(renew).toHaveBeenCalledTimes(1);
    expect(transport.delivered).toEqual([[512, file.slice(512, 1024)]]);
    expect(onError).not.toHaveBeenCalled();

    // Later ranges use the renewed link directly.
    transport.requestDataRange(1024, 1536);
    await settle();
    expect(calls.at(-1)?.url).toBe('/asset?cap=2');
    expect(renew).toHaveBeenCalledTimes(1);
});

test('ranges that fail together share one renewal, and a late failure reuses its link', async () => {
    let finishRenewal!: (url: string) => void;
    const renew = jest.fn(
        () =>
            new Promise<string>((resolve) => {
                finishRenewal = resolve;
            }),
    );
    const transport = transportOf(await open({ renewAssetUrl: renew }));
    valid = new Set(['/asset?cap=2']);
    const held: Array<() => void> = [];
    gate = () =>
        new Promise<void>((release) => {
            held.push(release);
        });

    transport.requestDataRange(512, 1024);
    transport.requestDataRange(1024, 1536);
    transport.requestDataRange(1536, 2000);
    await settle();
    // Two expired answers arrive while the renewal is pending.
    held.shift()?.();
    held.shift()?.();
    await settle();
    expect(renew).toHaveBeenCalledTimes(1);
    gate = null;
    finishRenewal('/asset?cap=2');
    await settle();
    // The third range, sent with the old link, fails after the renewal finished.
    held.shift()?.();
    await settle();

    expect(renew).toHaveBeenCalledTimes(1);
    expect(transport.delivered.map(([begin]) => begin).sort((a, b) => a - b)).toEqual([
        512, 1024, 1536,
    ]);
    expect(calls.filter((call) => call.url === '/asset?cap=2')).toHaveLength(3);
});

test('a range that still fails after renewal reports one error', async () => {
    const onError = jest.fn();
    const renew = jest.fn(async () => '/asset?cap=3');
    const transport = transportOf(await open({ renewAssetUrl: renew, onError }));
    valid = new Set();

    transport.requestDataRange(512, 1024);
    transport.requestDataRange(1024, 1536);
    await settle();
    expect(renew).toHaveBeenCalledTimes(1);
    expect(calls.filter((call) => call.url === '/asset?cap=3')).toHaveLength(2);
    expect(transport.delivered).toEqual([]);
    expect(onError).toHaveBeenCalledTimes(1);
});

test('a failed renewal fails the range', async () => {
    const onError = jest.fn();
    const transport = transportOf(
        await open({ renewAssetUrl: () => Promise.reject(new Error('gone')), onError }),
    );
    valid = new Set();
    transport.requestDataRange(512, 1024);
    await settle();
    expect(onError).toHaveBeenCalledTimes(1);
});

const FAILURES: Failure[] = ['network', 503, 'mid-read', 'short'];

test.each(FAILURES)('a range that fails (%s) is tried once more after a second', async (kind) => {
    const onError = jest.fn();
    const transport = transportOf(await open({ onError }));
    jest.useFakeTimers();
    failing = { kind, times: 1 };
    transport.requestDataRange(512, 1024);
    await settle();
    await jest.advanceTimersByTimeAsync(999);
    expect(calls).toHaveLength(2);
    await jest.advanceTimersByTimeAsync(1);
    await settle();
    expect(calls.slice(1).map((call) => call.range)).toEqual(['bytes=512-1023', 'bytes=512-1023']);
    expect(transport.delivered).toEqual([[512, file.slice(512, 1024)]]);
    expect(onError).not.toHaveBeenCalled();
});

test.each(FAILURES)('a range that fails (%s) twice reports one error', async (kind) => {
    const onError = jest.fn();
    const renew = jest.fn(async () => '/asset?cap=2');
    const transport = transportOf(await open({ renewAssetUrl: renew, onError }));
    jest.useFakeTimers();
    failing = { kind, times: 2 };
    transport.requestDataRange(512, 1024);
    await jest.advanceTimersByTimeAsync(1000);
    await settle();
    expect(calls).toHaveLength(3);
    expect(transport.delivered).toEqual([]);
    expect(onError).toHaveBeenCalledTimes(1);
    // None of these is an expired link.
    expect(renew).not.toHaveBeenCalled();
});

test.each(FAILURES)('the first range that fails (%s) is tried once more', async (kind) => {
    jest.useFakeTimers();
    failing = { kind, times: 1 };
    const opening = open();
    await settle();
    await jest.advanceTimersByTimeAsync(1000);
    const transport = transportOf(await opening);
    expect(calls.map((call) => call.range)).toEqual(['bytes=0-511', 'bytes=0-511']);
    expect(transport.length).toBe(file.length);
    expect(transport.initialData).toEqual(file.slice(0, 512));
});

test.each(FAILURES)('the first range that fails (%s) twice rejects', async (kind) => {
    jest.useFakeTimers();
    failing = { kind, times: 2 };
    const outcome = open().then(
        () => null,
        (error: unknown) => error,
    );
    await settle();
    await jest.advanceTimersByTimeAsync(1000);
    const error = await outcome;
    expect(calls).toHaveLength(2);
    expect(error).toBeInstanceOf(
        kind === 'network' || kind === 'mid-read' ? TypeError : ReaderRangeError,
    );
    expect(FakeTransport.created).toBe(0);
});

test('no renewal starts once the transport is aborted', async () => {
    const onError = jest.fn();
    const renew = jest.fn(async () => '/asset?cap=2');
    const transport = transportOf(await open({ renewAssetUrl: renew, onError }));
    // The refusal arrived before teardown, as a response already in hand does.
    let refuse!: () => void;
    const refused = new Promise<void>((resolve) => {
        refuse = resolve;
    });
    Object.defineProperty(globalThis, 'fetch', {
        configurable: true,
        value: jest.fn(async () => {
            await refused;
            return response(403, new Uint8Array());
        }),
    });
    transport.requestDataRange(512, 1024);
    await settle();
    transport.abort();
    refuse();
    await settle();
    expect(renew).not.toHaveBeenCalled();
    expect(onError).not.toHaveBeenCalled();
});

test('a renewal that gives back the link that failed reports the failure, and other ranges do not renew', async () => {
    const onError = jest.fn();
    const renew = jest.fn(async () => '/asset?cap=1');
    const transport = transportOf(await open({ renewAssetUrl: renew, onError }));
    valid = new Set();
    const held: Array<() => void> = [];
    gate = () =>
        new Promise<void>((release) => {
            held.push(release);
        });

    transport.requestDataRange(512, 1024);
    transport.requestDataRange(1024, 1536);
    await settle();
    held.shift()?.();
    await settle();
    expect(renew).toHaveBeenCalledTimes(1);
    expect(onError).toHaveBeenCalledTimes(1);
    // The second range's refusal arrives after that renewal finished.
    gate = null;
    held.shift()?.();
    await settle();
    transport.requestDataRange(1536, 2000);
    await settle();

    expect(renew).toHaveBeenCalledTimes(1);
    expect(calls.slice(1).map((call) => call.url)).toEqual([
        '/asset?cap=1',
        '/asset?cap=1',
        '/asset?cap=1',
    ]);
    expect(transport.delivered).toEqual([]);
    expect(onError).toHaveBeenCalledTimes(1);
});

test('a range past the end of the file is clamped to its length', async () => {
    const onError = jest.fn();
    const transport = transportOf(await open({ onError }));
    transport.requestDataRange(1536, 4096);
    await settle();
    expect(calls.at(-1)?.range).toBe('bytes=1536-1999');
    // A whole-file answer is cut to the clamped range too.
    answer = 'whole';
    transport.requestDataRange(1024, 4096);
    await settle();
    expect(transport.delivered).toEqual([
        [1536, file.slice(1536, 2000)],
        [1024, file.slice(1024, 2000)],
    ]);
    expect(onError).not.toHaveBeenCalled();
});

test('the first range renews an expired link too', async () => {
    valid = new Set(['/asset?cap=2']);
    const transport = transportOf(await open({ renewAssetUrl: async () => '/asset?cap=2' }));
    expect(transport.initialData).toEqual(file.slice(0, 512));
    expect(calls.map((call) => call.url)).toEqual(['/asset?cap=1', '/asset?cap=2']);
});

test('a whole-file answer (an encrypted file) loads as data, with no transport', async () => {
    answer = 'whole';
    const source = await open();
    expect('data' in source && new Uint8Array(source.data)).toEqual(file);
    expect(FakeTransport.created).toBe(0);
});

test('a file inside the first range loads as data', async () => {
    const small = file.slice(0, 300);
    Object.defineProperty(globalThis, 'fetch', {
        configurable: true,
        value: jest.fn(async () => response(206, small, 'bytes 0-299/300')),
    });
    const source = await open();
    expect('data' in source && new Uint8Array(source.data)).toEqual(small);
    expect(FakeTransport.created).toBe(0);
});

test('a refused first range rejects at once, and a misplaced range is an error after its retry', async () => {
    answer = 'missing';
    await expect(open()).rejects.toEqual(new ReaderRangeError(404));
    expect(calls).toHaveLength(1);

    answer = 'range';
    const onError = jest.fn();
    const transport = transportOf(await open({ onError }));
    jest.useFakeTimers();
    answer = 'shifted';
    transport.requestDataRange(512, 1024);
    await settle();
    await jest.advanceTimersByTimeAsync(1000);
    await settle();
    expect(calls.slice(2).map((call) => call.range)).toEqual(['bytes=512-1023', 'bytes=512-1023']);
    expect(transport.delivered).toEqual([]);
    expect(onError).toHaveBeenCalledTimes(1);
});

test.each(['pdf.js', 'reader'] as const)(
    'after %s teardown no range is delivered and no error reported',
    async (owner) => {
        const onError = jest.fn();
        const controller = new AbortController();
        const transport = transportOf(await open({ onError, signal: controller.signal }));
        const held: Array<() => void> = [];
        gate = () =>
            new Promise<void>((release) => {
                held.push(release);
            });
        transport.requestDataRange(512, 1024);
        await settle();
        if (owner === 'pdf.js') transport.abort();
        else controller.abort();
        held.shift()?.();
        await settle();
        expect(transport.delivered).toEqual([]);
        expect(onError).not.toHaveBeenCalled();
    },
);
