import type { CollectionReadScope } from './useCollectionRead';

// What a visitor set on a collection page (search, sort, how many items are
// shown), kept per history entry for the life of the page. Going back from an
// item restores it, as a browser restores a form, while a new visit to the
// same collection is a new entry and starts afresh. Kept in memory, keyed by
// the router's location key: a reload starts clean and nothing is stored.
interface SavedCollectionControls {
    /** Who read the collection and how (see entryScopeKey); a sign-in or share change starts afresh. */
    scopeKey: string;
    collectionId: number;
    query: string;
    sort: 'collection' | 'title' | 'newest';
    shown: number;
}

const MAX_ENTRIES = 50;
const saved = new Map<string, SavedCollectionControls>();

export function readEntryControls(entryKey: string): SavedCollectionControls | undefined {
    return saved.get(entryKey);
}

export function saveEntryControls(entryKey: string, controls: SavedCollectionControls): void {
    saved.delete(entryKey);
    saved.set(entryKey, controls);
    for (const oldest of saved.keys()) {
        if (saved.size <= MAX_ENTRIES) break;
        saved.delete(oldest);
    }
}

// The read scope is a fresh object on every mount, so a saved entry compares its
// values. The nonce and the retry count are left out: a refreshed nonce or a
// retried read is the same visitor reading the same collection.
export function entryScopeKey(scope: CollectionReadScope): string {
    return JSON.stringify([
        scope.slug ?? '',
        scope.session.isLoggedIn,
        scope.session.userId,
        scope.shareToken,
        scope.restUrl,
    ]);
}
