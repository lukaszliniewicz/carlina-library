import apiFetch from '@wordpress/api-fetch';

interface CacheEntry<T> {
    expiresAt: number;
    promise: Promise<T>;
}

const responseCache = new Map<string, CacheEntry<unknown>>();

const STATIC_METADATA_CACHE_MS = 5 * 60 * 1000;

/** A completed or uncertain mutation invalidates only its selected public read. */
export const invalidateCachedApiResponse = (path: string): void => {
    responseCache.delete(path);
};

/**
 * Deduplicate and briefly cache explicitly selected, non-user-specific GETs.
 * Callers must not use this for share-token, reader, or account data.
 */
export const getCachedApiResponse = <T>(
    path: string,
    ttlMs: number = STATIC_METADATA_CACHE_MS,
): Promise<T> => {
    const now = Date.now();
    const cached = responseCache.get(path) as CacheEntry<T> | undefined;
    if (cached && cached.expiresAt > now) {
        return cached.promise;
    }

    const promise = apiFetch({ path }) as Promise<T>;
    const entry: CacheEntry<T> = {
        expiresAt: now + Math.max(0, ttlMs),
        promise,
    };
    responseCache.set(path, entry as CacheEntry<unknown>);

    promise.catch(() => {
        if (responseCache.get(path) === entry) {
            responseCache.delete(path);
        }
    });

    return promise;
};
