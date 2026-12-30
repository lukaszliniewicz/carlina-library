/** The language packs for spoken notes, for an administrator (ADR-0234). */
import { __ } from '@wordpress/i18n';
import { libraryRestTransport } from '../utils/libraryRestTransport';
import { isRecord } from '../utils/records';

export interface SpeechModel {
    id: string;
    bytes: number;
    languages: string[];
    /** People can use it. */
    here: boolean;
}

export const speechFailure = (data: unknown): Error =>
    new Error(
        isRecord(data) && typeof data.message === 'string'
            ? data.message
            : __('The library did not answer as expected. Try again.', 'free-library'),
    );

export const askForSpeech = async (
    method: 'GET' | 'POST' | 'PUT' | 'DELETE',
    path: string,
    { signal, data }: { signal?: AbortSignal; data?: Record<string, unknown> } = {},
) => {
    const settings = window.freeLibrarySettings;
    const answer = await libraryRestTransport({
        restUrl: settings.rest_url,
        path,
        method,
        headers: { 'X-WP-Nonce': settings.rest_nonce },
        ...(signal ? { signal } : {}),
        ...(data ? { data } : {}),
    });
    if (!answer.ok) throw speechFailure(answer.data);
    return answer.data;
};

const isModel = (value: unknown): value is SpeechModel =>
    isRecord(value) &&
    typeof value.id === 'string' &&
    typeof value.bytes === 'number' &&
    typeof value.here === 'boolean' &&
    Array.isArray(value.languages) &&
    value.languages.every((code) => typeof code === 'string');

export const readSpeechModels = async (signal?: AbortSignal): Promise<SpeechModel[]> => {
    const data = await askForSpeech('GET', 'speech-models', signal ? { signal } : {});
    if (!isRecord(data) || !Array.isArray(data.packs) || !data.packs.every(isModel))
        throw speechFailure(null);
    return data.packs;
};

/** The server fetches a pack in pieces, one with each request, so that none of them takes long. */
export const fetchSpeechModel = async (
    id: string,
    onPart: (part: number) => void,
    signal: AbortSignal,
): Promise<void> => {
    let last = -1;
    for (;;) {
        const data = await askForSpeech('POST', `speech-models/${id}`, { signal });
        if (
            !isRecord(data) ||
            typeof data.received_bytes !== 'number' ||
            typeof data.total_bytes !== 'number' ||
            data.total_bytes <= 0
        )
            throw speechFailure(null);
        if (data.complete === true) return;
        // It has to come closer, or this would go on for ever.
        if (data.received_bytes <= last) throw speechFailure(null);
        last = data.received_bytes;
        onPart(data.received_bytes / data.total_bytes);
    }
};

export const removeSpeechModel = async (id: string): Promise<void> => {
    await askForSpeech('DELETE', `speech-models/${id}`);
};
