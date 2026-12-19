// The names kept books live under, in one small module: the lazy cache and the
// entry's sweep both read them, and an outside sign-out cleanup matches the two
// prefixes by contract.

/** Prefix of every Cache Storage cache that holds books. */
export const BOOK_CACHE_NAME_PREFIX = 'free-library-books-';
/** Prefix of every localStorage key that holds a book cache index. */
export const BOOK_CACHE_INDEX_PREFIX = 'freeLibraryBookCache:';
/** Key holding the principal whose books were kept at the last Library load. */
export const BOOK_CACHE_OWNER_KEY = 'freeLibraryBookCacheOwner:v1';
const FORMAT = 'v1';

export const bookCacheName = (principal: string) =>
    `${BOOK_CACHE_NAME_PREFIX}${FORMAT}-${principal}`;
export const bookCacheIndexKey = (principal: string) =>
    `${BOOK_CACHE_INDEX_PREFIX}${FORMAT}:${principal}`;

/** Remove every principal's index and cache: no kept book survives. */
export const clearBookCaches = async () => {
    try {
        for (let position = localStorage.length - 1; position >= 0; position--) {
            const key = localStorage.key(position);
            if (key?.startsWith(BOOK_CACHE_INDEX_PREFIX)) localStorage.removeItem(key);
        }
    } catch {
        // Browser storage is optional.
    }
    try {
        const names = await caches.keys();
        await Promise.all(
            names
                .filter((name) => name.startsWith(BOOK_CACHE_NAME_PREFIX))
                .map((name) => caches.delete(name)),
        );
    } catch {
        // Without the Cache API nothing was stored.
    }
};
