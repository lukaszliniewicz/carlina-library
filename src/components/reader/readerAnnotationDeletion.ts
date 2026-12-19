import apiFetch from '@wordpress/api-fetch';
import { shareTokenHeaders } from '../../hooks/useShareToken';

/**
 * Sends a delete the reader was holding for Undo when the reader closes or the tab goes away.
 * keepalive lets the request outlive the page; nothing waits for the answer.
 */
export function sendReaderAnnotationDeletion(
    annotationId: number,
    session: { userId: number; nonce: string; shareToken: string },
): void {
    if (!Number.isSafeInteger(annotationId) || annotationId <= 0 || session.userId <= 0) return;
    void apiFetch({
        path: `reader/annotations/${annotationId}`,
        method: 'DELETE',
        headers: { ...shareTokenHeaders(session.shareToken), 'X-WP-Nonce': session.nonce },
        data: { expected_user_id: session.userId },
        keepalive: true,
    }).catch(() => undefined);
}
