import {
    getTocVersionFormat,
    getTocVersionLabel,
    isPrimaryTocVersion,
    isTocVersion,
    type TocContributorRole,
    type TocEntry,
    type TocSourceKind,
    type TocVersionLike,
    type TocWarning,
    type VersionTocEditState,
} from './types';

export interface EditorTocReference {
    /** Equality only: replacing a different copy must not retire this copy's unsaved draft. */
    readonly sourceIdentity: object;
    readonly id: number;
    readonly format: 'pdf' | 'epub';
    readonly label: string;
    readonly primary: boolean;
}
const invalid = (): never => {
    throw new Error('Invalid table-of-contents editor response.');
};
const object = (value: unknown): value is Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value);
const natural = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value >= 0;
const keys = (value: Record<string, unknown>, allowed: string[]) =>
    Object.keys(value).every((key) => allowed.includes(key));
const role = (value: unknown): TocContributorRole => {
    switch (value) {
        case 'author':
        case 'editor':
        case 'translator':
        case 'compiler':
        case 'contributor':
        case 'corporate_author':
            return value;
        default:
            return invalid();
    }
};
const sourceKind = (value: unknown): TocSourceKind => {
    switch (value) {
        case 'manual':
        case 'pdf_agent':
        case 'pdf_outline':
        case 'epub3_nav':
        case 'epub2_ncx':
            return value;
        default:
            return invalid();
    }
};

/** Editors retain old and pending copies; public-current eligibility is separate. */
export function readEditorTocReferences(versions: readonly TocVersionLike[]) {
    const received = versions;
    if (!Array.isArray(versions)) return invalid();
    const seen = new Set<number>();
    const references: EditorTocReference[] = [];
    for (const original of received) {
        if (!object(original)) return invalid();
        const version = { ...original };
        if (!isTocVersion(version)) continue;
        const id = Number(version.id);
        const format = getTocVersionFormat(version);
        if (!natural(id) || id === 0 || String(id) !== String(version.id) || !format)
            return invalid();
        if (seen.has(id)) continue;
        seen.add(id);
        references.push(
            Object.freeze({
                sourceIdentity: original,
                id,
                format,
                label: getTocVersionLabel(version),
                primary: isPrimaryTocVersion(version),
            }),
        );
    }
    return Object.freeze(references);
}

function readWarnings(value: unknown): TocWarning[] {
    if (!Array.isArray(value) || value.length > 64) return invalid();
    const warnings = value.map((warning): TocWarning => {
        if (typeof warning === 'string') return Object.freeze({ message: warning });
        if (
            !object(warning) ||
            !keys(warning, ['message', 'code']) ||
            typeof warning.message !== 'string' ||
            (warning.code !== undefined && typeof warning.code !== 'string')
        )
            return invalid();
        return Object.freeze({
            message: warning.message,
            ...(warning.code !== undefined ? { code: warning.code } : {}),
        });
    });
    Object.freeze(warnings);
    return warnings;
}

