import { __ } from '@wordpress/i18n';
import FilterChip from '../ui/FilterChip';
import type { WorkspaceVisibilityFilter } from './workspaceModel';

const WORKSPACE_VISIBILITY_FILTERS: WorkspaceVisibilityFilter[] = ['all', 'public', 'private'];

const filterLabel = (filter: WorkspaceVisibilityFilter) =>
    filter === 'all'
        ? __('All', 'free-library')
        : filter === 'public'
          ? __('Public', 'free-library')
          : __('Private', 'free-library');

/** The visibility chips shared by My Resources and My collections. */
export default function SubFilterNav({
    active,
    onChange,
    counts,
}: {
    active: WorkspaceVisibilityFilter;
    onChange: (value: WorkspaceVisibilityFilter) => void;
    counts: Record<WorkspaceVisibilityFilter, number>;
}) {
    return (
        <div
            role="group"
            aria-label={__('Show', 'free-library')}
            className="scrollbar-hide flex flex-nowrap items-center gap-2 overflow-x-auto md:flex-wrap md:overflow-visible"
        >
            {WORKSPACE_VISIBILITY_FILTERS.map((filter) => (
                <FilterChip
                    key={filter}
                    pressed={active === filter}
                    count={counts[filter]}
                    onClick={() => onChange(filter)}
                >
                    {filterLabel(filter)}
                </FilterChip>
            ))}
        </div>
    );
}
