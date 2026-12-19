import { isRecord as object } from '../../utils/records';
import {
    getTocVersionFormat,
    getTocVersionLabel,
    isCurrentTocVersion,
    isPrimaryTocVersion,
    type TocContributorRole,
    type TocVersionLike,
} from './types';

export interface PublicTocReference {
    readonly id: number;
    readonly format: 'pdf' | 'epub';
    readonly label: string;
    readonly language: string;
}
interface PublicContributor {
    readonly name: string;
    readonly author_name: string;
    readonly role: TocContributorRole;
    readonly author_url: string;
}
type PublicTarget =
    | Readonly<{ type: 'pdf'; page: number; page_label?: string }>
    | Readonly<{ type: 'epub'; href: string }>
    | null;
export interface PublicTocEntry {
    readonly id: string;
    readonly label: string;
    readonly kind?: 'part';
    readonly contributors: readonly PublicContributor[];
    readonly target: PublicTarget;
    readonly reader_path: string;
    readonly children: readonly PublicTocEntry[];
}
export interface PublicToc {
    readonly versionId: number;
    readonly revision: number;
    readonly entries: readonly PublicTocEntry[];
    readonly entryCount: number;
}
const invalid = (): never => {
    throw new Error('Invalid public table of contents.');
};
const natural = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value >= 0;
const roles = new Set<TocContributorRole>([
    'author',
    'editor',
    'translator',
    'compiler',
    'contributor',
    'corporate_author',
]);
const role = (value: unknown): TocContributorRole => {
    for (const candidate of roles) if (candidate === value) return candidate;
    return invalid();
};

/** Copy only the fields consumed by the existing format/current-copy helpers. */
function readReferenceVersion(value: unknown): TocVersionLike & { label?: string } {
    if (!object(value)) return invalid();
    const version: TocVersionLike & { label?: string } = {};
    for (const key of [
        'format',
        'file_type',
        'file_name',
        'original_filename',
        'variant_label',
        'label',
        'language_code',
        'version_role',
        'readiness_status',
    ] as const) {
        const field = value[key];
        if (field === undefined || field === null) continue;
        if (typeof field !== 'string') return invalid();
        version[key] = field;
    }
    const numeric = (field: unknown): number => {
        if (typeof field === 'number' && Number.isFinite(field)) return field;
        if (typeof field === 'string' && /^(?:0|[1-9]\d*)$/.test(field)) {
            const number = Number(field);
            if (Number.isSafeInteger(number)) return number;
        }
        return invalid();
    };
    for (const key of ['id', 'superseded_by'] as const) {
        const field = value[key];
        if (field !== undefined && field !== null) version[key] = numeric(field);
    }
    const primary = value.is_primary;
    if (primary !== undefined && primary !== null)
        version.is_primary = typeof primary === 'boolean' ? primary : numeric(primary);
    return version;
}

/** Current/retained-copy selection remains owned by the existing version helpers. */
export function readPublicTocReferences(
    versions: unknown,
    languageCode: string,
): readonly PublicTocReference[] {
    if (!Array.isArray(versions)) return invalid();
    const received: readonly unknown[] = versions;
    const seen = new Set<number>();
    const wanted = languageCode.replace(/_/g, '-').toLowerCase();
    const references: Array<PublicTocReference & { primary: boolean }> = [];
    for (const original of received) {
        const version = readReferenceVersion(original);
        if (
            !isCurrentTocVersion(version) ||
            String(version.readiness_status || '')
                .trim()
                .toLowerCase() === 'pending'
        )
            continue;
        const id = Number(version.id);
        if (!natural(id) || id === 0 || String(id) !== String(version.id)) return invalid();
        if (seen.has(id)) continue;
        seen.add(id);
        if (
            version.language_code !== undefined &&
            version.language_code !== null &&
            typeof version.language_code !== 'string'
        )
            return invalid();
        const format = getTocVersionFormat(version);
        if (!format) return invalid();
        references.push({
            id,
            format,
            label: getTocVersionLabel(version),
            language: version.language_code || '',
            primary: isPrimaryTocVersion(version),
        });
    }
    references.sort((left, right) => {
        const preferred = (value: string) =>
            Number(value.replace(/_/g, '-').toLowerCase() === wanted);
        return (
            preferred(right.language) - preferred(left.language) ||
            Number(right.primary) - Number(left.primary)
        );
    });
    return Object.freeze(
        references.map(({ id, format, label, language }) =>
            Object.freeze({ id, format, label, language }),
        ),
    );
}

