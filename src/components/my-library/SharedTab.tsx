import type { ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import ItemCard from '../ItemCard';
import WorkspaceToolbar from './WorkspaceToolbar';
import WorkspaceItemSortSelect, { type WorkspaceItemSortOption } from './WorkspaceItemSortSelect';
import ResourceItemActions from './ResourceItemActions';
import type { LibraryListItem } from '../../utils/itemListRecords';

interface SharedTabProps {
    items: readonly LibraryListItem[];
    filteredItems: readonly LibraryListItem[];
    searchTerm: string;
    onSearchChange: (value: string) => void;
    sortOption: WorkspaceItemSortOption;
    onSortChange: (value: WorkspaceItemSortOption) => void;
    filterOpen: boolean;
    onFilterOpenChange: (open: boolean) => void;
    resolveDestination: (destination: string) => string;
    truncatedNotice?: ReactNode;
}

export default function SharedTab({
    items,
    filteredItems,
    searchTerm,
    onSearchChange,
    sortOption,
    onSortChange,
    filterOpen,
    onFilterOpenChange,
    resolveDestination,
    truncatedNotice,
}: SharedTabProps) {
    if (items.length === 0)
        return (
            <div className="text-center py-20 fl-text-muted italic">
                {__('No items have been shared with you yet.', 'free-library')}
            </div>
        );
    return (
        <div className="space-y-4">
            <WorkspaceToolbar
                searchLabel={__('Search shared items', 'free-library')}
                searchValue={searchTerm}
                onSearchChange={onSearchChange}
                sort={
                    <WorkspaceItemSortSelect
                        id="shared-sort-option"
                        label={__('Sort shared items', 'free-library')}
                        value={sortOption}
                        onChange={onSortChange}
                    />
                }
                showing={
                    searchTerm || sortOption !== 'recent'
                        ? {
                              shown: filteredItems.length,
                              total: items.length,
                          }
                        : null
                }
                onClearFilters={() => {
                    onSearchChange('');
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
        </div>
    );
}
