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
    // The last choices stay in their places while the next are read, so a click moves nothing.
    const data = status === 'ready' || status === 'loading' ? read.model : null;
    return { status, data, retry: read.retry } as const;
}
