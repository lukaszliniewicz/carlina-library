import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useId, useMemo, useRef, useState } from '@wordpress/element';
import { Link } from 'react-router-dom';
import { Headphones } from 'lucide-react';
import useAuth from '../../hooks/useAuth';
import { useSettings } from '../../contexts/SettingsContext';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useBookmarkState } from '../../hooks/useBookmarkState';
import useShareToken, { withShareTokenFragment } from '../../hooks/useShareToken';
import { canReadLibraryItemContent, getLoginUrl } from '../../utils/libraryAccess';
import { isRecord } from '../../utils/records';
import {
    isFlowingFormat,
    joinDownloadLabel,
    readFormatLabel,
    readInsteadLabel,
} from '../../utils/libraryFiles';
import { getItemDownloadActionLabel } from './downloadPresentation';
import { readItemActionFiles, type ActionReadingCopy } from './itemActionFiles';
import {
    selectContinueTarget,
    selectReadCopies,
    selectReadingLayout,
    selectRecording,
} from './itemReadPanel';
import { useItemReaderState } from './useItemReaderState';
import { getReaderLocatorLocationLabel, readingFormatLabel } from '../my-library/readingLocator';
import Icon from '../Icon';
import { machineNote } from '../../editions/edition';
import { lengthLabel } from '../listen/listeningTime';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';

interface ItemReadPanelProps {
    item: unknown;
    itemId: number;
    /** The item's own language, so the tiles prefer copies in it. */
    itemLanguage: string;
    /** The item page's address, for returning after sign-in. */
    permalink: string;
}

const formatLine = (copy: ActionReadingCopy): string =>
    isFlowingFormat(copy.format)
        ? __('Text adjusts to your screen. Best on phones.', 'free-library')
        : __('The printed pages, as published.', 'free-library');

const readLabel = (copy: ActionReadingCopy): string => readFormatLabel(copy.format);

const secondaryButton = secondaryButtonClass;

