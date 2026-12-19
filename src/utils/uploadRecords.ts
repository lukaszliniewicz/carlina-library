interface UploadPreview {
    id: string;
    path: string;
    url: string;
}

export interface ExtractedDocumentMetadata {
    status: 'complete' | 'partial' | 'unavailable';
    metadata?: {
        title?: string;
        authors?: Array<{ name: string; role: string; file_as?: string }>;
        language?: string;
        isbn?: string;
        identifiers?: Array<{ raw: string; canonical: string; type: string; scheme: string }>;
        publisher?: string;
        publication_date?: string;
        description?: string;
        package_version?: string;
        [key: string]: unknown;
    };
    warnings?: Array<{ code: string; message: string }>;
}

export interface SmartUploadResult {
    file_id: number;
    original_filename: string;
    previews?: UploadPreview[];
    thumbnail_path?: string;
    thumbnail_url?: string;
    is_encrypted?: boolean;
    extracted_metadata?: ExtractedDocumentMetadata;
}

export type UploadProvider = 'google_drive' | 'youtube';
export type ResumableStart =
    | {
          provider: 'google_drive';
          upload_url: string;
          gdrive_id: string;
          staged_file_id: number;
      }
    | { provider: 'youtube'; upload_url: string; staged_file_id?: number };
export type ResumableUploadResult =
    | { provider: 'google_drive'; id: string; staged_file_id: number }
    | { provider: 'youtube'; id: string; staged_file_id?: number };

function invalid(): never {
    throw new Error('Invalid upload response.');
}
const isRecord = (value: unknown): value is Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value);
const record = (value: unknown): Record<string, unknown> => (isRecord(value) ? value : invalid());
const text = (value: unknown): string =>
    typeof value === 'string' && value.trim() !== '' ? value : invalid();
const positiveId = (value: unknown): number => {
    const id =
        typeof value === 'string' && /^[1-9][0-9]*$/.test(value) && String(Number(value)) === value
            ? Number(value)
            : value;
    return typeof id === 'number' && Number.isSafeInteger(id) && id > 0 ? id : invalid();
};
const denseEvery = <T>(value: unknown, predicate: (item: unknown) => item is T): value is T[] => {
    if (!Array.isArray(value)) return false;
    for (const item of value) if (!predicate(item)) return false;
    return true;
};
const optionalTexts = (value: Record<string, unknown>, keys: readonly string[]): boolean =>
    keys.every((key) => value[key] === undefined || typeof value[key] === 'string');
const isPreview = (value: unknown): value is UploadPreview =>
    isRecord(value) &&
    ['id', 'path', 'url'].every(
        (key) => typeof value[key] === 'string' && value[key].trim() !== '',
    );
const isContributor = (value: unknown): value is { name: string; role: string; file_as?: string } =>
    isRecord(value) &&
    typeof value.name === 'string' &&
    typeof value.role === 'string' &&
    optionalTexts(value, ['file_as']);
const isIdentifier = (
    value: unknown,
): value is { raw: string; canonical: string; type: string; scheme: string } =>
    isRecord(value) &&
    ['raw', 'canonical', 'type', 'scheme'].every((key) => typeof value[key] === 'string');
const isWarning = (value: unknown): value is { code: string; message: string } =>
    isRecord(value) && typeof value.code === 'string' && typeof value.message === 'string';
const isExtraction = (value: unknown): value is ExtractedDocumentMetadata => {
    if (
        !isRecord(value) ||
        typeof value.status !== 'string' ||
        !['complete', 'partial', 'unavailable'].includes(value.status) ||
        (value.warnings !== undefined && !denseEvery(value.warnings, isWarning))
    )
        return false;
    if (value.metadata === undefined) return true;
    const metadata = value.metadata;
    return (
        isRecord(metadata) &&
        optionalTexts(metadata, [
            'title',
            'language',
            'isbn',
            'publisher',
            'publication_date',
            'description',
            'package_version',
        ]) &&
        (metadata.authors === undefined || denseEvery(metadata.authors, isContributor)) &&
        (metadata.identifiers === undefined || denseEvery(metadata.identifiers, isIdentifier))
    );
};
const checkEchoes = (value: Record<string, unknown>, id: number): void => {
    for (const key of ['staged_file_id', 'library_version_id']) {
        if (value[key] !== undefined && positiveId(value[key]) !== id) invalid();
    }
    if (value.library_version !== undefined && positiveId(record(value.library_version).id) !== id)
        invalid();
};

