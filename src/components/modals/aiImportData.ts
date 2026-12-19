import type { Author } from '../form/AuthorRepeater';
import { isRecommendationUrl } from '../../utils/editorMedia';

interface ImportedAuthor extends Author {
    first_name?: string;
    last_name?: string;
    honorific_prefix?: string;
    date_of_birth?: string;
    date_of_death?: string;
    bio?: string;
}
export interface AIImportData {
    title: string;
    description: string;
    authors: ImportedAuthor[];
    date_display: string;
    publisher: string;
    identifier_1: string;
    identifier_2: string;
    container_title: string;
    part_detail_1: string;
    part_detail_2: string;
    extent: string;
    language: string;
    submission_reason: string;
    is_recommendation: boolean;
    ai_source_url: string;
    selectedCategories: number[];
    tags: string;
    extra_data: Record<string, string>;
}
export interface ConfiguredAIImport extends AIImportData {
    type_term_id: string;
    parent_id: number | '';
}
const invalid = (): never => {
    throw new Error('Invalid AI metadata.');
};
const record = (value: unknown): Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value)
        ? (value as Record<string, unknown>)
        : invalid();
const text = (value: unknown): string =>
    value === undefined || value === null ? '' : typeof value === 'string' ? value : invalid();
const scalar = (value: unknown): string =>
    typeof value === 'number' && Number.isFinite(value) ? String(value) : text(value);
const list = (value: unknown): unknown[] =>
    value === undefined || value === null ? [] : Array.isArray(value) ? value : invalid();
const author = (value: unknown): ImportedAuthor => {
    const row = typeof value === 'string' ? { name: value } : record(value);
    const first = text(row.first_name);
    const last = text(row.last_name);
    const name = text(row.name).trim() || `${first} ${last}`.trim();
    if (!name) return invalid();
    const result: ImportedAuthor = { name, role: text(row.role) || 'Author', type: 'custom' };
    const fields = {
        first_name: first,
        last_name: last,
        honorific_prefix: text(row.honorific_prefix),
        date_of_birth: scalar(row.birth_year),
        date_of_death: scalar(row.death_year),
        bio: text(row.bio_summary),
    };
    for (const [key, fieldValue] of Object.entries(fields)) {
        if (fieldValue) Object.assign(result, { [key]: fieldValue });
    }
    return result;
};

/** Validate the whole pasted document before any draft state can change. */
export function readAIImport(input: string, categoryIds: ReadonlySet<number>): AIImportData {
    const trimmed = input.trim();
    const fenced = /^```(?:json)?\s*([\s\S]*?)\s*```$/i.exec(trimmed);
    const raw: unknown = JSON.parse(fenced?.[1] ?? trimmed);
    const row = record(raw);
    const url = text(row.url).trim();
    if (url && !isRecommendationUrl(url)) return invalid();
    const categories = list(row.category_ids).map((value) => {
        const id =
            typeof value === 'string' && value.trim() === value && /^[1-9][0-9]*$/.test(value)
                ? Number(value)
                : value;
        if (typeof id !== 'number' || !Number.isSafeInteger(id) || id < 1 || !categoryIds.has(id))
            return invalid();
        return id;
    });
    const extra: Record<string, string> = {};
    const edition = scalar(row.edition);
    const place = text(row.place_of_publication);
    if (edition) extra.edition = edition;
    if (place) extra.place_of_publication = place;
    const reason = text(row.recommendation_reason);
    return {
        title: text(row.title),
        description: text(row.description),
        authors: list(row.authors).map(author),
        date_display: scalar(row.date),
        publisher: text(row.publisher),
        identifier_1: scalar(row.isbn) || scalar(row.issn),
        identifier_2: text(row.doi),
        container_title: text(row.journal_name),
        part_detail_1: scalar(row.volume),
        part_detail_2: scalar(row.issue),
        extent: scalar(row.pages),
        language: text(row.language),
        submission_reason: reason,
        is_recommendation: Boolean(reason.trim()),
        ai_source_url: url,
        selectedCategories: [...new Set(categories)],
        tags: list(row.tags)
            .map((value) => (typeof value === 'string' ? value : invalid()))
            .join(', '),
        extra_data: extra,
    };
}
