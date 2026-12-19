import type { ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import ItemCard from '../ItemCard';
import SubFilterNav from './SubFilterNav';
import WorkspaceToolbar from './WorkspaceToolbar';
import WorkspaceItemSortSelect, { type WorkspaceItemSortOption } from './WorkspaceItemSortSelect';
import ResourceItemActions from './ResourceItemActions';
import type { LibraryListItem } from '../../utils/itemListRecords';
import type { WorkspaceVisibilityFilter } from './workspaceModel';

interface AuthoredTabProps {
    items: readonly LibraryListItem[];
    filteredItems: readonly LibraryListItem[];
    searchTerm: string;
    onSearchChange: (value: string) => void;
    sortOption: WorkspaceItemSortOption;
    onSortChange: (value: WorkspaceItemSortOption) => void;
    filter: WorkspaceVisibilityFilter;
    onFilterChange: (value: WorkspaceVisibilityFilter) => void;
    counts: Record<'all' | 'public' | 'private', number>;
    filterOpen: boolean;
    onFilterOpenChange: (open: boolean) => void;
    resolveDestination: (destination: string) => string;
    truncatedNotice?: ReactNode;
}

export default function AuthoredTab({
    items,
    filteredItems,
    searchTerm,
    onSearchChange,
    sortOption,
    onSortChange,
    filter,
    onFilterChange,
    counts,
    filterOpen,
    onFilterOpenChange,
    resolveDestination,
    truncatedNotice,
}: AuthoredTabProps) {
    return (
        <>
            <WorkspaceToolbar
                searchLabel={__('Search My Resources', 'free-library')}
                searchValue={searchTerm}
                onSearchChange={onSearchChange}
                sort={
                    <WorkspaceItemSortSelect
                        id="authored-sort-option"
                        label={__('Sort My Resources', 'free-library')}
                        value={sortOption}
                        onChange={onSortChange}
                    />
                }
                chips={<SubFilterNav active={filter} onChange={onFilterChange} counts={counts} />}
                showing={
                    searchTerm || filter !== 'all' || sortOption !== 'recent'
                        ? {
                              shown: filteredItems.length,
                              total: items.length,
                          }
                        : null
                }
                onClearFilters={() => {
                    onSearchChange('');
                    onFilterChange('all');
                    onSortChange('recent');
                }}
                phoneFiltersOpen={filterOpen}
                onPhoneFiltersOpenChange={onFilterOpenChange}
                phoneFilterBadge={sortOption !== 'recent' ? 1 : 0}
            />
            {truncatedNotice}
            {filteredItems.length > 0 ? (
                <div className="flex flex-col gap-3">
                    {filteredItems.map((item) => (
                        <ItemCard
                            key={item.id}
                            item={item}
                            viewMode="compact"
                            useAbsoluteLinks={true}
                            action={
                                <ResourceItemActions
                                    item={item}
                                    resolveDestination={resolveDestination}
                                />
                            }
                        />
                    ))}
                </div>
            ) : (
                <div className="text-center py-20 fl-text-muted italic">
                    {__('No resources found.', 'free-library')}
                </div>
            )}
        </>
    );
}
