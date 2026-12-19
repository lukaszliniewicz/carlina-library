// Books a person has read open again from the browser: one Cache Storage cache
// per principal (see readerBookCacheScope), with a small index in localStorage.
// The reader asks the server first every time; cached bytes are used only for
// the payload's own content key. Every failure here falls back to the network.
import {
    bookCacheEntryExpired as expired,
    bookCacheEntryPath as entryPath,
    bookCacheName,
    readBookCacheIndex as readIndex,
    readBookCachePrincipal,
    writeBookCacheIndex as writeIndex,
    type BookCacheIndex as Index,
    type BookCacheIndexEntry as IndexEntry,
} from './readerBookCacheScope';
import { PDF_RANGE_ONLY_MIN_BYTES, prefersSavedData } from './readerPdfLoading';

/** Larger files load by range and are never stored whole. */
export const BOOK_CACHE_ENTRY_MAX_BYTES = PDF_RANGE_ONLY_MIN_BYTES;
const BOOK_CACHE_MAX_BYTES = 300 * 1024 * 1024;
// Room the browser should still have after a book is stored.
const MIN_FREE_BYTES = 64 * 1024 * 1024;

export interface BookCacheKey {
    versionId: number;
    contentKey: string;
}

interface BookCacheSource {
    versionId: number;
    contentKey: string | null;
    storable: boolean;
}

const entryId = ({ versionId, contentKey }: BookCacheKey) => `${versionId}/${contentKey}`;

const cacheStorage = (): CacheStorage | null => (typeof caches === 'undefined' ? null : caches);

const validKey = (key: BookCacheKey | null | undefined): key is BookCacheKey =>
    !!key &&
    Number.isSafeInteger(key.versionId) &&
    key.versionId > 0 &&
    /^[a-f0-9]{32}$/.test(key.contentKey);

let pendingReset: Promise<unknown> = Promise.resolve();

// A missing or unreadable index cannot say what the cache holds: clear it.
const loadIndex = (principal: string, storage: CacheStorage): Index => {
    const index = readIndex(principal);
    if (index) return index;
    writeIndex(principal, {});
    pendingReset = pendingReset
        .then(() => storage.delete(bookCacheName(principal)))
        .catch(() => undefined);
    return {};
};

const forget = (principal: string, ids: Iterable<string>) => {
    const index = readIndex(principal);
    if (!index) return;
    for (const id of ids) delete index[id];
    writeIndex(principal, index);
};

/** Whether the current principal has this book stored and unexpired. */
export const hasCachedBook = (key: BookCacheKey | null | undefined): boolean => {
    try {
        // Only reads, so a component may ask while it renders.
        if (!cacheStorage() || !validKey(key)) return false;
        const entry = readIndex(readBookCachePrincipal())?.[entryId(key)];
        return !!entry && !expired(entry, Date.now());
    } catch {
        return false;
    }
};

/** The stored bytes of this exact book, or null. Never throws. */
export const readCachedBook = async (
    key: BookCacheKey | null | undefined,
): Promise<ArrayBuffer | null> => {
    try {
        const storage = cacheStorage();
        if (!storage || !validKey(key)) return null;
        const principal = readBookCachePrincipal();
        const id = entryId(key);
        const entry = loadIndex(principal, storage)[id];
        if (!entry) return null;
        await pendingReset;
        const cache = await storage.open(bookCacheName(principal));
        const now = Date.now();
        const response = expired(entry, now) ? undefined : await cache.match(entryPath(id));
        const bytes = response ? await response.arrayBuffer() : null;
        if (!bytes || bytes.byteLength !== entry.size) {
            await cache.delete(entryPath(id));
            forget(principal, [id]);
            return null;
        }
        const index = readIndex(principal);
        const current = index?.[id];
        if (index && current) {
            current.used = now;
            writeIndex(principal, index);
        }
        return bytes;
    } catch {
        return null;
    }
};

// `reclaimable` is what the entries this store will drop already occupy: their
// bytes are freed (or replaced) by the write, so they count as room.
const hasRoomFor = async (size: number, reclaimable: number) => {
    try {
        const { quota, usage } = await navigator.storage.estimate();
        return typeof quota !== 'number' || typeof usage !== 'number'
            ? true
            : quota - usage + reclaimable >= size + MIN_FREE_BYTES;
    } catch {
        // No estimate: the browser still refuses a write it has no room for.
        return true;
    }
};