/** Read, Continue, Save and Download for a book, under its title. */
const ItemReadPanel = ({ item, itemId, itemLanguage, permalink }: ItemReadPanelProps) => {
    const { isLoggedIn, userId } = useAuth();
    const settings = useSettings();
    const shareToken = useShareToken();
    const { notify } = useNotifications();
    const media = useMemo(
        () => readItemActionFiles(item, Boolean(settings.features?.variant_player)),
        [item, settings.features?.variant_player],
    );
    const canRead = canReadLibraryItemContent(item);
    const copies = useMemo(
        () => selectReadCopies(media.readable, itemLanguage),
        [media.readable, itemLanguage],
    );
    const reader = useItemReaderState(
        itemId,
        userId,
        isLoggedIn && canRead && media.readable.length > 0,
        shareToken,
    );
    const recording = selectRecording(media.listenable, itemLanguage);
    const readOn = selectContinueTarget(reader.progress, media.readable);
    const listenOn = selectContinueTarget(reader.progress, media.listenable);
    const continueTarget = readOn ?? listenOn;
    /** The recording that is offered: the one somebody is in the middle of, or the usual one. */
    const heard = listenOn?.copy ?? recording;
    const bookmark = useBookmarkState({
        itemId,
        initialIsBookmarked: reader.saved,
        userId,
        isLoggedIn,
        restNonce: settings.rest_nonce,
        onFailure: (recovered) =>
            notify(
                recovered
                    ? __(
                          'The request could not be confirmed. Saved status has been refreshed.',
                          'free-library',
                      )
                    : __(
                          'Could not verify the saved status. Please check it again.',
                          'free-library',
                      ),
                'error',
            ),
    });
    const isLoadingReader = reader.status === 'idle' || reader.status === 'loading';
    const isSaved = bookmark.isBookmarked;
    // A write that could not be confirmed, or a failed saved-state read, leaves
    // the state unknown; the button then checks it instead of guessing.
    const needsCheck = !isLoadingReader && isSaved === null;

    const readerPath = (copy: ActionReadingCopy) =>
        withShareTokenFragment(`/reader/${copy.id}`, shareToken);
    const listenPath = (copy: { id: number }) =>
        withShareTokenFragment(`/listen/${copy.id}`, shareToken);
    const returnUrl = permalink.split('#')[0] ?? '';
    const loginUrl = returnUrl ? getLoginUrl(settings.login_url, returnUrl) : '';
    const summary = isRecord(item) && isRecord(item.content_summary) ? item.content_summary : null;
    const loginToRead =
        !isLoggedIn && !canRead && (media.readable.length > 0 || summary?.readable === true);
    const showPanel = selectReadingLayout(copies, {
        isLoggedIn,
        canRead,
        hasReadableFiles: media.readable.length > 0,
        summaryReadable: summary?.readable === true,
    });

    const [menuOpen, setMenuOpen] = useState(false);
    const menuId = useId();
    const menuRef = useRef<HTMLDivElement>(null);
    const menuButton = useRef<HTMLButtonElement>(null);
    useEffect(() => {
        if (!menuOpen) return undefined;
        const close = (event: Event) => {
            if (event instanceof KeyboardEvent) {
                if (event.key !== 'Escape') return;
                setMenuOpen(false);
                menuButton.current?.focus();
                return;
            }
            // The Library renders in a shadow root: the path, not the retargeted target, says
            // whether the press was inside the menu.
            if (menuRef.current && event.composedPath().includes(menuRef.current)) return;
            setMenuOpen(false);
        };
        document.addEventListener('mousedown', close);
        document.addEventListener('keydown', close);
        return () => {
            document.removeEventListener('mousedown', close);
            document.removeEventListener('keydown', close);
        };
    }, [menuOpen]);

    if (!showPanel) return null;
    if (loginToRead) {
        return (
            <section
                aria-label={__('Read', 'free-library')}
                className="fl-item-read-panel flex items-start gap-4 rounded-xl border fl-border-border fl-bg-surface p-4 sm:p-5"
            >
                <Icon name="lock" className="mt-1 text-xl fl-text-muted" />
                <div className="min-w-0">
                    <p className="m-0 text-base font-bold fl-text-text">
                        {__('Log in to read this book.', 'free-library')}
                    </p>
                    {loginUrl && (
                        <a href={loginUrl} className={`mt-3 ${primaryButtonClass}`}>
                            {__('Log in to Read', 'free-library')}
                        </a>
                    )}
                </div>
            </section>
        );
    }
    const otherTiles = continueTarget
        ? copies.tiles.filter((copy) => copy.format !== continueTarget.copy.format)
        : [];
    const tileDownloads = media.downloads.filter(
        (file) => file.id === recording?.id || copies.tiles.some((copy) => copy.id === file.id),
    );
    // The locator names a page or a share of the book; a bare format adds nothing.
    const placeFormat = listenOn ? 'audio' : (continueTarget?.copy.format ?? '');
    const locatorLabel = continueTarget
        ? getReaderLocatorLocationLabel(continueTarget.progress.locator, placeFormat)
        : '';
    const location = locatorLabel !== readingFormatLabel(placeFormat) ? locatorLabel : '';

    return (
        <section aria-label={__('Read', 'free-library')} className="fl-item-read-panel mb-6">
            {continueTarget ? (
                <>
                    <Link
                        to={readOn ? readerPath(readOn.copy) : listenPath(continueTarget.copy)}
                        className="group block max-w-2xl rounded-lg border fl-border-control-border fl-bg-surface px-4 py-3 transition-colors hover:fl-border-action hover:fl-bg-sunken sm:px-5"
                    >
                        <span className="flex flex-wrap items-baseline justify-between gap-x-4">
                            <span className="text-lg font-bold fl-text-text group-hover:fl-text-link">
                                {readOn
                                    ? __('Continue reading', 'free-library')
                                    : __('Continue listening', 'free-library')}
                            </span>
                            <span className="text-sm fl-text-muted">
                                {[
                                    ...(readOn ? [readOn.copy.format] : []),
                                    location || `${Math.round(continueTarget.percent)}%`,
                                ].join(' · ')}
                            </span>
                        </span>
                        <span
                            aria-hidden="true"
                            className="mt-2.5 block h-1.5 overflow-hidden rounded-full fl-bg-sunken"
                        >
                            <span
                                className="block h-1.5 rounded-full fl-bg-action"
                                style={{ width: `${continueTarget.percent}%` }}
                            />
                        </span>
                    </Link>
                    <div className="mt-3 flex flex-wrap gap-x-5 gap-y-2 empty:hidden">
                        {otherTiles.map((copy) => (
                            <Link
                                key={copy.id}
                                to={readerPath(copy)}
                                className="text-sm font-bold fl-text-link hover:underline"
                            >
                                {readInsteadLabel(copy.format)}
                            </Link>
                        ))}
                        {recording && !listenOn && (
                            <Link
                                to={listenPath(recording)}
                                className="text-sm font-bold fl-text-link hover:underline"
                            >
                                {__('Listen instead', 'free-library')}
                            </Link>
                        )}
                    </div>
                    {/* On a tile the note stands by itself; here it names its file. */}
                    {copies.tiles.map(
                        ({ id, format, machine }) =>
                            machine && (
                                <p key={id} className="m-0 mt-2 text-sm fl-text-muted">
                                    {sprintf(
                                        /* translators: 1: file format such as EPUB, 2: note about how the file was made. */
                                        __('%1$s: %2$s', 'free-library'),
                                        format,
                                        machineNote(machine),
                                    )}
                                </p>
                            ),
                    )}
                    {heard?.machine && (
                        <p className="m-0 mt-2 text-sm fl-text-muted">
                            {machineNote(heard.machine)}
                        </p>
                    )}
                </>
            ) : (
                <div
                    className={`grid grid-cols-[repeat(auto-fit,minmax(min(100%,14rem),1fr))] gap-2.5 sm:gap-3 ${
                        copies.tiles.length + (recording ? 1 : 0) === 1 ? 'sm:max-w-md' : ''
                    }`}
                >
                    {copies.tiles.map((copy) => (
                        <Link
                            key={copy.id}
                            to={readerPath(copy)}
                            className="group flex items-start gap-3 rounded-lg border fl-border-control-border fl-bg-surface px-4 py-3.5 transition-colors hover:fl-border-action hover:fl-bg-sunken sm:px-5"
                        >
                            <Icon
                                name={copy.format === 'PDF' ? 'pdf' : 'book-alt'}
                                className="mt-0.5 text-xl fl-text-link"
                            />
                            <span className="flex min-w-0 flex-col">
                                <span className="text-base font-bold fl-text-text group-hover:fl-text-link sm:text-lg">
                                    {copies.tiles.length > 1
                                        ? readLabel(copy)
                                        : __('Read', 'free-library')}
                                </span>
                                <span className="text-sm fl-text-muted">
                                    {copies.tiles.length > 1
                                        ? formatLine(copy)
                                        : sprintf(
                                              /* translators: 1: file format (PDF or EPUB), 2: what the format means for reading. */
                                              __('%1$s: %2$s', 'free-library'),
                                              copy.format,
                                              formatLine(copy),
                                          )}
                                </span>
                                {copy.machine && (
                                    <span className="mt-1 text-sm fl-text-muted">
                                        {machineNote(copy.machine)}
                                    </span>
                                )}
                            </span>
                        </Link>
                    ))}
                    {recording && (
                        <Link
                            to={listenPath(recording)}
                            className="group flex items-start gap-3 rounded-lg border fl-border-control-border fl-bg-surface px-4 py-3.5 transition-colors hover:fl-border-action hover:fl-bg-sunken sm:px-5"
                        >
                            <Icon name={Headphones} className="mt-0.5 text-xl fl-text-link" />
                            <span className="flex min-w-0 flex-col">
                                <span className="text-base font-bold fl-text-text group-hover:fl-text-link sm:text-lg">
                                    {__('Listen', 'free-library')}
                                </span>
                                <span className="text-sm fl-text-muted">
                                    {__('Plays here and remembers your place.', 'free-library')}
                                    {recording.seconds > 0 && (
                                        <span className="block">
                                            {lengthLabel(recording.seconds)}
                                        </span>
                                    )}
                                </span>
                                {recording.machine && (
                                    <span className="mt-1 text-sm fl-text-muted">
                                        {machineNote(recording.machine)}
                                    </span>
                                )}
                            </span>
                        </Link>
                    )}
                </div>
            )}

            <div className="mt-3 flex flex-wrap gap-2.5">
                {isLoggedIn ? (
                    <>
                        <button
                            type="button"
                            onClick={() => void bookmark.change()}
                            disabled={isLoadingReader || bookmark.isPending}
                            aria-busy={bookmark.isPending}
                            aria-pressed={needsCheck ? undefined : isSaved === true}
                            className={`${secondaryButton} ${isSaved ? 'fl-border-action fl-bg-selection' : ''}`}
                        >
                            <Icon
                                name={needsCheck ? 'update' : isSaved ? 'book-check' : 'book-plus'}
                                className={isSaved ? 'fl-text-link' : 'fl-text-muted'}
                            />
                            {needsCheck
                                ? __('Check saved status', 'free-library')
                                : isSaved
                                  ? __('Remove from My Books', 'free-library')
                                  : __('Save to My Books', 'free-library')}
                        </button>
                        {reader.progressFailed && (
                            // The saved state can still be toggled; only the reading place is retried.
                            <button
                                type="button"
                                onClick={() => reader.retry()}
                                aria-label={__(
                                    'Try again to load your reading place',
                                    'free-library',
                                )}
                                className={secondaryButton}
                            >
                                <Icon name="update" className="fl-text-muted" />
                                {__('Try again', 'free-library')}
                            </button>
                        )}
                    </>
                ) : (
                    loginUrl && (
                        <a href={loginUrl} className={secondaryButton}>
                            <Icon name="book-plus" className="fl-text-muted" />
                            {__('Save to My Books', 'free-library')}
                        </a>
                    )
                )}
                {tileDownloads.length > 0 && (
                    <div
                        ref={menuRef}
                        className="relative"
                        onBlur={(event) => {
                            // Only focus that lands elsewhere closes it: Safari focuses nothing on
                            // a click, and a press outside is the mousedown handler's.
                            const next = event.relatedTarget as Node | null;
                            if (next && !event.currentTarget.contains(next)) setMenuOpen(false);
                        }}
                    >
                        <button
                            type="button"
                            ref={menuButton}
                            aria-expanded={menuOpen}
                            aria-controls={menuOpen ? menuId : undefined}
                            onClick={() => setMenuOpen((open) => !open)}
                            className={secondaryButton}
                        >
                            <Icon name="download" className="fl-text-muted" />
                            {__('Download', 'free-library')}
                            <Icon name="arrow-down-alt2" className="text-sm fl-text-muted" />
                        </button>
                        {menuOpen && (
                            <ul
                                id={menuId}
                                className="absolute left-0 top-full z-20 mt-1 min-w-[12rem] list-none rounded-lg border fl-border-border fl-bg-elevated p-1.5 shadow-lg"
                            >
                                {tileDownloads.map((file) => (
                                    <li key={file.id}>
                                        <a
                                            href={file.url}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            aria-label={joinDownloadLabel(
                                                getItemDownloadActionLabel(file),
                                                file.variant,
                                            )}
                                            onClick={() => setMenuOpen(false)}
                                            className="flex min-h-[44px] items-center rounded-md px-3 text-sm font-bold fl-text-text hover:fl-bg-sunken"
                                        >
                                            {file.format}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                )}
                {media.watchable && (
                    <a href="#watch-section" className={secondaryButton}>
                        <Icon name="video-alt3" className="fl-text-muted" />
                        {__('Watch Video', 'free-library')}
                    </a>
                )}
            </div>
            {media.unavailable && (
                <p role="status" className="mb-0 mt-2 text-xs fl-text-muted">
                    {__('Some file actions are unavailable.', 'free-library')}
                </p>
            )}
        </section>
    );
};

export default ItemReadPanel;
