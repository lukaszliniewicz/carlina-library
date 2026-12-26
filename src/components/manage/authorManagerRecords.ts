import { readCertainty, type Certainty } from '../../utils/authorCertainty';
import { readAuthorPhotoUrl } from '../../utils/authorRecords';

export const AUTHOR_MANAGER_LIMIT = 100;

export interface ManagedAuthor {
    readonly id: number;
    readonly name: string;
    readonly slug: string;
    readonly author_type: string;
    readonly entity_type: string;
    readonly is_structured: boolean;
    readonly photo_url: string;
    readonly certainty: Certainty;
}

const invalid = (): never => {
    throw new Error('Invalid author management response.');
};

/** Admit only the cells this bounded editor list consumes, preserving legacy text. */
export function readManagedAuthors(value: unknown): ManagedAuthor[] {
    if (!Array.isArray(value) || value.length > AUTHOR_MANAGER_LIMIT) return invalid();
    const seen = new Set<number>();
    return Array.from(value, (candidate: unknown) => {
        if (candidate === null || typeof candidate !== 'object' || Array.isArray(candidate))
            return invalid();
        const row = candidate as Record<string, unknown>;
        const id =
            typeof row.id === 'string' && /^[1-9][0-9]*$/.test(row.id) ? Number(row.id) : row.id;
        if (
            typeof id !== 'number' ||
            !Number.isSafeInteger(id) ||
            id < 1 ||
            seen.has(id) ||
            typeof row.name !== 'string' ||
            typeof row.slug !== 'string' ||
            !row.slug.trim() ||
            typeof row.author_type !== 'string' ||
            typeof row.is_structured !== 'boolean' ||
            !Object.prototype.hasOwnProperty.call(row, 'photo_url')
        )
            return invalid();
        const entityType = row.entity_type ?? 'person';
        if (typeof entityType !== 'string') return invalid();
        seen.add(id);
        return {
            id,
            name: row.name,
            slug: row.slug,
            author_type: row.author_type,
            entity_type: entityType,
            is_structured: row.is_structured,
            photo_url: readAuthorPhotoUrl(row.photo_url),
            certainty: readCertainty(row.certainty),
        };
    });
}
