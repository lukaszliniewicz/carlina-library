import type { ReactNode } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { quietButtonClass } from '../ui/buttonStyles';

interface SelectionBarProps {
    /** Accessible name of the bar, naming what is being selected. */
    label: string;
    selectedCount: number;
    allSelected?: boolean;
    onSelectAll: () => void;
    onDone: () => void;
    /** The view's bulk actions, between Select all and Done. */
    children?: ReactNode;
    /** A status note about the selection, beside the count. */
    message?: ReactNode;
    /** Receives the bar's element so focus can move to it when it mounts. */
    rootRef?: (node: HTMLElement | null) => void;
}

/** The slim bar at the top of a list while selection mode is on. */
export default function SelectionBar({
    label,
    selectedCount,
    allSelected = false,
    onSelectAll,
    onDone,
    children,
    message,
    rootRef,
}: SelectionBarProps) {
    return (
        <div
            ref={rootRef}
            tabIndex={-1}
            role="group"
            aria-label={label}
            className="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border fl-border-border fl-bg-selection px-3 py-1.5 focus:outline-none focus-visible:fl-ring-focus"
        >
            <span className="font-bold fl-text-text">
                {sprintf(
                    /* translators: %d: number of selected entries. */
                    _n('%d selected', '%d selected', selectedCount, 'free-library'),
                    selectedCount,
                )}
            </span>
            <button
                type="button"
                onClick={onSelectAll}
                aria-pressed={allSelected}
                className={quietButtonClass}
            >
                {__('Select all', 'free-library')}
            </button>
            {message}
            {children && <span className="contents">{children}</span>}
            <button type="button" onClick={onDone} className={`${quietButtonClass} ms-auto`}>
                {__('Done', 'free-library')}
            </button>
        </div>
    );
}
