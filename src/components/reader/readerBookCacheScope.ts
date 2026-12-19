// Books a person opens are kept in the browser for that person only: one Cache
// Storage cache and one small index per principal. Every Library load sweeps
// the others, and the current person's expired books (readerBookCacheSweep),
// so this module stays small.

import {
    BOOK_CACHE_INDEX_PREFIX,
    BOOK_CACHE_NAME_PREFIX,
    BOOK_CACHE_OWNER_KEY,
    bookCacheIndexKey,
    bookCacheName,
    clearBookCaches,
} from './readerBookCacheNames';

// the host's browserPrivacy.ts deletes these at sign-out by these exact
// prefixes. Change them only together with the host.
export {
    BOOK_CACHE_INDEX_PREFIX,
    BOOK_CACHE_NAME_PREFIX,
    BOOK_CACHE_OWNER_KEY,
    bookCacheIndexKey,
    bookCacheName,
    clearBookCaches,
};

export const BOOK_CACHE_TTL_MS = 30 * 24 * 60 * 60 * 1000;

export interface BookCacheIndexEntry {
    size: number;
    stored: number;
    used: number;
}
export type BookCacheIndex = Record<string, BookCacheIndexEntry>;

const ENTRY_ID = /^[1-9]\d*\/[a-f0-9]{32}$/;

/** The signed-in user's ID, or `public` when nobody is signed in. */
export const readBookCachePrincipal = (
    userId: unknown = typeof window === 'undefined' ? 0 : window.freeLibrarySettings?.user_id,
): string =>
    typeof userId === 'number' && Number.isSafeInteger(userId) && userId > 0
        ? String(userId)
        : 'public';

// A same-origin address that names the entry; it is never requested.
export const bookCacheEntryPath = (id: string) => `/free-library-book-cache/${id}`;

/** Thirty days after it was stored; reading a book does not extend it. */
export const bookCacheEntryExpired = (entry: BookCacheIndexEntry, now: number) =>
    entry.stored > now || now - entry.stored >= BOOK_CACHE_TTL_MS;

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);
const isCount = (value: unknown): value is number =>
    typeof value === 'number' && Number.isFinite(value) && value >= 0;

/** The principal's index, or null when it is missing or unreadable. */
export const readBookCacheIndex = (principal: string): BookCacheIndex | null => {
    try {
        const raw = localStorage.getItem(bookCacheIndexKey(principal));
        if (raw === null) return null;
        const parsed: unknown = JSON.parse(raw);
        if (!isRecord(parsed) || parsed.v !== 1 || !isRecord(parsed.entries)) return null;
        const index: BookCacheIndex = {};
        for (const [id, entry] of Object.entries(parsed.entries)) {
            if (
                !ENTRY_ID.test(id) ||
                !isRecord(entry) ||
                !isCount(entry.size) ||
                !isCount(entry.stored) ||
                !isCount(entry.used)
            )
                return null;
            index[id] = { size: entry.size, stored: entry.stored, used: entry.used };
        }
        return index;
    } catch {
        return null;
    }
};

export const writeBookCacheIndex = (principal: string, index: BookCacheIndex) => {
    try {
        localStorage.setItem(
            bookCacheIndexKey(principal),
            JSON.stringify({ v: 1, entries: index }),
        );
        return true;
    } catch {
        return false;
    }
};

/**
 * Remove every other principal's books: another person, or nobody, is signed
 * in now. The current principal's books go too when their index is missing or
 * unreadable, and their expired books always.
 */
export const sweepBookCaches = async (principal = readBookCachePrincipal()) => {
    const index = readBookCacheIndex(principal);
    try {
        const keep = index ? bookCacheIndexKey(principal) : '';
        const stale: string[] = [];
        for (let position = 0; position < localStorage.length; position++) {
            const key = localStorage.key(position);
            if (key?.startsWith(BOOK_CACHE_INDEX_PREFIX) && key !== keep) stale.push(key);
        }
        stale.forEach((key) => localStorage.removeItem(key));
    } catch {
        // Browser storage is optional.
    }
    try {
        const keep = index ? bookCacheName(principal) : '';
        const names = await caches.keys();
        await Promise.all(
            names
                .filter((name) => name.startsWith(BOOK_CACHE_NAME_PREFIX) && name !== keep)
                .map((name) => caches.delete(name)),
        );
        if (!index) return;
        const now = Date.now();
        const expired = Object.keys(index).filter((id) => {
            const entry = index[id];
            return !!entry && bookCacheEntryExpired(entry, now);
        });
        if (!expired.length) return;
        // Index first: a book it no longer lists is never read.
        const latest = readBookCacheIndex(principal);
        if (latest) {
            for (const id of expired) delete latest[id];
            writeBookCacheIndex(principal, latest);
        }
        const cache = await caches.open(keep);
        await Promise.all(expired.map((id) => cache.delete(bookCacheEntryPath(id))));
    } catch {
        // Without the Cache API nothing was stored.
    }
};

/** The principal whose books the browser kept at the last Library load. */
export const readBookCacheOwner = (): string | null => {
    try {
        return localStorage.getItem(BOOK_CACHE_OWNER_KEY);
    } catch {
        return null;
    }
};

/**
 * Clear every kept book when the signed-in person changed since they were
 * kept, then record the current person. A Library load does this by itself, so
 * a neutral install needs no outside sign-out hook; the sign-out link on the
 * page clears them even sooner (installBookCacheSignOutCleanup).
 */
export const reconcileBookCacheOwner = async (principal = readBookCachePrincipal()) => {
    const owner = readBookCacheOwner();
    // No recorded owner is a first load after an upgrade: the ordinary sweep
    // still removes other principals, so the current person's books stay.
    if (owner !== null && owner !== principal) await clearBookCaches();
    try {
        localStorage.setItem(BOOK_CACHE_OWNER_KEY, principal);
    } catch {
        // Browser storage is optional.
    }
};
