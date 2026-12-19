import apiFetch from '@wordpress/api-fetch';
import { isWorkspaceRecord } from '../components/my-library/workspaceRecords';

export type CollectionDeletionOutcome =
    | { kind: 'committed'; followup: 'complete' | 'cache' }
    | { kind: 'refused'; children: boolean }
    | { kind: 'unverified' };

/** Require the exact deletion identity or the finite committed cache-failure receipt. */
export async function deleteCollection(id: number): Promise<CollectionDeletionOutcome> {
    if (!Number.isSafeInteger(id) || id <= 0) return { kind: 'unverified' };
    try {
        const result = await apiFetch<unknown>({ path: `collections/${id}`, method: 'DELETE' });
        return isWorkspaceRecord(result) &&
            result.code === undefined &&
            result.id === id &&
            result.transaction_outcome === undefined
            ? { kind: 'committed', followup: 'complete' }
            : { kind: 'unverified' };
    } catch (error) {
        if (!isWorkspaceRecord(error) || !isWorkspaceRecord(error.data))
            return { kind: 'unverified' };
        if (
            error.code === 'collection_delete_committed_cache_failed' &&
            error.data.status === 500 &&
            error.data.delete_committed === true &&
            error.data.id === id &&
            error.data.transaction_outcome === undefined
        )
            return { kind: 'committed', followup: 'cache' };
        if (
            error.data.transaction_outcome === 'rolled_back' &&
            error.data.id === undefined &&
            error.data.delete_committed === undefined &&
            ((error.code === 'has_children' && error.data.status === 400) ||
                (error.code === 'forbidden' && error.data.status === 403) ||
                (error.code === 'rest_collection_not_found' && error.data.status === 404))
        )
            return { kind: 'refused', children: error.code === 'has_children' };
        return { kind: 'unverified' };
    }
}
