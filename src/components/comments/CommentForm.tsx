import { useId } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import StarRating from './StarRating';
import { MAX_COMMENT_LENGTH, useCommentForm, type CommentFormOptions } from './useCommentForm';

const CommentForm = (options: CommentFormOptions) => {
    const { parentId = 0, commentId, onCancel } = options;
    const editing = commentId !== undefined;
    const form = useCommentForm(options);
    const { content, rating, type, isSubmitting, visibleError, setContent, setRating, setType } =
        form;
    const disabled = isSubmitting || form.completionBlocked;
    const fieldIdPrefix = useId();
    const commentTypeId = `${fieldIdPrefix}-comment`;
    const reviewTypeId = `${fieldIdPrefix}-review`;
    const errorId = `${fieldIdPrefix}-error`;
    if (!form.isLoggedIn) {
        return (
            <div className="fl-bg-sunken p-4 rounded border fl-border-border text-center">
                <p className="fl-text-muted">
                    {__('Please log in to leave a comment or review.', 'free-library')}
                </p>
            </div>
        );
    }

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                void form.submit();
            }}
            className="mb-6 fl-bg-surface p-4 rounded-lg border fl-border-border shadow-sm animate-fade-in"
        >
            {visibleError && (
                <div id={errorId} role="alert" className="mb-4 fl-text-danger text-sm">
                    {visibleError}
                </div>
            )}

            {/* Hide type selector if replying or editing (keep original type) */}
            {!parentId && !editing && (
                <div className="fl-comment-type mb-4 flex gap-4">
                    <label
                        htmlFor={commentTypeId}
                        className="inline-flex items-center gap-2 cursor-pointer leading-none"
                    >
                        <input
                            id={commentTypeId}
                            type="radio"
                            name={`${fieldIdPrefix}-comment-type`}
                            checked={type === 'comment'}
                            disabled={disabled}
                            onChange={() => setType('comment')}
                            className="m-0 h-4 w-4 shrink-0"
                        />
                        {__('Comment', 'free-library')}
                    </label>
                    <label
                        htmlFor={reviewTypeId}
                        className="inline-flex items-center gap-2 cursor-pointer leading-none"
                    >
                        <input
                            id={reviewTypeId}
                            type="radio"
                            name={`${fieldIdPrefix}-comment-type`}
                            checked={type === 'review'}
                            disabled={disabled}
                            onChange={() => setType('review')}
                            className="m-0 h-4 w-4 shrink-0"
                        />
                        {__('Review', 'free-library')}
                    </label>
                </div>
            )}

            {type === 'review' && !parentId && (
                <div className="mb-4">
                    <div className="block text-sm font-medium mb-1 fl-text-text">
                        {__('Rating', 'free-library')}
                    </div>
                    <StarRating
                        rating={rating}
                        onChange={setRating}
                        readOnly={editing || disabled}
                    />
                </div>
            )}

            <div className="mb-4">
                <textarea
                    aria-label={__('Comment content', 'free-library')}
                    aria-describedby={visibleError ? errorId : undefined}
                    value={content}
                    maxLength={MAX_COMMENT_LENGTH}
                    readOnly={disabled}
                    onChange={(e) => setContent(e.target.value)}
                    placeholder={
                        parentId
                            ? __('Write a reply...', 'free-library')
                            : type === 'review'
                              ? __('Write your review...', 'free-library')
                              : __('Write a comment...', 'free-library')
                    }
                    className="w-full p-3 border fl-border-control-border rounded focus:fl-border-focus focus:ring-1 focus:fl-ring-focus min-h-[100px]"
                    required
                />
            </div>

            <div className="flex justify-end gap-2">
                {onCancel && (
                    <button
                        type="button"
                        onClick={onCancel}
                        className="px-4 py-2 border fl-border-control-border rounded fl-text-text hover:fl-bg-sunken"
                        disabled={disabled}
                    >
                        {__('Cancel', 'free-library')}
                    </button>
                )}
                <button type="submit" className="button button-primary" disabled={disabled}>
                    {isSubmitting
                        ? __('Processing...', 'free-library')
                        : editing
                          ? __('Update', 'free-library')
                          : parentId
                            ? __('Reply', 'free-library')
                            : __('Post', 'free-library')}
                </button>
            </div>
        </form>
    );
};

export default CommentForm;
