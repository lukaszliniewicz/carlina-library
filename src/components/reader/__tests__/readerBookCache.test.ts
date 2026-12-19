import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import {
    BOOK_CACHE_ENTRY_MAX_BYTES,
    forgetCachedVersion,
    hasCachedBook,
    readCachedBook,
    storeCachedBook,
    wholeBookCache,
} from '../readerBookCache';
import {
    BOOK_CACHE_INDEX_PREFIX,
    BOOK_CACHE_NAME_PREFIX,
    BOOK_CACHE_OWNER_KEY,
    BOOK_CACHE_TTL_MS,
    bookCacheIndexKey,
    bookCacheName,
    readBookCachePrincipal,
    reconcileBookCacheOwner,
    sweepBookCaches,
} from '../readerBookCacheScope';
import { installBookCacheSignOutCleanup, scheduleBookCacheSweep } from '../readerBookCacheSweep';

import {
    bookCacheRoom,
    FakeResponse,
    installBookCacheFakes,
    signInBookCache as signIn,
    type FakeCacheStorage,
} from '../__fixtures__/readerBookCacheFakes';

let storage: FakeCacheStorage;
let restore: () => void;
const key = { versionId: 8, contentKey: 'a'.repeat(32) };
const book = (size = 1024, fill = 7) => new Uint8Array(size).fill(fill);
const entryPaths = (principal = '17') => [
    ...(storage.stores.get(bookCacheName(principal))?.entries.keys() ?? []),
];
const index = (principal = '17'): Record<string, { size: number; used: number }> => {
    const raw = localStorage.getItem(bookCacheIndexKey(principal));
    const parsed: unknown = raw ? JSON.parse(raw) : null;
    return parsed && typeof parsed === 'object' && 'entries' in parsed
        ? Object(parsed.entries)
        : {};
};

beforeEach(() => {
    ({ storage, restore } = installBookCacheFakes(17));
});
afterEach(() => {
    jest.restoreAllMocks();
    restore();
    Reflect.deleteProperty(navigator, 'connection');
});

test('a stored book is keyed by version and content key, per person, and reads back', async () => {
    expect(await storeCachedBook(key, book(), { shareRead: false })).toBe(true);
    expect(entryPaths()).toEqual([`/free-library-book-cache/8/${'a'.repeat(32)}`]);
    expect(hasCachedBook(key)).toBe(true);
    expect(new Uint8Array((await readCachedBook(key)) ?? new ArrayBuffer(0))).toEqual(book());
    // Another content key is other bytes; another person has their own cache.
    expect(await readCachedBook({ versionId: 8, contentKey: 'b'.repeat(32) })).toBeNull();
    signIn(23);
    expect(hasCachedBook(key)).toBe(false);
    expect(await readCachedBook(key)).toBeNull();
});

test('a new content key for the same version replaces the older copy', async () => {
    await storeCachedBook(key, book(), { shareRead: false });
    const newer = { versionId: 8, contentKey: 'c'.repeat(32) };
    await storeCachedBook(newer, book(2048), { shareRead: false });
    expect(entryPaths()).toEqual([`/free-library-book-cache/8/${'c'.repeat(32)}`]);
    expect(Object.keys(index())).toEqual([`8/${'c'.repeat(32)}`]);
});

test('a book expires 30 days after it was stored', async () => {
    const now = Date.parse('2026-12-05T12:00:00Z');
    const clock = jest.spyOn(Date, 'now').mockReturnValue(now);
    await storeCachedBook(key, book(), { shareRead: false });
    clock.mockReturnValue(now + BOOK_CACHE_TTL_MS - 1);
    expect(await readCachedBook(key)).not.toBeNull();
    // Reading does not extend the expiry.
    clock.mockReturnValue(now + BOOK_CACHE_TTL_MS);
    expect(hasCachedBook(key)).toBe(false);
    expect(await readCachedBook(key)).toBeNull();
    expect(entryPaths()).toEqual([]);
    expect(index()).toEqual({});
});

test('the least recently read books make room under the 300 MB cap', async () => {
    const megabytes = 1024 * 1024;
    const seeded = { 1: 1, 2: 3, 3: 2 };
    const cache = await storage.open(bookCacheName('17'));
    const entries: Record<string, { size: number; stored: number; used: number }> = {};
    for (const [version, used] of Object.entries(seeded)) {
        const id = `${version}/${'d'.repeat(32)}`;
        entries[id] = { size: 100 * megabytes, stored: Date.now(), used };
        await cache.put(`/free-library-book-cache/${id}`, new FakeResponse(book(8)));
    }
    localStorage.setItem(bookCacheIndexKey('17'), JSON.stringify({ v: 1, entries }));

    expect(await storeCachedBook(key, book(), { shareRead: false })).toBe(true);
    // Version 1 was read longest ago; 200 MB plus the new book now fit.
    expect(Object.keys(index()).sort()).toEqual([
        `2/${'d'.repeat(32)}`,
        `3/${'d'.repeat(32)}`,
        `8/${'a'.repeat(32)}`,
    ]);
    expect(entryPaths().sort()).toEqual(
        Object.keys(index())
            .map((id) => `/free-library-book-cache/${id}`)
            .sort(),
    );

    // Reading a book makes it the most recent.
    jest.spyOn(Date, 'now').mockReturnValue(Date.now() + 1000);
    await readCachedBook(key);
    expect(index()[`8/${'a'.repeat(32)}`]?.used).toBeGreaterThan(3);
});

