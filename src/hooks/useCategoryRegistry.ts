import { readCategoryRegistry } from '../utils/categoryRegistry';
import { useTaxonomyRegistry } from './useTaxonomyRegistry';

/** The category facade keeps callers on the checked category model. */
export function useCategoryRegistry(enabled = true) {
    return useTaxonomyRegistry('content_category', readCategoryRegistry, enabled);
}
