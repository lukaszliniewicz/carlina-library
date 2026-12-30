import type { DraftsChoice, WhoseChoice } from '../utils/catalogueMetadata';

export interface FacetValue {
    value: string;
    count: number;
}

/** A person by whom there are works among the results. The value is their number. */
export interface AuthorFacet extends FacetValue {
    name: string;
}

export interface CatalogueFacets {
    type: FacetValue[];
    content_category: FacetValue[];
    language: FacetValue[];
    author: AuthorFacet[];
}

interface DiscoveryFilters {
    searchIn: string;
    category: string;
    type: string;
    language: string;
    authors: string;
    contentLanguage: string;
    includeRecommendations: boolean;
    drafts: DraftsChoice;
    whose: WhoseChoice;
}

/** The people chosen in an address: their numbers, each once, as many as the server takes. */
export const chosenAuthors = (value: string): string[] =>
    [...new Set(value.split(','))].filter((id) => /^[1-9]\d{0,15}$/.test(id)).slice(0, 100);

/** One browser-side specification for both list and facet requests. */
export function catalogueDiscoveryParams(
    filters: DiscoveryFilters,
    keyword: string,
    localization: boolean,
    recommendations: boolean,
) {
    const params = new URLSearchParams();
    if (keyword) {
        params.set('search', keyword);
        params.set('search_mode', 'terms');
    }
    if (filters.searchIn !== 'all') params.set('search_in', filters.searchIn);
    if (filters.category) params.set('content_category', filters.category);
    if (filters.type) params.set('type', filters.type);
    if (filters.language) params.set('available_in', filters.language);
    for (const id of chosenAuthors(filters.authors))
        params.append('bibliographic_author_ids[]', id);
    if (localization && filters.contentLanguage) params.set('lang', filters.contentLanguage);
    if (recommendations) params.set('is_recommendation', '1');
    else if (!filters.includeRecommendations) params.set('is_recommendation', '0');
    if (filters.drafts) params.set('status', filters.drafts === 'only' ? 'draft' : 'with_drafts');
    if (filters.whose) params.set('whose', filters.whose);
    return params;
}

export function isCatalogueFacets(value: unknown): value is CatalogueFacets {
    if (!value || typeof value !== 'object' || Array.isArray(value)) return false;
    return ['type', 'content_category', 'language', 'author'].every((key) => {
        const rows = (value as Record<string, unknown>)[key];
        // Somebody chosen stays in the list, also when no result is by them.
        const least = key === 'author' ? 0 : 1;
        return (
            Array.isArray(rows) &&
            rows.every(
                (row) =>
                    row &&
                    typeof row.value === 'string' &&
                    row.value.length > 0 &&
                    Number.isSafeInteger(row.count) &&
                    row.count >= least &&
                    (key !== 'author' || typeof row.name === 'string'),
            ) &&
            new Set(rows.map((row) => row.value)).size === rows.length
        );
    });
}

/** Copy the four required native facets; unavailable data is never authoritative emptiness. */
export function readCatalogueFacets(value: unknown): CatalogueFacets {
    if (!isCatalogueFacets(value)) throw new Error('Invalid catalogue facets.');
    const rows = (entries: FacetValue[]) =>
        entries.map(({ value: choice, count }) => ({ value: choice, count }));
    return {
        type: rows(value.type),
        content_category: rows(value.content_category),
        language: rows(value.language),
        author: value.author.map(({ value: id, name, count }) => ({ value: id, name, count })),
    };
}

/** Retain selections even when missing or currently unavailable. */
export function facetChoices(rows: FacetValue[] | undefined, selected: string): string[] {
    return [
        ...new Set([
            ...(rows || []).map((row) => row.value),
            ...selected.split(',').filter(Boolean),
        ]),
    ];
}
