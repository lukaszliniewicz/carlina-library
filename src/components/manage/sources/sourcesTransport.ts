/** How the Sources tab talks to the server: one request, one admitted answer or one refusal. */
import { libraryRestTransport } from '../../../utils/libraryRestTransport';

export interface SessionSettings {
    rest_url: string;
    rest_nonce: string;
}

/** A refusal with the server's own sentence, which is already in the person's language. */
export class SourcesError extends Error {
    readonly code: string;
    constructor(code: string, message = '') {
        super(message);
        this.code = code;
    }
}

export const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

/** Requests with the person's own session. The server decides each one again. */
export function createSend(settings: SessionSettings) {
    return async function send<T>(
        method: 'GET' | 'POST' | 'PUT' | 'DELETE',
        path: string,
        admit: (value: unknown) => value is T,
        data?: Record<string, unknown> | FormData | Blob,
        signal?: AbortSignal,
    ): Promise<T> {
        let response: Awaited<ReturnType<typeof libraryRestTransport>>;
        try {
            response = await libraryRestTransport({
                restUrl: settings.rest_url,
                path,
                method,
                headers: { 'X-WP-Nonce': settings.rest_nonce },
                ...(data === undefined ? {} : { data }),
                ...(signal === undefined ? {} : { signal }),
            });
        } catch {
            throw new SourcesError('offline');
        }
        if (!response.ok) {
            const refusal = isRecord(response.data) ? response.data : {};
            throw new SourcesError(
                typeof refusal.code === 'string' ? refusal.code : 'unknown',
                typeof refusal.message === 'string' ? refusal.message : '',
            );
        }
        if (!admit(response.data)) throw new SourcesError('malformed');
        return response.data;
    };
}
