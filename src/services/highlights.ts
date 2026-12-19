import { __ } from '@wordpress/i18n';
import { libraryReadRequest, type LibraryReadOptions } from '../utils/libraryReadRequest';
import { libraryRestTransport } from '../utils/libraryRestTransport';
import { isRecord } from '../utils/records';
import {
    readHighlightSettings,
    readHighlightsResponse,
    type HighlightSettings,
    type HighlightsResponse,
} from '../utils/highlightRecords';

export type HighlightRequestOptions = Omit<LibraryReadOptions, 'path'>;

export type {
    HighlightMode,
    HighlightSettings,
    HighlightsResponse,
} from '../utils/highlightRecords';
export interface HighlightChange {
    id?: number;
    is_highlighted?: boolean;
}

export const HIGHLIGHTS_CHANGED = 'free-library:highlights-changed';
export const DEFAULT_HIGHLIGHT_SETTINGS: HighlightSettings = {
    enabled: false,
    mode: 'carousel',
    limit: 8,
};

export function announceHighlightChange(change: HighlightChange = {}): void {
    window.dispatchEvent(new CustomEvent<HighlightChange>(HIGHLIGHTS_CHANGED, { detail: change }));
}

const unconfirmed = () =>
    new Error(
        __(
            'The change could not be confirmed. Review the highlights before trying again.',
            'free-library',
        ),
    );
const commandFailure = (response: Awaited<ReturnType<typeof libraryRestTransport>>): Error => {
    const data = response.data;
    if (
        response.status < 400 ||
        response.status >= 500 ||
        !isRecord(data) ||
        typeof data.message !== 'string'
    )
        return unconfirmed();
    const error = new Error(data.message);
    if (
        typeof data.code === 'string' &&
        isRecord(data.data) &&
        data.data.status === response.status
    )
        Object.assign(error, { code: data.code, data: { status: response.status } });
    return error;
};

export async function setItemHighlighted(
    id: number,
    highlighted: boolean,
    options: HighlightRequestOptions,
): Promise<void> {
    if (!Number.isSafeInteger(id) || id <= 0 || typeof highlighted !== 'boolean')
        throw unconfirmed();
    let response: Awaited<ReturnType<typeof libraryRestTransport>>;
    try {
        response = await libraryRestTransport({
            ...options,
            path: `items/${id}/highlight`,
            method: 'POST',
            data: { highlighted },
        });
    } catch {
        throw unconfirmed();
    }
    if (!response.ok) throw commandFailure(response);
    if (
        !isRecord(response.data) ||
        response.data.id !== id ||
        response.data.is_highlighted !== highlighted
    )
        throw unconfirmed();
}

export async function saveHighlightSettings(
    settings: HighlightSettings,
    options: HighlightRequestOptions,
): Promise<void> {
    const desired = readHighlightSettings(settings);
    let response: Awaited<ReturnType<typeof libraryRestTransport>>;
    try {
        response = await libraryRestTransport({
            ...options,
            path: 'highlights/settings',
            method: 'POST',
            data: desired,
        });
    } catch {
        throw unconfirmed();
    }
    if (!response.ok) throw commandFailure(response);
    if (!isRecord(response.data)) throw unconfirmed();
    let received: HighlightSettings;
    try {
        received = readHighlightSettings(response.data.settings);
    } catch {
        throw unconfirmed();
    }
    if (
        received.enabled !== desired.enabled ||
        received.mode !== desired.mode ||
        received.limit !== desired.limit
    )
        throw unconfirmed();
}

export async function getHighlights(
    options: HighlightRequestOptions,
    edit = false,
    language?: string,
): Promise<HighlightsResponse> {
    const params = new URLSearchParams();
    if (edit) params.set('context', 'edit');
    if (language) params.set('lang', language);
    const response = await libraryReadRequest({
        ...options,
        path: `highlights${params.size ? `?${params}` : ''}`,
    });
    return readHighlightsResponse(response, edit);
}

// Storage is optional: private browsing or a blocked storage policy must not break the catalogue.
export function readHighlightPreference(key: 'mode' | 'collapsed'): string | null {
    try {
        return window.localStorage.getItem(`free-library-highlights-${key}`);
    } catch {
        return null;
    }
}
export function writeHighlightPreference(key: 'mode' | 'collapsed', value: string): void {
    try {
        window.localStorage.setItem(`free-library-highlights-${key}`, value);
    } catch {
        /* In-memory preference still works. */
    }
}
