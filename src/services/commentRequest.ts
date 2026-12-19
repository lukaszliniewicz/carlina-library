import { shareTokenHeaders } from '../hooks/useShareToken';
import { isCurrentEditorSession, type EditorSession } from '../utils/editorSession';
import { readCommentId } from '../utils/commentIdentity';
import { libraryRestTransport } from '../utils/libraryRestTransport';

export interface CommentRequestContext {
    readonly session: Readonly<EditorSession>;
    readonly restUrl: string;
    readonly shareToken: string;
}
type CommentOperation =
    | {
          kind: 'create';
          itemId: number;
          parentId: number;
          content: string;
          type: 'comment' | 'review';
          rating: number;
      }
    | { kind: 'update'; id: number; content: string }
    | { kind: 'delete'; id: number };

export class CommentSessionChanged extends Error {
    constructor() {
        super('The comment session changed.');
    }
}
export const isCurrentCommentContext = (context: CommentRequestContext): boolean =>
    isCurrentEditorSession(context.session) &&
    window.freeLibrarySettings?.rest_url === context.restUrl;
const record = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);
const invalid = () => new Error('The comment request could not be completed.');
const canonicalId = (value: unknown): boolean =>
    typeof value === 'number' && readCommentId(value) === value;
const outcomeKeys = [
    'status',
    'transaction_outcome',
    'comment_saved',
    'comment_id',
    'comments_deleted',
    'activity_comment_ids',
];
const owns = (value: Record<string, unknown>, key: string) =>
    Object.prototype.hasOwnProperty.call(value, key);

const uncertainDetails = (details: Record<string, unknown>, method: 'POST' | 'PUT' | 'DELETE') =>
    Object.keys(details).some((key) => !outcomeKeys.includes(key) || details[key] === undefined) ||
    owns(details, 'transaction_outcome') ||
    (owns(details, 'comment_saved') && (method === 'DELETE' || details.comment_saved !== true)) ||
    (owns(details, 'comments_deleted') &&
        (method !== 'DELETE' || details.comments_deleted !== true)) ||
    (method !== 'DELETE' && owns(details, 'activity_comment_ids')) ||
    (owns(details, 'comment_id') && !canonicalId(details.comment_id));

/** Exactly the existing three endpoints, with no nonce substitution, refresh or replay. */
export async function requestCommentWrite(
    context: CommentRequestContext,
    operation: CommentOperation,
): Promise<unknown> {
    let path: string;
    let method: 'POST' | 'PUT' | 'DELETE';
    let data: Record<string, string | number> | undefined;
    switch (operation.kind) {
        case 'create':
            if (
                !canonicalId(operation.itemId) ||
                !Number.isSafeInteger(operation.parentId) ||
                operation.parentId < 0 ||
                typeof operation.content !== 'string' ||
                !operation.content.trim() ||
                (operation.type !== 'comment' && operation.type !== 'review') ||
                !Number.isInteger(operation.rating) ||
                (operation.type === 'review'
                    ? operation.rating < 1 || operation.rating > 5
                    : operation.rating !== 0)
            )
                throw invalid();
            path = 'comments';
            method = 'POST';
            data = {
                item_id: operation.itemId,
                parent_id: operation.parentId,
                content: operation.content,
                type: operation.type,
                rating: operation.rating,
            };
            break;
        case 'update':
            if (
                !canonicalId(operation.id) ||
                typeof operation.content !== 'string' ||
                !operation.content.trim()
            )
                throw invalid();
            path = `comments/${operation.id}`;
            method = 'PUT';
            data = { content: operation.content };
            break;
        case 'delete':
            if (!canonicalId(operation.id)) throw invalid();
            path = `comments/${operation.id}`;
            method = 'DELETE';
            break;
        default:
            throw invalid();
    }
    if (!isCurrentCommentContext(context)) throw new CommentSessionChanged();
    const expectedStatus = method === 'POST' ? 201 : 200;
    let response: Awaited<ReturnType<typeof libraryRestTransport>>;
    try {
        response = await libraryRestTransport({
            restUrl: context.restUrl,
            path,
            method,
            headers: {
                'X-WP-Nonce': context.session.nonce,
                ...shareTokenHeaders(context.shareToken),
            },
            ...(data === undefined ? {} : { data }),
        });
    } catch {
        throw invalid();
    }
    if (response.ok && response.status === expectedStatus) return response.data;
    const error = invalid();
    const body = response.data;
    if (
        !response.ok &&
        record(body) &&
        typeof body.code === 'string' &&
        record(body.data) &&
        body.data.status === response.status
    ) {
        const details: Record<string, unknown> = {};
        for (const key of outcomeKeys) {
            if (owns(body.data, key)) details[key] = body.data[key];
        }
        Object.assign(error, {
            code: body.code,
            data: details,
            unverifiedOutcome: uncertainDetails(body.data, method),
        });
    }
    throw error;
}
