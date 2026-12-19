import { isLibraryReadSessionError, libraryReadRequest } from '../../utils/libraryReadRequest';
import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { shareTokenHeaders } from '../../hooks/useShareToken';
import {
    isCurrentReadSession,
    type EditorSession,
    readSessionHeaders,
} from '../../utils/editorSession';
import { LIBRARY_ITEM_PAGE_SIZE, type LibraryListItem } from '../../utils/itemListRecords';
import {
    orderCollectionItems,
    readCollectionItemBatch,
    readCollectionRecord,
    readCollectionSeed,
    readDirectCollectionItemIds,
    type CollectionRecord,
} from './records';

export interface CollectionReadScope {
    readonly slug: string | undefined;
    readonly session: Readonly<EditorSession>;
    readonly shareToken: string;
    readonly attempt: number;
    readonly restUrl: string;
}

type ReadStatus = 'loading' | 'ready' | 'missing' | 'error' | 'session';
interface CollectionRead {
    scope: CollectionReadScope;
    collection: CollectionRecord | null;
    items: LibraryListItem[];
    status: ReadStatus;
    /** Some member batches failed after earlier ones were shown. */
    incomplete: boolean;
}

interface CollectionReadResult extends CollectionRead {
    isCurrent: () => boolean;
    retry: () => void;
    applyVisibility: (expectedId: number, visibility: string) => void;
    removeItem: (id: number) => void;
}

function isMissingCollection(error: unknown): boolean {
    if (typeof error !== 'object' || error === null || !('code' in error) || !('data' in error))
        return false;
    return (
        error.code === 'rest_collection_not_found' &&
        typeof error.data === 'object' &&
        error.data !== null &&
        'status' in error.data &&
        error.data.status === 404
    );
}

