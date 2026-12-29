import type { TocEntry } from '../toc/types';

/** Formats that become an EPUB, or are drawn like a PDF, in the browser. */
export type StoredFormat = 'mobi' | 'azw3' | 'djvu';

interface ReaderAuthor {
    name: string;
    display_name?: string | null;
    role?: string | null;
    author_role?: string | null;
    entity_type?: string | null;
    first_name?: string | null;
    middle_name?: string | null;
    last_name?: string | null;
}

export interface ReaderItem {
    id: number;
    title: string;
    slug: string;
    visibility: string;
    can_share: boolean;
    can_edit: boolean;
    permalink: string;
    authors_full: ReaderAuthor[];
    date_display: string;
    publisher: string;
    identifier_1: string;
    identifier_2: string;
}

export interface ReaderVersionFields {
    id: number;
    item_id: number;
    file_type: string;
    source_type: string | null;
    original_filename: string | null;
    language_code: string | null;
    variant_label: string | null;
    version_role: string | null;
    is_primary: boolean;
    /** How the reader shows it: by pages, or as flowing text. */
    format: 'pdf' | 'epub';
    /** What the file is, where that is something else (ADR-0231). */
    stored_format?: StoredFormat;
}

export interface ReaderVersionOption extends ReaderVersionFields {
    source_type: string;
    original_filename: string;
    language_code: string;
    variant_label: string;
    version_role: string;
}

interface ReaderVersion extends ReaderVersionFields {
    is_encrypted: boolean;
    /** `waiting`: made by machine and not published yet; only sent to those who may edit the item. */
    readiness_status: 'ready' | 'waiting';
    /** Set for a file that a program made; read with readMadeByMachine(). */
    edition?: unknown;
    /** Names the file's bytes for the browser cache; absent in course previews. */
    content_key?: string | null;
    /** Bytes the reader will receive, when the server knows it without a provider call. */
    file_size?: number | null;
}

export interface ReaderPayload {
    asset_url: string;
    format: 'pdf' | 'epub';
    item: ReaderItem;
    version: ReaderVersion;
    available_versions: ReaderVersionOption[];
    /** Recordings of the same work; read with readRecordings(). */
    recordings?: unknown;
    toc: TocEntry[] | null;
    reading_context?: { type: 'lms_working'; course_id: number };
}

export class ReaderPayloadError extends Error {}

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);
const isId = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value > 0;
const isText = (value: unknown): value is string => typeof value === 'string';
const isNullableText = (value: unknown) => value === null || isText(value);
const isFormat = (value: unknown): value is 'pdf' | 'epub' => value === 'pdf' || value === 'epub';
const isStoredFormat = (value: unknown, format: unknown): value is StoredFormat =>
    format === 'pdf' ? value === 'djvu' : value === 'mobi' || value === 'azw3';

/** The name of a copy's format, as readers know it. */
export const shownFormat = ({
    format,
    stored_format: stored,
}: Pick<ReaderVersionFields, 'format' | 'stored_format'>): string =>
    stored === 'djvu' ? 'DjVu' : (stored ?? format).toUpperCase();

const isAuthor = (value: unknown): value is ReaderAuthor =>
    isRecord(value) &&
    isText(value.name) &&
    [
        'display_name',
        'role',
        'author_role',
        'entity_type',
        'first_name',
        'middle_name',
        'last_name',
    ].every((key) => value[key] === undefined || isNullableText(value[key]));

export const isItem = (value: unknown, preview = false): value is ReaderItem =>
    isRecord(value) &&
    (preview ? value.id === 0 : isId(value.id)) &&
    [
        'title',
        'slug',
        'visibility',
        'permalink',
        'date_display',
        'publisher',
        'identifier_1',
        'identifier_2',
    ].every((key) => isText(value[key])) &&
    typeof value.can_share === 'boolean' &&
    typeof value.can_edit === 'boolean' &&
    Array.isArray(value.authors_full) &&
    value.authors_full.every(isAuthor);

const isVersionFields = (value: unknown, preview = false): value is ReaderVersionFields =>
    isRecord(value) &&
    isId(value.id) &&
    (preview ? value.item_id === 0 : isId(value.item_id)) &&
    isText(value.file_type) &&
    ['source_type', 'original_filename', 'language_code', 'variant_label', 'version_role'].every(
        (key) => isNullableText(value[key]),
    ) &&
    typeof value.is_primary === 'boolean' &&
    isFormat(value.format) &&
    (value.stored_format === undefined || isStoredFormat(value.stored_format, value.format));

