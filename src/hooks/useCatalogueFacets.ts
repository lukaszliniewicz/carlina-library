import { readCatalogueFacets, type CatalogueFacets } from '../services/catalogueFacets';
import { useDebounce } from './useDebounce';
import { useCatalogueRead } from './useCatalogueRead';

export function useCatalogueFacets(
    query: string,
    enabled: boolean,
    alreadySettled = false,
    initial?: () => CatalogueFacets | null,
) {
    const debouncedQuery = useDebounce(query, 350);
    const settled = alreadySettled || query === debouncedQuery;
    const read = useCatalogueRead(
        'items/facets',
        query,
        readCatalogueFacets,
        enabled && settled,
        initial,
    );
    const status =
        read.status === 'ready'
            ? 'ready'
            : read.status === 'error'
              ? 'unavailable'
              : read.status === 'session'
                ? 'session'
                : 'loading';
    return { status, data: status === 'ready' ? read.model : null, retry: read.retry } as const;
}
