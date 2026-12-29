import { readItemLanguagePresentation } from './languagePresentation';
import { readItemHeader, type ItemHeaderPresentation } from './itemHeader';
import { readItemCover, type ItemCoverPresentation } from './itemCover';
import {
    readItemStructure,
    readOmittedItemStructure,
    type ItemOutlineContext,
    type ItemStructure,
} from './itemStructure';
import type { ItemOutlineRequest } from './itemOutline';
import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { shareTokenHeaders } from '../../hooks/useShareToken';
import {
    isCurrentReadSession,
    type EditorSession,
    readSessionHeaders,
} from '../../utils/editorSession';
import { isLibraryReadSessionError, libraryReadRequest } from '../../utils/libraryReadRequest';
import { slugSegment } from '../../utils/itemPath';

type ItemDetailRecord = Record<string, unknown> & { id: number };
interface ItemDetailRequest {
    slug: string | undefined;
    /** The server's read of this item for an anonymous first view; the first read starts from it. */
    preloaded?: unknown;
    localizationEnabled: boolean;
    requestedLanguage: string;
    shareToken: string;
    session: Readonly<EditorSession>;
    restUrl: string;
}
type ItemStatus = 'loading' | 'ready' | 'missing' | 'error' | 'session';
interface ItemScope {
    readonly path: string;
    readonly language: string;
    readonly localizationEnabled: boolean;
    readonly restUrl: string;
    readonly shareToken: string;
    readonly session: Readonly<EditorSession>;
    readonly attempt: number;
}
interface ReadState {
    scope: ItemScope;
    status: ItemStatus;
    item: ItemDetailRecord | null;
    languages: ReturnType<typeof readItemLanguagePresentation> | null;
    header: ItemHeaderPresentation | null;
    cover: ItemCoverPresentation | null;
    structure: ItemStructure | null;
    outline: ItemOutlineContext | null;
}

const emptyRead = (scope: ItemScope, status: ItemStatus): ReadState => ({
    scope,
    status,
    item: null,
    languages: null,
    header: null,
    cover: null,
    structure: null,
    outline: null,
});

// Admit identity and the consumed projections; wider render DTOs stay separate.
const isItemDetailRecord = (value: unknown): value is ItemDetailRecord =>
    typeof value === 'object' &&
    value !== null &&
    !Array.isArray(value) &&
    'id' in value &&
    typeof value.id === 'number' &&
    Number.isSafeInteger(value.id) &&
    value.id > 0;
const missing = (error: unknown) =>
    typeof error === 'object' &&
    error !== null &&
    'code' in error &&
    error.code === 'rest_item_not_found' &&
    'data' in error &&
    typeof error.data === 'object' &&
    error.data !== null &&
    'status' in error.data &&
    error.data.status === 404;

const hierarchyRefused = (error: unknown) =>
    typeof error === 'object' &&
    error !== null &&
    'code' in error &&
    (error.code === 'catalogue_hierarchy_limit' || error.code === 'catalogue_output_limit') &&
    'data' in error &&
    typeof error.data === 'object' &&
    error.data !== null &&
    'status' in error.data &&
    error.data.status === 413;

const readyRead = (
    scope: ItemScope,
    value: ItemDetailRecord,
    hierarchyOmitted: boolean,
): ReadState => {
    const header = readItemHeader(value);
    return {
        scope,
        status: 'ready',
        item: value,
        languages: readItemLanguagePresentation(value, scope.localizationEnabled),
        header,
        cover: readItemCover(value, header),
        structure: hierarchyOmitted ? null : readItemStructure(value),
        outline: hierarchyOmitted ? readOmittedItemStructure(value) : null,
    };
};

