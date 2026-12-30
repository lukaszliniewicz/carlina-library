/** The server that writes down spoken notes, for an administrator (ADR-0235). */
import { isRecord } from '../utils/records';
import { askForSpeech, speechFailure } from './speechModels';

export interface SpeechService {
    address: string;
    model: string;
    has_key: boolean;
    /** Reached over HTTPS. */
    encrypted: boolean;
}

/** `key`: null keeps the present one, and an empty one is for a server that wants none. */
export interface SpeechServiceDraft {
    address: string;
    model: string;
    key: string | null;
}

const isService = (value: unknown): value is SpeechService =>
    isRecord(value) &&
    typeof value.address === 'string' &&
    typeof value.model === 'string' &&
    typeof value.has_key === 'boolean' &&
    typeof value.encrypted === 'boolean';

const read = (data: unknown): SpeechService | null => {
    const service = isRecord(data) ? data.service : undefined;
    if (service === null) return null;
    if (!isService(service)) throw speechFailure(null);
    return service;
};

export const readSpeechService = async (signal: AbortSignal): Promise<SpeechService | null> =>
    read(await askForSpeech('GET', 'speech-service', { signal }));

/** The library tries the server first, with a second of silence, and keeps only one that answers. */
export const setSpeechService = async (draft: SpeechServiceDraft): Promise<SpeechService | null> =>
    read(await askForSpeech('PUT', 'speech-service', { data: { ...draft } }));

export const forgetSpeechService = async (): Promise<SpeechService | null> =>
    read(await askForSpeech('DELETE', 'speech-service'));
