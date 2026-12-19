import { readCommentId } from '../utils/commentIdentity';
import {
    CommentSessionChanged,
    requestCommentWrite,
    type CommentRequestContext,
} from './commentRequest';

export type CommentDeletionOutcome =
    | { kind: 'deleted'; activity: 'complete' | 'unverified' }
    | { kind: 'refused' }
    | { kind: 'unverified' };

const isRecord = (value: unknown): value is Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value);

const refusalStatuses: Readonly<Record<string, number | undefined>> = {
    rest_not_logged_in: 401,
    rest_cookie_invalid_nonce: 403,
    rest_not_found: 404,
    not_found: 404,
    comment_tree_invalid: 409,
    comment_transaction_not_owned: 500,
    comment_storage_not_transactional: 503,
    db_error: 500,
};

/** Interpret only this endpoint's exact primary acknowledgement or finite refusal. */
export async function deleteComment(
    id: number,
    itemId: number,
    context: CommentRequestContext,
): Promise<CommentDeletionOutcome> {
    if (readCommentId(id) !== id || readCommentId(itemId) !== itemId) return { kind: 'unverified' };
    try {
        const result = await requestCommentWrite(context, { kind: 'delete', id });
        return isRecord(result) &&
            readCommentId(result.id) === id &&
            readCommentId(result.item_id) === itemId &&
            result.code === undefined &&
            !Object.prototype.hasOwnProperty.call(result, 'transaction_outcome')
            ? { kind: 'deleted', activity: 'complete' }
            : { kind: 'unverified' };
    } catch (error) {
        if (error instanceof CommentSessionChanged) return { kind: 'refused' };
        if (!isRecord(error) || error.unverifiedOutcome === true || !isRecord(error.data))
            return { kind: 'unverified' };
        if (Object.prototype.hasOwnProperty.call(error.data, 'transaction_outcome'))
            return { kind: 'unverified' };
        if (
            error.code === 'comment_activity_cleanup_failed' &&
            error.data.status === 500 &&
            error.data.comments_deleted === true &&
            typeof error.data.comment_id === 'number' &&
            error.data.comment_id === id
        )
            return { kind: 'deleted', activity: 'unverified' };
        if (
            error.code === 'comment_response_unavailable' &&
            error.data.status === 500 &&
            error.data.comments_deleted === true &&
            typeof error.data.comment_id === 'number' &&
            error.data.comment_id === id &&
            !Object.prototype.hasOwnProperty.call(error.data, 'activity_comment_ids')
        )
            return { kind: 'deleted', activity: 'complete' };
        if (Object.keys(error.data).some((key) => key !== 'status')) return { kind: 'unverified' };
        const status = typeof error.code === 'string' ? refusalStatuses[error.code] : undefined;
        return status !== undefined && status === error.data.status
            ? { kind: 'refused' }
            : { kind: 'unverified' };
    }
}
