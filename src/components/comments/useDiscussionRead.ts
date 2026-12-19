import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { shareTokenHeaders } from '../../hooks/useShareToken';
import { isCurrentReadSession, readSessionHeaders } from '../../utils/editorSession';
import { readCommentId } from '../../utils/commentIdentity';
import { isLibraryReadSessionError, libraryReadRequest } from '../../utils/libraryReadRequest';
import type { CommentRequestContext } from '../../services/commentRequest';
import { readDiscussionTree, type DiscussionComment } from './records';

interface DiscussionContext extends CommentRequestContext {
    readonly itemId: number;
}
type Status = 'loading' | 'ready' | 'error' | 'session';
interface Scope extends DiscussionContext {
    readonly attempt: number;
}
interface Thread {
    scope: Scope;
    status: Status;
    comments: readonly DiscussionComment[];
}
const empty = (scope: Scope, status: Status): Thread => ({ scope, status, comments: [] });

/** Own a checked complete discussion, including callbacks from its mounted children. */
export function useDiscussionRead(context: DiscussionContext) {
    const [attempt, setAttempt] = useState(0);
    const { itemId, restUrl, shareToken } = context;
    const { isLoggedIn, userId, nonce } = context.session;
    const scope = useMemo<Scope>(
        () => ({ itemId, restUrl, shareToken, session: { isLoggedIn, userId, nonce }, attempt }),
        [itemId, restUrl, shareToken, isLoggedIn, userId, nonce, attempt],
    );
    const owner = useRef<Scope | null>(null);
    const refused = useRef<Scope | null>(null);
    const ownsScope = useCallback(
        () =>
            owner.current === scope &&
            isCurrentReadSession(scope.session) &&
            window.freeLibrarySettings?.rest_url === scope.restUrl,
        [scope],
    );
    const current = useCallback(() => ownsScope() && refused.current !== scope, [ownsScope, scope]);
    const [thread, setThread] = useState<Thread>(() => empty(scope, 'loading'));
    useLayoutEffect(() => {
        owner.current = scope;
        return () => {
            if (owner.current === scope) owner.current = null;
        };
    }, [scope]);
    useEffect(() => {
        const controller = new AbortController();
        const active = () => current() && !controller.signal.aborted;
        if (!current()) return () => controller.abort();
        if (typeof scope.itemId !== 'number' || readCommentId(scope.itemId) !== scope.itemId) {
            setThread((previous) => (active() ? empty(scope, 'error') : previous));
            return () => controller.abort();
        }
        setThread((previous) => (active() ? empty(scope, 'loading') : previous));
        void libraryReadRequest({
            path: `comments?item_id=${scope.itemId}`,
            restUrl: scope.restUrl,
            headers: {
                ...readSessionHeaders(scope.session),
                ...shareTokenHeaders(scope.shareToken),
            },
            signal: controller.signal,
        })
            .then((value) => {
                if (!active()) return;
                const comments = readDiscussionTree(value, scope.itemId);
                setThread((previous) =>
                    active() ? { scope, status: 'ready', comments } : previous,
                );
            })
            .catch((error: unknown) => {
                if (!active()) return;
                if (isLibraryReadSessionError(error)) {
                    refused.current = scope;
                    setThread((previous) => (ownsScope() ? empty(scope, 'session') : previous));
                } else setThread((previous) => (active() ? empty(scope, 'error') : previous));
            });
        return () => controller.abort();
    }, [current, ownsScope, scope]);
    const verified =
        isCurrentReadSession(scope.session) &&
        window.freeLibrarySettings?.rest_url === scope.restUrl &&
        refused.current !== scope;
    const visible = verified && thread.scope === scope;
    const status: Status = !verified ? 'session' : visible ? thread.status : 'loading';
    return {
        status,
        comments: visible ? thread.comments : [],
        current,
        refresh: () => {
            if (!current()) return;
            owner.current = null;
            setAttempt((previous) => previous + 1);
        },
        updateThread: (
            update: (comments: readonly DiscussionComment[]) => readonly DiscussionComment[],
        ) => {
            setThread((previous) =>
                current() && previous.scope === scope && previous.status === 'ready'
                    ? { ...previous, comments: update(previous.comments) }
                    : previous,
            );
        },
    };
}
