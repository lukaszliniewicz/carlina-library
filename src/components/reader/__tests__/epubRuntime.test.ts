import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { Contents } from 'epubjs';
import { createBook, readEpubContents } from '../epubRuntime';

let mockBook: unknown;
const mockOptions = jest.fn<(...args: unknown[]) => void>();
jest.mock('epubjs', () => ({
    __esModule: true,
    Contents: jest.requireActual<typeof import('epubjs')>('epubjs').Contents,
    default: (...args: unknown[]) => {
        mockOptions(...args);
        return mockBook;
    },
}));

class RequestFixture {
    static instances: RequestFixture[] = [];
    status = 200;
    response: unknown = new ArrayBuffer(8);
    responseType = '';
    withCredentials = false;
    timeout = 0;
    onload: (() => void) | null = null;
    onerror: (() => void) | null = null;
    ontimeout: (() => void) | null = null;
    onprogress:
        ((event: { loaded: number; total: number; lengthComputable: boolean }) => void) | null =
        null;
    open = jest.fn();
    send = jest.fn();
    abort = jest.fn();
    constructor() {
        RequestFixture.instances.push(this);
    }
}

const onlyRequest = () => {
    const request = RequestFixture.instances[0];
    if (!request || RequestFixture.instances.length !== 1)
        throw new Error('Expected one owned archive request');
    return request;
};

