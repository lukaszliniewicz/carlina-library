import { memo } from '@wordpress/element';
import { _x, __, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import ItemCard from '../ItemCard';
import { canReadLibraryItemContent } from '../../utils/libraryAccess';
import type { LibraryListItem } from '../../utils/itemListRecords';
import { readItemActionFiles, type ActionReadingCopy } from '../item-view/itemActionFiles';
import { selectReadCopies, selectRecording } from '../item-view/itemReadPanel';
import {
    continueLabel,
    getReadingProgressLocationLabel,
    readingFormatLabel,
} from './readingLocator';
import { clampReadingPercent, getReadingProgressReaderPath } from './readingModel';
import type { SavedBookReadingSummary } from './savedBookSelectors';

interface SavedBookRowProps {
    item: LibraryListItem;
    summary: SavedBookReadingSummary | undefined;
    isOwner: boolean;
    selecting: boolean;
    selected: boolean;
    readerDestination: (path: string) => string;
    onToggleSelection: (itemId: number) => void;
    onRefresh: () => void;
    onStartChoice: (choice: { title: string; copies: readonly ActionReadingCopy[] }) => void;
}

function SavedBookRow({
    item,
    summary,
    isOwner,
    selecting,
    selected,
    readerDestination,
    onToggleSelection,
    onRefresh,
    onStartChoice,
}: SavedBookRowProps) {
    const itemId = item.id;
    const progress = isOwner ? summary?.progress || null : null;
    const readerPath = progress ? getReadingProgressReaderPath(progress) : '';
    const noteCount = isOwner ? summary?.annotationCount || 0 : 0;
    const card = isOwner ? { ...item, is_bookmarked: true } : item;
    if (isOwner && selecting)
        return (
            <li
                className={`flex min-w-0 items-start rounded-xl border ${selected ? 'fl-border-action fl-bg-selection' : 'fl-border-border fl-bg-surface'}`}
            >
                <label
                    htmlFor={`saved-book-select-${itemId}`}
                    className="flex h-11 w-11 flex-none cursor-pointer items-start justify-center pt-3"
                >
                    <input
                        id={`saved-book-select-${itemId}`}
                        type="checkbox"
                        checked={selected}
                        onChange={() => onToggleSelection(itemId)}
                        aria-label={sprintf(
                            /* translators: %s: item title. */
                            __('Select %s', 'free-library'),
                            item.title,
                        )}
                        className="h-[18px] w-[18px] rounded fl-border-control-border fl-text-link focus:fl-ring-focus"
                    />
                </label>
                <div className="min-w-0 flex-1">
                    <ItemCard
                        item={card}
                        context="bookmark"
                        viewMode="compact"
                        useAbsoluteLinks={true}
                        onRemove={() => void onRefresh()}
                    />
                </div>
            </li>
        );

    const location =
        progress && !progress.savedStart ? getReadingProgressLocationLabel(progress) : '';
    const statusParts = !progress
        ? [__('Not started', 'free-library')]
        : progress.savedStart
          ? [__('Started from your notes', 'free-library')]
          : [
                progress.format === 'audio'
                    ? _x('Listening', 'book status: being listened to', 'free-library')
                    : _x('Reading', 'book status: being read', 'free-library'),
                location && location !== readingFormatLabel(progress.format)
                    ? location
                    : `${Math.round(clampReadingPercent(Number(progress.progress_percent)))}%`,
            ];
    const detail = isOwner ? (
        <p
            className={`fl-metadata-row m-0 mt-0.5 flex flex-wrap items-center text-sm ${progress ? 'fl-text-text' : 'fl-text-muted'}`}
        >
            {statusParts.map((part, index) => (
                <span key={index} className={index > 0 ? 'fl-metadata-item' : undefined}>
                    {part}
                </span>
            ))}
            {noteCount > 0 && (
                <Link
                    to={`?view=saved-reading&resource=item:${itemId}`}
                    className="fl-metadata-item whitespace-nowrap fl-text-link hover:underline"
                >
                    {sprintf(
                        /* translators: %d: number of the member's notes and highlights in this book. */
                        __('Notes & highlights · %d', 'free-library'),
                        noteCount,
                    )}
                </Link>
            )}
        </p>
    ) : undefined;
    const actionClass =
        'inline-flex min-h-[44px] flex-1 items-center justify-center whitespace-nowrap rounded-md px-5 text-sm font-bold sm:flex-none';
    let action: JSX.Element | undefined;
    if (isOwner && readerPath) {
        action = (
            <Link
                to={readerDestination(readerPath)}
                aria-label={continueLabel(progress?.format === 'audio', item.title)}
                className={`${actionClass} fl-bg-action fl-text-on-action hover:fl-bg-action-hover`}
            >
                {__('Continue', 'free-library')}
            </Link>
        );
    } else if (isOwner && canReadLibraryItemContent(item)) {
        const files = readItemActionFiles(item, false);
        const { tiles } = selectReadCopies(files.readable, item.language_code || '');
        const recording = selectRecording(files.listenable, item.language_code || '');
        const startClass = `${actionClass} border-[1.5px] fl-border-action fl-bg-surface fl-text-link hover:fl-bg-selection`;
        const label = __('Start reading', 'free-library');
        const single = tiles.length === 1 ? tiles[0] : undefined;
        if (single)
            action = (
                <Link to={readerDestination(`/reader/${single.id}`)} className={startClass}>
                    {label}
                </Link>
            );
        else if (tiles.length > 1)
            action = (
                <button
                    type="button"
                    onClick={() => onStartChoice({ title: item.title, copies: tiles })}
                    className={startClass}
                >
                    {label}
                </button>
            );
        else if (recording)
            action = (
                <Link to={readerDestination(`/listen/${recording.id}`)} className={startClass}>
                    {__('Start listening', 'free-library')}
                </Link>
            );
    }
    return (
        <li className="overflow-hidden rounded-xl border fl-border-border">
            <ItemCard
                item={card}
                context="bookmark"
                viewMode="compact"
                useAbsoluteLinks={true}
                onRemove={() => void onRefresh()}
                detail={detail}
                action={action}
            />
        </li>
    );
}

function sameSavedBookRowProps(previous: SavedBookRowProps, next: SavedBookRowProps): boolean {
    return (
        previous.item === next.item &&
        previous.summary === next.summary &&
        previous.isOwner === next.isOwner &&
        previous.selecting === next.selecting &&
        previous.selected === next.selected &&
        previous.readerDestination === next.readerDestination
    );
}

export default memo(SavedBookRow, sameSavedBookRowProps);
