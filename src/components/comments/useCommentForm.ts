import { useLayoutEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useSettings } from '../../contexts/SettingsContext';
import useShareToken from '../../hooks/useShareToken';
import { readEditorSession } from '../../utils/editorSession';
import { readCommentId } from '../../utils/commentIdentity';
import { isLibraryReadSessionError } from '../../utils/libraryReadRequest';
import {
    CommentSessionChanged,
    isCurrentCommentContext,
    requestCommentWrite,
    type CommentRequestContext,
} from '../../services/commentRequest';
import { readDiscussionPostimage, type DiscussionComment } from './records';

/** The server's comments.content bound; maxLength counts characters, not bytes. */
export const MAX_COMMENT_LENGTH = 65535;

export type CommentWriteState = 'pending' | 'idle' | 'held';
export interface CommentFormOptions {
    itemId: number;
    parentId?: number;
    commentId?: number | string;
    initialContent?: string;
    initialRating?: number;
    initialType?: 'comment' | 'review';
    isCurrentView: () => boolean;
    onSuccess: (comment: DiscussionComment) => void;
    onCancel?: () => void;
    onWriteState?: (operation: object, state: CommentWriteState) => boolean;
    blocked?: boolean;
}
interface Scope extends CommentRequestContext {
    readonly itemId: number;
    readonly parentId: number;
    readonly commentId: number | null;
    readonly editing: boolean;
    readonly initialContent: string;
    readonly initialRating: number;
    readonly initialType: 'comment' | 'review';
    readonly isCurrentView: () => boolean;
}
interface Draft {
    scope: Scope;
    content: string;
    rating: number;
    type: 'comment' | 'review';
}
type Hold = 'saved' | 'unverified' | 'session';
const initialDraft = (scope: Scope): Draft => ({
    scope,
    content: scope.initialContent,
    rating: scope.initialRating,
    type: scope.initialType,
});
const record = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);
const refusals: Readonly<Record<string, readonly number[] | undefined>> = {
    bad_request: [400],
    comment_content_too_long: [400],
    invalid_comment_parent: [400, 409],
    comment_depth_limit: [409],
    rest_not_logged_in: [401],
    rest_forbidden: [403],
    comments_off: [403],
    rest_not_found: [404],
    not_found: [404],
    comment_tree_invalid: [409],
    comment_transaction_not_owned: [500],
    comment_storage_not_transactional: [503],
    db_error: [500],
};
function completion(error: unknown, id: number | null): Hold | null {
    if (!record(error)) return null;
    if (error.unverifiedOutcome === true) return 'unverified';
    if (!record(error.data)) return null;
    if (Object.prototype.hasOwnProperty.call(error.data, 'transaction_outcome'))
        return 'unverified';
    if (
        error.data.comment_saved === true &&
        typeof error.data.comment_id === 'number' &&
        readCommentId(error.data.comment_id) === error.data.comment_id &&
        (id === null || id === error.data.comment_id)
    )
        return 'saved';
    return null;
}
function refused(error: unknown): boolean {
    if (
        !record(error) ||
        error.unverifiedOutcome === true ||
        typeof error.code !== 'string' ||
        !record(error.data)
    )
        return false;
    if (Object.keys(error.data).some((key) => key !== 'status')) return false;
    return (
        typeof error.data.status === 'number' &&
        Boolean(refusals[error.code]?.includes(error.data.status))
    );
}

function failureSentence(failure: unknown): string {
    const code = record(failure) ? failure.code : '';
    if (code === 'comment_content_too_long')
        return __('Your comment is too long. Shorten it and try again.', 'free-library');
    if (code === 'comments_off')
        return __('Comments are switched off in this library.', 'free-library');
    return __('Failed to post comment.', 'free-library');
}

