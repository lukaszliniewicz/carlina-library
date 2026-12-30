import type { RelatedMaterial } from './RelatedMaterials';
import type { FileFormat } from './FileFormats';
import type { EditorMetadataDraft } from './editorMetadataDraft';
import { editorAuthorPayload } from './editorAuthors';
import { removedVersionIds } from '../../utils/editorMedia';

/** Comma-separated form tags reach the items controller as its admitted string array. */
const editorTagsPayload = (tags: string): string[] =>
    tags
        .split(',')
        .map((tag) => tag.trim())
        .filter((tag) => tag !== '');

/** Client-owned version inputs; delivery URLs and physical bookkeeping are read-only. */
export const editorVersionPayload = (version: FileFormat) => ({
    id: version.id,
    file_type: version.file_type || version.format,
    source_type: version.source_type,
    source_value: version.source_value,
    original_filename: version.original_filename || version.file_name,
    is_encrypted: version.is_encrypted,
    language_code: version.language_code,
    variant_label: version.variant_label,
    version_role: version.version_role,
    is_primary: version.is_primary,
    timeline_group: version.timeline_group,
    source_metadata: version.source_metadata,
});

interface EditorChildRemovalPayload {
    item_id: number;
    delete?: '1';
    detach?: '1';
}

type EditorChildEntry = EditorChildPayload | EditorChildRemovalPayload;

export interface EditorChildPayload extends EditorMetadataDraft {
    item_id: number;
    title: string;
    description: RelatedMaterial['description'];
    status: RelatedMaterial['status'];
    type_term_id: RelatedMaterial['type_term_id'];
    type_slug: RelatedMaterial['type_slug'];
    language_code: RelatedMaterial['language'];
    authors: ReturnType<typeof editorAuthorPayload>[] | undefined;
    versions: ReturnType<typeof editorVersionPayload>[];
    delete_versions: number[];
    structure: EditorChildEntry[];
    auxiliary: EditorChildEntry[];
}

export interface EditorChildrenSnapshot {
    readonly structure: readonly RelatedMaterial[];
    readonly auxiliary: readonly RelatedMaterial[];
}

export interface EditorChildrenSubmission {
    readonly structure: EditorChildEntry[];
    readonly auxiliary: EditorChildEntry[];
    readonly removedCount: number;
}

const positiveChildId = (material: Pick<RelatedMaterial, 'id'>): number | null => {
    const id = material.id;
    return typeof id === 'number' && Number.isSafeInteger(id) && id > 0 ? id : null;
};

/** Linked LMS children are detached from a hierarchy, never deleted with their files. */
const isLinkedLmsChild = (material: Pick<RelatedMaterial, 'extra_data'>): boolean => {
    const extra = material.extra_data;
    if (extra === null || typeof extra !== 'object' || Array.isArray(extra)) return false;
    const mode = (extra as Record<string, unknown>).lms_sync_mode;
    return typeof mode === 'string' && mode.trim().toLowerCase() === 'linked';
};

const editorChildRemovalPayload = (
    material: Pick<RelatedMaterial, 'id' | 'extra_data'>,
): EditorChildRemovalPayload | null => {
    const id = positiveChildId(material);
    if (id === null) return null;
    return isLinkedLmsChild(material) ? { item_id: id, detach: '1' } : { item_id: id, delete: '1' };
};

interface ChildPayloadContext {
    readonly savedById: ReadonlyMap<number, RelatedMaterial>;
    readonly currentIds: ReadonlySet<number>;
    readonly emittedRemovalIds: Set<number>;
    removedCount: number;
}

const collectSavedById = (
    materials: readonly RelatedMaterial[] | undefined,
    savedById: Map<number, RelatedMaterial>,
): void => {
    for (const material of materials || []) {
        const id = positiveChildId(material);
        if (id !== null && !savedById.has(id)) savedById.set(id, material);
        collectSavedById(material.structure, savedById);
        collectSavedById(material.auxiliary, savedById);
    }
};

const collectCurrentIds = (
    materials: readonly RelatedMaterial[] | undefined,
    currentIds: Set<number>,
): void => {
    for (const material of materials || []) {
        const id = positiveChildId(material);
        if (id !== null) currentIds.add(id);
        collectCurrentIds(material.structure, currentIds);
        collectCurrentIds(material.auxiliary, currentIds);
    }
};

const isReusedItem = (material: RelatedMaterial): boolean =>
    material.source_type === 'library_item';