const isSelectedVersion = (value: unknown, preview = false): value is ReaderVersion =>
    isRecord(value) &&
    isVersionFields(value, preview) &&
    typeof value.is_encrypted === 'boolean' &&
    (value.readiness_status === 'ready' || (!preview && value.readiness_status === 'waiting')) &&
    (value.content_key === undefined ||
        value.content_key === null ||
        (isText(value.content_key) && /^[a-f0-9]{32}$/.test(value.content_key))) &&
    (value.file_size === undefined ||
        value.file_size === null ||
        (typeof value.file_size === 'number' &&
            Number.isSafeInteger(value.file_size) &&
            value.file_size >= 0));

export const isVersionOption = (value: unknown, preview = false): value is ReaderVersionOption =>
    isRecord(value) &&
    isVersionFields(value, preview) &&
    ['source_type', 'original_filename', 'language_code', 'variant_label', 'version_role'].every(
        (key) => isText(value[key]),
    );

export const isAssetUrl = (value: unknown): value is string => {
    if (!isText(value) || !value.trim()) return false;
    try {
        const url = new URL(value, 'https://reader.invalid/');
        return url.protocol === 'https:' || url.protocol === 'http:';
    } catch {
        return false;
    }
};

const isContributor = (value: unknown) =>
    isRecord(value) &&
    isText(value.name) &&
    isText(value.role) &&
    ['author', 'editor', 'translator', 'compiler', 'contributor', 'corporate_author'].includes(
        value.role,
    ) &&
    (value.author_id === undefined || isId(value.author_id)) &&
    ['display_name', 'author_slug', 'author_name', 'author_url'].every(
        (key) => value[key] === undefined || isText(value[key]),
    );

const isTarget = (value: unknown) =>
    value === null ||
    (isRecord(value) &&
        ((value.type === 'pdf' &&
            isId(value.page) &&
            (value.page_label === undefined || isText(value.page_label))) ||
            (value.type === 'epub' && isText(value.href))));

function isToc(value: unknown): value is TocEntry[] | null {
    if (value === null) return true;
    if (!Array.isArray(value)) return false;
    // Match the published TOC's existing server bounds; do not recanonicalize it.
    const ids = new Set<string>();
    let count = 0;
    const walk = (entries: unknown[], depth: number): boolean => {
        if (entries.length === 0) return true;
        if (depth > 8) return false;
        for (const entry of entries) {
            if (
                ++count > 512 ||
                !isRecord(entry) ||
                !isText(entry.id) ||
                !entry.id ||
                ids.has(entry.id) ||
                !isText(entry.label) ||
                (entry.kind !== undefined && entry.kind !== 'part') ||
                (entry.reader_path !== undefined && !isText(entry.reader_path)) ||
                !isTarget(entry.target) ||
                !Array.isArray(entry.children) ||
                (entry.contributors !== undefined &&
                    (!Array.isArray(entry.contributors) ||
                        entry.contributors.length > 20 ||
                        !entry.contributors.every(isContributor)))
            )
                return false;
            ids.add(entry.id);
            if (!walk(entry.children, depth + 1)) return false;
        }
        return true;
    };
    return walk(value, 1);
}

const isPayload = (
    value: unknown,
    versionId: number,
    previewCourseId?: number,
): value is ReaderPayload => {
    if (!isRecord(value)) return false;
    const context = value.reading_context;
    const preview = previewCourseId !== undefined;
    if (preview) {
        if (
            !isId(previewCourseId) ||
            !isRecord(context) ||
            context.type !== 'lms_working' ||
            context.course_id !== previewCourseId ||
            Object.keys(context).some((key) => !['type', 'course_id'].includes(key))
        )
            return false;
    } else if (context !== undefined) return false;
    if (
        !isAssetUrl(value.asset_url) ||
        !isFormat(value.format) ||
        !isItem(value.item, preview) ||
        !isSelectedVersion(value.version, preview) ||
        value.version.id !== versionId ||
        value.version.item_id !== value.item.id ||
        value.version.format !== value.format ||
        !Array.isArray(value.available_versions) ||
        !isToc(value.toc)
    )
        return false;
    if (
        preview &&
        (value.item.visibility !== 'private' ||
            value.item.can_share ||
            value.item.can_edit ||
            value.available_versions.length !== 1)
    )
        return false;
    const ids = new Set<number>();
    for (const option of value.available_versions) {
        if (
            !isVersionOption(option, preview) ||
            option.item_id !== value.item.id ||
            ids.has(option.id) ||
            (preview && option.id !== versionId)
        )
            return false;
        ids.add(option.id);
    }
    return true;
};

export const readReaderPayload = (
    value: unknown,
    versionId: number,
    previewCourseId?: number,
): ReaderPayload => {
    if (!isId(versionId) || !isPayload(value, versionId, previewCourseId))
        throw new ReaderPayloadError('Invalid reader response.');
    return value;
};
