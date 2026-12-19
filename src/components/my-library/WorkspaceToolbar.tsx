import type { ReactNode, Ref } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import Icon from '../Icon';
import Modal from '../Modal';
import SearchField from '../ui/SearchField';
import { quietButtonClass, secondaryButtonClass } from '../ui/buttonStyles';

const workspaceSearchInputClass =
    'h-11 w-full rounded-md border fl-border-control-border fl-bg-surface pr-3 text-sm fl-text-text shadow-sm focus:fl-border-focus focus:outline-none focus:fl-ring-focus';

interface WorkspaceToolbarProps {
    /** Accessible name and placeholder of the search field. */
    searchLabel: string;
    searchPlaceholder?: string;
    searchValue: string;
    onSearchChange: (value: string) => void;
    /** Filter controls beside the search on wide screens. */
    filters?: ReactNode;
    /** The sort control beside the filters on wide screens. */
    sort?: ReactNode;
    /** The chip row under the controls, when the view has one. */
    chips?: ReactNode;
    /** Actions at the right end of the wide row, before Select. */
    trailingActions?: ReactNode;
    /** Actions beside Filter on phones instead of in the wide row. */
    phoneTrailingActions?: ReactNode;
    /** Show the Select toggle, which turns selection mode on. */
    selectable?: boolean;
    selecting?: boolean;
    onToggleSelect?: () => void;
    selectButtonRef?: Ref<HTMLButtonElement>;
    /** Set only while a search or filter is active. */
    showing?: { shown: number; total: number } | null;
    onClearFilters?: () => void;
    phoneFiltersOpen?: boolean;
    onPhoneFiltersOpenChange?: (open: boolean) => void;
    /** Active-filter count shown on the phone Filter button. */
    phoneFilterBadge?: number;
    /** The phone sheet's own content; defaults to the filters and sort. */
    phoneSheet?: ReactNode;
}

/**
 * The one toolbar every My Library list shares: search and the view's actions
 * on one row, its filters and sort on the next (or beside the search when it
 * has no filters), the chip row under them, and the showing line only while
 * filtering.
 * On phones the search stays beside a Filter button that opens the sheet.
 */
export default function WorkspaceToolbar({
    searchLabel,
    searchPlaceholder,
    searchValue,
    onSearchChange,
    filters,
    sort,
    chips,
    trailingActions,
    phoneTrailingActions,
    selectable = false,
    selecting = false,
    onToggleSelect,
    selectButtonRef,
    showing,
    onClearFilters,
    phoneFiltersOpen = false,
    onPhoneFiltersOpenChange,
    phoneFilterBadge = 0,
    phoneSheet,
}: WorkspaceToolbarProps) {
    const filterButton = onPhoneFiltersOpenChange && (
        <button
            type="button"
            aria-haspopup="dialog"
            aria-expanded={phoneFiltersOpen}
            onClick={() => onPhoneFiltersOpenChange(true)}
            className={`${secondaryButtonClass} md:hidden`}
        >
            <Icon name="filter" />
            {__('Filter', 'free-library')}
            {phoneFilterBadge > 0 && (
                <span className="rounded-full fl-bg-action px-2 text-xs fl-text-on-action">
                    {phoneFilterBadge}
                </span>
            )}
        </button>
    );
    const selectButton = selectable && !selecting && (
        <button
            type="button"
            ref={selectButtonRef}
            onClick={onToggleSelect}
            className={secondaryButtonClass}
        >
            {__('Select', 'free-library')}
        </button>
    );

    return (
        <div>
            <div className="flex flex-wrap items-center gap-2">
                <SearchField
                    type="search"
                    shellClassName="block min-w-0 basis-full md:flex-1 md:basis-auto md:max-w-[28rem]"
                    inputClassName={workspaceSearchInputClass}
                    aria-label={searchLabel}
                    value={searchValue}
                    onChange={(event) => onSearchChange(event.target.value)}
                    placeholder={searchPlaceholder ?? searchLabel}
                />
                {filterButton}
                {phoneTrailingActions}
                {/* A view with filters gives them, and the sort, a row of their own;
                    otherwise the sort stays beside the search. */}
                {!phoneFiltersOpen && !filters && sort && (
                    <div className="hidden md:block">{sort}</div>
                )}
                {(trailingActions || selectButton) && (
                    <div className="ms-auto flex items-center gap-2">
                        {trailingActions && (
                            <div className="hidden items-center gap-2 md:flex">
                                {trailingActions}
                            </div>
                        )}
                        {selectButton}
                    </div>
                )}
            </div>
            {!phoneFiltersOpen && filters && (
                <div className="mt-2 hidden flex-wrap items-center gap-2 md:flex">
                    {filters}
                    {sort}
                </div>
            )}
            {chips && <div className="mt-2 md:mt-3">{chips}</div>}
            {showing && (
                <div className="mt-2 flex flex-wrap items-center gap-x-3">
                    <span className="text-sm fl-text-muted">
                        {sprintf(
                            /* translators: 1: number shown, 2: number in total. */
                            __('Showing %1$d of %2$d', 'free-library'),
                            showing.shown,
                            showing.total,
                        )}
                    </span>
                    {onClearFilters && (
                        <button type="button" onClick={onClearFilters} className={quietButtonClass}>
                            {__('Clear filters', 'free-library')}
                        </button>
                    )}
                </div>
            )}
            {onPhoneFiltersOpenChange &&
                (phoneSheet ?? (
                    <Modal
                        title={__('Filter', 'free-library')}
                        isOpen={phoneFiltersOpen}
                        onClose={() => onPhoneFiltersOpenChange(false)}
                        trapFocus
                    >
                        <div className="space-y-4">
                            <div className="grid gap-3">
                                {filters}
                                {sort}
                            </div>
                            <div className="flex flex-wrap items-center justify-between gap-2 border-t fl-border-border pt-4">
                                {onClearFilters ? (
                                    <button
                                        type="button"
                                        onClick={onClearFilters}
                                        className={quietButtonClass}
                                    >
                                        {__('Clear filters', 'free-library')}
                                    </button>
                                ) : (
                                    <span />
                                )}
                                <button
                                    type="button"
                                    onClick={() => onPhoneFiltersOpenChange(false)}
                                    className={secondaryButtonClass}
                                >
                                    {__('Done', 'free-library')}
                                </button>
                            </div>
                        </div>
                    </Modal>
                ))}
        </div>
    );
}