/** Keep one submitted draft/acknowledgement attached to its exact current owner. */
export function useCommentForm(options: CommentFormOptions) {
    const settings = useSettings();
    const shareToken = useShareToken();
    const { isLoggedIn, userId, nonce } = readEditorSession(settings);
    const restUrl = settings.rest_url;
    const {
        itemId,
        parentId = 0,
        commentId,
        initialContent = '',
        initialRating = 0,
        initialType = 'comment',
        isCurrentView,
    } = options;
    const editing = commentId !== undefined;
    const targetId = readCommentId(commentId);
    const scope = useMemo<Scope>(
        () => ({
            itemId,
            parentId,
            commentId: targetId,
            editing,
            initialContent,
            initialRating,
            initialType,
            isCurrentView,
            session: { isLoggedIn, userId, nonce },
            restUrl,
            shareToken,
        }),
        [
            itemId,
            parentId,
            targetId,
            editing,
            initialContent,
            initialRating,
            initialType,
            isCurrentView,
            isLoggedIn,
            userId,
            nonce,
            restUrl,
            shareToken,
        ],
    );
    const owner = useRef<Scope | null>(null);
    const pending = useRef<{ scope: Scope; operation: object; finished: boolean } | null>(null);
    const held = useRef<{ scope: Scope; kind: Hold } | null>(null);
    const [draft, setDraft] = useState<Draft>(() => initialDraft(scope));
    const [error, setError] = useState<{ scope: Scope; message: string } | null>(null);
    const [hold, setHold] = useState<{ scope: Scope; kind: Hold } | null>(null);
    const [pendingView, setPendingView] = useState<{ scope: Scope; operation: object } | null>(
        null,
    );
    useLayoutEffect(() => {
        owner.current = scope;
        return () => {
            if (owner.current === scope) owner.current = null;
        };
    }, [scope]);
    useLayoutEffect(() => {
        const lease = pending.current;
        if (
            lease?.finished &&
            (lease.scope !== scope || pendingView?.operation !== lease.operation)
        )
            pending.current = null;
    }, [scope, pendingView]);
    const current = () =>
        owner.current === scope && scope.isCurrentView() && isCurrentCommentContext(scope);
    const globalSession = readEditorSession(window.freeLibrarySettings);
    const samePrincipal =
        globalSession.isLoggedIn === scope.session.isLoggedIn &&
        globalSession.userId === scope.session.userId;
    const verified = scope.isCurrentView() && isCurrentCommentContext(scope);
    const activeDraft = draft.scope === scope ? draft : initialDraft(scope);
    const activeHold = hold?.scope === scope ? hold.kind : null;
    const isSubmitting = pendingView?.scope === scope;
    const completionBlocked = activeHold !== null || !verified || options.blocked === true;
    const markHold = (kind: Hold) => {
        if (owner.current !== scope) return;
        held.current = { scope, kind };
        setHold({ scope, kind });
    };
    const visibleError =
        !verified || activeHold === 'session'
            ? samePrincipal
                ? __(
                      'Your session could not be verified. Copy your draft and reload the library before trying again.',
                      'free-library',
                  )
                : __(
                      'Your session could not be verified. Reload the library to continue.',
                      'free-library',
                  )
            : activeHold === 'saved'
              ? __(
                    'Your comment was saved, but could not be reloaded. Refresh this page before trying again.',
                    'free-library',
                )
              : activeHold === 'unverified'
                ? __(
                      'Saving your comment could not be confirmed. Refresh this page before trying again.',
                      'free-library',
                  )
                : error?.scope === scope
                  ? error.message
                  : '';
    const editDraft = (update: (value: Draft) => Draft) => {
        if (!current() || completionBlocked || pending.current?.scope === scope) return;
        setDraft((previous) =>
            current() && pending.current?.scope !== scope
                ? update(previous.scope === scope ? previous : initialDraft(scope))
                : previous,
        );
    };
    const submit = async () => {
        if (!current()) {
            if (owner.current === scope) markHold('session');
            return;
        }
        if (
            pending.current?.scope === scope ||
            held.current?.scope === scope ||
            completionBlocked ||
            !activeDraft.content.trim()
        )
            return;
        if (
            readCommentId(scope.itemId) !== scope.itemId ||
            !Number.isSafeInteger(scope.parentId) ||
            scope.parentId < 0 ||
            (scope.editing && scope.commentId === null)
        ) {
            setError({ scope, message: __('Failed to post comment.', 'free-library') });
            return;
        }
        if (
            !scope.editing &&
            activeDraft.type === 'review' &&
            (activeDraft.rating < 1 || activeDraft.rating > 5)
        ) {
            setError({
                scope,
                message: __('Please provide a rating for your review.', 'free-library'),
            });
            return;
        }
        const lease = { scope, operation: {}, finished: false };
        pending.current = lease;
        setPendingView(lease);
        setError(null);
        let submitted = false;
        let confirmed = false;
        let reported = false;
        try {
            if (options.onWriteState?.(lease.operation, 'pending') === false) return;
            reported = true;
            if (!current()) throw new CommentSessionChanged();
            submitted = true;
            const result =
                scope.editing && scope.commentId !== null
                    ? await requestCommentWrite(scope, {
                          kind: 'update',
                          id: scope.commentId,
                          content: activeDraft.content,
                      })
                    : await requestCommentWrite(scope, {
                          kind: 'create',
                          itemId: scope.itemId,
                          parentId: scope.parentId,
                          content: activeDraft.content,
                          type: activeDraft.type,
                          rating: activeDraft.type === 'review' ? activeDraft.rating : 0,
                      });
            if (!current()) return;
            const comment = readDiscussionPostimage(result, scope.itemId, {
                parentId: scope.parentId,
                ...(scope.editing && scope.commentId !== null
                    ? { id: scope.commentId }
                    : { userId: scope.session.userId }),
            });
            if (
                !scope.editing &&
                (!['approved', 'pending'].includes(comment.status) ||
                    comment.type !== activeDraft.type ||
                    comment.rating !== (activeDraft.type === 'review' ? activeDraft.rating : 0))
            )
                throw new Error('Invalid create acknowledgement.');
            confirmed = true;
            options.onSuccess(comment);
            if (!current()) return;
            options.onCancel?.();
            if (current() && !scope.editing)
                setDraft({ scope, content: '', rating: 0, type: 'comment' });
        } catch (failure: unknown) {
            if (!current()) return;
            if (confirmed) markHold('saved');
            else if (failure instanceof CommentSessionChanged || isLibraryReadSessionError(failure))
                markHold('session');
            else {
                const kind = completion(failure, scope.editing ? scope.commentId : null);
                if (kind) markHold(kind);
                else if (submitted && !refused(failure)) markHold('unverified');
                else
                    setError({
                        scope,
                        message: failureSentence(failure),
                    });
            }
        } finally {
            if (pending.current === lease) {
                lease.finished = true;
                if (owner.current === scope)
                    setPendingView((previous) =>
                        previous?.operation === lease.operation ? null : previous,
                    );
            }
            if (reported) {
                try {
                    options.onWriteState?.(
                        lease.operation,
                        held.current?.scope === scope ? 'held' : 'idle',
                    );
                } catch {
                    if (current()) markHold(confirmed ? 'saved' : 'unverified');
                }
            }
        }
    };
    return {
        isLoggedIn,
        content: samePrincipal ? activeDraft.content : '',
        rating: samePrincipal ? activeDraft.rating : 0,
        type: activeDraft.type,
        isSubmitting,
        completionBlocked,
        visibleError,
        submit,
        setContent: (content: string) => editDraft((previous) => ({ ...previous, content })),
        setRating: (rating: number) => editDraft((previous) => ({ ...previous, rating })),
        setType: (type: 'comment' | 'review') => editDraft((previous) => ({ ...previous, type })),
    };
}
