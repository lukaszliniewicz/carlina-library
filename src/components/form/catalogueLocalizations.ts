type LocalizationStatus = 'draft' | 'in_review' | 'approved' | 'published';
export interface CatalogueLocalization {
    readonly id: number;
    readonly itemId: number;
    readonly language: string;
    readonly title: string;
    readonly description: string;
    readonly revision: number;
    readonly publishedRevision: number;
    readonly sourceHash: string;
    readonly status: LocalizationStatus;
    readonly stale: boolean;
    readonly managedBy: 'library' | 'lms';
}
export interface CatalogueLocalizations {
    readonly id: number;
    readonly title: string;
    readonly description: string;
    readonly sourceLanguage: string;
    readonly sourceHash: string;
    readonly revision: number;
    readonly languages: readonly { readonly code: string; readonly label: string }[];
    readonly rows: readonly CatalogueLocalization[];
    readonly lmsUrl: string | null;
}
const record = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);
const invalid = (): never => {
    throw new Error('Invalid catalogue localization response.');
};
const id = (value: unknown): number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value > 0 ? value : invalid();
const revision = (value: unknown): number =>
    typeof value === 'number' &&
    Number.isSafeInteger(value) &&
    value >= 0 &&
    value < Number.MAX_SAFE_INTEGER
        ? value
        : invalid();
const text = (value: unknown): string => (typeof value === 'string' ? value : invalid());
const description = (value: unknown): string => (value === null ? '' : text(value));
const language = (value: unknown): string =>
    typeof value === 'string' &&
    value.length <= 35 &&
    /^[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$/.test(value)
        ? value
        : invalid();
const status = (value: unknown): LocalizationStatus =>
    value === 'draft' || value === 'in_review' || value === 'approved' || value === 'published'
        ? value
        : invalid();

export function localizationItemId(value: number | string): number | null {
    const candidate = typeof value === 'string' && /^[1-9]\d*$/.test(value) ? Number(value) : value;
    return typeof candidate === 'number' && Number.isSafeInteger(candidate) && candidate > 0
        ? candidate
        : null;
}

export function readCatalogueLocalization(value: unknown, itemId: number): CatalogueLocalization {
    if (!record(value) || id(value.item_id) !== itemId || typeof value.is_stale !== 'boolean')
        return invalid();
    if (value.managed_by !== 'library' && value.managed_by !== 'lms') return invalid();
    return Object.freeze({
        id: id(value.id),
        itemId,
        language: language(value.language_code),
        title: text(value.title),
        description: description(value.description),
        revision: revision(value.content_revision),
        publishedRevision: revision(value.published_revision),
        sourceHash: text(value.source_hash),
        status: status(value.workflow_status),
        stale: value.is_stale,
        managedBy: value.managed_by,
    });
}

function lmsWorkspace(value: unknown): string | null {
    if (!record(value)) return null;
    // These finite metadata keys are still emitted by the current LMS producer.
    for (const key of ['lms_edit_url', 'lms_course_edit_url', 'source_edit_url']) {
        const raw = value[key];
        if (raw === undefined || raw === null || raw === '') continue;
        if (typeof raw !== 'string') return null;
        try {
            const url = new URL(raw, window.location.origin);
            if (!['http:', 'https:'].includes(url.protocol) || url.username || url.password)
                return null;
            if (url.searchParams.get('workspace') === 'translations') return raw;
            url.searchParams.set('workspace', 'translations');
            return url.toString();
        } catch {
            return null;
        }
    }
    return null;
}

/** Edit item already owns the full working rows; no second localization read is needed. */
export function readCatalogueLocalizations(
    item: unknown,
    registry: unknown,
    itemId: number,
): CatalogueLocalizations {
    if (
        !record(item) ||
        id(item.id) !== itemId ||
        !record(item.capabilities) ||
        item.capabilities.edit !== true ||
        !record(registry) ||
        !Array.isArray(registry.languages) ||
        !Array.isArray(item.localizations) ||
        typeof item.source_hash !== 'string' ||
        !/^[a-f0-9]{64}$/.test(item.source_hash)
    )
        return invalid();
    const languageIds = new Set<string>();
    const languages = registry.languages.map((entry: unknown) => {
        if (!record(entry)) return invalid();
        const code = language(entry.language_code);
        if (languageIds.has(code.toLowerCase())) return invalid();
        languageIds.add(code.toLowerCase());
        const label =
            (typeof entry.native_name === 'string' && entry.native_name) ||
            (typeof entry.english_name === 'string' && entry.english_name) ||
            code;
        return Object.freeze({ code, label });
    });
    const rowIds = new Set<number>();
    const rowLanguages = new Set<string>();
    const rows = item.localizations.map((entry: unknown) => {
        const row = readCatalogueLocalization(entry, itemId);
        if (rowIds.has(row.id) || rowLanguages.has(row.language.toLowerCase())) return invalid();
        rowIds.add(row.id);
        rowLanguages.add(row.language.toLowerCase());
        return row;
    });
    return Object.freeze({
        id: itemId,
        title: text(item.title),
        description: description(item.description),
        sourceLanguage: language(item.source_language),
        sourceHash: item.source_hash,
        revision: revision(item.content_revision),
        languages: Object.freeze(languages),
        rows: Object.freeze(rows),
        lmsUrl: rows.some((row) => row.managedBy === 'lms') ? lmsWorkspace(item.extra_data) : null,
    });
}

export function replaceCatalogueLocalization(
    model: CatalogueLocalizations,
    row: CatalogueLocalization,
): CatalogueLocalizations {
    if (
        row.itemId !== model.id ||
        model.rows.some((r) => r.id === row.id && r.language !== row.language)
    )
        return invalid();
    const found = model.rows.some((entry) => entry.language === row.language);
    return Object.freeze({
        ...model,
        rows: Object.freeze(
            found
                ? model.rows.map((entry) => (entry.language === row.language ? row : entry))
                : [...model.rows, row],
        ),
    });
}
