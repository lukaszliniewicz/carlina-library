import { useCallback, useLayoutEffect, useMemo, useRef, useState } from '@wordpress/element';
import { isCurrentEditorSession, readEditorSession } from '../../utils/editorSession';

export interface BibliographyOwner {
    readonly itemId: number;
    readonly restUrl: string;
    readonly nonce: string;
    readonly owns: () => boolean;
    readonly current: () => boolean;
    readonly refuse: () => void;
    readonly request: () => AbortController | null;
    readonly release: (request: AbortController) => void;
}
const itemIdentity = (value: number | string | undefined): number => {
    const id =
        typeof value === 'string' && /^[1-9]\d*$/.test(value) && String(Number(value)) === value
            ? Number(value)
            : value;
    return typeof id === 'number' && Number.isSafeInteger(id) && id > 0 ? id : 0;
};

/** One bibliography editor lifetime, including its independent source-file reads. */
export function useBibliographyOwner(itemId: number | string | undefined, restUrl: string) {
    const scope = useMemo(
        () => ({
            itemId: itemIdentity(itemId),
            restUrl,
            session: readEditorSession(window.freeLibrarySettings),
        }),
        [itemId, restUrl],
    );
    const live = useRef<typeof scope | null>(null);
    const refused = useRef<typeof scope | null>(null);
    const requests = useRef(new Set<AbortController>());
    const [, renderRefusal] = useState(0);
    useLayoutEffect(() => {
        live.current = scope;
        const pending = requests.current;
        return () => {
            if (live.current === scope) live.current = null;
            for (const request of pending) request.abort();
            pending.clear();
        };
    }, [scope]);
    const sessionCurrent =
        isCurrentEditorSession(scope.session) &&
        window.freeLibrarySettings?.rest_url === scope.restUrl;
    useLayoutEffect(() => {
        if (!sessionCurrent && live.current === scope) {
            refused.current = scope;
            for (const request of requests.current) request.abort();
        }
    }, [scope, sessionCurrent]);
    const owns = useCallback(() => live.current === scope, [scope]);
    const current = useCallback(
        () =>
            owns() &&
            refused.current !== scope &&
            scope.itemId > 0 &&
            isCurrentEditorSession(scope.session) &&
            window.freeLibrarySettings?.rest_url === scope.restUrl,
        [owns, scope],
    );
    const owner = useMemo<BibliographyOwner>(
        () => ({
            itemId: scope.itemId,
            restUrl: scope.restUrl,
            nonce: scope.session.nonce,
            owns,
            current,
            refuse: () => {
                if (!owns()) return;
                refused.current = scope;
                for (const request of requests.current) request.abort();
                renderRefusal((value) => value + 1);
            },
            request: () => {
                if (!current()) return null;
                const request = new AbortController();
                requests.current.add(request);
                return request;
            },
            release: (request) => {
                requests.current.delete(request);
            },
        }),
        [scope, owns, current],
    );
    return {
        owner,
        expired: refused.current === scope || !sessionCurrent,
    };
}
