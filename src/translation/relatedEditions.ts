import type { BibliographicRelationKind } from './resourceTranslation';
import { itemPath } from '../utils/itemPath';

export interface RelatedEdition {
    readonly itemId: number;
    readonly relation: BibliographicRelationKind | 'group';
    readonly title: string;
    readonly languages: readonly string[];
    readonly translators: readonly string[];
    readonly edition: string;
    readonly path: string | null;
}
export interface RelatedEditions {
    readonly itemId: number;
    readonly languages: readonly string[];
    readonly sources: readonly RelatedEdition[];
    readonly group: readonly RelatedEdition[];
}
const record = (value: unknown): value is Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value);
const id = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value > 0;
const invalid = (): never => {
    throw new Error('Invalid related editions response.');
};
const strings = (value: unknown): string[] => {
    if (!Array.isArray(value)) return invalid();
    return value.map((entry) => (typeof entry === 'string' ? entry : invalid()));
};
const relation = (value: unknown): value is RelatedEdition['relation'] =>
    value === 'translation_of' ||
    value === 'edition_of' ||
    value === 'revision_of' ||
    value === 'excerpt_of' ||
    value === 'adaptation_of' ||
    value === 'group';

/** Current descriptor fields only; metadata links never carry the owning item's credential. */
export function readRelatedEditions(value: unknown, itemId: number): RelatedEditions {
    if (
        !id(itemId) ||
        !record(value) ||
        value.item_id !== itemId ||
        !Array.isArray(value.related_items) ||
        value.related_items.length > 50
    )
        return invalid();
    const languages = strings(value.language_codes);
    const sources: RelatedEdition[] = [];
    const group: RelatedEdition[] = [];
    const seen = new Set<number>();
    for (const row of value.related_items) {
        if (
            !record(row) ||
            !id(row.item_id) ||
            seen.has(row.item_id) ||
            !relation(row.relation) ||
            typeof row.slug !== 'string' ||
            typeof row.title !== 'string' ||
            typeof row.edition_label !== 'string'
        )
            return invalid();
        seen.add(row.item_id);
        const translators = strings(row.translators);
        // Absent in responses cached before the key existed.
        const rowLanguages = row.language_codes === undefined ? [] : strings(row.language_codes);
        if (row.item_id === itemId) continue;
        const entry: RelatedEdition = {
            itemId: row.item_id,
            relation: row.relation,
            title: row.title,
            languages: rowLanguages,
            edition: row.edition_label,
            translators,
            path: itemPath(row.slug) || null,
        };
        (row.relation === 'group' ? group : sources).push(entry);
    }
    return { itemId, languages, sources, group };
}
