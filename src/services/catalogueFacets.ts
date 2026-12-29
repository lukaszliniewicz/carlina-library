import type { DraftsChoice } from '../utils/catalogueMetadata';

export interface FacetValue {
    value: string;
    count: number;
}

export interface CatalogueFacets {
    type: FacetValue[];
    content_category: FacetValue[];
    language: FacetValue[];
}

interface DiscoveryFilters {
    searchIn: string;
    category: string;
    type: string;
    language: string;
    contentLanguage: string;
    includeRecommendations: boolean;
    drafts: DraftsChoice;
}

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
    if (localization && filters.contentLanguage) params.set('lang', filters.contentLanguage);
    if (recommendations) params.set('is_recommendation', '1');
    else if (!filters.includeRecommendations) params.set('is_recommendation', '0');
    if (filters.drafts) params.set('status', filters.drafts === 'only' ? 'draft' : 'with_drafts');
    return params;
}

export function isCatalogueFacets(value: unknown): value is CatalogueFacets {
    if (!value || typeof value !== 'object' || Array.isArray(value)) return false;
    return ['type', 'content_category', 'language'].every((key) => {
        const rows = (value as Record<string, unknown>)[key];
        return (
            Array.isArray(rows) &&
            rows.every(
                (row) =>
                    row &&
                    typeof row.value === 'string' &&
                    row.value.length > 0 &&
                    Number.isSafeInteger(row.count) &&
                    row.count > 0,
            ) &&
            new Set(rows.map((row) => row.value)).size === rows.length
        );
    });
}

/** Copy the three required native facets; unavailable data is never authoritative emptiness. */
export function readCatalogueFacets(value: unknown): CatalogueFacets {
    if (!isCatalogueFacets(value)) throw new Error('Invalid catalogue facets.');
    const rows = (entries: FacetValue[]) =>
        entries.map(({ value: choice, count }) => ({ value: choice, count }));
    return {
        type: rows(value.type),
        content_category: rows(value.content_category),
        language: rows(value.language),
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
