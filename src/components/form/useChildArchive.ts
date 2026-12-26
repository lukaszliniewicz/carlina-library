import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { arrayMove } from '@dnd-kit/sortable';
import { useSettings } from '../../contexts/SettingsContext';
import { isCurrentEditorSession, readEditorSession } from '../../utils/editorSession';
import { isLibraryReadSessionError } from '../../utils/libraryReadRequest';
import { libraryRestTransport } from '../../utils/libraryRestTransport';
import {
    CHILD_ARCHIVE_PAGE_SIZE,
    arrangeChildArchive,
    childArchivePrecedes,
    readChildArchivePage,
    readChildArchiveOrder,
    type ChildArchiveItem,
    type ChildArchiveStatus,
} from './childArchive';

type Status = 'idle' | 'loading' | 'ready' | 'error' | 'session';

/** Complete child reads and the existing immediate order command share one current owner. */
export function useChildArchive(parentId: number, type: string) {
    const settings = useSettings();
    const [session] = useState(() => readEditorSession(settings));
    const [restUrl] = useState(() => settings.rest_url);
    const editorStatuses = settings.is_editor_or_admin === true;
    const scope = useMemo(
        () => ({ parentId, type, session, restUrl, editorStatuses }),
        [parentId, type, session, restUrl, editorStatuses],
    );
    const valid = Number.isSafeInteger(parentId) && parentId > 0 && type.trim() !== '';
    const owner = useRef<typeof scope | null>(null);
    const refused = useRef(false);
    const review = useRef<typeof scope | null>(null);
    const reading = useRef<typeof scope | null>(null);
    const [attempt, setAttempt] = useState(0);
    const readVersion = useRef(0);
    const activeRead = useRef<{ scope: typeof scope; controller: AbortController } | null>(null);
    const operation = useRef<{ scope: typeof scope; controller: AbortController } | null>(null);
    const [read, setRead] = useState<{
        scope: typeof scope;
        status: Status;
        items: readonly ChildArchiveItem[] | null;
    }>({ scope, status: parentId === 0 ? 'idle' : 'loading', items: null });
    const committed = useRef<readonly ChildArchiveItem[] | null>(null);
    const [write, setWrite] = useState<{
        scope: typeof scope;
        pending: boolean;
        proposal: readonly ChildArchiveItem[] | null;
        requiresReview: boolean;
        saved: boolean;
    }>({ scope, pending: false, proposal: null, requiresReview: false, saved: false });
    const owns = useCallback(() => owner.current === scope, [scope]);
    const current = useCallback(
        () =>
            owns() &&
            !refused.current &&
            isCurrentEditorSession(session) &&
            window.freeLibrarySettings?.rest_url === restUrl,
        [owns, session, restUrl],
    );
    const refuse = useCallback(() => {
        if (!owns() || refused.current) return;
        refused.current = true;
        activeRead.current?.controller.abort();
        operation.current?.controller.abort();
        operation.current = null;
        setRead({ scope, status: 'session', items: null });
        setWrite({ scope, pending: false, proposal: null, requiresReview: true, saved: false });
    }, [owns, scope]);
    useLayoutEffect(() => {
        owner.current = scope;
        return () => {
            if (owner.current === scope) owner.current = null;
            if (activeRead.current?.scope === scope) activeRead.current.controller.abort();
            if (operation.current?.scope === scope) {
                operation.current.controller.abort();
                operation.current = null;
            }
        };
    }, [scope]);
    useLayoutEffect(() => {
        if (!isCurrentEditorSession(session) || window.freeLibrarySettings?.rest_url !== restUrl)
            refuse();
    });
    useLayoutEffect(() => {
        committed.current = read.scope === scope && read.status === 'ready' ? read.items : null;
        return () => {
            if (committed.current === read.items) committed.current = null;
        };
    }, [scope, read]);
    useEffect(() => {
        if (!valid || !current()) return;
        const request = { scope, controller: new AbortController() };
        const active = () =>
            current() &&
            activeRead.current === request &&
            !request.controller.signal.aborted &&
            readVersion.current === attempt;
        activeRead.current = request;
        reading.current = scope;
        setRead((previous) => ({
            scope,
            status: 'loading',
            items: previous.scope === scope ? previous.items : null,
        }));
        const load = async () => {
            const items: ChildArchiveItem[] = [];
            const ids = new Set<number>();
            const statuses: readonly ChildArchiveStatus[] = scope.editorStatuses
                ? ['publish', 'draft', 'pending']
                : ['publish'];
            for (const status of statuses) {
                const statusItems: ChildArchiveItem[] = [];
                let census: ReturnType<typeof readChildArchivePage> | null = null;
                let page = 1;
                do {
                    const params = new URLSearchParams({
                        parent_id: String(scope.parentId),
                        type: scope.type,
                        status,
                        hierarchy: 'omit',
                        orderby: 'menu_order',
                        order: 'asc',
                        per_page: String(CHILD_ARCHIVE_PAGE_SIZE),
                        page: String(page),
                    });
                    const response = await libraryRestTransport({
                        path: `items?${params.toString()}`,
                        method: 'GET',
                        restUrl,
                        headers: { 'X-WP-Nonce': session.nonce },
                        signal: request.controller.signal,
                    });
                    if (!current() && owns()) refuse();
                    if (!active()) return;
                    if (response.status === 403 && isLibraryReadSessionError(response.data)) {
                        refuse();
                        return;
                    }
                    if (!response.ok || response.status !== 200)
                        throw new Error('Unavailable child archive.');
                    const next = readChildArchivePage(
                        response,
                        scope.parentId,
                        scope.type,
                        page,
                        status,
                    );
                    if (census && (next.total !== census.total || next.pages !== census.pages))
                        throw new Error('Changed child archive census.');
                    census = next;
                    for (const item of next.items) {
                        if (
                            ids.has(item.id) ||
                            (statusItems.length > 0 &&
                                !childArchivePrecedes(statusItems[statusItems.length - 1]!, item))
                        )
                            throw new Error('Changed child archive ordering.');
                        ids.add(item.id);
                        statusItems.push(item);
                    }
                    page += 1;
                } while (page <= census.pages);
                items.push(...statusItems);
            }
            items.sort((left, right) =>
                left.id === right.id ? 0 : childArchivePrecedes(left, right) ? -1 : 1,
            );
            if (!active()) return;
            committed.current = null;
            review.current = null;
            reading.current = null;
            setRead({
                scope,
                status: 'ready',
                items: Object.freeze(arrangeChildArchive(items, scope.type)),
            });
            setWrite({
                scope,
                pending: false,
                proposal: null,
                requiresReview: false,
                saved: false,
            });
        };
        void load().catch(() => {
            if (!active()) return;
            request.controller.abort();
            setRead((previous) => ({
                scope,
                status: 'error',
                items: previous.scope === scope ? previous.items : null,
            }));
        });
        return () => {
            request.controller.abort();
            if (activeRead.current === request) activeRead.current = null;
        };
    }, [scope, valid, current, owns, restUrl, session, attempt, refuse]);

    const verified =
        isCurrentEditorSession(session) &&
        window.freeLibrarySettings?.rest_url === restUrl &&
        !refused.current;
    const visible = verified && read.scope === scope;
    const writeVisible = visible && write.scope === scope;
    const requiresReview = writeVisible && write.requiresReview;
    const busy = writeVisible && write.pending;
    const status: Status = !verified
        ? 'session'
        : parentId === 0
          ? 'idle'
          : !valid
            ? 'error'
            : visible
              ? read.status
              : 'loading';
    const items = visible ? ((writeVisible ? write.proposal : null) ?? read.items) : null;
    const canOrder =
        status === 'ready' &&
        !busy &&
        !requiresReview &&
        settings.is_editor_or_admin === true &&
        items !== null &&
        items.length > 1 &&
        items.every((item) => item.canEdit);
    const reload = () => {
        if (!current()) {
            refuse();
            return;
        }
        if (operation.current || !valid) return;
        activeRead.current?.controller.abort();
        reading.current = scope;
        readVersion.current += 1;
        setRead((previous) => ({
            scope,
            status: 'loading',
            items: previous.scope === scope ? previous.items : null,
        }));
        setAttempt(readVersion.current);
    };
    const move = async (activeId: string | number, overId: string | number | undefined) => {
        if (!current()) {
            refuse();
            return;
        }
        const base = committed.current;
        if (
            !canOrder ||
            !base ||
            operation.current ||
            review.current === scope ||
            reading.current === scope
        )
            return;
        const from = base.findIndex((item) => item.id === activeId);
        const to = base.findIndex((item) => item.id === overId);
        if (from < 0 || to < 0 || from === to) return;
        const proposal = Object.freeze(arrayMove([...base], from, to));
        const owned = { scope, controller: new AbortController() };
        operation.current = owned;
        setWrite({ scope, pending: true, proposal, requiresReview: false, saved: false });
        const active = () =>
            operation.current === owned &&
            committed.current === base &&
            current() &&
            !owned.controller.signal.aborted;
        try {
            const response = await libraryRestTransport({
                path: 'items/reorder',
                method: 'POST',
                restUrl,
                headers: { 'X-WP-Nonce': session.nonce },
                signal: owned.controller.signal,
                data: {
                    parent_id: scope.parentId,
                    items: proposal.map((item, index) => ({
                        id: item.id,
                        menu_order: index + 1,
                        expected_menu_order: item.menuOrder,
                    })),
                },
            });
            if (!current() && owns()) refuse();
            if (!active()) return;
            if (response.status === 403 && isLibraryReadSessionError(response.data)) {
                refuse();
                return;
            }
            if (!response.ok || response.status !== 200)
                throw new Error('Unconfirmed child order.');
            const ordered = readChildArchiveOrder(response.data, scope.parentId, proposal);
            committed.current = null;
            operation.current = null;
            setRead({ scope, status: 'ready', items: ordered });
            setWrite({ scope, pending: false, proposal: null, requiresReview: false, saved: true });
        } catch {
            if (!active()) return;
            review.current = scope;
            setWrite({ scope, pending: false, proposal, requiresReview: true, saved: false });
        } finally {
            if (operation.current === owned) operation.current = null;
        }
    };
    return {
        status,
        items,
        canOrder,
        busy,
        requiresReview,
        saved: writeVisible && write.saved,
        canCreate: verified && valid,
        reload,
        move,
    };
}
