import type { ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import Icon from '../Icon';
import CollectionCard from './CollectionCard';
import SubFilterNav from './SubFilterNav';
import WorkspaceToolbar from './WorkspaceToolbar';
import { primaryButtonClass } from '../ui/buttonStyles';
import SelectField from '../ui/SelectField';
import { withShareTokenFragment } from '../../hooks/useShareToken';
import type { LibraryListItem } from '../../utils/itemListRecords';
import type { WorkspaceCollection } from './workspaceCollections';
import { getCollectionSortOptionLabel } from './myLibraryLabels';
import type { CollectionSortOption, WorkspaceVisibilityFilter } from './workspaceModel';

const COLLECTION_SORT_OPTION_IDS: CollectionSortOption[] = [
    'recent',
    'title',
    'items',
    'visibility',
];

interface CollectionsTabProps {
    collections: readonly WorkspaceCollection[];
    filteredCollections: readonly WorkspaceCollection[];
    counts: Record<'all' | 'public' | 'private', number>;
    searchTerm: string;
    onSearchChange: (value: string) => void;
    sortOption: CollectionSortOption;
    onSortChange: (value: CollectionSortOption) => void;
    filter: WorkspaceVisibilityFilter;
    onFilterChange: (value: WorkspaceVisibilityFilter) => void;
    filterOpen: boolean;
    onFilterOpenChange: (open: boolean) => void;
    libraryPageUrl: string;
    routeBaseUrl?: string | undefined;
    workspaceItemsById: ReadonlyMap<number, LibraryListItem>;
    deletingCollectionId: number | null;
    onCreateCollection: () => void;
    onEditCollection: (id: number) => void;
    onShareCollection: (id: number) => void;
    onDeleteCollection: (collection: WorkspaceCollection) => void;
    truncatedNotice?: ReactNode;
}

export default function CollectionsTab({
    collections,
    filteredCollections,
    counts,
    searchTerm,
    onSearchChange,
    sortOption,
    onSortChange,
    filter,
    onFilterChange,
    filterOpen,
    onFilterOpenChange,
    libraryPageUrl,
    routeBaseUrl,
    workspaceItemsById,
    deletingCollectionId,
    onCreateCollection,
    onEditCollection,
    onShareCollection,
    onDeleteCollection,
    truncatedNotice,
}: CollectionsTabProps) {
    return (
        <div className="space-y-5">
            <WorkspaceToolbar
                searchLabel={__('Search collections', 'free-library')}
                searchPlaceholder={__('Search collections...', 'free-library')}
                searchValue={searchTerm}
                onSearchChange={onSearchChange}
                sort={
                    <label htmlFor="collections-sort-option" className="block w-full md:w-44">
                        <span className="sr-only">{__('Sort collections', 'free-library')}</span>
                        <SelectField
                            id="collections-sort-option"
                            value={sortOption}
                            onChange={(event) =>
                                onSortChange(event.target.value as CollectionSortOption)
                            }
                            className="h-11 rounded-md border fl-border-control-border fl-bg-surface px-3 text-sm fl-text-text shadow-sm focus:fl-border-focus focus:outline-none focus:ring-1 focus:fl-ring-focus"
                        >
                            {COLLECTION_SORT_OPTION_IDS.map((option) => (
                                <option key={option} value={option}>
                                    {getCollectionSortOptionLabel(option)}
                                </option>
                            ))}
                        </SelectField>
                    </label>
                }
                chips={<SubFilterNav active={filter} onChange={onFilterChange} counts={counts} />}
                trailingActions={
                    <button
                        type="button"
                        onClick={onCreateCollection}
                        className={primaryButtonClass}
                    >
                        <Icon name="plus-alt2" />
                        {__('Create collection', 'free-library')}
                    </button>
                }
                phoneTrailingActions={
                    <button
                        type="button"
                        onClick={onCreateCollection}
                        className={`${primaryButtonClass} md:hidden`}
                    >
                        <Icon name="plus-alt2" />
                        {__('Create collection', 'free-library')}
                    </button>
                }
                showing={
                    searchTerm || filter !== 'all' || sortOption !== 'recent'
                        ? {
                              shown: filteredCollections.length,
                              total: collections.length,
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
            <div className="grid gap-3">
                {filteredCollections.map((collection) => {
                    const profileLibraryUrl = String(libraryPageUrl || routeBaseUrl || '').trim();
                    const baseCollectionUrl = profileLibraryUrl
                        ? collection.permalink ||
                          `${profileLibraryUrl.replace(/\/$/, '')}/collection/${collection.slug}`
                        : '';
                    const collectionViewUrl = baseCollectionUrl
                        ? withShareTokenFragment(baseCollectionUrl, collection.sharing_token || '')
                        : '';
                    // Without a catalogue address the collection opens in the app.
                    const internalCollectionUrl = collection.slug
                        ? withShareTokenFragment(
                              `/collection/${collection.slug}`,
                              collection.sharing_token || '',
                          )
                        : '';
                    const firstItemId = collection.item_ids[0];
                    return (
                        <CollectionCard
                            key={collection.id}
                            collection={collection}
                            viewUrl={collectionViewUrl}
                            internalUrl={internalCollectionUrl}
                            coverItem={
                                firstItemId === undefined
                                    ? null
                                    : (workspaceItemsById.get(firstItemId) ?? null)
                            }
                            isDeleting={deletingCollectionId === Number(collection.id)}
                            onEdit={() => onEditCollection(Number(collection.id))}
                            onShare={
                                collection.slug
                                    ? () => onShareCollection(Number(collection.id))
                                    : null
                            }
                            onDelete={() => onDeleteCollection(collection)}
                        />
                    );
                })}
                {filteredCollections.length === 0 && (
                    <p className="rounded-lg border border-dashed fl-border-border fl-bg-surface py-12 text-center italic fl-text-muted">
                        {__('No collections found.', 'free-library')}
                    </p>
                )}
            </div>
        </div>
    );
}
