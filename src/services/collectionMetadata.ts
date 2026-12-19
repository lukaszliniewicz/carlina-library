import apiFetch from '@wordpress/api-fetch';
import { isWorkspaceRecord } from '../components/my-library/workspaceRecords';

interface CollectionMetadata {
    title: string;
    description: string;
    /** Omitted when unchanged: a member who cannot publish must not resend Public. */
    visibility?: 'public' | 'private';
    display_mode: 'items' | 'subcollections';
}

/** A proved metadata commit whose presentation follow-up failed. */
export class CollectionMetadataFollowupError extends Error {
    constructor(readonly followup: 'cache' | 'read') {
        super('Collection metadata follow-up is incomplete.');
    }
}

/** Submit canonical editor fields and require an exact saved identity. */
export async function updateCollectionMetadata(
    id: number,
    metadata: CollectionMetadata,
    signal: AbortSignal,
): Promise<void> {
    if (!Number.isSafeInteger(id) || id <= 0) throw new Error('Invalid collection identity.');
    let result: unknown;
    try {
        result = await apiFetch<unknown>({
            path: `collections/${id}`,
            method: 'PUT',
            data: {
                title: metadata.title,
                description: metadata.description,
                ...(metadata.visibility === undefined ? {} : { visibility: metadata.visibility }),
                display_mode: metadata.display_mode,
            },
            signal,
        });
    } catch (error) {
        if (isWorkspaceRecord(error) && isWorkspaceRecord(error.data)) {
            const followup =
                error.code === 'collection_update_committed_cache_failed'
                    ? 'cache'
                    : error.code === 'collection_update_committed_read_failed'
                      ? 'read'
                      : null;
            if (
                followup !== null &&
                error.data.status === 500 &&
                error.data.update_committed === true &&
                error.data.id === id &&
                error.data.transaction_outcome === undefined
            )
                throw new CollectionMetadataFollowupError(followup);
        }
        throw error;
    }
    if (
        !isWorkspaceRecord(result) ||
        result.code !== undefined ||
        (result.id !== id && result.id !== String(id))
    )
        throw new Error('Invalid collection identity.');
}
