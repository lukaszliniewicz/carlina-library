// Cache Storage, Response and the storage estimate are absent from jsdom. These
// fakes keep only what the book cache uses; localStorage is jsdom's own.
const pathOf = (url: string) => new URL(url, 'https://library.test').pathname;

export class FakeResponse {
    constructor(private readonly body: ArrayBuffer | Uint8Array<ArrayBuffer>) {}
    async arrayBuffer() {
        return this.body instanceof ArrayBuffer ? this.body.slice(0) : this.body.slice().buffer;
    }
}

export class FakeCache {
    entries = new Map<string, ArrayBuffer>();
    async match(url: string) {
        const body = this.entries.get(pathOf(url));
        return body ? new FakeResponse(body) : undefined;
    }
    async put(url: string, response: FakeResponse) {
        this.entries.set(pathOf(url), await response.arrayBuffer());
    }
    async delete(request: string | { url: string }) {
        return this.entries.delete(pathOf(typeof request === 'string' ? request : request.url));
    }
    async keys() {
        return [...this.entries.keys()].map((path) => ({ url: `https://library.test${path}` }));
    }
}

export class FakeCacheStorage {
    stores = new Map<string, FakeCache>();
    failing = false;
    async open(name: string) {
        if (this.failing) throw new Error('SecurityError');
        const store = this.stores.get(name) ?? new FakeCache();
        this.stores.set(name, store);
        return store;
    }
    async keys() {
        return [...this.stores.keys()];
    }
    async delete(name: string) {
        return this.stores.delete(name);
    }
}

export const bookCacheRoom = { quota: 10 * 1024 ** 3, usage: 0 };

/** Install the fakes and a signed-in member; returns the cleanup. */
export const installBookCacheFakes = (userId = 17) => {
    const storage = new FakeCacheStorage();
    bookCacheRoom.quota = 10 * 1024 ** 3;
    bookCacheRoom.usage = 0;
    Object.defineProperty(globalThis, 'caches', { configurable: true, value: storage });
    Object.defineProperty(globalThis, 'Response', { configurable: true, value: FakeResponse });
    Object.defineProperty(navigator, 'storage', {
        configurable: true,
        value: { estimate: async () => ({ ...bookCacheRoom }) },
    });
    localStorage.clear();
    signInBookCache(userId);
    return {
        storage,
        restore: () => {
            Reflect.deleteProperty(globalThis, 'caches');
            Reflect.deleteProperty(globalThis, 'Response');
            Reflect.deleteProperty(navigator, 'storage');
            Reflect.deleteProperty(window, 'freeLibrarySettings');
            localStorage.clear();
        },
    };
};

export const signInBookCache = (userId: number) =>
    Reflect.set(window, 'freeLibrarySettings', { is_logged_in: userId > 0, user_id: userId });