test.each([
    ['a read through a share token', { shareRead: true }, () => undefined],
    [
        'Save-Data',
        { shareRead: false },
        () =>
            Object.defineProperty(navigator, 'connection', {
                configurable: true,
                value: { saveData: true },
            }),
    ],
    [
        'too little room',
        { shareRead: false },
        () => {
            bookCacheRoom.quota = 100 * 1024 * 1024;
            bookCacheRoom.usage = 40 * 1024 * 1024;
        },
    ],
    ['no Cache API', { shareRead: false }, () => Reflect.deleteProperty(globalThis, 'caches')],
])('nothing is stored for %s', async (_label, options, arrange) => {
    arrange();
    expect(await storeCachedBook(key, book(), options)).toBe(false);
    expect(storage.stores.size).toBe(0);
});

test('a store is measured against the room its eviction frees, not the current usage', async () => {
    const megabytes = 1024 * 1024;
    const cache = await storage.open(bookCacheName('17'));
    const old = `8/${'d'.repeat(32)}`;
    await cache.put(`/free-library-book-cache/${old}`, new FakeResponse(book(8)));
    localStorage.setItem(
        bookCacheIndexKey('17'),
        JSON.stringify({
            v: 1,
            entries: { [old]: { size: 60 * megabytes, stored: Date.now(), used: 1 } },
        }),
    );
    // 20 MB is left now; evicting the old copy of this version frees 60 MB more.
    bookCacheRoom.quota = 120 * megabytes;
    bookCacheRoom.usage = 100 * megabytes;

    expect(await storeCachedBook(key, book(), { shareRead: false })).toBe(true);
    expect(Object.keys(index())).toEqual([`8/${'a'.repeat(32)}`]);
    expect(entryPaths()).toEqual([`/free-library-book-cache/8/${'a'.repeat(32)}`]);
});

test('nothing is stored above 50 MB or without a valid key', async () => {
    expect(
        await storeCachedBook(key, new ArrayBuffer(BOOK_CACHE_ENTRY_MAX_BYTES + 1), {
            shareRead: false,
        }),
    ).toBe(false);
    expect(
        await storeCachedBook({ versionId: 8, contentKey: 'not-a-key' }, book(), {
            shareRead: false,
        }),
    ).toBe(false);
    expect(storage.stores.size).toBe(0);
});

test.each(['a missing', 'an unreadable'])(
    '%s index clears the cache rather than guess',
    async (state) => {
        await storeCachedBook(key, book(), { shareRead: false });
        if (state === 'a missing') localStorage.removeItem(bookCacheIndexKey('17'));
        else localStorage.setItem(bookCacheIndexKey('17'), '{"v":1,"entries":{"8/x":1}}');
        expect(await readCachedBook(key)).toBeNull();
        await new Promise((resolve) => setTimeout(resolve, 0));
        expect(storage.stores.has(bookCacheName('17'))).toBe(false);
        expect(index()).toEqual({});
    },
);

test('bytes that do not match the index are dropped', async () => {
    await storeCachedBook(key, book(), { shareRead: false });
    const cache = await storage.open(bookCacheName('17'));
    await cache.put(`/free-library-book-cache/8/${'a'.repeat(32)}`, new FakeResponse(book(10)));
    expect(await readCachedBook(key)).toBeNull();
    expect(entryPaths()).toEqual([]);
});

test('every cache failure falls back quietly', async () => {
    await storeCachedBook(key, book(), { shareRead: false });
    storage.failing = true;
    await expect(readCachedBook(key)).resolves.toBeNull();
    await expect(storeCachedBook(key, book(), { shareRead: false })).resolves.toBe(false);
});

test('an EPUB engine reads and keeps only a book that may be kept', async () => {
    const own = wholeBookCache({ versionId: 8, contentKey: key.contentKey, storable: true });
    expect(wholeBookCache({ versionId: 8, contentKey: null, storable: true })).toBeUndefined();
    own?.store(book().buffer);
    await new Promise((resolve) => setTimeout(resolve, 0));
    expect(await own?.read()).not.toBeNull();
    await own?.forget?.();
    expect(hasCachedBook(key)).toBe(false);
    expect(await own?.read()).toBeNull();
    // Now private, or read through a share token: no read of the copy, no store.
    expect(
        wholeBookCache({ versionId: 8, contentKey: key.contentKey, storable: false }),
    ).toBeUndefined();
});

