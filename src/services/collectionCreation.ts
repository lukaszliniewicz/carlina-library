import apiFetch from '@wordpress/api-fetch';
import { isWorkspaceRecord } from '../components/my-library/workspaceRecords';

export interface CollectionCreationInput {
    title: string;
    description: string;
    parent_id: number;
    visibility: 'public' | 'private';
    display_mode: 'items' | 'subcollections';
}

export type CollectionCreationReceipt = {
    kind: 'committed';
    id: number;
    followup: 'complete' | 'cache' | 'read';
};
export type CollectionCreationOutcome =
    CollectionCreationReceipt | { kind: 'refused' } | { kind: 'unverified' };

const positiveId = (value: unknown): number | null => {
    const id = typeof value === 'string' && /^[1-9]\d*$/.test(value) ? Number(value) : value;
    return typeof id === 'number' && Number.isSafeInteger(id) && id > 0 ? id : null;
};

/** A transport failure or malformed response never proves that creation rolled back. */
export async function createCollection(
    input: CollectionCreationInput,
    signal: AbortSignal,
): Promise<CollectionCreationOutcome> {
    if (
        !input.title.trim() ||
        !Number.isSafeInteger(input.parent_id) ||
        input.parent_id < 0 ||
        !['public', 'private'].includes(input.visibility) ||
        !['items', 'subcollections'].includes(input.display_mode)
    )
        return { kind: 'refused' };
    try {
        const result = await apiFetch<unknown>({
            path: 'collections',
            method: 'POST',
            data: {
                title: input.title.trim(),
                description: input.description,
                parent_id: input.parent_id,
                visibility: input.visibility,
                display_mode: input.display_mode,
            },
            signal,
        });
        const id =
            isWorkspaceRecord(result) && result.code === undefined ? positiveId(result.id) : null;
        return id === null
            ? { kind: 'unverified' }
            : { kind: 'committed', id, followup: 'complete' };
    } catch (error) {
        if (!isWorkspaceRecord(error) || !isWorkspaceRecord(error.data))
            return { kind: 'unverified' };
        const data = error.data;
        const followup =
            error.code === 'collection_creation_committed_cache_failed'
                ? 'cache'
                : error.code === 'collection_creation_committed_read_failed'
                  ? 'read'
                  : null;
        const id = typeof data.id === 'number' ? positiveId(data.id) : null;
        if (
            followup !== null &&
            data.status === 500 &&
            data.creation_committed === true &&
            data.transaction_outcome === undefined &&
            id !== null
        )
            return { kind: 'committed', id, followup };
        if (
            Object.prototype.hasOwnProperty.call(data, 'id') ||
            Object.prototype.hasOwnProperty.call(data, 'creation_committed')
        )
            return { kind: 'unverified' };
        const safeRefusal =
            (error.code === 'db_error' &&
                data.status === 500 &&
                data.transaction_outcome === 'rolled_back') ||
            ((data.transaction_outcome === undefined ||
                data.transaction_outcome === 'rolled_back') &&
                ((error.code === 'bad_request' && data.status === 400) ||
                    (typeof error.code === 'string' &&
                        [
                            'rest_forbidden',
                            'forbidden',
                            'rest_parent_collection_forbidden',
                        ].includes(error.code) &&
                        data.status === 403) ||
                    (error.code === 'collection_storage_unavailable' && data.status === 503) ||
                    (error.code === 'collection_membership_replacement_retired' &&
                        data.status === 410)));
        return { kind: safeRefusal ? 'refused' : 'unverified' };
    }
}
