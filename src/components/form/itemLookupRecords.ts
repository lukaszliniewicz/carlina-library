export interface ItemLookupSelection {
    readonly id: number;
    readonly title: string;
}

const invalid = (): never => {
    throw new Error('Invalid item lookup response.');
};

/** Copy only the native fields this editor consumes; a partial list is unavailable. */
export function readItemLookupResults(value: unknown): readonly ItemLookupSelection[] {
    if (!Array.isArray(value) || value.length > 10) return invalid();
    const seen = new Set<number>();
    return Array.from(value, (candidate: unknown) => {
        if (candidate === null || typeof candidate !== 'object' || Array.isArray(candidate))
            return invalid();
        const row = candidate as Record<string, unknown>;
        const id =
            typeof row.id === 'string' && /^[1-9][0-9]*$/.test(row.id) ? Number(row.id) : row.id;
        if (
            typeof id !== 'number' ||
            !Number.isSafeInteger(id) ||
            id < 1 ||
            seen.has(id) ||
            typeof row.label !== 'string' ||
            !row.label.trim()
        )
            return invalid();
        seen.add(id);
        return { id, title: row.label };
    });
}
