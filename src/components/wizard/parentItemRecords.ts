export interface ParentItemChoice {
    readonly id: number;
    readonly title: string;
    readonly publisher: string;
}

/** The controlled draft uses an empty string or zero for no parent. */
export function readParentItemId(value: string | number): number | null {
    if (value === '') return 0;
    const id = typeof value === 'number' ? value : Number(value);
    return Number.isSafeInteger(id) && id >= 0 && String(id) === String(value) ? id : null;
}

const invalid = () => new Error('Invalid parent item response.');
export function readParentItem(value: unknown, expectedId?: number): ParentItemChoice {
    if (!value || typeof value !== 'object' || Array.isArray(value)) throw invalid();
    const row = value as Record<string, unknown>;
    if (
        typeof row.id !== 'number' ||
        !Number.isSafeInteger(row.id) ||
        row.id <= 0 ||
        (expectedId !== undefined && row.id !== expectedId) ||
        typeof row.title !== 'string' ||
        typeof row.publisher !== 'string'
    )
        throw invalid();
    return { id: row.id, title: row.title, publisher: row.publisher };
}

/** A bounded catalogue page supplies metadata choices, never write authority. */
export function readParentItemChoices(value: unknown): readonly ParentItemChoice[] {
    if (!Array.isArray(value) || value.length > 10) throw invalid();
    const rows = value.map((row) => readParentItem(row));
    if (new Set(rows.map((row) => row.id)).size !== rows.length) throw invalid();
    return rows;
}
