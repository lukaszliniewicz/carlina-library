import { useState, useMemo, useRef, useLayoutEffect, useCallback } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import CommentForm from './CommentForm';
import StarRating from './StarRating';
import Icon from '../Icon';
import { deleteComment } from '../../services/commentDeletion';
import { isCurrentCommentContext } from '../../services/commentRequest';
import { readEditorSession } from '../../utils/editorSession';
import useShareToken from '../../hooks/useShareToken';
import { useSettings } from '../../contexts/SettingsContext';
import { useNotifications } from '../../contexts/NotificationsContext';
import type { DiscussionComment } from './records';
import type { CommentWriteState } from './useCommentForm';

interface CommentItemProps {
    comment: DiscussionComment;
    itemId: number;
    isCurrentView: () => boolean;
    onReplySuccess?: ((comment: DiscussionComment) => void) | undefined;
    onDelete?: ((commentId: number, removed: boolean) => void) | undefined;
    onUpdate?: ((comment: DiscussionComment) => void) | undefined;
}

const CommentItem = ({
    comment,
    itemId,
    isCurrentView,
    onReplySuccess,
    onDelete,
    onUpdate,
}: CommentItemProps) => {
    const settings = useSettings();
    const shareToken = useShareToken();
    const { isLoggedIn, userId, nonce } = readEditorSession(settings);
    const { notify, confirm } = useNotifications();
    const canManage =
        isLoggedIn && (comment.user_id === userId || settings.is_editor_or_admin === true);
    const off = settings.comments === 'off';
    const pending = comment.status === 'pending';
    const restUrl = settings.rest_url;
    const commentId = comment.id;
    const view = useMemo(
        () => ({
            itemId,
            commentId,
            canManage,
            isCurrentView,
            session: { isLoggedIn, userId, nonce },
            restUrl,
            shareToken,
        }),
        [
            itemId,
            commentId,
            canManage,
            isCurrentView,
            isLoggedIn,
            userId,
            nonce,
            restUrl,
            shareToken,
        ],
    );
    const owner = useRef<typeof view | null>(null);
    useLayoutEffect(() => {
        owner.current = view;
        return () => {
            if (owner.current === view) owner.current = null;
        };
    }, [view]);
    const ownsView = useCallback(
        () => owner.current === view && view.isCurrentView() && isCurrentCommentContext(view),
        [view],
    );
    type Intent = { view: typeof view; kind: 'reply' | 'edit' };
    type Write = { view: typeof view; operation: object; state: 'pending' | 'held' };
    const composerRef = useRef<Intent | null>(null);
    const [composer, setComposer] = useState<Intent | null>(null);
    const writeRef = useRef<Write | null>(null);
    const [write, setWrite] = useState<Write | null>(null);
    const activeComposer = composer?.view === view ? composer : null;
    const activeWrite = write?.view === view ? write : null;
    const reportWrite = useCallback(
        (operation: object, state: CommentWriteState): boolean => {
            if (!ownsView()) return false;
            const existing = writeRef.current;
            if (state === 'pending') {
                if (existing?.view === view) return false;
                const next: Write = { view, operation, state };
                writeRef.current = next;
                setWrite(next);
                return true;
            }
            if (existing?.view !== view || existing.operation !== operation) return false;
            const next: Write | null = state === 'held' ? { view, operation, state } : null;
            writeRef.current = next;
            setWrite(next);
            return true;
        },
        [view, ownsView],
    );
    const openComposer = (kind: Intent['kind']) => {
        if (!ownsView() || writeRef.current?.view === view || composerRef.current?.view === view)
            return;
        const intent: Intent = { view, kind };
        composerRef.current = intent;
        setComposer(intent);
    };
    const closeComposer = (intent: Intent) => {
        if (!ownsView() || composerRef.current !== intent || writeRef.current?.state === 'held')
            return;
        composerRef.current = null;
        setComposer((previous) => (previous === intent ? null : previous));
    };
    const composerSuccess = (intent: Intent, result: DiscussionComment) => {
        if (!ownsView() || composerRef.current !== intent) return;
        if (intent.kind === 'edit') onUpdate?.(result);
        else onReplySuccess?.(result);
    };
    const deletionContext = useMemo(
        () => ({ view, content: comment.content }),
        [view, comment.content],
    );
    const deletionOwner = useRef<typeof deletionContext | null>(null);
    const pendingDeletion = useRef<object | null>(null);
    const [deletionHold, setDeletionHold] = useState<{
        view: typeof view;
        kind: 'deleted' | 'removed' | 'unverified';
    } | null>(null);
    useLayoutEffect(() => {
        deletionOwner.current = deletionContext;
        return () => {
            if (deletionOwner.current === deletionContext) deletionOwner.current = null;
        };
    }, [deletionContext]);
    const heldDeletion = deletionHold?.view === view ? deletionHold.kind : null;
    const deletionMessage =
        heldDeletion === 'deleted'
            ? __(
                  'This comment was deleted. Refresh this page to update the discussion.',
                  'free-library',
              )
            : heldDeletion === 'removed'
              ? __(
                    'This comment was removed. Refresh this page to update the discussion.',
                    'free-library',
                )
              : heldDeletion === 'unverified'
                ? __(
                      'Deletion could not be confirmed. Refresh this page before trying again.',
                      'free-library',
                  )
                : '';
    const handleDelete = async () => {
        if (
            !view.canManage ||
            !ownsView() ||
            deletionOwner.current !== deletionContext ||
            composerRef.current?.view === view ||
            writeRef.current?.view === view
        )
            return;
        const operation = {};
        if (!reportWrite(operation, 'pending')) return;
        pendingDeletion.current = operation;
        const current = () =>
            ownsView() &&
            deletionOwner.current === deletionContext &&
            pendingDeletion.current === operation;
        let submitted = false;
        let deleted = false;
        let held = false;
        const requireReview = () => {
            held = true;
            setDeletionHold({ view, kind: 'unverified' });
            notify(
                __(
                    'Deletion could not be confirmed. Refresh this page before trying again.',
                    'free-library',
                ),
                'error',
            );
        };
        const replyCount = comment.children.length;
        const confirmation =
            replyCount > 0
                ? sprintf(
                      /* translators: %d: number of replies that will stay visible. */
                      _n(
                          'Delete this comment? %d reply will stay visible.',
                          'Delete this comment? %d replies will stay visible.',
                          replyCount,
                          'free-library',
                      ),
                      replyCount,
                  )
                : __('Are you sure you want to delete this comment?', 'free-library');
        try {
            if (
                (await confirm({
                    message: confirmation,
                    destructive: true,
                    confirmLabel: __('Delete', 'free-library'),
                    cancelLabel: __('Cancel', 'free-library'),
                })) !== true ||
                !current()
            )
                return;
            submitted = true;
            const outcome = await deleteComment(commentId, itemId, view);
            if (!current()) return;
            if (outcome.kind === 'unverified') {
                requireReview();
                return;
            }
            if (outcome.kind === 'refused') {
                notify(__('Failed to delete comment', 'free-library'), 'error');
                return;
            }
            deleted = true;
            held = true;
            const keepsReplies = comment.children.length > 0;
            setDeletionHold({ view, kind: keepsReplies ? 'removed' : 'deleted' });
            if (outcome.activity === 'unverified')
                notify(
                    __(
                        'Comments were deleted, but public activity removal could not be verified.',
                        'free-library',
                    ),
                    'info',
                );
            onDelete?.(commentId, keepsReplies);
        } catch {
            if (current() && submitted) {
                if (deleted)
                    notify(
                        __(
                            'This comment was deleted. Refresh this page to update the discussion.',
                            'free-library',
                        ),
                        'info',
                    );
                else requireReview();
            }
        } finally {
            if (pendingDeletion.current === operation) pendingDeletion.current = null;
            reportWrite(operation, held ? 'held' : 'idle');
        }
    };
    const renderComposer = (intent: Intent) => (
        <CommentForm
            itemId={itemId}
            parentId={intent.kind === 'edit' ? (comment.parent_id ?? 0) : comment.id}
            {...(intent.kind === 'edit'
                ? {
                      commentId: comment.id,
                      initialContent: comment.content,
                      initialRating: comment.rating ?? 0,
                      initialType:
                          comment.type === 'review' ? ('review' as const) : ('comment' as const),
                  }
                : {})}
            isCurrentView={ownsView}
            onSuccess={(result) => composerSuccess(intent, result)}
            onCancel={() => closeComposer(intent)}
            onWriteState={reportWrite}
            blocked={activeWrite !== null}
        />
    );
    const actionsDisabled =
        activeComposer !== null ||
        activeWrite !== null ||
        !isCurrentView() ||
        !isCurrentCommentContext(view);
    if (comment.status === 'removed') {
        return (
            <div className="mb-6 free-library-comment-item">
                <div className="fl-bg-sunken p-4 rounded-lg border fl-border-border">
                    <p className="text-sm italic fl-text-muted">
                        {__('This comment has been removed.', 'free-library')}
                    </p>
                </div>
                {comment.children.length > 0 && (
                    <div className="mt-4 ms-4 ps-4 border-s-2 fl-border-border">
                        {comment.children.map((reply) => (
                            <CommentItem
                                key={reply.id}
                                comment={reply}
                                itemId={itemId}
                                isCurrentView={isCurrentView}
                                onReplySuccess={onReplySuccess}
                                onDelete={onDelete}
                                onUpdate={onUpdate}
                            />
                        ))}
                    </div>
                )}
            </div>
        );
    }
    return (
        <div className="mb-6 free-library-comment-item">
            <div className="flex gap-4">
                <div className="flex-shrink-0">
                    {comment.author_avatar_url ? (
                        <img
                            src={comment.author_avatar_url}
                            alt=""
                            loading="lazy"
                            decoding="async"
                            className="w-10 !h-10 rounded-full border fl-border-border object-cover"
                        />
                    ) : (
                        <span
                            className="w-10 h-10 flex items-center justify-center rounded-full border fl-border-border fl-bg-surface fl-text-muted"
                            aria-hidden="true"
                        >
                            <Icon name="admin-users" />
                        </span>
                    )}
                </div>
                <div className="flex-grow min-w-0">
                    <div className="fl-bg-sunken p-4 rounded-lg border fl-border-border">
                        {activeComposer?.kind === 'edit' ? (
                            renderComposer(activeComposer)
                        ) : (
                            <>
                                <div className="flex justify-between items-start gap-2 mb-2">
                                    <div>
                                        <span className="font-bold fl-text-text me-2">
                                            {comment.author_name}
                                        </span>
                                        <span className="text-xs fl-text-muted">
                                            {comment.date_formatted}
                                        </span>
                                    </div>
                                    {comment.type === 'review' && (comment.rating ?? 0) > 0 && (
                                        <StarRating rating={comment.rating ?? 0} readOnly />
                                    )}
                                </div>
                                {pending && (
                                    <p className="mb-2 text-sm fl-text-muted">
                                        {comment.user_id === userId
                                            ? __(
                                                  'Only you and the editors can see this until an editor has approved it.',
                                                  'free-library',
                                              )
                                            : __('Waits for approval.', 'free-library')}
                                    </p>
                                )}
                                <div
                                    className="prose prose-sm max-w-none fl-text-text mb-2"
                                    dangerouslySetInnerHTML={{ __html: comment.content }}
                                />
                                <div className="flex gap-3 text-xs font-medium fl-text-muted">
                                    {isLoggedIn && !off && !pending && (
                                        <button
                                            type="button"
                                            onClick={() => openComposer('reply')}
                                            disabled={actionsDisabled}
                                            className="hover:fl-text-link hover:underline"
                                        >
                                            {__('Reply', 'free-library')}
                                        </button>
                                    )}
                                    {canManage && (
                                        <>
                                            {!off && (
                                                <button
                                                    type="button"
                                                    onClick={() => openComposer('edit')}
                                                    disabled={actionsDisabled}
                                                    className="hover:fl-text-link hover:underline"
                                                >
                                                    {__('Edit', 'free-library')}
                                                </button>
                                            )}
                                            <button
                                                type="button"
                                                onClick={() => void handleDelete()}
                                                aria-busy={
                                                    activeWrite?.state === 'pending' &&
                                                    pendingDeletion.current !== null
                                                }
                                                disabled={actionsDisabled}
                                                className="hover:fl-text-danger hover:underline"
                                            >
                                                {__('Delete', 'free-library')}
                                            </button>
                                        </>
                                    )}
                                </div>
                                {deletionMessage && (
                                    <p role="status" className="mt-2 text-sm fl-text-muted">
                                        {deletionMessage}
                                    </p>
                                )}
                            </>
                        )}
                    </div>
                    {activeComposer?.kind === 'reply' && (
                        <div className="mt-4 ms-4">{renderComposer(activeComposer)}</div>
                    )}
                    {comment.children.length > 0 && (
                        <div className="mt-4 ms-4 ps-4 border-s-2 fl-border-border">
                            {comment.children.map((reply) => (
                                <CommentItem
                                    key={reply.id}
                                    comment={reply}
                                    itemId={itemId}
                                    isCurrentView={isCurrentView}
                                    onReplySuccess={onReplySuccess}
                                    onDelete={onDelete}
                                    onUpdate={onUpdate}
                                />
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
};
export default CommentItem;
