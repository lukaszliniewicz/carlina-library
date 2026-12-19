export type CollectionPreviewSelection = {
    limit: number | null;
    itemIds: number[] | null;
};

const INVALID = Symbol('invalid collection preview value');
// Use an absolute end check: JavaScript's $ also matches before a final line separator.
const DECIMAL = /^[1-9][0-9]*(?![\s\S])/;
const ASCII_TRIM = /^[\x09-\x0d ]+|[\x09-\x0d ]+$/g;
const MAX_ITEM_ID = Number.MAX_SAFE_INTEGER;
const MAX_ITEM_ID_TEXT = String(MAX_ITEM_ID);
const MAX_ITEM_IDS = 100;
const MAX_ITEM_IDS_INPUT_LENGTH = 2000;

const trimAscii = (value: string): string => value.replace(ASCII_TRIM, '');

const isSafeDecimalItemId = (value: string): boolean => (
    value.length < MAX_ITEM_ID_TEXT.length
    || (value.length === MAX_ITEM_ID_TEXT.length && value <= MAX_ITEM_ID_TEXT)
);

const parseLimit = (value: unknown): number | null | typeof INVALID => {
    if (value === undefined || value === null) return null;
    if (typeof value === 'number') {
        return Number.isSafeInteger(value) && value >= 1 && value <= 100 ? value : INVALID;
    }
    if (typeof value !== 'string') return INVALID;

    const normalized = trimAscii(value);
    if (normalized === '') return null;
    if (!DECIMAL.test(normalized)) return INVALID;
    const parsed = Number(normalized);
    return Number.isSafeInteger(parsed) && parsed >= 1 && parsed <= 100 ? parsed : INVALID;
};

const parseItemIds = (value: unknown): number[] | null | typeof INVALID => {
    if (value === undefined || value === null) return null;
    if (typeof value === 'number') {
        return Number.isSafeInteger(value) && value >= 1 && value <= MAX_ITEM_ID ? [value] : INVALID;
    }
    if (typeof value !== 'string') return INVALID;
    if (value.length > MAX_ITEM_IDS_INPUT_LENGTH) return INVALID;

    const normalized = trimAscii(value);
    if (normalized === '') return null;

    const ids: number[] = [];
    const seen = new Set<number>();
    for (const rawToken of normalized.split(',')) {
        const token = trimAscii(rawToken);
        if (!DECIMAL.test(token) || !isSafeDecimalItemId(token)) return INVALID;
        const id = Number(token);
        if (!Number.isSafeInteger(id) || id < 1 || id > MAX_ITEM_ID) return INVALID;
        if (!seen.has(id)) {
            seen.add(id);
            ids.push(id);
            if (ids.length > MAX_ITEM_IDS) return INVALID;
        }
    }
    return ids;
};

export const parseCollectionPreview = (
    limit: unknown = undefined,
    itemIds: unknown = undefined,
): CollectionPreviewSelection | null => {
    const parsedLimit = parseLimit(limit);
    if (parsedLimit === INVALID) return null;
    const parsedItemIds = parseItemIds(itemIds);
    if (parsedItemIds === INVALID) return null;
    return { limit: parsedLimit, itemIds: parsedItemIds };
};

export const selectCollectionPreview = (
    ids: number[],
    selection: CollectionPreviewSelection,
): number[] => {
    const allowed = selection.itemIds === null ? null : new Set(selection.itemIds);
    const seen = new Set<number>();
    const selected: number[] = [];
    for (const id of ids) {
        if (seen.has(id)) continue;
        seen.add(id);
        if (allowed !== null && !allowed.has(id)) continue;
        selected.push(id);
    }
    return selection.limit === null ? selected : selected.slice(0, selection.limit);
};
