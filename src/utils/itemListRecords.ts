import type { RecommendationPresentation, ResponsiveImageData } from '../types';
import { readKeptWork, type KeptWork } from './keptWork';

export const LIBRARY_ITEM_PAGE_SIZE = 100;

type MediaRole = 'main' | 'dub';

interface ListMedia {
    id: number;
    file_type: string;
    source_type: string;
    source_value: string;
    url: string | null;
    is_encrypted: boolean;
    original_filename: string;
    language_code: string;
    language_label?: string;
    variant_label: string;
    version_role: MediaRole;
    is_primary: boolean;
    playback_compatible: boolean;
    timeline_group: string;
    readiness_status: 'ready';
    /** How long a recording is and how many files it has; left out where nobody measured it. */
    recording?: { files: number; duration: number };
}

/** Canonical list fields used by workspace and author resource cards/actions. */
export interface LibraryListItem {
    id: number;
    title: string;
    slug: string;
    description: string;
    permalink: string;
    library_permalink: string;
    visibility: 'public' | 'private' | null;
    /** Who sees it, where people have books of their own. */
    kept?: KeptWork;
    /** Whether it is published yet; left out where the answer does not say. */
    status?: string;
    // The producer forwards this VARCHAR unchanged; it is not an enum or a grant.
    access_level: string;
    media_type: string;
    date_display: string;
    date_created: string | null;
    date_modified: string | null;
    item_author: string;
    language_code: string;
    is_recommendation: boolean;
    recommendation_kind?: 'community' | 'editorial';
    recommendation?: RecommendationPresentation;
    thumbnail_url: string | null;
    cover_url: string | null;
    thumbnail_image: ResponsiveImageData | null;
    terms: { type: Array<{ name: string; slug: string }> };
    authors_full: Array<{
        id: number;
        name: string;
        display_name: string;
        role: string;
        permalink: string;
    }>;
    assets: ListMedia[];
    content_summary: { readable: boolean; watchable: boolean; downloadable: boolean };
    capabilities: {
        read_content: boolean;
        edit: boolean;
        delete: boolean;
        share: boolean;
        highlight?: boolean;
    };
    is_highlighted?: boolean;
}

const invalid = () => new Error('Invalid library item response.');
const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);
const isId = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value > 0;
const isNullableText = (value: unknown): value is string | null =>
    value === null || typeof value === 'string';
const isRole = (value: unknown): value is MediaRole => value === 'main' || value === 'dub';

function optionalText(value: unknown): string {
    if (value !== undefined && !isNullableText(value)) throw invalid();
    return value ?? '';
}

function readMedia(value: unknown): ListMedia[] {
    if (!Array.isArray(value)) throw invalid();
    const ids = new Set<number>();
    return value.map((row) => {
        if (
            !isRecord(row) ||
            !isId(row.id) ||
            ids.has(row.id) ||
            typeof row.file_type !== 'string' ||
            !isNullableText(row.source_type) ||
            (row.source_type === 'youtube' && typeof row.source_value !== 'string') ||
            !isNullableText(row.url) ||
            typeof row.is_encrypted !== 'boolean' ||
            !isNullableText(row.original_filename) ||
            !isNullableText(row.language_code) ||
            !isNullableText(row.variant_label) ||
            !isRole(row.version_role) ||
            typeof row.is_primary !== 'boolean' ||
            (row.playback_compatible !== undefined &&
                typeof row.playback_compatible !== 'boolean') ||
            (row.timeline_group !== undefined && !isNullableText(row.timeline_group)) ||
            row.readiness_status !== 'ready' ||
            (row.language_label !== undefined && typeof row.language_label !== 'string')
        )
            throw invalid();
        ids.add(row.id);
        return {
            id: row.id,
            file_type: row.file_type,
            source_type: row.source_type ?? '',
            source_value: row.source_type === 'youtube' ? (row.source_value as string) : '',
            url: row.url,
            is_encrypted: row.is_encrypted,
            original_filename: row.original_filename ?? '',
            language_code: row.language_code ?? '',
            variant_label: row.variant_label ?? '',
            version_role: row.version_role,
            is_primary: row.is_primary,
            playback_compatible: row.playback_compatible === true,
            timeline_group: optionalText(row.timeline_group) || 'original',
            readiness_status: 'ready',
            ...(row.language_label === undefined ? {} : { language_label: row.language_label }),
            ...(isRecord(row.recording) &&
            typeof row.recording.files === 'number' &&
            typeof row.recording.duration === 'number'
                ? { recording: { files: row.recording.files, duration: row.recording.duration } }
                : {}),
        };
    });
}

function readTypeTerms(value: unknown): LibraryListItem['terms'] {
    if (Array.isArray(value) && value.length === 0) return { type: [] };
    if (!isRecord(value)) throw invalid();
    if (value.type === undefined) return { type: [] };
    if (!Array.isArray(value.type)) throw invalid();
    return {
        type: value.type.map((row) => {
            if (!isRecord(row) || typeof row.name !== 'string' || typeof row.slug !== 'string')
                throw invalid();
            return { name: row.name, slug: row.slug };
        }),
    };
}

function readCredits(value: unknown): LibraryListItem['authors_full'] {
    if (!Array.isArray(value)) throw invalid();
    return value.map((row) => {
        if (!isRecord(row)) throw invalid();
        const id =
            typeof row.id === 'string' && /^[1-9]\d*$/.test(row.id) ? Number(row.id) : row.id;
        if (
            !isId(id) ||
            typeof row.name !== 'string' ||
            typeof row.display_name !== 'string' ||
            typeof row.role !== 'string' ||
            typeof row.permalink !== 'string'
        )
            throw invalid();
        return {
            id,
            name: row.name,
            display_name: row.display_name,
            role: row.role,
            permalink: row.permalink,
        };
    });
}