const buildChildPayload = (
    material: RelatedMaterial,
    context: ChildPayloadContext,
): EditorChildPayload => {
    const id = positiveChildId(material);
    const saved = id === null ? undefined : context.savedById.get(id);
    return {
        item_id: id ?? 0,
        title: material.title,
        description: material.description,
        status: material.status,
        type_term_id: material.type_term_id,
        type_slug: material.type_slug,
        language_code: material.language,
        publisher: material.publisher,
        container_title: material.container_title,
        identifier_1: material.identifier_1,
        identifier_2: material.identifier_2,
        part_detail_1: material.part_detail_1,
        part_detail_2: material.part_detail_2,
        extent: material.extent,
        date_display: material.date_display,
        date_end: material.date_end,
        extra_data: material.extra_data,
        authors: material.authors?.map(editorAuthorPayload),
        versions: (material.versions || []).map(editorVersionPayload),
        delete_versions: removedVersionIds(material.savedVersionIds || [], material.versions || []),
        structure: buildChildList(saved?.structure, material.structure, context, isReusedItem),
        auxiliary: buildChildList(saved?.auxiliary, material.auxiliary, context, isReusedItem),
    };
};

const buildChildList = (
    savedList: readonly RelatedMaterial[] | undefined,
    currentList: readonly RelatedMaterial[] | undefined,
    context: ChildPayloadContext,
    skipCurrent?: (material: RelatedMaterial) => boolean,
): EditorChildEntry[] => {
    const entries: EditorChildEntry[] = [];
    for (const material of currentList || []) {
        if (skipCurrent?.(material)) continue;
        entries.push(buildChildPayload(material, context));
    }
    for (const saved of savedList || []) {
        const id = positiveChildId(saved);
        if (id === null || context.currentIds.has(id) || context.emittedRemovalIds.has(id))
            continue;
        const removal = editorChildRemovalPayload(saved);
        if (removal === null) continue;
        context.emittedRemovalIds.add(id);
        context.removedCount += 1;
        entries.push(removal);
    }
    return entries;
};

/** Each child submits its canonical identities and owned fields, never an edit-response replay. */
export const editorChildPayload = (material: RelatedMaterial): EditorChildPayload =>
    buildChildPayload(material, {
        savedById: new Map(),
        currentIds: new Set(),
        emittedRemovalIds: new Set(),
        removedCount: 0,
    });

/** Build both root child families and submit one terminal entry per removed saved child. */
export const editorChildrenPayload = (
    saved: EditorChildrenSnapshot,
    current: EditorChildrenSnapshot,
): EditorChildrenSubmission => {
    const savedById = new Map<number, RelatedMaterial>();
    collectSavedById(saved.structure, savedById);
    collectSavedById(saved.auxiliary, savedById);
    const currentIds = new Set<number>();
    collectCurrentIds(current.structure, currentIds);
    collectCurrentIds(current.auxiliary, currentIds);
    const context: ChildPayloadContext = {
        savedById,
        currentIds,
        emittedRemovalIds: new Set(),
        removedCount: 0,
    };
    const structure = buildChildList(saved.structure, current.structure, context);
    const auxiliary = buildChildList(
        saved.auxiliary,
        current.auxiliary,
        context,
        (material) => material.source_type === 'library_item',
    );
    return { structure, auxiliary, removedCount: context.removedCount };
};

interface EditorItemPayloadForm {
    title: string;
    description: string;
    parent_id: string | number;
    type_term_id: string | number;
    tags: string;
    is_recommendation: boolean;
    recommendation_kind: 'community' | 'editorial';
    recommendation_provider_name: string;
    recommendation_provider_url: string;
    recommendation_editorial_note: string;
    is_unlisted: boolean;
    post_to_activity: boolean;
    access_level: string;
    visibility: string;
    language: string;
    youtube_privacy: string;
    publisher: string;
    identifier_1: string;
    identifier_2: string;
    container_title: string;
    part_detail_1: string;
    part_detail_2: string;
    extent: string;
    date_display: string;
    date_end: string | null;
    submission_reason: string;
    extra_data: unknown;
}