/** One route/session/token owns all stages; no partial collection is committed. */
export function useCollectionRead(
    initialData: unknown,
    slug: string | undefined,
    session: EditorSession,
    shareToken: string,
    restUrl: string,
): CollectionReadResult {
    const [attempt, setAttempt] = useState(0);
    const { isLoggedIn, userId, nonce } = session;
    const scope = useMemo<CollectionReadScope>(
        () => ({ slug, session: { isLoggedIn, userId, nonce }, shareToken, attempt, restUrl }),
        [slug, isLoggedIn, userId, nonce, shareToken, attempt, restUrl],
    );
    const initialScope = useRef(scope).current;
    const committed = useRef<CollectionReadScope | null>(null);
    const seed = useMemo(() => readCollectionSeed(initialData), [initialData]);
    const validSeed = Boolean(
        scope === initialScope &&
        seed &&
        !shareToken &&
        window.freeLibraryInitialState?.route === 'collection' &&
        window.freeLibraryInitialState.params.slug === slug &&
        isCurrentReadSession(scope.session) &&
        window.freeLibrarySettings?.rest_url === scope.restUrl,
    );
    const [read, setRead] = useState<CollectionRead>(() => ({
        scope,
        collection: validSeed && seed ? seed.collection : null,
        items: validSeed && seed ? seed.items : [],
        status: validSeed ? 'ready' : 'loading',
        incomplete: false,
    }));
    useLayoutEffect(() => {
        committed.current = scope;
        return () => {
            committed.current = null;
        };
    }, [scope]);
    const isCurrent = useCallback(
        () =>
            committed.current === scope &&
            isCurrentReadSession(scope.session) &&
            window.freeLibrarySettings?.rest_url === scope.restUrl,
        [scope],
    );

    useEffect(() => {
        const operation = new AbortController();
        const active = () => isCurrent() && !operation.signal.aborted;
        const empty = (status: ReadStatus): CollectionRead => ({
            scope,
            collection: null,
            items: [],
            status,
            incomplete: false,
        });
        const requestedSlug = scope.slug;
        if (!requestedSlug) {
            setRead((previous) => (active() ? empty('missing') : previous));
            return () => operation.abort();
        }
        if (!isCurrent()) {
            return () => operation.abort();
        }
        if (validSeed && seed) {
            setRead((previous) =>
                active()
                    ? {
                          scope,
                          collection: seed.collection,
                          items: seed.items,
                          status: 'ready',
                          incomplete: false,
                      }
                    : previous,
            );
            return () => operation.abort();
        }
        setRead((previous) => (active() ? empty('loading') : previous));
        const fetch = async (path: string, collectionItems = false) => {
            if (!active()) throw new DOMException('Aborted', 'AbortError');
            const value = await libraryReadRequest({
                restUrl: scope.restUrl,
                path,
                headers: {
                    ...shareTokenHeaders(scope.shareToken, collectionItems),
                    ...readSessionHeaders(scope.session),
                },
                signal: operation.signal,
            });
            if (!active()) throw new DOMException('Aborted', 'AbortError');
            return value;
        };
        void (async () => {
            try {
                const collection = readCollectionRecord(
                    await fetch(`collections/slug/${encodeURIComponent(requestedSlug)}`),
                );
                const ids =
                    collection.display_mode === 'subcollections'
                        ? readDirectCollectionItemIds(
                              await fetch(`collections/${collection.id}?item_scope=direct`),
                              collection.id,
                          )
                        : collection.itemIds;
                const items: LibraryListItem[] = [];
                for (let offset = 0; offset < ids.length; offset += LIBRARY_ITEM_PAGE_SIZE) {
                    const batchIds = ids.slice(offset, offset + LIBRARY_ITEM_PAGE_SIZE);
                    const raw = await fetch(
                        `items?include=${batchIds.join(',')}&per_page=${LIBRARY_ITEM_PAGE_SIZE}&collection_id=${collection.id}&hierarchy=omit`,
                        true,
                    );
                    items.push(...readCollectionItemBatch(raw, batchIds));
                    // Commit each batch so a later failure keeps what was read.
                    const more = offset + LIBRARY_ITEM_PAGE_SIZE < ids.length;
                    if (active())
                        setRead((previous) =>
                            active()
                                ? {
                                      scope,
                                      collection,
                                      items: orderCollectionItems(ids, items),
                                      status: 'ready',
                                      incomplete: more,
                                  }
                                : previous,
                        );
                }
                if (active())
                    setRead((previous) =>
                        active()
                            ? {
                                  scope,
                                  collection,
                                  items: orderCollectionItems(ids, items),
                                  status: 'ready',
                                  incomplete: false,
                              }
                            : previous,
                    );
            } catch (error) {
                if (!active()) return;
                if (isLibraryReadSessionError(error) || isMissingCollection(error)) {
                    setRead((previous) =>
                        active()
                            ? empty(isLibraryReadSessionError(error) ? 'session' : 'missing')
                            : previous,
                    );
                    return;
                }
                setRead((previous) =>
                    active()
                        ? previous.scope === scope && previous.items.length > 0
                            ? { ...previous, incomplete: true }
                            : empty('error')
                        : previous,
                );
            }
        })();
        return () => operation.abort();
    }, [scope, seed, validSeed, isCurrent]);

    const sessionCurrent =
        isCurrentReadSession(scope.session) &&
        window.freeLibrarySettings?.rest_url === scope.restUrl;
    const visible = read.scope === scope && sessionCurrent;
    const retry = () => {
        if (isCurrent()) setAttempt((previous) => previous + 1);
    };
    const applyVisibility = (expectedId: number, visibility: string) => {
        setRead((previous) =>
            isCurrent() && previous.scope === scope && previous.collection?.id === expectedId
                ? { ...previous, collection: { ...previous.collection, visibility } }
                : previous,
        );
    };
    /** Drop a deleted member and its count without waiting for another read. */
    const removeItem = (id: number) => {
        setRead((previous) =>
            isCurrent() && previous.scope === scope && previous.collection
                ? {
                      ...previous,
                      items: previous.items.filter((item) => item.id !== id),
                      collection: {
                          ...previous.collection,
                          item_count: Math.max(0, previous.collection.item_count - 1),
                      },
                  }
                : previous,
        );
    };
    return {
        scope,
        collection: visible ? read.collection : null,
        items: visible ? read.items : [],
        status: !sessionCurrent ? 'session' : visible ? read.status : 'loading',
        incomplete: visible ? read.incomplete : false,
        isCurrent,
        retry,
        applyVisibility,
        removeItem,
    };
}