/** One current route/language/share-token read, with captured credentials. Only the first read may start from the server's preload. */
export function useItemDetailRead({
    slug,
    preloaded,
    localizationEnabled,
    requestedLanguage,
    shareToken,
    session,
    restUrl,
}: ItemDetailRequest) {
    const [attempt, setAttempt] = useState(0);
    const path = slug
        ? `items/slug/${slugSegment(slug)}${localizationEnabled ? `?lang=${encodeURIComponent(requestedLanguage)}` : ''}`
        : '';
    const language = localizationEnabled ? requestedLanguage : '';
    const { isLoggedIn, userId, nonce } = session;
    const scope = useMemo<ItemScope>(
        () => ({
            path,
            language,
            localizationEnabled,
            restUrl,
            shareToken,
            session: { isLoggedIn, userId, nonce },
            attempt,
        }),
        [
            path,
            language,
            localizationEnabled,
            restUrl,
            shareToken,
            isLoggedIn,
            userId,
            nonce,
            attempt,
        ],
    );
    const owner = useRef<typeof scope | null>(null);
    const refused = useRef<typeof scope | null>(null);
    const ownsScope = useCallback(
        () =>
            owner.current === scope &&
            isCurrentReadSession(scope.session) &&
            window.freeLibrarySettings?.rest_url === scope.restUrl,
        [scope],
    );
    const current = useCallback(() => ownsScope() && refused.current !== scope, [ownsScope, scope]);
    const [firstScope] = useState(scope);
    const [initial] = useState<ReadState | null>(() => {
        if (!isItemDetailRecord(preloaded) || scope.path === '') return null;
        try {
            return readyRead(scope, preloaded, false);
        } catch {
            return null;
        }
    });
    const [read, setRead] = useState<ReadState>(() => initial ?? emptyRead(scope, 'loading'));
    const refuseSession = useCallback(() => {
        if (!ownsScope()) return;
        refused.current = scope;
        setRead((previous) => (ownsScope() ? emptyRead(scope, 'session') : previous));
    }, [ownsScope, scope]);
    useLayoutEffect(() => {
        owner.current = scope;
        return () => {
            if (owner.current === scope) owner.current = null;
        };
    }, [scope]);
    useEffect(() => {
        const operation = new AbortController();
        const active = () => current() && !operation.signal.aborted;
        if (!current()) return () => operation.abort();
        if (!scope.path) {
            setRead((previous) => (active() ? emptyRead(scope, 'missing') : previous));
            return () => operation.abort();
        }
        if (initial !== null && scope === firstScope) {
            // The server's read of this very page stands for the first read.
            return () => operation.abort();
        }
        setRead((previous) => (active() ? emptyRead(scope, 'loading') : previous));
        const load = async () => {
            const request = (requestPath: string) =>
                libraryReadRequest({
                    path: requestPath,
                    restUrl: scope.restUrl,
                    signal: operation.signal,
                    headers: {
                        ...readSessionHeaders(scope.session),
                        ...shareTokenHeaders(scope.shareToken),
                    },
                });
            let value: unknown;
            let hierarchyOmitted = false;
            try {
                value = await request(scope.path);
            } catch (failure) {
                if (!active() || !hierarchyRefused(failure)) throw failure;
                value = await request(
                    `${scope.path}${scope.path.includes('?') ? '&' : '?'}hierarchy=omit`,
                );
                hierarchyOmitted = true;
            }
            if (!active()) return;
            if (!isItemDetailRecord(value)) {
                setRead((previous) => (active() ? emptyRead(scope, 'error') : previous));
                return;
            }
            const ready = readyRead(scope, value, hierarchyOmitted);
            setRead((previous) => (active() ? ready : previous));
        };
        void load().catch((error: unknown) => {
            if (!active()) return;
            if (isLibraryReadSessionError(error)) {
                refuseSession();
            } else
                setRead((previous) =>
                    active() ? emptyRead(scope, missing(error) ? 'missing' : 'error') : previous,
                );
        });
        return () => operation.abort();
    }, [current, refuseSession, scope, firstScope, initial]);

    const verified =
        isCurrentReadSession(scope.session) &&
        window.freeLibrarySettings?.rest_url === scope.restUrl &&
        refused.current !== scope;
    const visible = verified && read.scope === scope;
    const status: ItemStatus = !verified ? 'session' : visible ? read.status : 'loading';
    const outlineRequest = useMemo<ItemOutlineRequest | null>(
        () =>
            read.scope === scope && read.outline && read.item
                ? {
                      id: read.item.id,
                      language: scope.language,
                      shareToken: scope.shareToken,
                      restUrl: scope.restUrl,
                      session: scope.session,
                      current,
                      refuseSession,
                  }
                : null,
        [current, read, refuseSession, scope],
    );
    const updateVisibility = (visibility: string) => {
        if (visibility !== 'public' && visibility !== 'private') return;
        setRead((previous) =>
            current() && previous.scope === scope && previous.status === 'ready' && previous.item
                ? { ...previous, item: { ...previous.item, visibility } }
                : previous,
        );
    };
    return {
        status,
        current,
        item: visible ? read.item : null,
        languagePresentation: visible ? read.languages : null,
        headerPresentation: visible ? read.header : null,
        coverPresentation: visible ? read.cover : null,
        structurePresentation: visible ? read.structure : null,
        outlinePresentation: visible ? read.outline : null,
        outlineRequest: visible ? outlineRequest : null,
        error:
            status === 'missing'
                ? __('Item not found.', 'free-library')
                : status === 'error'
                  ? __('Error loading item.', 'free-library')
                  : status === 'session'
                    ? __(
                          'Your session could not be verified. Reload the library to continue.',
                          'free-library',
                      )
                    : null,
        retry: () => {
            if (!current() || !visible || read.status !== 'error') return;
            owner.current = null;
            setAttempt((previous) => previous + 1);
        },
        /** Read it again, after something in it was changed on this page. */
        reload: () => {
            if (!current() || !visible || read.status !== 'ready') return;
            owner.current = null;
            setAttempt((previous) => previous + 1);
        },
        updateVisibility,
    };
}
