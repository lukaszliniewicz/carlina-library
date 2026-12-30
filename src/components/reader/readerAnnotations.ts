import apiFetch from '@wordpress/api-fetch';
import { shareTokenHeaders } from '../../hooks/useShareToken';
import {
    readReadingAnnotation,
    readReadingAnnotations,
    ReadingAnnotation,
} from '../../services/readingRecords';

export interface ReaderAnnotation extends ReadingAnnotation {
    user_id: number;
    item_id: number;
}

export class ReaderAnnotationsLimitError extends Error {}

/** One annotation as the server gives it back: only when it is this person's, in this very file. */
export const admitReaderAnnotation = (
    value: unknown,
    expected: { userId: number; itemId: number; versionId: number; format: string },
): ReaderAnnotation => {
    const row = readReadingAnnotation(value);
    if (
        row.user_id !== expected.userId ||
        row.item_id !== expected.itemId ||
        row.version_id !== expected.versionId ||
        row.format !== expected.format ||
        (row.item !== undefined && row.item.id !== expected.itemId)
    )
        throw new Error('Invalid annotation acknowledgement.');
    return { ...row, user_id: row.user_id, item_id: row.item_id };
};

const PAGE_SIZE = 100;
const MAX_ROWS = 5000;
const MAX_REQUESTS = 51;

const checkCurrent = (signal: AbortSignal, isCurrent: () => boolean) => {
    if (signal.aborted || !isCurrent()) throw new DOMException('Aborted', 'AbortError');
};

/** Admit a complete version-scoped snapshot before exposing any annotations. */
export async function readReaderAnnotations({
    userId,
    itemId,
    versionId,
    shareToken,
    nonce,
    isCurrent,
    signal,
}: {
    userId: number;
    itemId: number;
    versionId: number;
    shareToken: string;
    nonce: string;
    isCurrent: () => boolean;
    signal: AbortSignal;
}): Promise<ReaderAnnotation[]> {
    checkCurrent(signal, isCurrent);
    if (
        !Number.isSafeInteger(userId) ||
        userId <= 0 ||
        !Number.isSafeInteger(itemId) ||
        itemId <= 0 ||
        !Number.isSafeInteger(versionId) ||
        versionId <= 0
    ) {
        throw new Error('Invalid reader annotation context.');
    }

    const annotations: ReaderAnnotation[] = [];
    const ids = new Set<number>();
    let offset = 0;
    for (let requests = 0; requests < MAX_REQUESTS; requests++) {
        checkCurrent(signal, isCurrent);
        const query = new URLSearchParams({
            item_id: String(itemId),
            version_id: String(versionId),
            limit: String(PAGE_SIZE),
            offset: String(offset),
        });
        const response = await apiFetch<unknown>({
            path: `reader/annotations?${query.toString()}`,
            headers: { ...shareTokenHeaders(shareToken), 'X-WP-Nonce': nonce },
            signal,
        });
        checkCurrent(signal, isCurrent);
        const page = readReadingAnnotations(response);
        if (page.length > PAGE_SIZE) throw new Error('Invalid reader annotation page.');
        if (annotations.length + page.length > MAX_ROWS) throw new ReaderAnnotationsLimitError();
        for (const row of page) {
            if (
                row.user_id !== userId ||
                row.item_id !== itemId ||
                row.version_id !== versionId ||
                ids.has(row.id)
            ) {
                throw new Error('Incoherent reader annotation page.');
            }
            ids.add(row.id);
            annotations.push({ ...row, user_id: row.user_id, item_id: row.item_id });
        }
        if (page.length < PAGE_SIZE) return annotations;
        offset += page.length;
    }
    throw new ReaderAnnotationsLimitError();
}
