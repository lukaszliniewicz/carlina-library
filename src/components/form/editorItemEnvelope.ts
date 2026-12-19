interface EditorItemEnvelope {
    readonly revision: number | null;
    readonly parentId: number | '';
    readonly status: string;
    readonly typeId: string;
    readonly categories: number[];
    readonly collections: number[];
    readonly authors: unknown[];
    readonly versions: unknown[];
    readonly structure: unknown[];
    readonly auxiliary: unknown[];
}

const invalid = (): never => {
    throw new Error('Invalid item edit envelope.');
};
const record = (value: unknown): Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value)
        ? (value as Record<string, unknown>)
        : invalid();
const list = (value: unknown): unknown[] => (Array.isArray(value) ? Array.from(value) : invalid());
const positiveId = (value: unknown): number | null => {
    const id =
        typeof value === 'string' && /^[1-9][0-9]*$/.test(value) && String(Number(value)) === value
            ? Number(value)
            : value;
    return typeof id === 'number' && Number.isSafeInteger(id) && id > 0 ? id : null;
};
const requiredId = (value: unknown): number => positiveId(value) ?? invalid();

/** An observed edit envelope; contributor, version and child rows have separate admission. */
export function readEditorItemEnvelope(value: unknown, expectedId: number): EditorItemEnvelope {
    const row = record(value);
    if ('hierarchy_included' in row && row.hierarchy_included !== true) return invalid();
    if (row.id !== expectedId || positiveId(expectedId) !== expectedId) return invalid();
    const terms: Record<string, unknown> =
        Array.isArray(row.terms) && row.terms.length === 0 ? {} : record(row.terms);
    const termIds = (family: string): number[] =>
        terms[family] === undefined
            ? []
            : list(terms[family]).map((term) => requiredId(record(term).term_id));
    const types = termIds('type');
    const parentId = row.parent_id === 0 || row.parent_id === '0' ? '' : requiredId(row.parent_id);
    if (typeof row.status !== 'string' || !row.status.trim()) return invalid();
    return {
        // Unavailable revisions retain the existing guarded no-save outcome.
        revision: positiveId(row.content_revision),
        parentId,
        status: row.status,
        typeId: types[0] === undefined ? '' : String(types[0]),
        categories: termIds('content_category'),
        collections: list(row.collections).map(requiredId),
        authors: list(row.authors),
        versions: list(row.versions),
        structure: list(row.structure),
        auxiliary: list(row.auxiliary),
    };
}