/** Renderable edit fields, not a canonicalization or integrity claim about stored drafts. */
function readEntries(value: unknown): TocEntry[] {
    let count = 0;
    const seen = new Set<string>();
    const list = (rows: unknown, depth: number): TocEntry[] => {
        if (!Array.isArray(rows) || (depth > 8 && rows.length > 0)) return invalid();
        const result = rows.map((row): TocEntry => {
            if (
                !object(row) ||
                !keys(row, [
                    'id',
                    'label',
                    'kind',
                    'contributors',
                    'target',
                    'children',
                    'reader_path',
                ]) ||
                typeof row.id !== 'string' ||
                !/^toc_[a-f0-9]{24}$/.test(row.id) ||
                seen.has(row.id) ||
                ++count > 512 ||
                typeof row.label !== 'string' ||
                (row.kind !== undefined && row.kind !== 'part') ||
                !Array.isArray(row.contributors) ||
                row.contributors.length > 20
            )
                return invalid();
            seen.add(row.id);
            const contributors = row.contributors.map((credit) => {
                if (
                    !object(credit) ||
                    !keys(credit, [
                        'name',
                        'role',
                        'author_id',
                        'display_name',
                        'author_name',
                        'author_slug',
                        'author_url',
                    ]) ||
                    typeof credit.name !== 'string' ||
                    (credit.author_id !== undefined &&
                        (!natural(credit.author_id) || credit.author_id === 0)) ||
                    (credit.display_name !== undefined && typeof credit.display_name !== 'string')
                )
                    return invalid();
                const url = typeof credit.author_url === 'string' ? credit.author_url : '';
                return Object.freeze({
                    name: credit.name,
                    role: role(credit.role),
                    ...(credit.author_id !== undefined ? { author_id: credit.author_id } : {}),
                    ...(credit.display_name !== undefined
                        ? { display_name: credit.display_name }
                        : {}),
                    ...(typeof credit.author_name === 'string'
                        ? { author_name: credit.author_name }
                        : {}),
                    ...(typeof credit.author_slug === 'string'
                        ? { author_slug: credit.author_slug }
                        : {}),
                    ...(/^(?:https?:\/\/|\/(?!\/))/.test(url) && !/[\u0000-\u0020\\]/.test(url)
                        ? { author_url: url }
                        : {}),
                });
            });
            Object.freeze(contributors);
            let target: TocEntry['target'] = null;
            if (row.target !== null) {
                const raw = row.target;
                if (!object(raw)) return invalid();
                if (raw.type === 'pdf') {
                    if (
                        !keys(raw, ['type', 'page', 'page_label']) ||
                        typeof raw.page !== 'number' ||
                        !Number.isSafeInteger(raw.page) ||
                        (raw.page_label !== undefined && typeof raw.page_label !== 'string')
                    )
                        return invalid();
                    target = Object.freeze({
                        type: 'pdf',
                        page: raw.page,
                        ...(raw.page_label !== undefined ? { page_label: raw.page_label } : {}),
                    });
                } else if (
                    raw.type === 'epub' &&
                    keys(raw, ['type', 'href']) &&
                    typeof raw.href === 'string'
                )
                    target = Object.freeze({ type: 'epub', href: raw.href });
                else return invalid();
            }
            return Object.freeze({
                id: row.id,
                label: row.label,
                ...(row.kind === 'part' ? { kind: 'part' as const } : {}),
                contributors,
                target,
                children: list(row.children, depth + 1),
            });
        });
        Object.freeze(result);
        return result;
    };
    return list(value, 1);
}

export function readEditorTocState(value: unknown, versionId: number): VersionTocEditState {
    if (
        !object(value) ||
        value.version_id !== versionId ||
        !natural(versionId) ||
        versionId === 0 ||
        !natural(value.item_id) ||
        !natural(value.content_revision) ||
        !['empty', 'draft', 'published', 'published_with_draft'].some(
            (state) => state === value.state,
        ) ||
        typeof value.draft_stale !== 'boolean' ||
        typeof value.published_stale !== 'boolean' ||
        typeof value.can_publish !== 'boolean'
    )
        return invalid();
    const snapshot = (raw: unknown, draft: boolean): VersionTocEditState['draft'] => {
        if (raw === null) return null;
        if (!object(raw) || typeof raw.content_hash !== 'string') return invalid();
        return Object.freeze({
            source_kind: sourceKind(raw.source_kind),
            content_hash: raw.content_hash,
            entries: readEntries(raw.entries),
            ...(draft ? { warnings: readWarnings(raw.warnings) } : {}),
        });
    };
    const draft = snapshot(value.draft, true);
    const published = snapshot(value.published, false);
    if (
        (!draft && !published && value.state !== 'empty') ||
        (draft && !published && value.state !== 'draft') ||
        (published && !draft && value.state !== 'published') ||
        (draft &&
            published &&
            value.state !== 'published' &&
            value.state !== 'published_with_draft') ||
        (value.can_publish &&
            (!draft || value.draft_stale || value.item_id === 0 || value.state === 'published'))
    )
        return invalid();
    // State has been admitted above without coercing an unknown value.
    const state = value.state;
    if (
        state !== 'empty' &&
        state !== 'draft' &&
        state !== 'published' &&
        state !== 'published_with_draft'
    )
        return invalid();
    return Object.freeze({
        version_id: versionId,
        item_id: value.item_id,
        content_revision: value.content_revision,
        state,
        draft,
        published,
        draft_stale: value.draft_stale,
        published_stale: value.published_stale,
        can_publish: value.can_publish,
    });
}

/** Only explicit native validation rejection is editable without an uncertain-write review. */
export function tocValidationMessage(status: number, value: unknown): string | null {
    if (
        status !== 400 ||
        !object(value) ||
        typeof value.code !== 'string' ||
        !value.code.startsWith('toc_') ||
        typeof value.message !== 'string' ||
        !value.message.trim() ||
        value.message.length > 1000 ||
        !object(value.data) ||
        value.data.status !== 400
    )
        return null;
    return value.message;
}
