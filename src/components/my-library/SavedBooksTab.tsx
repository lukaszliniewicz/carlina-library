import type { ReactNode, RefCallback } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import ContinueReadingStrip from './ContinueReadingStrip';
import FilterChip from '../ui/FilterChip';
import SelectField from '../ui/SelectField';
import SelectionBar from './SelectionBar';
import SavedBookRow from './SavedBookRow';
import WorkspaceToolbar from './WorkspaceToolbar';
import { dangerButtonClass, primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { COLLECTION_MEMBERSHIP_LIMIT } from '../../services/collectionMembership';
import type { LibraryListItem } from '../../utils/itemListRecords';
import type { ActionReadingCopy } from '../item-view/itemActionFiles';
import type { CollectionSeedBook } from './CreateCollectionDialog';
import type { CurrentRead } from './readingModel';
import type { SavedBookReadingSummary } from './savedBookSelectors';
import type { WorkspaceCollection } from './workspaceCollections';
import {
    SAVED_BOOK_SORT_OPTION_IDS,
    SAVED_BOOK_STATUS_FILTER_IDS,
    type SavedBookSortOption,
    type SavedBookStatusFilter,
} from './workspaceModel';
import { getSavedBookSortOptionLabel, getSavedBookStatusFilterLabel } from './myLibraryLabels';

interface SavedBooksTabProps {
    isOwner: boolean;
    bookmarks: readonly LibraryListItem[];
    bookmarksById: ReadonlyMap<number, LibraryListItem>;
    filteredSavedBooks: readonly LibraryListItem[];
    selectedFilteredSavedBooks: readonly LibraryListItem[];
    selectedSavedBookIdSet: ReadonlySet<number>;
    savedBookReadingSummaries: ReadonlyMap<number, SavedBookReadingSummary>;
    savedBookStatusFilter: SavedBookStatusFilter;
    onStatusFilterChange: (filter: SavedBookStatusFilter) => void;
    savedBookStatusCounts: Record<SavedBookStatusFilter, number>;
    savedBookSortOption: SavedBookSortOption;
    onSortChange: (sort: SavedBookSortOption) => void;
    readingSearchTerm: string;
    onSearchChange: (value: string) => void;
    normalizedReadingSearchTerm: string;
    navigableCurrentReads: readonly CurrentRead[];
    readerDestination: (path: string) => string;
    truncatedNotice?: ReactNode;
    isSelectingBooks: boolean;
    onStartSelecting: () => void;
    onFinishSelecting: () => void;
    onToggleSelection: (itemId: number) => void;
    onSelectVisible: () => void;
    allSelected: boolean;
    bulkSavedBookMessage: string;
    hasSelectedBooks: boolean;
    isBookBulkWorking: boolean;
    selectedBooksTooMany: boolean;
    bulkSavedBookCollectionOptions: readonly WorkspaceCollection[];
    bulkSavedBookCollectionId: string;
    onBulkCollectionChange: (value: string) => void;
    onAddSelectedToCollection: () => void;
    bulkSavedBookAction: 'collection' | null;
    onRemoveSelectedBooks: () => void;
    isRemovingBooks: boolean;
    onOpenCollectionCreation: (seed: CollectionSeedBook[]) => void;
    focusOnMount: (target: 'toolbar' | 'select') => RefCallback<HTMLElement>;
    onRefresh: () => void;
    onStartChoice: (choice: { title: string; copies: readonly ActionReadingCopy[] }) => void;
    filterOpen: boolean;
    onFilterOpenChange: (open: boolean) => void;
}

export default function SavedBooksTab({
    isOwner,
    bookmarks,
    bookmarksById,
    filteredSavedBooks,
    selectedFilteredSavedBooks,
    selectedSavedBookIdSet,
    savedBookReadingSummaries,
    savedBookStatusFilter,
    onStatusFilterChange,
    savedBookStatusCounts,
    savedBookSortOption,
    onSortChange,
    readingSearchTerm,
    onSearchChange,
    normalizedReadingSearchTerm,
    navigableCurrentReads,
    readerDestination,
    truncatedNotice,
    isSelectingBooks,
    onStartSelecting,
    onFinishSelecting,
    onToggleSelection,
    onSelectVisible,
    allSelected,
    bulkSavedBookMessage,
    hasSelectedBooks,
    isBookBulkWorking,
    selectedBooksTooMany,
    bulkSavedBookCollectionOptions,
    bulkSavedBookCollectionId,
    onBulkCollectionChange,
    onAddSelectedToCollection,
    bulkSavedBookAction,
    onRemoveSelectedBooks,
    isRemovingBooks,
    onOpenCollectionCreation,
    focusOnMount,
    onRefresh,
    onStartChoice,
    filterOpen,
    onFilterOpenChange,
}: SavedBooksTabProps) {
    return (
        <div className="space-y-8">
            {isOwner && truncatedNotice}
            {isOwner && !normalizedReadingSearchTerm && savedBookStatusFilter === 'all' && (
                <ContinueReadingStrip
                    reads={navigableCurrentReads}
                    books={bookmarksById}
                    readerDestination={readerDestination}
                />
            )}
            {bookmarks.length > 0 ? (
                <section aria-labelledby="my-books-all" className="space-y-3">
                    <h3 id="my-books-all" className="m-0 text-lg font-bold fl-text-text">
                        {isOwner ? __('All my books', 'free-library') : __('Books', 'free-library')}
                    </h3>
                    <WorkspaceToolbar
                        searchLabel={__('Search My Books', 'free-library')}
                        searchValue={readingSearchTerm}
                        onSearchChange={onSearchChange}
                        sort={
                            <label
                                htmlFor="saved-books-sort-option"
                                className="block w-full md:w-44"
                            >
                                <span className="sr-only">
                                    {__('Sort My Books', 'free-library')}
                                </span>
                                <SelectField
                                    id="saved-books-sort-option"
                                    value={savedBookSortOption}
                                    onChange={(event) =>
                                        onSortChange(event.target.value as SavedBookSortOption)
                                    }
                                    className="h-11 rounded-md border fl-border-control-border fl-bg-surface px-3 text-sm font-bold fl-text-text"
                                >
                                    {SAVED_BOOK_SORT_OPTION_IDS.map((sortOption) => (
                                        <option key={sortOption} value={sortOption}>
                                            {getSavedBookSortOptionLabel(sortOption)}
                                        </option>
                                    ))}
                                </SelectField>
                            </label>
                        }
                        chips={
                            isOwner ? (
                                <div
                                    role="group"
                                    aria-label={__('Show', 'free-library')}
                                    className="scrollbar-hide flex flex-nowrap items-center gap-2 overflow-x-auto md:flex-wrap md:overflow-visible"
                                >
                                    {/* Reading status is the owner's own data. */}
                                    {SAVED_BOOK_STATUS_FILTER_IDS.map((filter) => (
                                        <FilterChip
                                            key={filter}
                                            pressed={savedBookStatusFilter === filter}
                                            count={savedBookStatusCounts[filter]}
                                            onClick={() => onStatusFilterChange(filter)}
                                        >
                                            {getSavedBookStatusFilterLabel(filter)}
                                        </FilterChip>
                                    ))}
                                </div>
                            ) : undefined
                        }
                        selectable={isOwner}
                        selecting={isSelectingBooks}
                        onToggleSelect={onStartSelecting}
                        selectButtonRef={focusOnMount('select')}
                        showing={
                            normalizedReadingSearchTerm ||
                            savedBookStatusFilter !== 'all' ||
                            savedBookSortOption !== 'recent'
                                ? {
                                      shown: filteredSavedBooks.length,
                                      total: bookmarks.length,
                                  }
                                : null
                        }
                        onClearFilters={() => {
                            onSearchChange('');
                            onStatusFilterChange('all');
                            onSortChange('recent');
                        }}
                        phoneFiltersOpen={filterOpen}
                        onPhoneFiltersOpenChange={onFilterOpenChange}
                        phoneFilterBadge={savedBookSortOption !== 'recent' ? 1 : 0}
                    />
                    {isOwner && isSelectingBooks && (
                        <>
                            <SelectionBar
                                label={__('Selected books', 'free-library')}
                                selectedCount={selectedFilteredSavedBooks.length}
                                allSelected={allSelected}
                                onSelectAll={onSelectVisible}
                                onDone={onFinishSelecting}
                                rootRef={focusOnMount('toolbar')}
                                message={
                                    bulkSavedBookMessage ? (
                                        <span
                                            role="status"
                                            className="text-sm font-semibold fl-text-link"
                                        >
                                            {bulkSavedBookMessage}
                                        </span>
                                    ) : undefined
                                }
                            >
                                <button
                                    type="button"
                                    disabled={
                                        !hasSelectedBooks ||
                                        isBookBulkWorking ||
                                        selectedBooksTooMany
                                    }
                                    onClick={() =>
                                        onOpenCollectionCreation(
                                            selectedFilteredSavedBooks.map((book) => ({
                                                id: book.id,
                                                title: book.title,
                                            })),
                                        )
                                    }
                                    className={primaryButtonClass}
                                >
                                    {__('New collection from these', 'free-library')}
                                </button>
                                {bulkSavedBookCollectionOptions.length > 0 && (
                                    <span className="inline-flex flex-wrap items-center gap-2">
                                        <label
                                            htmlFor="saved-books-target-collection"
                                            className="block"
                                        >
                                            <span className="sr-only">
                                                {__('Target collection', 'free-library')}
                                            </span>
                                            <SelectField
                                                id="saved-books-target-collection"
                                                disabled={isBookBulkWorking}
                                                value={bulkSavedBookCollectionId}
                                                onChange={(event) =>
                                                    onBulkCollectionChange(event.target.value)
                                                }
                                                shellClassName="max-w-[14rem]"
                                                className="h-11 rounded-md border fl-border-control-border fl-bg-surface px-2 text-sm fl-text-text"
                                            >
                                                <option value="">
                                                    {__('Choose collection...', 'free-library')}
                                                </option>
                                                {bulkSavedBookCollectionOptions.map(
                                                    (collection) => (
                                                        <option
                                                            key={collection.id}
                                                            value={collection.id}
                                                        >
                                                            {collection.title}
                                                        </option>
                                                    ),
                                                )}
                                            </SelectField>
                                        </label>
                                        <button
                                            type="button"
                                            onClick={onAddSelectedToCollection}
                                            disabled={
                                                !hasSelectedBooks ||
                                                isBookBulkWorking ||
                                                !bulkSavedBookCollectionId
                                            }
                                            className={secondaryButtonClass}
                                        >
                                            {bulkSavedBookAction === 'collection'
                                                ? __('Adding...', 'free-library')
                                                : __('Add to collection', 'free-library')}
                                        </button>
                                    </span>
                                )}
                                <button
                                    type="button"
                                    onClick={onRemoveSelectedBooks}
                                    disabled={!hasSelectedBooks || isBookBulkWorking}
                                    className={dangerButtonClass}
                                >
                                    {isRemovingBooks
                                        ? __('Removing...', 'free-library')
                                        : __('Remove', 'free-library')}
                                </button>
                            </SelectionBar>
                            {selectedBooksTooMany && (
                                <p className="m-0 text-sm fl-text-danger">
                                    {sprintf(
                                        /* translators: %d: the most books one change can add or remove. */
                                        __(
                                            'Select no more than %d books at a time.',
                                            'free-library',
                                        ),
                                        COLLECTION_MEMBERSHIP_LIMIT,
                                    )}
                                </p>
                            )}
                        </>
                    )}
                    {filteredSavedBooks.length > 0 ? (
                        <ul className="m-0 flex list-none flex-col gap-2.5 p-0">
                            {filteredSavedBooks.map((item) => (
                                <SavedBookRow
                                    key={item.id}
                                    item={item}
                                    summary={savedBookReadingSummaries.get(item.id)}
                                    isOwner={isOwner}
                                    selecting={isSelectingBooks}
                                    selected={selectedSavedBookIdSet.has(item.id)}
                                    readerDestination={readerDestination}
                                    onToggleSelection={onToggleSelection}
                                    onRefresh={onRefresh}
                                    onStartChoice={onStartChoice}
                                />
                            ))}
                        </ul>
                    ) : (
                        <p className="rounded-lg border border-dashed fl-border-border py-12 text-center fl-text-muted">
                            {__('No saved books match these filters.', 'free-library')}
                        </p>
                    )}
                </section>
            ) : (
                // After removing every book, focus lands here instead of Select.
                <p
                    ref={focusOnMount('select')}
                    tabIndex={-1}
                    className="py-16 text-center fl-text-muted focus:outline-none"
                >
                    {__('No saved books yet.', 'free-library')}
                </p>
            )}
        </div>
    );
}
