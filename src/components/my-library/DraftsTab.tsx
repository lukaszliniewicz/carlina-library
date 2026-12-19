import type { ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import ItemCard from '../ItemCard';
import WorkspaceToolbar from './WorkspaceToolbar';
import WorkspaceItemSortSelect, { type WorkspaceItemSortOption } from './WorkspaceItemSortSelect';
import ResourceItemActions from './ResourceItemActions';
import type { LibraryListItem } from '../../utils/itemListRecords';

interface DraftsTabProps {
    items: readonly LibraryListItem[];
    filteredItems: readonly LibraryListItem[];
    searchTerm: string;
    onSearchChange: (value: string) => void;
    sortOption: WorkspaceItemSortOption;
    onSortChange: (value: WorkspaceItemSortOption) => void;
    filterOpen: boolean;
    onFilterOpenChange: (open: boolean) => void;
    routeBaseUrl?: string | undefined;
    resolveDestination: (destination: string) => string;
    truncatedNotice?: ReactNode;
}

export default function DraftsTab({
    items,
    filteredItems,
    searchTerm,
    onSearchChange,
    sortOption,
    onSortChange,
    filterOpen,
    onFilterOpenChange,
    routeBaseUrl,
    resolveDestination,
    truncatedNotice,
}: DraftsTabProps) {
    if (items.length === 0)
        return (
            <div className="text-center py-20 fl-text-muted italic">
                {__('No drafts.', 'free-library')}
            </div>
        );
    return (
        <div className="space-y-4">
            <WorkspaceToolbar
                searchLabel={__('Search drafts', 'free-library')}
                searchValue={searchTerm}
                onSearchChange={onSearchChange}
                sort={
                    <WorkspaceItemSortSelect
                        id="drafts-sort-option"
                        label={__('Sort drafts', 'free-library')}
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
                            context="draft"
                            viewMode="compact"
                            useAbsoluteLinks={Boolean(routeBaseUrl)}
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
