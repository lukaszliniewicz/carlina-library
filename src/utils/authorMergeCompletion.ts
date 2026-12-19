/** Read the native integer or canonical decimal author identity. */
export function readMergeAuthorId(value: unknown): number | null {
    const id = typeof value === 'string' && /^[1-9]\d*$/.test(value) ? Number(value) : value;
    return typeof id === 'number' && Number.isSafeInteger(id) && id > 0 ? id : null;
}

const isRecord = (value: unknown): value is Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value);

/** The ordinary response acknowledges the exact primary; other fields are not consumed. */
export function isAuthorMergeResult(value: unknown, primaryId: number): boolean {
    return (
        Number.isSafeInteger(primaryId) &&
        primaryId > 0 &&
        isRecord(value) &&
        isRecord(value.primary_author) &&
        readMergeAuthorId(value.primary_author.id) === primaryId
    );
}

/** Admit only the exact requested identity after the server confirms its merge commit. */
export function isConfirmedAuthorMerge(
    error: unknown,
    primaryId: number,
    mergedIds: readonly number[],
): boolean {
    if (
        !Number.isSafeInteger(primaryId) ||
        primaryId <= 0 ||
        mergedIds.length === 0 ||
        mergedIds.length > 100 ||
        new Set(mergedIds).size !== mergedIds.length ||
        ![...mergedIds].every((id) => Number.isSafeInteger(id) && id > 0 && id !== primaryId) ||
        !isRecord(error) ||
        error.code !== 'author_merge_completion_incomplete' ||
        !isRecord(error.data)
    )
        return false;
    const data = error.data;
    return (
        data.status === 500 &&
        data.authors_merged === true &&
        data.primary_author_id === primaryId &&
        data.transaction_outcome === undefined &&
        Array.isArray(data.merged_author_ids) &&
        data.merged_author_ids.length === mergedIds.length &&
        [...data.merged_author_ids].every((id, index) => id === mergedIds[index])
    );
}