export const readSmartUploadResult = (
    value: unknown,
    expectedStage?: number,
): SmartUploadResult => {
    const row = record(value);
    const id = positiveId(row.file_id);
    if (expectedStage !== undefined && id !== expectedStage) invalid();
    checkEchoes(row, id);
    const result: SmartUploadResult = {
        file_id: id,
        original_filename: text(row.original_filename),
    };
    if (row.previews !== undefined) {
        if (!denseEvery(row.previews, isPreview)) invalid();
        result.previews = row.previews;
    }
    if (!optionalTexts(row, ['thumbnail_path', 'thumbnail_url'])) invalid();
    if (typeof row.thumbnail_path === 'string') result.thumbnail_path = row.thumbnail_path;
    if (typeof row.thumbnail_url === 'string') result.thumbnail_url = row.thumbnail_url;
    if (row.is_encrypted !== undefined) {
        if (typeof row.is_encrypted !== 'boolean') invalid();
        result.is_encrypted = row.is_encrypted;
    }
    if (row.extracted_metadata !== undefined && row.extracted_metadata !== null) {
        if (!isExtraction(row.extracted_metadata)) invalid();
        result.extracted_metadata = row.extracted_metadata;
    }
    return result;
};

export const readResumableStart = (
    value: unknown,
    provider: UploadProvider,
    baseUrl: string,
): ResumableStart => {
    const row = record(value);
    const uploadUrl = text(row.upload_url);
    try {
        const base = new URL(baseUrl);
        const relative = uploadUrl.startsWith('/') && !uploadUrl.startsWith('//');
        const url = relative ? new URL(uploadUrl, base) : new URL(uploadUrl);
        if (
            url.username ||
            url.password ||
            (relative && url.origin !== base.origin) ||
            (url.protocol !== 'https:' && !(url.protocol === 'http:' && url.origin === base.origin))
        )
            invalid();
    } catch {
        invalid();
    }
    if (provider === 'google_drive') {
        const stagedId = positiveId(row.staged_file_id);
        checkEchoes(row, stagedId);
        return {
            provider,
            upload_url: uploadUrl,
            gdrive_id: text(row.gdrive_id),
            staged_file_id: stagedId,
        };
    }
    const result: ResumableStart = { provider, upload_url: uploadUrl };
    if (row.staged_file_id !== undefined) {
        result.staged_file_id = positiveId(row.staged_file_id);
        checkEchoes(row, result.staged_file_id);
    } else if (row.library_version_id !== undefined) {
        checkEchoes(row, positiveId(row.library_version_id));
    } else if (row.library_version !== undefined) {
        checkEchoes(row, positiveId(record(row.library_version).id));
    }
    return result;
};

export const readProviderUploadResult = (
    value: unknown,
    start: ResumableStart,
): ResumableUploadResult => {
    const row = record(value);
    if (start.provider === 'google_drive') {
        const id = row.id === undefined ? start.gdrive_id : text(row.id);
        if (id !== start.gdrive_id) invalid();
        return { provider: start.provider, id, staged_file_id: start.staged_file_id };
    }
    const id = text(row.id);
    if (id.length !== 11 || !/^[A-Za-z0-9_-]+$/.test(id)) invalid();
    const result: ResumableUploadResult = { provider: start.provider, id };
    if (start.staged_file_id !== undefined) result.staged_file_id = start.staged_file_id;
    return result;
};