/** Shared responsive fields consumed by library cards and collection covers. */
export function readLibraryThumbnail(value: unknown): ResponsiveImageData | null {
    // LMS content-unavailable responses deliberately omit delivery fields.
    if (value === undefined || value === null) return null;
    if (
        !isRecord(value) ||
        typeof value.src !== 'string' ||
        (value.srcset !== undefined && value.srcset !== null && typeof value.srcset !== 'string') ||
        (value.alt !== undefined && value.alt !== null && typeof value.alt !== 'string') ||
        (value.sizes !== undefined && typeof value.sizes !== 'string') ||
        (value.width !== undefined && !isId(value.width)) ||
        (value.height !== undefined && !isId(value.height))
    )
        throw invalid();
    return {
        src: value.src,
        ...(typeof value.srcset === 'string' ? { srcset: value.srcset } : {}),
        ...(typeof value.alt === 'string' ? { alt: value.alt } : {}),
        ...(value.sizes === undefined ? {} : { sizes: value.sizes }),
        ...(value.width === undefined ? {} : { width: value.width }),
        ...(value.height === undefined ? {} : { height: value.height }),
    };
}

function readRecommendation(value: unknown, kind: unknown): RecommendationPresentation {
    if ((kind !== 'community' && kind !== 'editorial') || !isRecord(value) || value.kind !== kind)
        throw invalid();
    return {
        kind,
        label: optionalText(value.label),
        curator_name: optionalText(value.curator_name),
        provider_name: optionalText(value.provider_name),
        provider_url: optionalText(value.provider_url),
        editorial_note: optionalText(value.editorial_note),
    };
}

function readItem(value: unknown): LibraryListItem {
    if (
        !isRecord(value) ||
        !isId(value.id) ||
        typeof value.title !== 'string' ||
        typeof value.slug !== 'string' ||
        typeof value.description !== 'string' ||
        typeof value.permalink !== 'string' ||
        typeof value.library_permalink !== 'string' ||
        (value.visibility !== null &&
            value.visibility !== 'public' &&
            value.visibility !== 'private') ||
        typeof value.access_level !== 'string' ||
        !isNullableText(value.media_type) ||
        typeof value.date_display !== 'string' ||
        !isNullableText(value.date_created) ||
        !isNullableText(value.date_modified) ||
        typeof value.item_author !== 'string' ||
        typeof value.is_recommendation !== 'boolean' ||
        (value.thumbnail_url !== undefined && !isNullableText(value.thumbnail_url)) ||
        (value.cover_url !== undefined && !isNullableText(value.cover_url)) ||
        !isRecord(value.content_summary) ||
        typeof value.content_summary.readable !== 'boolean' ||
        typeof value.content_summary.watchable !== 'boolean' ||
        typeof value.content_summary.downloadable !== 'boolean' ||
        !isRecord(value.capabilities) ||
        typeof value.capabilities.edit !== 'boolean' ||
        typeof value.capabilities.delete !== 'boolean' ||
        typeof value.capabilities.share !== 'boolean' ||
        (value.capabilities.read_content !== undefined &&
            typeof value.capabilities.read_content !== 'boolean') ||
        (value.capabilities.highlight !== undefined &&
            typeof value.capabilities.highlight !== 'boolean') ||
        (value.is_highlighted !== undefined && typeof value.is_highlighted !== 'boolean')
    )
        throw invalid();
    const recommendation = value.is_recommendation
        ? readRecommendation(value.recommendation, value.recommendation_kind)
        : null;
    const kept = readKeptWork(value.kept);
    return {
        id: value.id,
        title: value.title,
        slug: value.slug,
        description: value.description,
        permalink: value.permalink,
        library_permalink: value.library_permalink,
        visibility: value.visibility,
        ...(kept ? { kept } : {}),
        ...(typeof value.status === 'string' ? { status: value.status } : {}),
        access_level: value.access_level,
        media_type: value.media_type ?? 'document',
        date_display: value.date_display,
        date_created: value.date_created,
        date_modified: value.date_modified,
        item_author: value.item_author,
        language_code: optionalText(value.language_code),
        is_recommendation: value.is_recommendation,
        ...(recommendation ? { recommendation_kind: recommendation.kind, recommendation } : {}),
        thumbnail_url: value.thumbnail_url ?? null,
        cover_url: value.cover_url ?? null,
        thumbnail_image: readLibraryThumbnail(value.thumbnail_image),
        terms: readTypeTerms(value.terms),
        authors_full: readCredits(value.authors_full),
        assets: readMedia(value.assets),
        content_summary: {
            readable: value.content_summary.readable,
            watchable: value.content_summary.watchable,
            downloadable: value.content_summary.downloadable,
        },
        capabilities: {
            read_content: value.capabilities.read_content === true,
            edit: value.capabilities.edit,
            delete: value.capabilities.delete,
            share: value.capabilities.share,
            ...(value.capabilities.highlight === undefined
                ? {}
                : { highlight: value.capabilities.highlight }),
        },
        ...(value.is_highlighted === undefined ? {} : { is_highlighted: value.is_highlighted }),
    };
}

/** Every caller reads one canonical item page, including each bookmark batch. */
export function readLibraryItemPage(value: unknown): LibraryListItem[] {
    if (!Array.isArray(value) || value.length > LIBRARY_ITEM_PAGE_SIZE) throw invalid();
    const ids = new Set<number>();
    return value.map((row) => {
        const item = readItem(row);
        if (ids.has(item.id)) throw invalid();
        ids.add(item.id);
        return item;
    });
}