/** Copy the complete consumed public projection; no mutable editor snapshot is inferred. */
export function readPublicToc(value: unknown, reference: PublicTocReference): PublicToc {
    if (
        !natural(reference.id) ||
        reference.id === 0 ||
        !object(value) ||
        value.version_id !== reference.id ||
        !natural(value.content_revision) ||
        !Array.isArray(value.entries) ||
        (value.state !== 'empty' && value.state !== 'published')
    )
        return invalid();
    if (
        (value.state === 'empty' && value.entries.length !== 0) ||
        (value.state === 'published' && value.entries.length === 0)
    )
        return invalid();
    const seen = new Set<string>();
    let entryCount = 0;
    let targeted = false;
    const entries = (rows: unknown, depth: number): readonly PublicTocEntry[] => {
        if (!Array.isArray(rows) || (depth > 8 && rows.length > 0)) return invalid();
        const copied: PublicTocEntry[] = [];
        for (const row of rows) {
            if (
                !object(row) ||
                typeof row.id !== 'string' ||
                !/^toc_[a-f0-9]{24}$/.test(row.id) ||
                seen.has(row.id) ||
                typeof row.label !== 'string' ||
                !Array.isArray(row.contributors) ||
                row.contributors.length > 20 ||
                ++entryCount > 512
            )
                return invalid();
            seen.add(row.id);
            if (row.kind !== undefined && row.kind !== 'part') return invalid();
            const contributors: PublicContributor[] = [];
            for (const contributor of row.contributors) {
                if (
                    !object(contributor) ||
                    typeof contributor.name !== 'string' ||
                    (contributor.author_name !== undefined &&
                        typeof contributor.author_name !== 'string')
                )
                    return invalid();
                contributors.push(
                    Object.freeze({
                        name: contributor.name,
                        author_name:
                            typeof contributor.author_name === 'string'
                                ? contributor.author_name
                                : '',
                        role: role(contributor.role),
                        author_url:
                            typeof contributor.author_url === 'string'
                                ? contributor.author_url
                                : '',
                    }),
                );
            }
            let target: PublicTarget = null;
            if (row.target !== null) {
                if (!object(row.target) || row.target.type !== reference.format) return invalid();
                if (row.target.type === 'pdf') {
                    if (
                        !natural(row.target.page) ||
                        row.target.page === 0 ||
                        (row.target.page_label !== undefined &&
                            (typeof row.target.page_label !== 'string' ||
                                !row.target.page_label.trim()))
                    )
                        return invalid();
                    target = Object.freeze({
                        type: 'pdf',
                        page: row.target.page,
                        ...(row.target.page_label !== undefined
                            ? { page_label: row.target.page_label }
                            : {}),
                    });
                } else {
                    if (typeof row.target.href !== 'string' || !row.target.href.trim())
                        return invalid();
                    target = Object.freeze({ type: 'epub', href: row.target.href });
                }
            }
            if (target !== null) targeted = true;
            const path = row.reader_path;
            if (
                path !== undefined &&
                (typeof path !== 'string' ||
                    (path !== '' &&
                        (target === null || path !== `/reader/${reference.id}?toc=${row.id}`)))
            )
                return invalid();
            copied.push(
                Object.freeze({
                    id: row.id,
                    label: row.label,
                    ...(row.kind === 'part' ? { kind: 'part' as const } : {}),
                    contributors: Object.freeze(contributors),
                    target,
                    reader_path: typeof path === 'string' ? path : '',
                    children: entries(row.children, depth + 1),
                }),
            );
        }
        return Object.freeze(copied);
    };
    const copied = entries(value.entries, 1);
    if (value.state === 'published' && !targeted) return invalid();
    return Object.freeze({
        versionId: reference.id,
        revision: value.content_revision,
        entries: copied,
        entryCount,
    });
}
