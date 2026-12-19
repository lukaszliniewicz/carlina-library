import type { Author } from './AuthorRepeater';
import type { CategoryRegistry } from '../../utils/categoryRegistry';
import { readAuthorPhotoUrl } from '../../utils/authorRecords';
import {
    canonicalContributorRole,
    isPrefillKeptContributorRole,
} from '../../translation/resourceTranslation';

export interface TranslationPrefill {
    readonly title: string;
    readonly description: string;
    readonly tags: string;
    readonly typeId: string;
    readonly isUnlisted: boolean;
    readonly accessLevel: string;
    readonly visibility: 'public' | 'private';
    readonly authors: Author[];
    readonly categories: number[];
}
const invalid = (): never => {
    throw new Error('Invalid translation source.');
};
const record = (value: unknown): Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value)
        ? (value as Record<string, unknown>)
        : invalid();
const text = (value: unknown): string =>
    value === null || value === undefined ? '' : typeof value === 'string' ? value : invalid();
const id = (value: unknown): number => {
    const number =
        typeof value === 'string' && /^[1-9]\d*$/.test(value) && String(Number(value)) === value
            ? Number(value)
            : value;
    return typeof number === 'number' && Number.isSafeInteger(number) && number > 0
        ? number
        : invalid();
};
const list = (value: unknown): unknown[] =>
    value === undefined ? [] : Array.isArray(value) ? value : invalid();

/** A new edition's metadata template, never a source item/editor or file record. */
export function readTranslationPrefill(
    value: unknown,
    expectedId: number,
    types: readonly unknown[],
    prefixOrCategories: string | Pick<CategoryRegistry, 'terms'> = 'free_library',
    explicitCategories?: Pick<CategoryRegistry, 'terms'>,
): TranslationPrefill {
    const source = record(value);
    if (
        source.id !== expectedId ||
        typeof source.title !== 'string' ||
        typeof source.description !== 'string'
    )
        return invalid();
    const terms = record(source.terms);
    const type = record(list(terms.type)[0]);
    const slug = text(type.slug);
    if (!slug) return invalid();
    const registry = types.map((entry) => {
        const row = record(entry);
        return { id: id(row.id), slug: text(row.slug) };
    });
    const matches = registry.filter((entry) => entry.slug === slug);
    if (matches.length !== 1) return invalid();
    const typeId = matches[0]?.id;
    if (typeId === undefined) return invalid();
    const unlisted = source.is_unlisted;
    if (typeof unlisted !== 'boolean') return invalid();
    const access = text(source.access_level) || 'default';
    if (!['default', 'public', 'members_only', 'public_view_private_access'].includes(access))
        return invalid();
    const visibility = source.visibility;
    if (visibility !== 'public' && visibility !== 'private') return invalid();
    if (!Array.isArray(source.authors_full)) return invalid();
    const authors = list(source.authors_full).flatMap((entry): Author[] => {
        const row = record(entry);
        if (typeof row.role !== 'string') return invalid();
        if (!isPrefillKeptContributorRole(row.role)) return [];
        const name = text(row.name);
        if (!name.trim()) return invalid();
        const authorType = row.author_type;
        if (
            authorType !== undefined &&
            authorType !== null &&
            authorType !== '' &&
            authorType !== 'custom' &&
            authorType !== 'network'
        )
            return invalid();
        return [
            {
                id: id(row.id),
                name,
                display_name: text(row.display_name) || name,
                role: canonicalContributorRole(row.role),
                slug: text(row.slug),
                photo_url: readAuthorPhotoUrl(row.photo_url),
                ...(authorType === 'custom' || authorType === 'network'
                    ? { type: authorType }
                    : {}),
            },
        ];
    });
    const categoryRegistry =
        explicitCategories ??
        (typeof prefixOrCategories === 'string' ? { terms: [] } : prefixOrCategories);
    const categoryIdsBySlug = new Map<string, number>();
    for (const entry of categoryRegistry.terms) {
        const row = record(entry);
        const termId = id(row.id);
        const termSlug = text(row.slug);
        if (!termSlug || categoryIdsBySlug.has(termSlug)) return invalid();
        categoryIdsBySlug.set(termSlug, termId);
    }
    const categories = list(terms.content_category).map((entry) => {
        const row = record(entry);
        const categorySlug = text(row.slug);
        if (!categorySlug) return invalid();
        const categoryId = categoryIdsBySlug.get(categorySlug);
        if (categoryId === undefined) return invalid();
        return categoryId;
    });
    if (new Set(categories).size !== categories.length) return invalid();
    return {
        title: source.title,
        description: source.description,
        tags: text(source.tags),
        typeId: String(typeId),
        isUnlisted: unlisted,
        accessLevel: access,
        visibility,
        authors,
        categories,
    };
}