test('forgetting a version removes every copy of it, and only it', async () => {
    const other = { versionId: 9, contentKey: 'e'.repeat(32) };
    await storeCachedBook(key, book(), { shareRead: false });
    await storeCachedBook(other, book(), { shareRead: false });
    await forgetCachedVersion(8);
    expect(Object.keys(index())).toEqual([`9/${'e'.repeat(32)}`]);
    expect(entryPaths()).toEqual([`/free-library-book-cache/9/${'e'.repeat(32)}`]);
    expect(hasCachedBook(key)).toBe(false);
    expect(await readCachedBook(other)).not.toBeNull();

    storage.failing = true;
    await expect(forgetCachedVersion(9)).resolves.toBeUndefined();
    // The index forgets it first, so it is not served even when the cache fails.
    expect(index()).toEqual({});
});

test('the principal is the signed-in user, or public', () => {
    expect(readBookCachePrincipal(17)).toBe('17');
    expect(readBookCachePrincipal(0)).toBe('public');
    expect(readBookCachePrincipal('17')).toBe('public');
    signIn(23);
    expect(readBookCachePrincipal()).toBe('23');
});

test('a Library load removes every other principal’s books and keeps its own', async () => {
    for (const principal of ['17', '23', 'public']) {
        await storage.open(bookCacheName(principal));
        localStorage.setItem(bookCacheIndexKey(principal), '{"v":1,"entries":{}}');
    }
    await storage.open('another-application');
    localStorage.setItem('another-application', 'kept');

    await sweepBookCaches('23');
    expect((await storage.keys()).sort()).toEqual(['another-application', bookCacheName('23')]);
    expect(localStorage.getItem(bookCacheIndexKey('23'))).not.toBeNull();
    expect(localStorage.getItem(bookCacheIndexKey('17'))).toBeNull();
    expect(localStorage.getItem(bookCacheIndexKey('public'))).toBeNull();
    expect(localStorage.getItem('another-application')).toBe('kept');

    // Signed out: the member's books go too.
    await sweepBookCaches(readBookCachePrincipal(0));
    expect(await storage.keys()).toEqual(['another-application']);
});

test('the sweep survives a browser without the Cache API', async () => {
    Reflect.deleteProperty(globalThis, 'caches');
    localStorage.setItem(bookCacheIndexKey('17'), '{"v":1,"entries":{}}');
    await expect(sweepBookCaches('public')).resolves.toBeUndefined();
    expect(localStorage.getItem(bookCacheIndexKey('17'))).toBeNull();
});

test('the current principal’s books go too when their index is missing', async () => {
    await storeCachedBook(key, book(), { shareRead: false });
    localStorage.removeItem(bookCacheIndexKey('17'));
    expect(hasCachedBook(key)).toBe(false);
    await sweepBookCaches('17');
    expect(await storage.keys()).toEqual([]);
});

test('the sweep drops the current person’s expired books from the cache and the index', async () => {
    const now = Date.parse('2026-12-05T12:00:00Z');
    const clock = jest.spyOn(Date, 'now').mockReturnValue(now);
    const older = { versionId: 9, contentKey: 'e'.repeat(32) };
    await storeCachedBook(older, book(), { shareRead: false });
    clock.mockReturnValue(now + 1000);
    await storeCachedBook(key, book(), { shareRead: false });

    clock.mockReturnValue(now + BOOK_CACHE_TTL_MS);
    await sweepBookCaches('17');
    expect(Object.keys(index())).toEqual([`8/${'a'.repeat(32)}`]);
    expect(entryPaths()).toEqual([`/free-library-book-cache/8/${'a'.repeat(32)}`]);
    expect(await readCachedBook(key)).not.toBeNull();
});

test('an unreadable index of the current person clears their books at the sweep', async () => {
    await storeCachedBook(key, book(), { shareRead: false });
    localStorage.setItem(bookCacheIndexKey('17'), 'not json');
    await sweepBookCaches('17');
    expect(await storage.keys()).toEqual([]);
    expect(localStorage.getItem(bookCacheIndexKey('17'))).toBeNull();
});

