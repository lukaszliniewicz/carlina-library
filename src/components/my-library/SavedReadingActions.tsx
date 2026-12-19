import { useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Link, useHref, useLocation } from 'react-router-dom';
import ActionPopover from '../ActionPopover';
import Icon from '../Icon';
import { quietButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { withLibraryReturn } from '../../utils/libraryReturn';
import { libraryListRoute, resolveLibraryDestination } from './listAddress';

interface SavedReadingActionsProps {
    expanded: boolean;
    copied: boolean;
    hasNote: boolean;
    deleting: boolean;
    /** The saved item's title, naming the menu for assistive technology. */
    title: string;
    /** The reader address of the saved item, or ''. */
    readerPath: string;
    /** The catalogue page of its item, or ''. */
    itemPath: string;
    routeBaseUrl?: string | undefined;
    onToggle: () => void;
    onCopy: () => void;
    onEditNote: () => void;
    onDelete: () => void;
}

const menuItemClass =
    'flex min-h-[44px] w-full items-center px-4 text-start fl-text-text hover:fl-bg-sunken';

/** Open and the note action stay visible; details, copy and delete live in the menu. */
export default function SavedReadingActions({
    expanded,
    copied,
    hasNote,
    deleting,
    title,
    readerPath,
    itemPath,
    routeBaseUrl,
    onToggle,
    onCopy,
    onEditNote,
    onDelete,
}: SavedReadingActionsProps) {
    const [menuOpen, setMenuOpen] = useState(false);
    const menuId = useId();
    const menuButton = useRef<HTMLButtonElement>(null);
    // The current location keeps the open link exact without re-rendering the
    // card around this row: this component follows the router itself.
    const location = useLocation();
    const listRoute = libraryListRoute(location.search);
    const listHref = useHref(listRoute);
    const listAddress = routeBaseUrl
        ? resolveLibraryDestination(routeBaseUrl, listRoute)
        : listHref;
    const openPath =
        readerPath || itemPath
            ? resolveLibraryDestination(
                  routeBaseUrl,
                  withLibraryReturn(readerPath || itemPath, listAddress),
              )
            : '';
    const isReaderPath = Boolean(readerPath);
    const details = expanded ? __('Hide details', 'free-library') : __('Details', 'free-library');
    const copy = copied ? __('Copied', 'free-library') : __('Copy', 'free-library');
    const note = hasNote ? __('Edit note', 'free-library') : __('Add note', 'free-library');
    const open = isReaderPath ? __('Open', 'free-library') : __('Open item', 'free-library');
    const remove = __('Delete', 'free-library');

    return (
        <div
            className="flex flex-wrap items-center gap-2 border-t fl-border-border pt-3"
            aria-label={__('Saved reading actions', 'free-library')}
        >
            {openPath && (
                <Link to={openPath} className={secondaryButtonClass} title={open}>
                    <Icon name="book-alt" />
                    {open}
                </Link>
            )}
            <button type="button" className={quietButtonClass} onClick={onEditNote} title={note}>
                {note}
            </button>
            <button
                type="button"
                ref={menuButton}
                data-menu-button=""
                aria-label={sprintf(
                    /* translators: %s: saved item's title. */
                    __('More for %s', 'free-library'),
                    title,
                )}
                aria-expanded={menuOpen}
                aria-haspopup="dialog"
                aria-controls={menuOpen ? menuId : undefined}
                onClick={() => setMenuOpen((current) => !current)}
                className={`${secondaryButtonClass} ms-auto w-11 justify-center px-0`}
            >
                <Icon name="ellipsis" />
            </button>
            {menuOpen && (
                <ActionPopover
                    id={menuId}
                    label={__('Saved reading item actions', 'free-library')}
                    anchor={menuButton}
                    onClose={() => setMenuOpen(false)}
                >
                    <button
                        type="button"
                        className={menuItemClass}
                        aria-expanded={expanded}
                        onClick={() => {
                            setMenuOpen(false);
                            onToggle();
                        }}
                    >
                        {details}
                    </button>
                    <button
                        type="button"
                        className={menuItemClass}
                        onClick={() => {
                            setMenuOpen(false);
                            onCopy();
                        }}
                    >
                        {copy}
                    </button>
                    <button
                        type="button"
                        className={`${menuItemClass} fl-text-danger hover:fl-bg-danger-surface`}
                        onClick={() => {
                            setMenuOpen(false);
                            onDelete();
                        }}
                        disabled={deleting}
                    >
                        {remove}
                    </button>
                </ActionPopover>
            )}
        </div>
    );
}
