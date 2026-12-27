import { __ } from '@wordpress/i18n';
import useShareToken from '../../hooks/useShareToken';
import { useSettings } from '../../contexts/SettingsContext';
import { readEditorSession } from '../../utils/editorSession';
import { readCommentId } from '../../utils/commentIdentity';
import CommentForm from './CommentForm';
import CommentItem from './CommentItem';
import Icon from '../Icon';
import { CommentsSkeleton } from '../ui/Skeleton';
import type { DiscussionComment } from './records';
import {
    appendDiscussionComment,
    markDiscussionCommentRemoved,
    removeDiscussionComment,
    replaceDiscussionComment,
} from './tree';
import { useDiscussionRead } from './useDiscussionRead';

const CommentsSection = ({ itemId }: { itemId: number }) => {
    const settings = useSettings();
    const shareToken = useShareToken();
    const off = settings.comments === 'off';
    const { status, comments, current, refresh, updateThread } = useDiscussionRead({
        itemId,
        session: readEditorSession(settings),
        restUrl: settings.rest_url,
        shareToken,
    });
    const handleNewComment = (comment: DiscussionComment) => {
        if (!current()) return;
        updateThread((previous) => appendDiscussionComment(previous, comment));
    };
    const handleDelete = (value: number | string, removed = false) => {
        const id = readCommentId(value);
        if (id !== null && current())
            updateThread((previous) =>
                removed
                    ? markDiscussionCommentRemoved(previous, id)
                    : removeDiscussionComment(previous, id),
            );
    };
    const handleUpdate = (comment: DiscussionComment) => {
        if (!current()) return;
        updateThread((previous) =>
            comment.status === 'removed'
                ? removeDiscussionComment(previous, comment.id)
                : replaceDiscussionComment(previous, comment),
        );
    };
    if (status === 'loading')
        return <CommentsSkeleton label={__('Loading discussion...', 'free-library')} />;
    if (status === 'error' || status === 'session')
        return (
            <div className="py-8 text-center fl-text-muted">
                <p role="alert">
                    {status === 'session'
                        ? __(
                              'Your session could not be verified. Reload the library to continue.',
                              'free-library',
                          )
                        : __('Could not load the discussion.', 'free-library')}
                </p>
                <button
                    type="button"
                    className="button mt-2"
                    onClick={status === 'session' ? () => window.location.reload() : refresh}
                >
                    {status === 'session'
                        ? __('Reload library', 'free-library')
                        : __('Retry', 'free-library')}
                </button>
            </div>
        );
    if (off && !comments.length) return null;
    return (
        <div className="mt-12 pt-8 border-t fl-border-border">
            <h3 className="text-2xl font-bold mb-6 fl-text-text">
                {__('Discussion & Reviews', 'free-library')}
            </h3>
            {off ? (
                <p className="text-sm fl-text-muted">
                    {__('New comments are switched off.', 'free-library')}
                </p>
            ) : (
                <CommentForm itemId={itemId} isCurrentView={current} onSuccess={handleNewComment} />
            )}
            <div className="space-y-2 mt-8">
                {comments.length ? (
                    comments.map((comment) => (
                        <CommentItem
                            key={comment.id}
                            comment={comment}
                            itemId={itemId}
                            isCurrentView={current}
                            onReplySuccess={handleNewComment}
                            onDelete={handleDelete}
                            onUpdate={handleUpdate}
                        />
                    ))
                ) : (
                    <div className="text-center py-8 fl-text-muted fl-bg-sunken rounded-lg">
                        <Icon name="format-chat" className="text-4xl mb-2 opacity-50" />
                        <p>
                            {__(
                                'No comments yet. Be the first to share your thoughts!',
                                'free-library',
                            )}
                        </p>
                    </div>
                )}
            </div>
        </div>
    );
};
export default CommentsSection;