/**
 * Keep a fully arrived book for the current principal. Never for a read
 * through a share token, under Save-Data, or above the size limit; the least
 * recently read books make room. Never throws.
 */
export const storeCachedBook = async (
    key: BookCacheKey | null | undefined,
    bytes: ArrayBuffer | Uint8Array<ArrayBuffer>,
    { shareRead }: { shareRead: boolean },
): Promise<boolean> => {
    try {
        const storage = cacheStorage();
        const size = bytes.byteLength;
        if (
            !storage ||
            !validKey(key) ||
            shareRead ||
            prefersSavedData() ||
            size <= 0 ||
            size > BOOK_CACHE_ENTRY_MAX_BYTES
        )
            return false;
        const principal = readBookCachePrincipal();
        const index = loadIndex(principal, storage);
        await pendingReset;
        const id = entryId(key);
        const now = Date.now();
        const drop = new Set<string>();
        const kept: Array<[string, IndexEntry]> = [];
        for (const [other, entry] of Object.entries(index)) {
            // Another content key of the same version is an older copy of its file.
            if (other.startsWith(`${key.versionId}/`) || expired(entry, now)) drop.add(other);
            else kept.push([other, entry]);
        }
        kept.sort(([, left], [, right]) => left.used - right.used);
        let total = kept.reduce((sum, [, entry]) => sum + entry.size, 0);
        for (const [other, entry] of kept) {
            if (total + size <= BOOK_CACHE_MAX_BYTES) break;
            drop.add(other);
            total -= entry.size;
        }

        // What this store drops frees its bytes for it, so the room check counts
        // them; otherwise a store is refused under a tight quota although the
        // eviction below would have made room.
        const reclaimable = Array.from(drop).reduce(
            (sum, other) => sum + (index[other]?.size ?? 0),
            0,
        );
        if (!(await hasRoomFor(size, reclaimable))) return false;

        const cache = await storage.open(bookCacheName(principal));
        // Free the dropped copies before writing, so the counted room is real.
        await Promise.all(
            Array.from(drop)
                .filter((other) => other !== id)
                .map((other) => cache.delete(entryPath(other))),
        );
        // No copy: a reader reads the book without changing it, and a read
        // checks the stored size, so emptied bytes would never be served.
        await cache.put(entryPath(id), new Response(bytes));
        const latest = readIndex(principal) ?? index;
        for (const other of drop) delete latest[other];
        latest[id] = { size, stored: now, used: now };
        if (!writeIndex(principal, latest)) {
            await cache.delete(entryPath(id));
            return false;
        }
        // Remove what the index no longer lists, including copies another tab orphaned.
        const listed = new Set(Object.keys(latest).map(entryPath));
        await Promise.all(
            (await cache.keys())
                .filter(
                    (request) =>
                        !listed.has(new URL(request.url, 'https://reader.invalid').pathname),
                )
                .map((request) => cache.delete(request)),
        );
        return true;
    } catch {
        return false;
    }
};

/**
 * Remove the current principal's copies of a version, whatever their content
 * key: it may no longer be kept (now private, or read through a share token).
 * Never throws.
 */
export const forgetCachedVersion = async (versionId: number): Promise<void> => {
    try {
        const storage = cacheStorage();
        if (!storage || !Number.isSafeInteger(versionId) || versionId < 1) return;
        const principal = readBookCachePrincipal();
        // Without an index nothing is served; the next sweep clears the cache.
        const ids = Object.keys(readIndex(principal) ?? {}).filter((id) =>
            id.startsWith(`${versionId}/`),
        );
        if (!ids.length) return;
        // Index first: a book it no longer lists is never read.
        forget(principal, ids);
        const cache = await storage.open(bookCacheName(principal));
        await Promise.all(ids.map((id) => cache.delete(entryPath(id))));
    } catch {
        // The index no longer lists it, or the cache is gone.
    }
};

/**
 * Read and keep a book an engine downloads whole, as the EPUB reader does.
 * Nothing, not even a read, for a book that may not be kept.
 */
export const wholeBookCache = (source: BookCacheSource | null | undefined) => {
    const key =
        source?.storable && source.contentKey && source.versionId > 0
            ? { versionId: source.versionId, contentKey: source.contentKey }
            : null;
    if (!key) return undefined;
    return {
        read: () => readCachedBook(key),
        store: (bytes: ArrayBuffer) => void storeCachedBook(key, bytes, { shareRead: false }),
        forget: () => forgetCachedVersion(key.versionId),
    };
};