const descriptors = {
    request: Object.getOwnPropertyDescriptor(globalThis, 'XMLHttpRequest'),
    create: Object.getOwnPropertyDescriptor(URL, 'createObjectURL'),
    revoke: Object.getOwnPropertyDescriptor(URL, 'revokeObjectURL'),
};
const createUrl = jest.fn<() => string>();
const revokeUrl = jest.fn<(url: string) => void>();
const live = new Set<ReturnType<typeof createBook>>();
const deferred = <T>() => {
    let resolve!: (value: T) => void;
    let reject!: (error: unknown) => void;
    const promise = new Promise<T>((yes, no) => {
        resolve = yes;
        reject = no;
    });
    return { promise, resolve, reject };
};
const invoke = (callback: unknown, receiver: unknown, ...args: unknown[]): unknown => {
    if (typeof callback !== 'function') throw new Error('Missing actual SDK callback');
    return Reflect.apply(callback, receiver, args);
};
const start = () => {
    const book = createBook('/fixture.epub', jest.fn());
    live.add(book);
    return book;
};
const dispose = (book: ReturnType<typeof createBook>) => {
    book.destroy();
    live.delete(book);
};
const fixture = () => {
    const nativeLoad = jest
        .fn<() => Promise<Element>>()
        .mockResolvedValue(document.createElement('main'));
    const section = { url: '/chapter.xhtml', load: nativeLoad, unload: jest.fn() };
    const register = jest.fn<(callback: unknown) => void>();
    const opening = { reject: jest.fn<(error: unknown) => void>() };
    const nativeDestroy = jest.fn();
    const archive = {
        getText: jest
            .fn<(path: string) => Promise<string>>()
            .mockResolvedValue('p{background:url(used.svg)} @import "style.css";'),
        createUrl: jest
            .fn<(path: string, options: { base64: boolean }) => Promise<string>>()
            .mockResolvedValue('blob:fixture/image'),
    };
    const book = {
        opening,
        archive,
        packaging: {
            manifest: {
                chapter: { href: 'chapter.xhtml', type: 'application/xhtml+xml' },
                style: { href: 'style.css', type: 'text/css' },
                used: { href: 'used.svg', type: 'image/svg+xml' },
                unused: { href: 'unused.svg', type: 'image/svg+xml' },
            },
        },
        resolve: (href: string) => '/' + href.replace(/^\//, ''),
        spine: {
            hooks: { content: { register } },
            each: (callback: (value: typeof section) => void) => callback(section),
        },
        replacements: async () => undefined,
        open: jest
            .fn<(buffer: ArrayBuffer, kind: string) => Promise<object>>()
            .mockResolvedValue({}),
        destroy: nativeDestroy,
    };
    mockBook = book;
    const contentHook = () => {
        const call = register.mock.calls[0];
        if (!call) throw new Error('Expected the registered chapter resource hook');
        return call[0];
    };
    return { book, opening, section, nativeLoad, nativeDestroy, archive, contentHook };
};
const install = async (book: ReturnType<typeof createBook>) => {
    await invoke(Reflect.get(book, 'replacements'), book);
};

test('contents admission preserves native prototype identities and rejects a scalar or lookalike', () => {
    const first: unknown = Object.create(Contents.prototype, { document: { value: document } });
    const second: unknown = Object.create(Contents.prototype);
    const input = [first, null, { document }, second];
    const admitted = readEpubContents(input);
    expect(admitted).toEqual([first, second]);
    expect(admitted[0]).toBe(first);
    expect(admitted[1]).toBe(second);
    expect(input).toEqual([first, null, { document }, second]);
    expect(readEpubContents(first)).toEqual([]);
    expect(readEpubContents(undefined)).toEqual([]);
});

beforeEach(() => {
    RequestFixture.instances = [];
    mockOptions.mockClear();
    createUrl.mockReset().mockReturnValue('blob:fixture/style');
    revokeUrl.mockReset();
    Object.defineProperty(globalThis, 'XMLHttpRequest', {
        configurable: true,
        value: RequestFixture,
    });
    Object.defineProperty(URL, 'createObjectURL', { configurable: true, value: createUrl });
    Object.defineProperty(URL, 'revokeObjectURL', { configurable: true, value: revokeUrl });
});
afterEach(() => {
    for (const book of live) dispose(book);
    for (const [target, key, descriptor] of [
        [globalThis, 'XMLHttpRequest', descriptors.request],
        [URL, 'createObjectURL', descriptors.create],
        [URL, 'revokeObjectURL', descriptors.revoke],
    ] as const) {
        if (descriptor) Object.defineProperty(target, key, descriptor);
        else Reflect.deleteProperty(target, key);
    }
});

test('options-only construction retains credentialed byte progress and exact binary opening', () => {
    const sdk = fixture();
    const progress = jest.fn();
    const book = createBook('/fixture.epub', progress);
    live.add(book);
    const request = onlyRequest();
    const response = new ArrayBuffer(8);
    request.response = response;
    expect(mockOptions).toHaveBeenCalledWith({ openAs: 'epub' });
    expect(request.open).toHaveBeenCalledWith('GET', '/fixture.epub');
    expect(request.responseType).toBe('arraybuffer');
    expect(request.withCredentials).toBe(true);
    expect(request.timeout).toBe(120000);
    request.onprogress?.({ loaded: 4, total: 8, lengthComputable: true });
    expect(progress).toHaveBeenLastCalledWith(4, 8);
    request.onprogress?.({ loaded: 5, total: 8, lengthComputable: false });
    expect(progress).toHaveBeenLastCalledWith(5, 0);
    request.onload?.();
    expect(sdk.book.open).toHaveBeenCalledWith(response, 'binary');
});

test('only manifest resources of prepared chapters inflate; CSS cycles and repeat preparation remain finite', async () => {
    const sdk = fixture();
    const book = start();
    await install(book);
    const doc = document.implementation.createHTMLDocument();
    doc.head.innerHTML = '<link rel="stylesheet" href="style.css">';
    doc.body.innerHTML =
        '<img src="used.svg"><p style="background:url(used.svg)">Text</p><a href="#local">Link</a><img src="https://outside.invalid/image.svg">';
    const hook = sdk.contentHook();
    await invoke(hook, undefined, doc, sdk.section);
    await invoke(hook, undefined, doc, sdk.section);
    expect(sdk.archive.getText).toHaveBeenCalledTimes(1);
    expect(sdk.archive.getText).toHaveBeenCalledWith('/style.css');
    expect(sdk.archive.createUrl).toHaveBeenCalledTimes(1);
    expect(sdk.archive.createUrl).toHaveBeenCalledWith('/used.svg', { base64: false });
    expect(doc.querySelector('link')?.getAttribute('href')).toBe('blob:fixture/style');
    expect(doc.querySelector('img')?.getAttribute('src')).toBe('blob:fixture/image');
    expect(doc.querySelector('p')?.getAttribute('style')).toContain('blob:fixture/image');
    expect(doc.querySelector('a')?.getAttribute('href')).toBe('#local');
    // A remote image is dropped rather than loaded (LIB-R-180).
    expect(doc.querySelector('img[src^="https:"]')).toBeNull();
    dispose(book);
    expect(revokeUrl).toHaveBeenCalledWith('blob:fixture/style');
    expect(revokeUrl).toHaveBeenCalledWith('blob:fixture/image');
    expect(sdk.nativeDestroy).toHaveBeenCalledTimes(1);
    expect(onlyRequest().abort).toHaveBeenCalledTimes(1);
});

test('remote resources are dropped so a book cannot load third-party content', async () => {
    const sdk = fixture();
    const book = start();
    await install(book);
    const doc = document.implementation.createHTMLDocument();
    doc.head.innerHTML =
        '<link rel="stylesheet" href="https://tracker.invalid/style.css"><style>@import "https://tracker.invalid/more.css"; p{background:url(https://tracker.invalid/bg.png)} q{background:url(used.svg)}</style>';
    doc.body.innerHTML =
        '<img src="https://tracker.invalid/pixel.png"><img srcset="https://tracker.invalid/a.png 1x, used.svg 2x"><p style="background:url(//tracker.invalid/inline.png)">Text</p><svg><use xlink:href="https://tracker.invalid/sprite.svg#icon"></use></svg><img src="data:image/png;base64,AAAA">';
    await invoke(sdk.contentHook(), undefined, doc, sdk.section);
    expect(doc.documentElement.outerHTML).not.toContain('tracker.invalid');
    expect(doc.querySelector('link')?.hasAttribute('href')).toBe(false);
    expect(doc.querySelector('img')?.hasAttribute('src')).toBe(false);
    expect(doc.querySelector('img[srcset]')?.getAttribute('srcset')).toBe('blob:fixture/image 2x');
    expect(doc.querySelector('p')?.getAttribute('style')).toBe('background:none');
    expect(doc.querySelector('use')?.hasAttribute('xlink:href')).toBe(false);
    expect(doc.querySelector('img[src^="data:"]')?.getAttribute('src')).toBe(
        'data:image/png;base64,AAAA',
    );
    expect(doc.querySelector('style')?.textContent).toBe(
        ' p{background:none} q{background:url("blob:fixture/image")}',
    );
    // Only the book's own resource was prepared.
    expect(sdk.archive.createUrl).toHaveBeenCalledTimes(1);
    expect(sdk.archive.createUrl).toHaveBeenCalledWith('/used.svg', { base64: false });
    dispose(book);
});

test('a chapter can neither refresh itself elsewhere nor keep a remote resource', async () => {
    const sdk = fixture();
    const book = start();
    await install(book);
    const doc = document.implementation.createHTMLDocument();
    doc.head.innerHTML =
        '<meta http-equiv="Refresh" content="0; url=https://tracker.invalid/"><meta name="viewport" content="width=device-width">' +
        '<link rel="icon" href="https://tracker.invalid/favicon.ico"><link rel="preload" as="image" href="used.svg"><link rel="prefetch" href="//tracker.invalid/page.html">';
    doc.body.innerHTML =
        '<img src="http:\\tracker.invalid\\pixel.png"><img src=" //tracker.invalid/padded.png"><img src="https:\\\\tracker.invalid/x.png">';
    await invoke(sdk.contentHook(), undefined, doc, sdk.section);
    expect(doc.querySelector('meta[http-equiv="refresh"]')).toBeNull();
    expect(doc.querySelector('meta[name="viewport"]')).not.toBeNull();
    const links = [...doc.querySelectorAll('link')];
    expect(links[0]?.hasAttribute('href')).toBe(false);
    expect(links[1]?.getAttribute('href')).toBe('blob:fixture/image');
    expect(links[2]?.hasAttribute('href')).toBe(false);
    expect([...doc.querySelectorAll('img')].map((img) => img.hasAttribute('src'))).toEqual([
        false,
        false,
        false,
    ]);
    dispose(book);
});

test('a source set is filtered candidate by candidate', async () => {
    const sdk = fixture();
    const book = start();
    await install(book);
    const doc = document.implementation.createHTMLDocument();
    doc.body.innerHTML =
        '<img srcset="data:image/png;base64,AAAA 1x, https://tracker.invalid/a.png 2x, used.svg 3x">' +
        '<link rel="preload" as="image" imagesrcset="//tracker.invalid/b.png 1x, data:image/gif;base64,R0lGOD 2x">';
    await invoke(sdk.contentHook(), undefined, doc, sdk.section);
    // The data URL keeps its own comma; only the remote candidate goes.
    expect(doc.querySelector('img')?.getAttribute('srcset')).toBe(
        'data:image/png;base64,AAAA 1x, blob:fixture/image 3x',
    );
    expect(doc.querySelector('link')?.getAttribute('imagesrcset')).toBe(
        'data:image/gif;base64,R0lGOD 2x',
    );
    dispose(book);
});

test('a chapter document admits only local resources through its policy', async () => {
    const sdk = fixture();
    const book = start();
    await install(book);
    const doc = document.implementation.createHTMLDocument();
    await invoke(sdk.contentHook(), undefined, doc, sdk.section);
    const policy = doc.head.querySelector('meta[http-equiv="Content-Security-Policy"]');
    expect(policy?.getAttribute('content')).toBe(
        "default-src 'self' blob: data:; img-src 'self' blob: data:; media-src 'self' blob: data:; font-src 'self' blob: data:; style-src 'self' blob: data: 'unsafe-inline'; connect-src 'self' blob: data:",
    );
    // The book's own blob images, fonts and stylesheets stay allowed.
    expect(policy?.getAttribute('content')).toContain("font-src 'self' blob: data:");
    expect(policy?.getAttribute('content')).toContain(
        "style-src 'self' blob: data: 'unsafe-inline'",
    );
    await invoke(sdk.contentHook(), undefined, doc, sdk.section);
    expect(doc.head.querySelectorAll('meta[http-equiv="Content-Security-Policy"]')).toHaveLength(1);
    dispose(book);
});

test('CSS captures keep their original offsets and source-set empty candidates stay empty', async () => {
    const sdk = fixture();
    const book = start();
    await install(book);
    const doc = document.implementation.createHTMLDocument();
    doc.head.innerHTML =
        '<style>p{background:url(used.svg#one)} span{background:url("used.svg#two")} @import "style.css";</style>';
    doc.body.innerHTML = '<img srcset="used.svg 1x, used.svg#detail 2x, ">';
    await invoke(sdk.contentHook(), undefined, doc, sdk.section);
    expect(doc.querySelector('style')?.textContent).toBe(
        'p{background:url("blob:fixture/image#one")} span{background:url("blob:fixture/image#two")} @import "blob:fixture/style";',
    );
    expect(doc.querySelector('img')?.getAttribute('srcset')).toBe(
        'blob:fixture/image 1x, blob:fixture/image#detail 2x',
    );
    expect(sdk.archive.createUrl).toHaveBeenCalledTimes(1);
    expect(sdk.archive.createUrl).toHaveBeenCalledWith('/used.svg', { base64: false });
    expect(sdk.archive.getText).toHaveBeenCalledTimes(1);
    dispose(book);
});

test('concurrent section loads retain the original pending resource hooks, then permit another load', async () => {
    const sdk = fixture();
    const pending = deferred<Element>();
    sdk.nativeLoad.mockReturnValueOnce(pending.promise);
    const book = start();
    await install(book);
    const first = sdk.section.load();
    const second = sdk.section.load();
    expect(first).toBe(second);
    expect(sdk.nativeLoad).toHaveBeenCalledTimes(1);
    const contents = document.createElement('main');
    pending.resolve(contents);
    await expect(first).resolves.toBe(contents);
    await sdk.section.load();
    expect(sdk.nativeLoad).toHaveBeenCalledTimes(2);
});

test('failed section load unloads once and the next call retries its own load', async () => {
    const sdk = fixture();
    sdk.nativeLoad.mockRejectedValueOnce(new Error('section failed'));
    const book = start();
    await install(book);
    await expect(sdk.section.load()).rejects.toThrow('section failed');
    expect(sdk.section.unload).toHaveBeenCalledTimes(1);
    await sdk.section.load();
    expect(sdk.nativeLoad).toHaveBeenCalledTimes(2);
});

test('an unwritable section hook rejects the opening instead of leaving SDK initialization pending', async () => {
    const sdk = fixture();
    Object.defineProperty(sdk.section, 'load', { value: sdk.section.load, writable: false });
    const book = start();
    await expect(install(book)).rejects.toThrow('reader_section_load_unavailable');
    expect(sdk.opening.reject).toHaveBeenCalledWith(
        expect.objectContaining({ message: 'reader_section_load_unavailable' }),
    );
    expect(sdk.opening.reject.mock.contexts[0]).toBe(sdk.opening);
});

test('a resource completing after disposal is revoked and cannot be installed', async () => {
    const sdk = fixture();
    const pending = deferred<string>();
    sdk.archive.createUrl.mockReturnValue(pending.promise);
    const book = start();
    await install(book);
    const doc = document.implementation.createHTMLDocument();
    doc.body.innerHTML = '<img src="used.svg">';
    const result = invoke(sdk.contentHook(), undefined, doc, sdk.section);
    dispose(book);
    pending.resolve('blob:fixture/late');
    await expect(result).rejects.toThrow('reader_disposed');
    expect(revokeUrl).toHaveBeenCalledWith('blob:fixture/late');
    expect(doc.querySelector('img')?.getAttribute('src')).toBe('used.svg');
});

test.each(['http', 'malformed', 'error', 'timeout', 'open'] as const)(
    '%s failure rejects the admitted opening with its original receiver',
    async (mode) => {
        const sdk = fixture();
        const book = start();
        const request = onlyRequest();
        if (mode === 'http') request.status = 403;
        if (mode === 'malformed') request.response = 'not an ArrayBuffer';
        if (mode === 'open') sdk.book.open.mockRejectedValueOnce(new Error('broken archive'));
        if (mode === 'error') request.onerror?.();
        else if (mode === 'timeout') request.ontimeout?.();
        else request.onload?.();
        await Promise.resolve();
        expect(sdk.opening.reject).toHaveBeenCalledTimes(1);
        expect(sdk.opening.reject.mock.contexts[0]).toBe(sdk.opening);
        expect(sdk.book.open).toHaveBeenCalledTimes(mode === 'open' ? 1 : 0);
        dispose(book);
        request.onload?.();
        request.onerror?.();
        expect(sdk.opening.reject).toHaveBeenCalledTimes(1);
    },
);

test('missing opening or unwritable private hook fails before sending an archive request', () => {
    const badOpening = fixture();
    mockBook = { ...badOpening.book, opening: null };
    expect(start).toThrow('reader_opening_unavailable');
    expect(RequestFixture.instances).toHaveLength(0);
    expect(badOpening.nativeDestroy).toHaveBeenCalledTimes(1);
    const badHook = fixture();
    Object.defineProperty(badHook.book, 'replacements', {
        value: badHook.book.replacements,
        writable: false,
    });
    expect(start).toThrow('reader_resource_hook_unavailable');
    expect(onlyRequest().send).not.toHaveBeenCalled();
    expect(badHook.nativeDestroy).toHaveBeenCalledTimes(1);
});

test('a stored book opens without an archive request; a downloaded one is kept', async () => {
    const stored = new ArrayBuffer(16);
    const cached = fixture();
    const progress = jest.fn();
    const keep = jest.fn<(bytes: ArrayBuffer) => void>();
    const reader = createBook('/fixture.epub', progress, { read: async () => stored, store: keep });
    live.add(reader);
    await Promise.resolve();
    await Promise.resolve();
    expect(onlyRequest().send).not.toHaveBeenCalled();
    expect(cached.book.open).toHaveBeenCalledWith(stored, 'binary');
    expect(progress).toHaveBeenLastCalledWith(16, 16);
    expect(keep).not.toHaveBeenCalled();
    dispose(reader);

    RequestFixture.instances = [];
    const downloaded = fixture();
    const book = createBook('/fixture.epub', jest.fn(), {
        read: () => Promise.reject(new Error('unavailable')),
        store: keep,
    });
    live.add(book);
    await Promise.resolve();
    await Promise.resolve();
    const request = onlyRequest();
    expect(request.send).toHaveBeenCalledTimes(1);
    const response = new ArrayBuffer(8);
    request.response = response;
    request.onload?.();
    expect(keep).not.toHaveBeenCalled();
    await Promise.resolve();
    await Promise.resolve();
    expect(keep).toHaveBeenCalledWith(response);
    expect(downloaded.book.open).toHaveBeenCalledWith(response, 'binary');
});

test('a book in another format is opened as an EPUB, and kept as it came', async () => {
    const sdk = fixture();
    const keep = jest.fn<(bytes: ArrayBuffer) => void>();
    const epub = new ArrayBuffer(32);
    const toEpub = jest.fn<(file: ArrayBuffer) => Promise<ArrayBuffer>>(async () => epub);
    const cache = { read: () => Promise.reject(new Error('unavailable')), store: keep };
    live.add(createBook('/fixture.mobi', jest.fn(), cache, toEpub));
    const flush = async () => {
        for (let i = 0; i < 8; i++) await Promise.resolve();
    };
    await flush();
    const request = onlyRequest();
    const file = new ArrayBuffer(8);
    request.response = file;
    request.onload?.();
    await flush();
    expect(toEpub).toHaveBeenCalledWith(file);
    expect(sdk.book.open).toHaveBeenCalledWith(epub, 'binary');
    expect(keep).toHaveBeenCalledWith(file);
});

test('a protected book rejects its opening with the reason and is not kept', async () => {
    const sdk = fixture();
    const keep = jest.fn<(bytes: ArrayBuffer) => void>();
    const refusal = new Error('kindle_protected');
    const cache = { read: () => Promise.reject(new Error('unavailable')), store: keep };
    live.add(createBook('/fixture.mobi', jest.fn(), cache, () => Promise.reject(refusal)));
    const flush = async () => {
        for (let i = 0; i < 8; i++) await Promise.resolve();
    };
    await flush();
    onlyRequest().onload?.();
    await flush();
    expect(sdk.opening.reject).toHaveBeenCalledWith(refusal);
    expect(sdk.book.open).not.toHaveBeenCalled();
    expect(keep).not.toHaveBeenCalled();
});

test('a downloaded book is kept only after opening resolves', async () => {
    const sdk = fixture();
    const opening = deferred<object>();
    sdk.book.open.mockReturnValueOnce(opening.promise);
    const keep = jest.fn<(bytes: ArrayBuffer) => void>();
    const book = createBook('/fixture.epub', jest.fn(), {
        read: () => Promise.reject(new Error('unavailable')),
        store: keep,
    });
    live.add(book);
    const flush = async () => {
        for (let i = 0; i < 8; i++) await Promise.resolve();
    };
    await flush();
    const request = onlyRequest();
    const response = new ArrayBuffer(8);
    request.response = response;
    request.onload?.();
    await flush();
    expect(sdk.book.open).toHaveBeenCalledWith(response, 'binary');
    expect(keep).not.toHaveBeenCalled();
    opening.resolve({});
    await flush();
    expect(keep).toHaveBeenCalledWith(response);
});

test('a cached copy that fails to open is forgotten and fetched once from the network', async () => {
    const stored = new ArrayBuffer(16);
    const sdk = fixture();
    sdk.book.open
        .mockRejectedValueOnce(new Error('corrupt stored archive'))
        .mockResolvedValueOnce({});
    const keep = jest.fn<(bytes: ArrayBuffer) => void>();
    const forget = jest.fn(async () => undefined);
    const book = createBook('/fixture.epub', jest.fn(), {
        read: async () => stored,
        store: keep,
        forget,
    });
    live.add(book);
    const flush = async () => {
        for (let i = 0; i < 8; i++) await Promise.resolve();
    };
    await flush();
    const request = onlyRequest();
    expect(sdk.book.open).toHaveBeenCalledWith(stored, 'binary');
    expect(forget).toHaveBeenCalledTimes(1);
    expect(request.send).toHaveBeenCalledTimes(1);
    expect(sdk.opening.reject).not.toHaveBeenCalled();
    expect(keep).not.toHaveBeenCalled();

    const response = new ArrayBuffer(8);
    request.response = response;
    request.onload?.();
    await flush();
    expect(sdk.book.open).toHaveBeenLastCalledWith(response, 'binary');
    expect(keep).toHaveBeenCalledWith(response);
    expect(request.send).toHaveBeenCalledTimes(1);
});

test('a reader closed while the cache is read sends nothing and opens nothing', async () => {
    const sdk = fixture();
    let finish!: (bytes: ArrayBuffer | null) => void;
    const book = createBook('/fixture.epub', jest.fn(), {
        read: () =>
            new Promise((resolve) => {
                finish = resolve;
            }),
        store: jest.fn(),
    });
    live.add(book);
    dispose(book);
    finish(null);
    await Promise.resolve();
    await Promise.resolve();
    expect(onlyRequest().send).not.toHaveBeenCalled();
    expect(sdk.book.open).not.toHaveBeenCalled();
});
