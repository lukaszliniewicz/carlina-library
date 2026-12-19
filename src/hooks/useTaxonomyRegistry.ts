import { useLibraryRegistryRead } from './useLibraryRegistryRead';

/** Existing taxonomy callers retain their fixed resource and parser contract. */
export function useTaxonomyRegistry<Model>(
    taxonomy: 'type' | 'content_category',
    parse: (value: unknown) => Model,
    enabled = true,
) {
    return useLibraryRegistryRead(`taxonomies/${taxonomy}/terms`, parse, enabled);
}
