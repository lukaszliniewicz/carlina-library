import { getDownloadVariantLabel } from '../../utils/libraryFiles';
export type TocContributorRole =
    'author' | 'editor' | 'translator' | 'compiler' | 'contributor' | 'corporate_author';

interface TocContributor {
    name: string;
    role: TocContributorRole;
    author_id?: number;
    display_name?: string;
    author_slug?: string;
    author_name?: string;
    author_url?: string;
}

interface TocPdfTarget {
    type: 'pdf';
    page: number;
    page_label?: string;
}

interface TocEpubTarget {
    type: 'epub';
    href: string;
}

type TocTarget = TocPdfTarget | TocEpubTarget | null;

export interface TocEntry {
    id: string;
    label: string;
    kind?: 'part';
    contributors?: TocContributor[];
    target: TocTarget;
    children: TocEntry[];
    reader_path?: string;
}

type TocDraftContributor = Pick<TocContributor, 'name' | 'role' | 'author_id' | 'display_name'>;
interface TocDraftEntry extends Pick<TocEntry, 'id' | 'label' | 'kind' | 'target'> {
    contributors: TocDraftContributor[];
    children: TocDraftEntry[];
}

// Select editable fields; the server still owns validation and canonicalization.
export const toTocDraftEntries = (entries: TocEntry[]): TocDraftEntry[] =>
    entries.map((entry) => ({
        id: entry.id,
        label: entry.label,
        contributors: (entry.contributors || []).map((contributor) => ({
            name: contributor.name,
            role: contributor.role,
            ...(contributor.author_id !== undefined ? { author_id: contributor.author_id } : {}),
            ...(contributor.display_name !== undefined
                ? { display_name: contributor.display_name }
                : {}),
        })),
        target:
            entry.target?.type === 'pdf'
                ? {
                      type: entry.target.type,
                      page: entry.target.page,
                      ...(entry.target.page_label !== undefined
                          ? { page_label: entry.target.page_label }
                          : {}),
                  }
                : entry.target
                  ? { type: entry.target.type, href: entry.target.href }
                  : null,
        children: toTocDraftEntries(entry.children),
        ...(entry.kind !== undefined ? { kind: entry.kind } : {}),
    }));

export type TocSourceKind = 'epub3_nav' | 'epub2_ncx' | 'pdf_agent' | 'pdf_outline' | 'manual';

export interface TocWarning {
    code?: string;
    message: string;
}

interface TocSnapshot {
    source_kind: TocSourceKind;
    entries: TocEntry[];
    warnings?: TocWarning[];
    content_hash?: string;
    updated_at?: string;
    published_at?: string;
}

export interface VersionTocEditState {
    version_id: number;
    item_id: number;
    content_revision: number;
    state: 'empty' | 'draft' | 'published' | 'published_with_draft';
    draft: TocSnapshot | null;
    published: TocSnapshot | null;
    draft_stale: boolean;
    published_stale: boolean;
    can_publish: boolean;
}

export interface TocVersionLike {
    id?: number | undefined;
    format?: string;
    file_type?: string;
    file_name?: string | undefined;
    original_filename?: string | undefined;
    variant_label?: string;
    language_code?: string | null;
    version_role?: string;
    is_primary?: boolean | number;
    readiness_status?: string;
    superseded_by?: number;
}

export const getTocVersionFormat = (version: TocVersionLike): 'pdf' | 'epub' | '' => {
    const candidates = [
        version.format,
        version.file_type,
        version.original_filename?.split('.').pop(),
        version.file_name?.split('.').pop(),
    ].map((value) =>
        String(value || '')
            .trim()
            .toLowerCase(),
    );

    if (candidates.some((value) => value === 'pdf' || value === 'application/pdf')) return 'pdf';
    if (
        candidates.some((value) =>
            ['epub', 'application/epub+zip', 'application/x-epub+zip'].includes(value),
        )
    )
        return 'epub';
    return '';
};

export const isTocVersion = (version: TocVersionLike) => {
    const role = String(version.version_role || 'main').toLowerCase();
    const readiness = String(version.readiness_status || '')
        .trim()
        .toLowerCase();
    return Boolean(
        Number(version.id) > 0 &&
        getTocVersionFormat(version) &&
        !['subtitle', 'transcript'].includes(role) &&
        (!readiness || ['ready', 'pending'].includes(readiness)),
    );
};

// Catalogue navigation uses current copies; the editor and direct old reader
// continue to use isTocVersion so retained navigation is not destroyed.
export const isCurrentTocVersion = (version: TocVersionLike) =>
    isTocVersion(version) && !(Number(version.superseded_by) > 0);

export const isPrimaryTocVersion = (version: TocVersionLike) =>
    version.is_primary === true || Number(version.is_primary) > 0;

export const getTocVersionLabel = (version: TocVersionLike) => {
    const format = getTocVersionFormat(version).toUpperCase();
    const name = getDownloadVariantLabel(version, format);
    const language = String(version.language_code || '').trim();
    return [
        format,
        name && name.toUpperCase() !== format ? name : '',
        language && language !== 'und' ? language : '',
    ]
        .filter(Boolean)
        .join(' · ');
};

export const countTocEntries = (entries: TocEntry[]): number =>
    entries.reduce(
        (count, entry) =>
            count + 1 + countTocEntries(Array.isArray(entry.children) ? entry.children : []),
        0,
    );
