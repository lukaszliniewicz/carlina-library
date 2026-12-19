import { readCategoryRegistry, type CategoryRegistry } from '../../utils/categoryRegistry';
import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { isCurrentEditorSession, readEditorSession } from '../../utils/editorSession';
import { isLibraryReadSessionError, libraryReadRequest } from '../../utils/libraryReadRequest';

import { readEditorTypeRegistry, type EditorResourceType } from './editorTypeRegistry';

type Status = 'loading' | 'ready' | 'error' | 'session';
interface EditorInitialSnapshot {
    readonly item: Record<string, unknown> | null;
    readonly types: readonly EditorResourceType[];
    readonly categories: CategoryRegistry;
}

/** One editor's initial reads; a changed sign-in requires reopening, not draft replacement. */
export function useEditorInitialRead(itemId: string | null, editing: boolean, restUrl: string) {
    const scope = useMemo(
        () => ({
            itemId,
            editing,
            restUrl,
            session: readEditorSession(window.freeLibrarySettings),
        }),
        [itemId, editing, restUrl],
    );
    const owner = useRef<typeof scope | null>(null);
    const refused = useRef<typeof scope | null>(null);
    const owns = useCallback(
        () =>
            owner.current === scope &&
            isCurrentEditorSession(scope.session) &&
            window.freeLibrarySettings?.rest_url === scope.restUrl,
        [scope],
    );
    const current = useCallback(() => owns() && refused.current !== scope, [owns, scope]);
    const [read, setRead] = useState<{
        scope: typeof scope;
        status: Status;
        snapshot: EditorInitialSnapshot | null;
    }>({ scope, status: 'loading', snapshot: null });
    useLayoutEffect(() => {
        owner.current = scope;
        return () => {
            if (owner.current === scope) owner.current = null;
        };
    }, [scope]);
    useEffect(() => {
        const request = new AbortController();
        const active = () => current() && !request.signal.aborted;
        if (!current()) return () => request.abort();
        setRead({ scope, status: 'loading', snapshot: null });
        const requestedId = scope.itemId === null ? null : Number(scope.itemId);
        if (
            !scope.restUrl ||
            (scope.itemId !== null &&
                (!/^[1-9]\d*$/.test(scope.itemId) ||
                    !Number.isSafeInteger(requestedId) ||
                    String(requestedId) !== scope.itemId))
        ) {
            setRead({ scope, status: 'error', snapshot: null });
            return () => request.abort();
        }
        const item =
            requestedId === null
                ? Promise.resolve(null)
                : libraryReadRequest({
                      path: `items/${requestedId}${scope.editing ? '?context=edit' : '?hierarchy=omit'}`,
                      restUrl: scope.restUrl,
                      signal: request.signal,
                      headers: { 'X-WP-Nonce': scope.session.nonce },
                  });
        void Promise.all([
            item,
            libraryReadRequest({
                path: 'taxonomies/type/terms',
                restUrl: scope.restUrl,
                signal: request.signal,
                headers: { 'X-WP-Nonce': scope.session.nonce },
            }),
            libraryReadRequest({
                path: 'taxonomies/content_category/terms',
                restUrl: scope.restUrl,
                signal: request.signal,
                headers: { 'X-WP-Nonce': scope.session.nonce },
            }),
        ])
            .then(([value, types, categories]) => {
                if (!active()) return;
                if (
                    !Array.isArray(types) ||
                    (requestedId !== null &&
                        (!value ||
                            typeof value !== 'object' ||
                            Array.isArray(value) ||
                            !('id' in value) ||
                            value.id !== requestedId))
                )
                    throw new Error('Invalid editor response.');
                const checkedTypes = readEditorTypeRegistry(types);
                const checkedCategories = readCategoryRegistry(categories);
                setRead((previous) =>
                    active()
                        ? {
                              scope,
                              status: 'ready',
                              snapshot: {
                                  item: value as Record<string, unknown> | null,
                                  types: checkedTypes,
                                  categories: checkedCategories,
                              },
                          }
                        : previous,
                );
            })
            .catch((error: unknown) => {
                if (!active()) return;
                if (isLibraryReadSessionError(error)) {
                    refused.current = scope;
                    setRead((previous) =>
                        owns() ? { scope, status: 'session', snapshot: null } : previous,
                    );
                } else
                    setRead((previous) =>
                        active() ? { scope, status: 'error', snapshot: null } : previous,
                    );
            });
        return () => request.abort();
    }, [current, owns, scope]);
    const verified =
        isCurrentEditorSession(scope.session) &&
        window.freeLibrarySettings?.rest_url === scope.restUrl &&
        refused.current !== scope;
    const visible = verified && read.scope === scope;
    return {
        status: !verified ? ('session' as const) : visible ? read.status : ('loading' as const),
        snapshot: visible ? read.snapshot : null,
        current,
    };
}
