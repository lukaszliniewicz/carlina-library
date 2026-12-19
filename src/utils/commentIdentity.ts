/** Read the native integer or canonical decimal string used for a comment identity. */
export function readCommentId(value: unknown): number | null {
    const id = typeof value === 'string' && /^[1-9]\d*$/.test(value) ? Number(value) : value;
    return typeof id === 'number' && Number.isSafeInteger(id) && id > 0 ? id : null;
}
