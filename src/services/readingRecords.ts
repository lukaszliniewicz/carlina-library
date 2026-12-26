interface ReadingItem {
    id: number;
    title: string;
    slug: string;
    permalink?: string;
}

export interface ReadingAnnotation {
    id: number;
    user_id?: number;
    item_id?: number;
    version_id: number;
    format: 'pdf' | 'epub' | '';
    annotation_type: 'bookmark' | 'highlight' | 'note' | 'citation';
    locator: unknown;
    selected_text?: string | null;
    note?: string | null;
    citation_text?: string | null;
    color?: string | null;
    tags?: string[];
    sort_key?: string;
    created_at: string;
    updated_at: string;
    item?: ReadingItem;
}

export interface ReadingProgress {
    id: number;
    user_id?: number;
    item_id: number;
    version_id: number;
    /** `audio`: a recording, opened in the player. */
    format: 'pdf' | 'epub' | 'audio' | '';
    locator: unknown;
    progress_percent: number;
    last_read_at: string;
    created_at: string;
    updated_at: string;
    item?: ReadingItem;
    version?: {
        id: number;
        original_filename?: string;
        variant_label?: string;
        file_type?: string;
        language_code?: string;
    };
}

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

const isId = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value > 0;
const isNonnegativeId = (value: unknown): value is number => value === 0 || isId(value);
const optionalString = (value: unknown) => value === undefined || typeof value === 'string';
const optionalText = (value: unknown) => value === null || optionalString(value);
const isReadingItem = (value: unknown): value is ReadingItem =>
    isRecord(value) &&
    isNonnegativeId(value.id) &&
    typeof value.title === 'string' &&
    typeof value.slug === 'string' &&
    optionalString(value.permalink);
const isReadingRecord = (value: unknown): value is Record<string, unknown> & { id: number } =>
    isRecord(value) &&
    isId(value.id) &&
    (value.user_id === undefined || isId(value.user_id)) &&
    isNonnegativeId(value.version_id) &&
    (value.format === '' ||
        value.format === 'pdf' ||
        value.format === 'epub' ||
        value.format === 'audio') &&
    'locator' in value &&
    typeof value.created_at === 'string' &&
    typeof value.updated_at === 'string' &&
    (value.item === undefined || isReadingItem(value.item));

const invalidResponse = () => new Error('Invalid workspace response.');

const isReadingAnnotation = (row: unknown): row is ReadingAnnotation =>
    isReadingRecord(row) &&
    row.format !== 'audio' &&
    (row.item_id === undefined || isNonnegativeId(row.item_id)) &&
    typeof row.annotation_type === 'string' &&
    ['bookmark', 'highlight', 'note', 'citation'].includes(row.annotation_type) &&
    optionalText(row.selected_text) &&
    optionalText(row.note) &&
    optionalText(row.citation_text) &&
    optionalText(row.color) &&
    optionalString(row.sort_key) &&
    (row.tags === undefined ||
        (Array.isArray(row.tags) && row.tags.every((tag) => typeof tag === 'string')));

const isReadingProgressRecord = (row: unknown): row is ReadingProgress =>
    isReadingRecord(row) &&
    isNonnegativeId(row.item_id) &&
    typeof row.progress_percent === 'number' &&
    Number.isFinite(row.progress_percent) &&
    typeof row.last_read_at === 'string' &&
    (row.version === undefined ||
        (isRecord(row.version) &&
            isNonnegativeId(row.version.id) &&
            optionalString(row.version.original_filename) &&
            optionalString(row.version.variant_label) &&
            optionalString(row.version.file_type) &&
            optionalString(row.version.language_code)));

function readRows<T extends { id: number | string }>(
    value: unknown,
    valid: (row: unknown) => row is T,
): T[] {
    if (!Array.isArray(value)) throw invalidResponse();
    const ids = new Set<string>();
    for (const row of value) {
        if (!valid(row) || ids.has(String(row.id))) throw invalidResponse();
        ids.add(String(row.id));
    }
    return value;
}

export const readReadingAnnotation = (value: unknown): ReadingAnnotation => {
    if (!isReadingAnnotation(value)) throw invalidResponse();
    return value;
};

export const readReadingAnnotations = (value: unknown): ReadingAnnotation[] =>
    readRows(value, isReadingAnnotation);

export const readReadingProgressRecord = (value: unknown): ReadingProgress => {
    if (!isReadingProgressRecord(value)) throw invalidResponse();
    return value;
};

export const readReadingProgress = (value: unknown): ReadingProgress[] =>
    readRows(value, isReadingProgressRecord);