test('the cache prefixes are pinned: Network clears them at sign-out', () => {
    // the host's browserPrivacy.ts deletes Cache Storage caches and localStorage
    // keys by these exact prefixes. Change them only together with the host.
    expect(BOOK_CACHE_NAME_PREFIX).toBe('free-library-books-');
    expect(BOOK_CACHE_INDEX_PREFIX).toBe('freeLibraryBookCache:');
    expect(bookCacheName('17').startsWith(BOOK_CACHE_NAME_PREFIX)).toBe(true);
    expect(bookCacheIndexKey('public').startsWith(BOOK_CACHE_INDEX_PREFIX)).toBe(true);
});

test('a changed signed-in person clears every kept book at the next load', async () => {
    await storeCachedBook(key, book(), { shareRead: false });
    await storage.open(bookCacheName('23'));
    localStorage.setItem(bookCacheIndexKey('23'), '{"v":1,"entries":{}}');
    localStorage.setItem(BOOK_CACHE_OWNER_KEY, '17');

    // 17 signed out: nobody's kept books may survive for the next person.
    await reconcileBookCacheOwner('public');
    expect(await storage.keys()).toEqual([]);
    expect(
        Object.keys(localStorage).filter((name) => name.startsWith(BOOK_CACHE_INDEX_PREFIX)),
    ).toEqual([]);
    expect(localStorage.getItem(BOOK_CACHE_OWNER_KEY)).toBe('public');
});

test('the same person keeps their books and a first load only records the owner', async () => {
    await storeCachedBook(key, book(), { shareRead: false });
    await reconcileBookCacheOwner('17');
    expect(localStorage.getItem(BOOK_CACHE_OWNER_KEY)).toBe('17');
    expect(await storage.keys()).toEqual([bookCacheName('17')]);
    expect(index()).toHaveProperty(`8/${'a'.repeat(32)}`);
    // The same person on their next load keeps them.
    await reconcileBookCacheOwner('17');
    expect(await storage.keys()).toEqual([bookCacheName('17')]);
});

test('using a sign-out link drops the kept book index at once and the caches after', async () => {
    await storeCachedBook(key, book(), { shareRead: false });
    const remove = installBookCacheSignOutCleanup(document);
    const link = document.createElement('a');
    link.href = '/wp-login.php?action=logout&_wpnonce=synthetic';
    const ordinary = document.createElement('a');
    ordinary.href = '/library/';
    document.body.append(link, ordinary);
    // The browser would navigate; jsdom cannot, so the test stops the default.
    for (const anchor of [link, ordinary])
        anchor.addEventListener('click', (event) => event.preventDefault());

    ordinary.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }));
    expect(localStorage.getItem(bookCacheIndexKey('17'))).not.toBeNull();

    link.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }));
    expect(localStorage.getItem(bookCacheIndexKey('17'))).toBeNull();
    for (let turn = 0; turn < 5; turn++) await new Promise((resolve) => setTimeout(resolve, 0));
    expect(await storage.keys()).toEqual([]);
    remove();
    link.remove();
    ordinary.remove();
});

test('each Library load schedules one sweep for its principal, once the page is idle', async () => {
    const idle = jest.fn<(callback: () => void, options?: IdleRequestOptions) => number>();
    Object.defineProperty(window, 'requestIdleCallback', { configurable: true, value: idle });
    try {
        await storage.open(bookCacheName('23'));
        await storage.open(bookCacheName('17'));
        localStorage.setItem(bookCacheIndexKey('17'), '{"v":1,"entries":{}}');
        scheduleBookCacheSweep(17);
        expect(idle).toHaveBeenCalledTimes(1);
        expect(await storage.keys()).toHaveLength(2);
        idle.mock.calls[0]?.[0]();
        for (let turn = 0; turn < 5; turn++) await new Promise((resolve) => setTimeout(resolve, 0));
        expect(await storage.keys()).toEqual([bookCacheName('17')]);
    } finally {
        Reflect.deleteProperty(window, 'requestIdleCallback');
    }
});

test('a delayed sweep reads the principal when it runs, not when it was scheduled', async () => {
    const idle = jest.fn<(callback: () => void, options?: IdleRequestOptions) => number>();
    Object.defineProperty(window, 'requestIdleCallback', { configurable: true, value: idle });
    try {
        // This tab loaded anonymously; before its idle callback ran, the person
        // signed in and another load kept books for them.
        signIn(0);
        await storage.open(bookCacheName('17'));
        localStorage.setItem(bookCacheIndexKey('17'), '{"v":1,"entries":{}}');
        scheduleBookCacheSweep(0);
        signIn(17);
        idle.mock.calls[0]?.[0]();
        for (let turn = 0; turn < 5; turn++) await new Promise((resolve) => setTimeout(resolve, 0));
        expect(localStorage.getItem(BOOK_CACHE_OWNER_KEY)).toBe('17');
        expect(await storage.keys()).toEqual([bookCacheName('17')]);
    } finally {
        Reflect.deleteProperty(window, 'requestIdleCallback');
    }
});
