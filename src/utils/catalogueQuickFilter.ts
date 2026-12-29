import type { CatalogueFilterState } from './catalogueMetadata';

const stringFields = [
    'keyword',
    'searchIn',
    'sortBy',
    'sortOrder',
    'category',
    'type',
    'language',
    'contentLanguage',
] as const;

/** Stored configuration keeps unknown keys; only known catalogue fields become intent. */
export function applyCatalogueQuickFilter(
    previous: CatalogueFilterState,
    params: Readonly<Record<string, string>> | null,
): CatalogueFilterState {
    const next: CatalogueFilterState = {
        ...previous,
        type: '',
        category: '',
        language: '',
        authors: '',
        keyword: '',
    };
    if (params === null) return next;
    for (const key of stringFields) {
        const value = params[key];
        if (Object.hasOwn(params, key) && typeof value === 'string') next[key] = value;
    }
    if (Object.hasOwn(params, 'viewMode') && typeof params.viewMode === 'string')
        next.viewMode = params.viewMode === 'compact' ? 'compact' : 'default';
    if (
        Object.hasOwn(params, 'includeRecommendations') &&
        typeof params.includeRecommendations === 'string'
    ) {
        const value = params.includeRecommendations.toLowerCase();
        next.includeRecommendations = value !== '' && value !== '0' && value !== 'false';
    }
    return next;
}
