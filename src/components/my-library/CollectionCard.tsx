import { __, _n, sprintf } from '@wordpress/i18n';
import { useId, useRef, useState } from '@wordpress/element';
import { Link } from 'react-router-dom';
import ActionPopover from '../ActionPopover';
import Icon from '../Icon';
import FauxCover from '../FauxCover';
import CoverImage from '../cover/CoverImage';
import { secondaryButtonClass } from '../ui/buttonStyles';
import { htmlToPlainText } from '../../utils/htmlText';
import type { LibraryListItem } from '../../utils/itemListRecords';
import type { WorkspaceCollection } from './workspaceCollections';
import { formatReadingAnnotationDate } from './readingModel';
import { getReadingInProgressCountLabel } from './readingLabels';

interface CollectionCardProps {
    collection: WorkspaceCollection;
    /** The collection's public page, opened in a new tab, when the Library has an address. */
    viewUrl: string;
    /** The in-app page otherwise. */
    internalUrl: string;
    /** The first item, for its cover, when the loaded lists hold it. */
    coverItem?: LibraryListItem | null;
    isDeleting: boolean;
    onEdit: () => void;
    onShare: (() => void) | null;
    onDelete: () => void;
}

/**
 * Descriptions arrive as wp_kses_post HTML; the shared reader turns them into
 * one line of plain text for the card and for its search.
 */

/** One of the member's collections: what it holds, and Open, Edit, Share and Delete. */
export default function CollectionCard({
    collection,
    viewUrl,
    internalUrl,
    coverItem = null,
    isDeleting,
    onEdit,
    onShare,
    onDelete,
}: CollectionCardProps) {
    const [menuOpen, setMenuOpen] = useState(false);
    const [coverFailed, setCoverFailed] = useState(false);
    const menuId = useId();
    const menuButton = useRef<HTMLButtonElement>(null);
    const description = htmlToPlainText(collection.description);
    const updated = formatReadingAnnotationDate(
        collection.date_modified || collection.date_created || undefined,
    );
    const { progress_count: progressCount, saved_count: savedCount } = collection.reading_summary;
    const holdsCollections = collection.display_mode === 'subcollections';
    const facts = [
        sprintf(
            /* translators: %s: number of items in the collection. */
            _n('%s item', '%s items', collection.item_count, 'free-library'),
            String(collection.item_count),
        ),
        progressCount > 0 ? getReadingInProgressCountLabel(progressCount) : '',
    ].filter(Boolean);

    return (
        <article className="rounded-xl border fl-border-border fl-bg-surface p-4 sm:p-5">
            <div className="flex flex-wrap items-center gap-2 text-xs">
                <span
                    className={`rounded px-2 py-0.5 font-bold ${collection.visibility === 'private' ? 'fl-bg-warning-surface fl-text-warning' : 'fl-bg-success-surface fl-text-success'}`}
                >
                    {collection.visibility === 'private'
                        ? __('Private', 'free-library')
                        : __('Public', 'free-library')}
                </span>
                {holdsCollections && (
                    <span className="rounded fl-bg-sunken px-2 py-0.5 font-bold fl-text-muted">
                        {__('Holds collections', 'free-library')}
                    </span>
                )}
                {updated && (
                    <span className="fl-text-muted">
                        {sprintf(
                            /* translators: %s: date the collection last changed. */
                            __('Updated %s', 'free-library'),
                            updated,
                        )}
                    </span>
                )}
            </div>
            <div className="mt-2 flex items-start gap-3 sm:gap-4">
                {coverItem && (
                    <span className="fl-cover-frame block w-12 flex-none rounded shadow-sm sm:w-16">
                        {coverItem.thumbnail_url && !coverFailed ? (
                            <CoverImage
                                src={coverItem.thumbnail_url}
                                srcSet={coverItem.thumbnail_image?.srcset}
                                sizes="64px"
                                alt=""
                                onError={() => setCoverFailed(true)}
                            />
                        ) : (
                            <FauxCover
                                item={{
                                    id: coverItem.id,
                                    title: coverItem.title,
                                    item_author: coverItem.item_author,
                                    authors_full: coverItem.authors_full,
                                    date_display: coverItem.date_display,
                                }}
                                compact
                            />
                        )}
                    </span>
                )}
                <div className="min-w-0 flex-1">
                    <h4 className="line-clamp-2 text-lg font-bold leading-snug fl-text-text">
                        {collection.title}
                    </h4>
                    {description && (
                        <p className="mt-1 line-clamp-2 text-sm leading-relaxed fl-text-muted">
                            {description}
                        </p>
                    )}
                    <p className="fl-metadata-row m-0 mt-1 flex flex-wrap items-center text-sm fl-text-muted">
                        {facts.map((fact, index) => (
                            <span key={index} className="fl-metadata-item whitespace-nowrap">
                                {fact}
                            </span>
                        ))}
                        {savedCount > 0 && (
                            <Link
                                to={`?view=saved-reading&collection=${collection.id}`}
                                className="fl-metadata-item whitespace-nowrap fl-text-link hover:underline"
                            >
                                {sprintf(
                                    /* translators: %d: number of the member's notes and highlights in this collection. */
                                    __('Notes & highlights · %d', 'free-library'),
                                    savedCount,
                                )}
                            </Link>
                        )}
                    </p>
                </div>
            </div>
            <div className="mt-3 flex flex-wrap items-center gap-2">
                {viewUrl ? (
                    <a
                        href={viewUrl}
                        target="_blank"
                        rel="noreferrer"
                        className={secondaryButtonClass}
                    >
                        {__('Open', 'free-library')}
                    </a>
                ) : internalUrl ? (
                    <Link to={internalUrl} className={secondaryButtonClass}>
                        {__('Open', 'free-library')}
                    </Link>
                ) : null}
                <button type="button" onClick={onEdit} className={secondaryButtonClass}>
                    {__('Edit', 'free-library')}
                </button>
                <button
                    type="button"
                    ref={menuButton}
                    aria-label={sprintf(
                        /* translators: %s: collection title. */
                        __('More for %s', 'free-library'),
                        collection.title,
                    )}
                    aria-expanded={menuOpen}
                    aria-haspopup="dialog"
                    aria-controls={menuOpen ? menuId : undefined}
                    disabled={isDeleting}
                    onClick={() => setMenuOpen((open) => !open)}
                    className={`${secondaryButtonClass} w-11 justify-center px-0`}
                >
                    <Icon name="ellipsis" />
                </button>
                {menuOpen && (
                    <ActionPopover
                        id={menuId}
                        label={__('Collection actions', 'free-library')}
                        anchor={menuButton}
                        onClose={() => setMenuOpen(false)}
                        align="start"
                    >
                        {onShare && (
                            <button
                                type="button"
                                onClick={() => {
                                    setMenuOpen(false);
                                    onShare();
                                }}
                                className="flex min-h-[44px] w-full items-center px-4 text-start fl-text-text hover:fl-bg-sunken"
                            >
                                {__('Share', 'free-library')}
                            </button>
                        )}
                        <button
                            type="button"
                            onClick={() => {
                                setMenuOpen(false);
                                onDelete();
                            }}
                            className="flex min-h-[44px] w-full items-center px-4 text-start fl-text-danger hover:fl-bg-danger-surface"
                        >
                            {__('Delete collection', 'free-library')}
                        </button>
                    </ActionPopover>
                )}
            </div>
        </article>
    );
}
