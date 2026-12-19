import { isCurrentEditorSession, type EditorSession } from '../utils/editorSession';
import { libraryRestTransport } from '../utils/libraryRestTransport';
import { isRecord } from '../utils/records';

export type ModerationAction = 'approve' | 'reject';
export type ModerationOutcome = 'confirmed' | 'session' | 'rejected' | 'unconfirmed';
interface Request {
    readonly id: number;
    readonly action: ModerationAction;
    readonly session: Readonly<EditorSession>;
    readonly restUrl: string;
    readonly signal: AbortSignal;
}

/** Exactly one existing transition POST. A failed delivery is never an idempotent retry. */
export async function moderateSubmission(request: Request): Promise<ModerationOutcome> {
    const { id, action, restUrl, signal } = request;
    const session = { ...request.session };
    if (
        !Number.isSafeInteger(id) ||
        id <= 0 ||
        (action !== 'approve' && action !== 'reject') ||
        signal.aborted ||
        !isCurrentEditorSession(session) ||
        window.freeLibrarySettings?.rest_url !== restUrl
    )
        return 'session';
    try {
        const response = await libraryRestTransport({
            restUrl,
            path: `moderation/submissions/${id}/${action}`,
            method: 'POST',
            headers: { 'X-WP-Nonce': session.nonce },
            signal,
        });
        const body = response.data;
        if (
            response.ok &&
            response.status === 200 &&
            isRecord(body) &&
            Object.keys(body).length === 1 &&
            Object.prototype.hasOwnProperty.call(body, 'message') &&
            typeof body.message === 'string' &&
            body.message.trim()
        )
            return 'confirmed';
        if (
            !response.ok &&
            isRecord(body) &&
            typeof body.code === 'string' &&
            isRecord(body.data) &&
            body.data.status === response.status
        ) {
            if (
                response.status === 403 &&
                (body.code === 'rest_cookie_invalid_nonce' || body.code === 'rest_forbidden')
            )
                return 'session';
            if (
                (response.status === 400 && body.code === 'invalid_item') ||
                (response.status === 409 &&
                    [
                        'moderation_transition_conflict',
                        'library_item_managed_by_lms',
                        'library_item_lms_marker_reconciliation_required',
                    ].includes(body.code))
            )
                return 'rejected';
        }
    } catch {
        /* The transport can fail after the server committed; retain uncertainty. */
    }
    return 'unconfirmed';
}
