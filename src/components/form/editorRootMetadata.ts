interface EditorRootMetadata {
    readonly title: string;
    readonly description: string;
    readonly tags: string;
    readonly is_recommendation: boolean;
    readonly recommendation_kind: 'community' | 'editorial';
    readonly recommendation_provider_name: string;
    readonly recommendation_provider_url: string;
    readonly recommendation_editorial_note: string;
    readonly is_unlisted: boolean;
    readonly access_level: string;
    readonly visibility: string;
    readonly language: string;
    readonly youtube_id: string;
    readonly youtube_privacy: string;
    readonly publisher: string;
    readonly identifier_1: string;
    readonly identifier_2: string;
    readonly container_title: string;
    readonly part_detail_1: string;
    readonly part_detail_2: string;
    readonly extent: string;
    readonly date_display: string;
    readonly date_end: string | null;
    readonly submission_reason: string;
    readonly extra_data: unknown;
}

const invalid = (): never => {
    throw new Error('Invalid editable metadata.');
};
const text = (value: unknown): string =>
    value === null ? '' : typeof value === 'string' ? value : invalid();
const flag = (value: unknown): boolean => {
    if (value === null) return false;
    if (typeof value === 'boolean') return value;
    // The edit producer casts stored flags to integers; retain zero/nonzero meaning.
    if (typeof value === 'number' && Number.isSafeInteger(value)) return value !== 0;
    return invalid();
};

/** Admit root metadata before draft application; media, tree and save DTOs are separate. */
export function readEditorRootMetadata(value: unknown): EditorRootMetadata {
    if (value === null || typeof value !== 'object' || Array.isArray(value)) return invalid();
    const row = value as Record<string, unknown>;
    const isRecommendation = flag(row.is_recommendation);
    // The native producer emits detail keys for flag 1; other admitted flags keep their meaning.
    const recommendationText =
        row.is_recommendation === 1 || row.is_recommendation === true
            ? text
            : (cell: unknown): string => text(cell ?? '');
    const kind = recommendationText(row.recommendation_kind) || 'community';
    if (kind !== 'community' && kind !== 'editorial') return invalid();
    const youtube = text(row.youtube_id).trim();
    const extra = row.extra_data;
    if (extra !== null && typeof extra !== 'object') return invalid();
    return {
        title: text(row.title),
        description: text(row.description),
        tags: text(row.tags),
        is_recommendation: isRecommendation,
        recommendation_kind: kind,
        recommendation_provider_name: recommendationText(row.recommendation_provider_name),
        recommendation_provider_url: recommendationText(row.recommendation_provider_url),
        recommendation_editorial_note: recommendationText(row.recommendation_editorial_note),
        is_unlisted: flag(row.is_unlisted),
        access_level: text(row.access_level) || 'default',
        visibility: text(row.visibility),
        language: text(row.language_code),
        youtube_id: /^[A-Za-z0-9_-]{11}$/.test(youtube) ? youtube : '',
        youtube_privacy: text(row.youtube_privacy) || 'unlisted',
        publisher: text(row.publisher),
        identifier_1: text(row.identifier_1),
        identifier_2: text(row.identifier_2),
        container_title: text(row.container_title),
        part_detail_1: text(row.part_detail_1),
        part_detail_2: text(row.part_detail_2),
        extent: text(row.extent),
        date_display: text(row.date_display),
        date_end: row.date_end === null ? null : text(row.date_end),
        submission_reason: text(row.submission_reason),
        extra_data: extra,
    };
}
