import type { ComponentProps, ReactNode, RefCallback } from 'react';
import { __ } from '@wordpress/i18n';
import ReadingExportMenu from './ReadingExportMenu';
import { SavedReadingResourceContext } from './SavedReadingResourceContext';
import WorkspaceToolbar from './WorkspaceToolbar';
import { secondaryButtonClass } from '../ui/buttonStyles';
import type { SavedReadingSortOption } from './workspaceModel';

interface SavedReadingTabProps {
    hasSavedReadingItems: boolean;
    searchTerm: string;
    onSearchChange: (value: string) => void;
    filterControls: ReactNode;
    sortControl: ReactNode;
    typeChips: ReactNode;
    notesFilterSheet: ReactNode;
    filteredCount: number;
    selectedFilteredCount: number;
    totalCount: number;
    annotationsTotal: number | null;
    savedReadingSortOption: SavedReadingSortOption;
    hasActiveReadingFilters: boolean;
    activeNoteFilterCount: number;
    isSelectingNotes: boolean;
    bulkWorking: boolean;
    isReadingDeletePending: boolean;
    isPreparingReadingExport: boolean;
    copiedReadingExport: boolean;
    onCopy: () => void;
    onDownload: () => void;
    onToggleSelect: () => void;
    onClearFilters: () => void;
    filterOpen: boolean;
    onFilterOpenChange: (open: boolean) => void;
    focusOnMount: (target: 'toolbar' | 'select') => RefCallback<HTMLElement>;
    isReadingCollectionFilterLoading: boolean;
    isReadingCollectionFilterFailed: boolean;
    onRetryReadingCollectionFilter: () => void;
    selectedResource: ComponentProps<typeof SavedReadingResourceContext>['resource'] | null;
    readerDestination: (path: string) => string;
    resolveDestination: (destination: string) => string;
    onAllResources: () => void;
    items: ReactNode;
}

export default function SavedReadingTab({
    hasSavedReadingItems,
    searchTerm,
    onSearchChange,
    filterControls,
    sortControl,
    typeChips,
    notesFilterSheet,
    filteredCount,
    selectedFilteredCount,
    totalCount,
    annotationsTotal,
    savedReadingSortOption,
    hasActiveReadingFilters,
    activeNoteFilterCount,
    isSelectingNotes,
    bulkWorking,
    isReadingDeletePending,
    isPreparingReadingExport,
    copiedReadingExport,
    onCopy,
    onDownload,
    onToggleSelect,
    onClearFilters,
    filterOpen,
    onFilterOpenChange,
    focusOnMount,
    isReadingCollectionFilterLoading,
    isReadingCollectionFilterFailed,
    onRetryReadingCollectionFilter,
    selectedResource,
    readerDestination,
    resolveDestination,
    onAllResources,
    items,
}: SavedReadingTabProps) {
    if (!hasSavedReadingItems)
        return (
            <div className="text-center py-20 fl-text-muted italic">
                {__('No saved reading items yet.', 'free-library')}
            </div>
        );

    const exportDisabled = isSelectingNotes
        ? selectedFilteredCount === 0 || bulkWorking || isReadingDeletePending
        : isPreparingReadingExport;
    const menu = (buttonClassName?: string) => (
        <ReadingExportMenu
            {...(buttonClassName ? { buttonClassName } : {})}
            copied={!isSelectingNotes && copiedReadingExport}
            disabled={exportDisabled}
            onCopy={onCopy}
            onDownload={onDownload}
        />
    );

    return (
        <div className="space-y-4 sm:space-y-6">
            <WorkspaceToolbar
                searchLabel={__('Search notes & highlights', 'free-library')}
                searchValue={searchTerm}
                onSearchChange={onSearchChange}
                filters={filterControls}
                sort={sortControl}
                chips={typeChips}
                trailingActions={filteredCount > 0 ? menu() : undefined}
                phoneTrailingActions={filteredCount > 0 ? menu('md:hidden') : undefined}
                selectable
                selecting={isSelectingNotes}
                onToggleSelect={onToggleSelect}
                selectButtonRef={focusOnMount('select')}
                showing={
                    hasActiveReadingFilters || savedReadingSortOption !== 'recent'
                        ? {
                              shown: filteredCount,
                              total: annotationsTotal ?? totalCount,
                          }
                        : null
                }
                onClearFilters={onClearFilters}
                phoneFiltersOpen={filterOpen}
                onPhoneFiltersOpenChange={onFilterOpenChange}
                phoneFilterBadge={activeNoteFilterCount}
                phoneSheet={notesFilterSheet}
            />
            {isReadingCollectionFilterLoading && (
                <p className="m-0 text-xs font-medium fl-text-muted">
                    {__('Loading collection...', 'free-library')}
                </p>
            )}
            {isReadingCollectionFilterFailed && (
                <div
                    role="alert"
                    className="rounded-lg border fl-border-border fl-bg-danger-surface p-4 text-sm fl-text-danger"
                >
                    <p className="m-0">
                        {__('Could not load the reading collection filter.', 'free-library')}
                    </p>
                    <button
                        type="button"
                        onClick={onRetryReadingCollectionFilter}
                        className={`${secondaryButtonClass} mt-3`}
                    >
                        {__('Try again', 'free-library')}
                    </button>
                </div>
            )}
            {selectedResource && (
                <SavedReadingResourceContext
                    resource={selectedResource}
                    continueDestination={readerDestination(selectedResource.continuePath)}
                    latestSavedDestination={readerDestination(selectedResource.recentSavedPath)}
                    itemDestination={resolveDestination(selectedResource.itemPath)}
                    onAllResources={onAllResources}
                />
            )}
            {!isReadingCollectionFilterLoading && !isReadingCollectionFilterFailed && items}
        </div>
    );
}
