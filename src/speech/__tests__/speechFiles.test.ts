/* @jest-environment node */
import { gzipSync } from 'node:zlib';
import { beforeEach, expect, it, jest } from '@jest/globals';
import { areKept, speechFile } from '../speechFiles';

const home = 'https://library.example/speech/';
const plain = Buffer.from('what the program reads');
const packed = gzipSync(plain);
const file = { url: `${home}pack.bin`, bytes: packed.length };
const detector = `${home}detector.bin`;

/** The browser's store, as far as it is used here. */
let kept: Map<string, Response>;
const store = {
    match: (url: string) => Promise.resolve(kept.get(url)?.clone()),
    keys: () => Promise.resolve([...kept.keys()].map((url) => ({ url }))),
    delete: (request: string | { url: string }) =>
        Promise.resolve(kept.delete(typeof request === 'string' ? request : request.url)),
    put: (url: string, response: Response) => Promise.resolve(void kept.set(url, response)),
};
const fetched = jest.fn<(url: string) => Promise<Response>>();

beforeEach(() => {
    kept = new Map();
    fetched.mockReset();
    fetched.mockImplementation(() => Promise.resolve(new Response(packed)));
    Reflect.set(globalThis, 'self', { location: { href: home } });
    Reflect.set(globalThis, 'caches', { open: () => Promise.resolve(store) });
    Reflect.set(globalThis, 'fetch', fetched);
});

it('loads a file once', async () => {
    const parts: number[] = [];
    expect(await areKept([file])).toBe(false);
    const first = await speechFile(file, [file.url, detector], (bytes) => parts.push(bytes));
    expect(Buffer.from(first)).toEqual(plain);
    expect(parts.at(-1)).toBe(packed.length);
    expect(await areKept([file])).toBe(true);
    const second = await speechFile(file, [file.url, detector], () => undefined);
    expect(Buffer.from(second)).toEqual(plain);
    expect(fetched).toHaveBeenCalledTimes(1);
});

it('lets go of what is no longer offered, also when nothing has to be loaded', async () => {
    kept.set(file.url, new Response(packed));
    kept.set(detector, new Response('kept as well'));
    kept.set(`${home}removed.bin`, new Response('of another pack'));
    await speechFile(file, [file.url, detector], () => undefined);
    expect(fetched).not.toHaveBeenCalled();
    expect([...kept.keys()]).toEqual([file.url, detector]);
});

it('loads a file again that has another size than it should', async () => {
    kept.set(file.url, new Response('half of it'));
    await speechFile(file, [file.url], () => undefined);
    expect(fetched).toHaveBeenCalledTimes(1);
    expect(await kept.get(file.url)?.clone().arrayBuffer()).toHaveProperty(
        'byteLength',
        packed.length,
    );
});

it('says when what came is not the file', async () => {
    fetched.mockResolvedValue(new Response('<html>Not here</html>', { status: 404 }));
    await expect(speechFile(file, [file.url], () => undefined)).rejects.toMatchObject({
        reason: 'unreachable',
    });
    fetched.mockResolvedValue(new Response('x'.repeat(packed.length)));
    await expect(speechFile(file, [file.url], () => undefined)).rejects.toMatchObject({
        reason: 'broken',
    });
    expect(kept.size).toBe(0);
});