export interface EditorItemPayloadInput {
    readonly isEditMode: boolean;
    readonly loadedRevision: number | null;
    readonly isContainer: boolean;
    readonly hasEndDateField: boolean;
    readonly bookParts: boolean;
    readonly translationOf: string | null;
    readonly itemStatus: string;
    readonly formData: EditorItemPayloadForm;
    readonly selectedCategories: readonly number[];
    readonly selectedCollections: readonly number[];
    readonly thumbnail:
        { readonly id: number | string; readonly url?: string; readonly path?: string } | undefined;
    readonly authors: readonly ReturnType<typeof editorAuthorPayload>[];
    readonly versions: readonly ReturnType<typeof editorVersionPayload>[];
    readonly referenceIds: readonly number[];
    readonly structureItems: readonly EditorChildEntry[];
    readonly auxiliaryItems: readonly EditorChildEntry[];
    readonly deletedAuthors: readonly number[];
    readonly deleteVersions: readonly number[];
    /** A book of one's own starts private; of one that is there the form leaves alone who sees it. */
    readonly own: boolean;
}

/** Build the complete root save payload from admitted draft values only. */
export const editorItemPayload = (input: EditorItemPayloadInput) => {
    const { formData } = input;
    const isRecommendation = formData.is_recommendation;
    return {
        ...(input.isEditMode ? { expected_revision: input.loadedRevision } : {}),
        lms_mode: input.isContainer && !isRecommendation,
        item_title: formData.title,
        item_description: formData.description,
        item_parent_id: formData.parent_id,
        taxonomies: {
            type: parseInt(String(formData.type_term_id), 10),
            content_category: [...input.selectedCategories],
        },
        tags: editorTagsPayload(formData.tags),
        item_status: input.itemStatus,
        is_recommendation: isRecommendation,
        recommendation_kind: isRecommendation ? formData.recommendation_kind : 'community',
        recommendation_provider_name:
            isRecommendation && formData.recommendation_kind === 'editorial'
                ? formData.recommendation_provider_name
                : '',
        recommendation_provider_url:
            isRecommendation && formData.recommendation_kind === 'editorial'
                ? formData.recommendation_provider_url
                : '',
        recommendation_editorial_note:
            isRecommendation && formData.recommendation_kind === 'editorial'
                ? formData.recommendation_editorial_note
                : '',
        ...(input.own
            ? input.isEditMode
                ? {}
                : { is_unlisted: true, access_level: 'default', visibility: 'private' }
            : {
                  is_unlisted: formData.is_unlisted,
                  access_level: formData.access_level,
                  visibility: formData.visibility,
              }),
        post_to_activity: input.own ? false : formData.post_to_activity,
        language_code: formData.language || 'und',
        language: formData.language || 'und',
        publisher: formData.publisher,
        identifier_1: formData.identifier_1,
        identifier_2: formData.identifier_2,
        container_title: formData.container_title,
        part_detail_1: formData.part_detail_1,
        part_detail_2: formData.part_detail_2,
        extent: formData.extent,
        date_display: formData.date_display,
        ...(input.hasEndDateField ? { date_end: formData.date_end } : {}),
        item_image_id: typeof input.thumbnail?.id === 'number' ? input.thumbnail.id : 0,
        thumbnail_path:
            typeof input.thumbnail?.id === 'string'
                ? input.thumbnail.id
                : input.thumbnail?.path || '',
        item_youtube_privacy: formData.youtube_privacy,
        submission_reason: formData.submission_reason,
        authors: input.authors,
        versions: input.versions,
        ...(input.referenceIds.length > 0 ? { reference_additions: [...input.referenceIds] } : {}),
        // Separately edited parts must not be replayed from this form's old snapshot.
        ...(input.bookParts ? {} : { structure: input.structureItems }),
        auxiliary: input.auxiliaryItems,
        item_collections: [...input.selectedCollections],
        delete_authors: [...input.deletedAuthors],
        delete_versions: [...input.deleteVersions],
        translation_of: input.translationOf,
        extra_data: formData.extra_data,
    };
};

/** Only consumed completion cells may guide navigation after a successful request. */
export function readEditorSaveResponse(value: unknown, expectedId?: number) {
    if (value === null || typeof value !== 'object' || Array.isArray(value)) return null;
    const row = value as Record<string, unknown>;
    if (
        typeof row.id !== 'number' ||
        !Number.isSafeInteger(row.id) ||
        row.id <= 0 ||
        (expectedId !== undefined && row.id !== expectedId) ||
        typeof row.status !== 'string' ||
        !row.status.trim()
    )
        return null;
    return { id: row.id, status: row.status };
}
