import { readItemActionFiles, type ActionReadingCopy } from './item-view/itemActionFiles';
import { catalogueReturnPath } from '../utils/catalogueNavigation';
import { isItemPath, itemPath } from '../utils/itemPath';
import { __, sprintf } from '@wordpress/i18n';
import { useState, useEffect, useRef, useCallback, useId, useMemo } from '@wordpress/element';
import { Headphones } from 'lucide-react';
import { Link, useNavigate, useLocation } from 'react-router-dom';
import useAuth from '../hooks/useAuth';
import ShareModal from './modals/ShareModal';
import WhoSeesDialog from './sharing/WhoSeesDialog';
import type { WorkAudience } from './sharing/audience';
import { highlightsAreOn } from '../utils/highlightRecords';
import { useSettings } from '../contexts/SettingsContext';
import { useNotifications } from '../contexts/NotificationsContext';
import { canReadLibraryItemContent, getLibraryUrl, getLoginUrl } from '../utils/libraryAccess';
import Icon from './Icon';
import ActionPopover from './ActionPopover';
import MyRating from './MyRating';
import { getRecommendationDestination } from '../utils/recommendations';
import useShareToken, { withShareTokenFragment } from '../hooks/useShareToken';
import ReaderFormatChooser from './reader/ReaderFormatChooser';
import HighlightButton from './highlights/HighlightButton';
import { useItemHighlightState } from './highlights/useItemHighlightState';
import { useBookmarkState } from '../hooks/useBookmarkState';
import { useCatalogueItemDeletion } from '../hooks/useCatalogueItemDeletion';
import { useCopyFeedback } from '../hooks/useCopyFeedback';
import { readItemManagement } from './item-view/itemManagement';
import { selectRecording } from './item-view/itemReadPanel';
import {
    readItemActionPresentation,
    readItemActionState,
    type ItemActionPresentation,
    type ItemActionState,
} from './item-view/itemActionPresentation';

interface ActionButtonsProps {
    item: unknown;
    className?: string;
    onEmbed?: (() => void) | undefined;
    /** Shows where the details came from, on the item's own page. */
    onDetails?: (() => void) | undefined;
    onDelete?: (() => void) | undefined;
    /** Called when who sees the item was changed here. */
    onAudience?: ((now: WorkAudience) => void) | undefined;
    compact?: boolean;
    primaryOnly?: boolean;
    secondaryOnly?: boolean;
    managementOnly?: boolean;
    layout?: 'row' | 'col';
    isEmbedded?: boolean;
    showDownloads?: boolean;
    hideHighlightAction?: boolean;
}

const CurrentItemCardActions = ({
    item,
    data,
    cardState,
    className = '',
    onEmbed,
    onDetails,
    onDelete,
    onAudience,
    compact = false,
    primaryOnly = false,
    secondaryOnly = false,
    managementOnly = false,
    layout = 'col',
    isEmbedded = false,
    showDownloads = true,
    hideHighlightAction = false,
}: ActionButtonsProps & { data: ItemActionPresentation; cardState: ItemActionState }) => {
    const globalSettings = useSettings();
    const management = readItemManagement(item);
    const [sharingVisibility, setSharingVisibility] = useState<string>(cardState.visibility);
    useEffect(() => setSharingVisibility(cardState.visibility), [data.id, cardState.visibility]);
    const [menuOpen, setMenuOpen] = useState(false);
    const [isShareModalOpen, setIsShareModalOpen] = useState(false);
    const [asksWhoSees, setAsksWhoSees] = useState(false);
    const [readerChoiceOwner, setReaderChoiceOwner] = useState<object | null>(null);
    const menuButtonRef = useRef<HTMLButtonElement>(null);
    const menuId = useId();
    const closeMenu = useCallback(() => setMenuOpen(false), []);

    const { isLoggedIn, userId: currentUserId } = useAuth();
    const navigate = useNavigate();
    const location = useLocation();
    const catalogueReturn = catalogueReturnPath(
        /^\/(?:recommendations\/?)?$/.test(location.pathname)
            ? `${location.pathname}${location.search}`
            : location.state?.catalogueReturn,
    );
    const settings = globalSettings;
    const media = useMemo(
        () => readItemActionFiles(item, Boolean(settings.features?.variant_player)),
        [item, settings.features?.variant_player],
    );
    const isRecommendation = media.isRecommendation;
    const files = media.downloads;
    const shareToken = useShareToken();
    const { notify, confirm } = useNotifications();
    const {
        isBookmarked,
        isPending: isBookmarkPending,
        change: changeBookmark,
    } = useBookmarkState({
        itemId: data.id,
        initialIsBookmarked: cardState.bookmarked,
        userId: currentUserId,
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

    const canEdit = management.edit;
    const canDelete = management.delete;
    const {
        phase: deletionPhase,
        remove: deleteItem,
        disabled: deletionDisabled,
    } = useCatalogueItemDeletion({
        itemId: data.id,
        title: data.title,
        userId: currentUserId,
        isLoggedIn,
        restNonce: settings.rest_nonce,
        allowed: canDelete,
        confirm: () =>
            confirm({
                title: __('Delete item?', 'free-library'),
                message: __('Are you sure you want to delete this item?', 'free-library'),
                confirmLabel: __('Delete', 'free-library'),
                cancelLabel: __('Cancel', 'free-library'),
                destructive: true,
            }),
        onDeleted: () => {
            if (onDelete) onDelete();
            else navigate('/', { replace: true });
        },
        onFailure: (failure) =>
            notify(
                failure === 'followup'
                    ? __(
                          'The item was deleted, but follow-up work could not be verified.',
                          'free-library',
                      )
                    : failure === 'view'
                      ? __(
                            'The item was deleted, but the view could not be refreshed. Refresh this page before continuing.',
                            'free-library',
                        )
                      : failure === 'confirmation'
                        ? __(
                              'Could not open deletion confirmation. Please try again.',
                              'free-library',
                          )
                        : __(
                              'Could not verify deletion. Refresh this page before trying again.',
                              'free-library',
                          ),
                'error',
            ),
    });
    const isDeleting = deletionPhase === 'confirming' || deletionPhase === 'deleting';
    const deletionLabel =
        deletionPhase === 'unverified'
            ? __('Refresh to check deletion', 'free-library')
            : deletionPhase === 'deleted'
              ? __('Deleted', 'free-library')
              : isDeleting
                ? __('Deleting...', 'free-library')
                : __('Delete', 'free-library');
    const canShare = management.share;
    // The card stays mounted while the menu is not, so it owns the highlight
    // state: a change made anywhere (the homepage strip) reaches the menu too.
    const highlighted = useItemHighlightState(data.id, cardState.highlighted);
    const highlightItem = {
        id: data.id,
        title: data.title,
        is_highlighted: highlighted,
        capabilities: { highlight: management.highlight },
    };
    const mayAskWhoSees = settings.own_works === true && canEdit && !isRecommendation;
    // Of a private work the question says all that sharing does, and leads on to its links.
    const asksInstead = mayAskWhoSees && sharingVisibility === 'private';
    const whoSees = asksWhoSees && (
        <WhoSeesDialog
            itemId={data.id}
            title={data.title}
            onClose={() => setAsksWhoSees(false)}
            onChanged={(now) => {
                setSharingVisibility(now.kept ? 'private' : 'public');
                onAudience?.(now);
            }}
            {...(canShare && data.slug
                ? {
                      onLinks: () => {
                          setAsksWhoSees(false);
                          setIsShareModalOpen(true);
                      },
                  }
                : {})}
            returnFocus={menuButtonRef}
        />
    );
    const showHighlight =
        !hideHighlightAction &&
        !isEmbedded &&
        globalSettings.is_editor_or_admin === true &&
        highlightsAreOn(globalSettings.highlight_settings) &&
        management.highlight;
    const managementNotice = management.unavailable ? (
        <p role="status" className="mt-2 text-xs fl-text-muted">
            {__(
                'Some management actions are unavailable. Reload the library to check them.',
                'free-library',
            )}
        </p>
    ) : null;
    const mediaNotice =
        media.unavailable && canReadLibraryItemContent(item) ? (
            <p role="status" className="mt-2 text-xs fl-text-muted">
                {__('Some file actions are unavailable.', 'free-library')}
            </p>
        ) : null;
    const readableFiles = media.readable;
    const readableFile = readableFiles[0];
    const hasMultipleReadableFiles = readableFiles.length > 1;
    const canAccessFiles = canReadLibraryItemContent(item);
    const readerScope = useMemo(
        () => ({
            media,
            shareToken,
            isLoggedIn,
            currentUserId,
            nonce: settings.rest_nonce,
            endpoint: settings.rest_url,
        }),
        [media, shareToken, isLoggedIn, currentUserId, settings.rest_nonce, settings.rest_url],
    );
    const isReaderChooserOpen =
        readerChoiceOwner === readerScope && canAccessFiles && readableFiles.length > 1;
    const openReaderChoice = () => setReaderChoiceOwner(readerScope);
    const closeReaderChoice = () =>
        setReaderChoiceOwner((previous) => (previous === readerScope ? null : previous));

    const recommendation = canAccessFiles ? getRecommendationDestination(item) : null;
    const contentSummary = data.summary;
    const hasReadableItem = Boolean(readableFile && showDownloads && !isRecommendation);
    const canReadItem = hasReadableItem && canAccessFiles;
    const requiresReadLogin = Boolean(
        !isRecommendation &&
        showDownloads &&
        !isLoggedIn &&
        !canAccessFiles &&
        (readableFile || contentSummary?.readable),
    );
    const requiresFileLogin = Boolean(
        !isRecommendation &&
        showDownloads &&
        !isLoggedIn &&
        !canAccessFiles &&
        (files.length > 0 || contentSummary?.downloadable),
    );
    const recording = selectRecording(media.listenable, data.language);
    const listenPath =
        recording && showDownloads && !isRecommendation && canAccessFiles
            ? withShareTokenFragment(`/listen/${recording.id}`, shareToken)
            : '';
    const hasWatchItem = !isRecommendation && media.watchable;
    const canWatchItem = hasWatchItem && canAccessFiles;
    const requiresWatchLogin = Boolean(
        !isRecommendation &&
        !isLoggedIn &&
        !canAccessFiles &&
        (hasWatchItem || contentSummary?.watchable),
    );
    const hasCanonicalBase =
        typeof settings.library_page_url === 'string' && settings.library_page_url.trim() !== '';
    const getLibraryAbsolutePath = (path: string) => getLibraryUrl(settings, path);
    const getReaderPath = (file: ActionReadingCopy) => {
        return withShareTokenFragment(`/reader/${file.id}`, shareToken);
    };
    const getReaderHref = (file: ActionReadingCopy) => getLibraryAbsolutePath(getReaderPath(file));
    const detailPath = itemPath(data.slug);
    const watchPath =
        detailPath || data.permalink
            ? `${detailPath || data.permalink.split('#')[0]}#watch-section`
            : '';
    const watchHref =
        hasCanonicalBase && data.permalink
            ? `${data.permalink.split('#')[0]}#watch-section`
            : getLibraryAbsolutePath(watchPath);
    const downloadPath =
        detailPath || data.permalink
            ? `${detailPath || data.permalink.split('#')[0]}#download-section`
            : '';
    const downloadHref =
        hasCanonicalBase && data.permalink
            ? `${data.permalink.split('#')[0]}#download-section`
            : getLibraryAbsolutePath(downloadPath);
    const readerHref = readableFile ? getLibraryUrl(settings, getReaderPath(readableFile)) : '';
    const itemHref = data.permalink || (detailPath ? getLibraryAbsolutePath(detailPath) : '');
    const loginToReadUrl = getLoginUrl(settings.login_url, readerHref || itemHref);
    const loginToWatchUrl = watchHref ? getLoginUrl(settings.login_url, watchHref) : '';
    const loginToDownloadUrl = downloadHref ? getLoginUrl(settings.login_url, downloadHref) : '';
    const canCopyLink = hasCanonicalBase && data.permalink !== '';
    const copyUrl = data.permalink;
    const copyScope = useMemo(() => ({ id: data.id, url: copyUrl }), [data.id, copyUrl]);
    const copyOwner = useMemo(() => ({ isCurrent: () => canCopyLink }), [canCopyLink]);
    const clipboard = useCopyFeedback(copyOwner, copyScope, (copied) => {
        if (!copied) notify(__('Could not copy to the clipboard.', 'free-library'), 'error');
    });
    const copyState = clipboard.copiedKey === 'link' ? 'copied' : 'idle';

    const handleCopyLink = (e: React.MouseEvent) => {
        e.preventDefault();
        setMenuOpen(false);
        if (!canCopyLink) return;
        void clipboard.copy(copyUrl, 'link');
    };

    const handleBookmarkChange = (e: React.MouseEvent) => {
        e.preventDefault();
        setMenuOpen(false);
        void changeBookmark();
    };

    const handleDelete = (e: React.MouseEvent) => {
        e.preventDefault();
        setMenuOpen(false);
        void deleteItem();
    };

    const renderRoutedAction = ({
        to,
        href,
        className: actionClassName,
        children,
        onClick,
    }: {
        to: string;
        href: string;
        className: string;
        children: React.ReactNode;
        onClick?: (event: React.MouseEvent) => void;
    }) => {
        if (isEmbedded) {
            if (!href) return null;
            return (
                <a href={href} target="_top" className={actionClassName} onClick={onClick}>
                    {children}
                </a>
            );
        }

        if (!to) return null;
        return (
            <Link state={{ catalogueReturn }} to={to} className={actionClassName} onClick={onClick}>
                {children}
            </Link>
        );
    };

    if (managementOnly && !canEdit && !canDelete && !canShare && !showHighlight)
        return managementNotice;

    // === COMPACT KEBAB MENU ===
    if (compact) {
        return (
            <div className="relative">
                <button
                    type="button"
                    ref={menuButtonRef}
                    aria-label={sprintf(
                        /* translators: %s: resource title. */
                        __('Actions for %s', 'free-library'),
                        data.title || __('item', 'free-library'),
                    )}
                    aria-expanded={menuOpen}
                    aria-haspopup="dialog"
                    aria-controls={menuOpen ? menuId : undefined}
                    onClick={(e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        setMenuOpen(!menuOpen);
                    }}
                    className="p-2 fl-text-muted hover:fl-text-text hover:fl-bg-sunken rounded-md transition-colors"
                >
                    <Icon name="kebab" className="text-lg" />
                </button>

                {menuOpen && (
                    <ActionPopover
                        id={menuId}
                        label={__('Item actions', 'free-library')}
                        anchor={menuButtonRef}
                        onClose={closeMenu}
                    >
                        {!secondaryOnly && (
                            <>
                                {recommendation && (
                                    <a
                                        href={recommendation.url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            setMenuOpen(false);
                                        }}
                                        className="w-full text-start px-4 py-2 hover:fl-bg-sunken fl-text-text flex items-center justify-start"
                                    >
                                        <Icon
                                            name="external"
                                            className="me-2 text-sm fl-text-muted"
                                        />
                                        {recommendation.isCourse
                                            ? __('Continue to provider', 'free-library')
                                            : __('View Resource', 'free-library')}
                                    </a>
                                )}
                                {canReadItem &&
                                    readableFile &&
                                    (hasMultipleReadableFiles ? (
                                        <button
                                            type="button"
                                            className="w-full text-start px-4 py-2 hover:fl-bg-sunken fl-text-link flex items-center justify-start"
                                            onClick={(e) => {
                                                e.preventDefault();
                                                e.stopPropagation();
                                                setMenuOpen(false);
                                                openReaderChoice();
                                            }}
                                        >
                                            <Icon name="book-alt" className="me-2 text-sm" />
                                            {__('Read', 'free-library')}
                                        </button>
                                    ) : (
                                        renderRoutedAction({
                                            to: getReaderPath(readableFile),
                                            href: getReaderHref(readableFile),
                                            className:
                                                'w-full text-start px-4 py-2 hover:fl-bg-sunken fl-text-link flex items-center justify-start',
                                            onClick: (e) => {
                                                e.stopPropagation();
                                                setMenuOpen(false);
                                            },
                                            children: (
                                                <>
                                                    <Icon
                                                        name="book-alt"
                                                        className="me-2 text-sm"
                                                    />
                                                    {__('Read', 'free-library')}
                                                </>
                                            ),
                                        })
                                    ))}
                                {listenPath &&
                                    renderRoutedAction({
                                        to: listenPath,
                                        href: getLibraryAbsolutePath(listenPath),
                                        className:
                                            'w-full text-start px-4 py-2 hover:fl-bg-sunken fl-text-link flex items-center justify-start',
                                        onClick: (e) => {
                                            e.stopPropagation();
                                            setMenuOpen(false);
                                        },
                                        children: (
                                            <>
                                                <Icon name={Headphones} className="me-2 text-sm" />
                                                {__('Listen', 'free-library')}
                                            </>
                                        ),
                                    })}
                                {requiresReadLogin && loginToReadUrl && (
                                    <a
                                        href={loginToReadUrl}
                                        target={isEmbedded ? '_top' : undefined}
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            setMenuOpen(false);
                                        }}
                                        className="w-full text-start px-4 py-2 hover:fl-bg-selection fl-text-link flex items-center justify-start"
                                    >
                                        <Icon name="lock" className="me-2 text-sm" />
                                        {__('Log in to Read', 'free-library')}
                                    </a>
                                )}
                                {canWatchItem &&
                                    renderRoutedAction({
                                        to: watchPath,
                                        href: watchHref,
                                        className:
                                            'w-full text-start px-4 py-2 hover:fl-bg-sunken fl-text-text flex items-center justify-start',
                                        onClick: (e) => {
                                            e.stopPropagation();
                                            setMenuOpen(false);
                                        },
                                        children: (
                                            <>
                                                <Icon
                                                    name="video-alt3"
                                                    className="me-2 text-sm fl-text-muted"
                                                />
                                                {__('Watch Video', 'free-library')}
                                            </>
                                        ),
                                    })}
                                {requiresWatchLogin && loginToWatchUrl && (
                                    <a
                                        href={loginToWatchUrl}
                                        target={isEmbedded ? '_top' : undefined}
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            setMenuOpen(false);
                                        }}
                                        className="w-full text-start px-4 py-2 hover:fl-bg-sunken fl-text-text flex items-center justify-start"
                                    >
                                        <Icon name="lock" className="me-2 text-sm fl-text-muted" />
                                        {__('Log in to Watch', 'free-library')}
                                    </a>
                                )}
                                {requiresFileLogin && loginToDownloadUrl && (
                                    <a
                                        href={loginToDownloadUrl}
                                        target={isEmbedded ? '_top' : undefined}
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            setMenuOpen(false);
                                        }}
                                        className="w-full text-start px-4 py-2 hover:fl-bg-sunken fl-text-text flex items-center justify-start"
                                    >
                                        <Icon name="lock" className="me-2 text-sm fl-text-muted" />
                                        {__('Log in to Download', 'free-library')}
                                    </a>
                                )}
                                {!isRecommendation &&
                                    showDownloads &&
                                    files.length > 0 &&
                                    canAccessFiles &&
                                    renderRoutedAction({
                                        to: downloadPath,
                                        href: downloadHref,
                                        className:
                                            'w-full text-start px-4 py-2 hover:fl-bg-sunken fl-text-text flex items-center justify-start',
                                        onClick: (e) => {
                                            e.stopPropagation();
                                            setMenuOpen(false);
                                        },
                                        children: (
                                            <>
                                                <Icon
                                                    name="download"
                                                    className="me-2 text-sm fl-text-muted"
                                                />
                                                {__('Downloads', 'free-library')}
                                            </>
                                        ),
                                    })}
                                {(canReadItem ||
                                    listenPath ||
                                    canWatchItem ||
                                    (!isRecommendation &&
                                        showDownloads &&
                                        files.length > 0 &&
                                        canAccessFiles) ||
                                    (requiresReadLogin && loginToReadUrl) ||
                                    (requiresWatchLogin && loginToWatchUrl) ||
                                    (requiresFileLogin && loginToDownloadUrl)) && (
                                    <div className="border-t fl-border-border my-1"></div>
                                )}
                            </>
                        )}
                        {!managementOnly && isLoggedIn && (
                            <button
                                onClick={(e) => {
                                    e.stopPropagation();
                                    handleBookmarkChange(e);
                                }}
                                disabled={isBookmarkPending}
                                aria-busy={isBookmarkPending}
                                className="w-full text-start px-4 py-2 hover:fl-bg-sunken fl-text-text flex items-center justify-start"
                            >
                                <Icon
                                    name={
                                        isBookmarked === null
                                            ? 'update'
                                            : isBookmarked
                                              ? 'book-check'
                                              : 'book-plus'
                                    }
                                    className={`me-2 text-sm ${isBookmarked ? 'fl-text-link' : 'fl-text-muted'}`}
                                />
                                {isBookmarked === null
                                    ? __('Check saved status', 'free-library')
                                    : isBookmarked
                                      ? __('Remove from My Books', 'free-library')
                                      : __('Save to My Books', 'free-library')}
                            </button>
                        )}
                        {!managementOnly && isLoggedIn && (
                            <MyRating itemId={data.id} className="px-4 py-2" />
                        )}
                        {!managementOnly && canCopyLink && (
                            <button
                                type="button"
                                disabled={clipboard.pending}
                                onClick={(e) => {
                                    e.stopPropagation();
                                    handleCopyLink(e);
                                }}
                                className="w-full text-start px-4 py-2 hover:fl-bg-sunken fl-text-text flex items-center justify-start"
                            >
                                <Icon
                                    name={copyState === 'copied' ? 'yes' : 'admin-links'}
                                    className={`me-2 text-sm ${copyState === 'copied' ? 'fl-text-success' : 'fl-text-muted'}`}
                                />
                                {copyState === 'copied'
                                    ? __('Copied!', 'free-library')
                                    : __('Copy Link', 'free-library')}
                            </button>
                        )}

                        {!managementOnly && data.slug && !asksInstead && (
                            <button
                                onClick={(e) => {
                                    e.stopPropagation();
                                    setMenuOpen(false);
                                    setIsShareModalOpen(true);
                                }}
                                className="w-full text-start px-4 py-2 hover:fl-bg-sunken fl-text-text flex items-center justify-start"
                            >
                                <Icon name="share" className="me-2 text-sm fl-text-muted" />
                                {__('Share', 'free-library')}
                            </button>
                        )}
                        {onEmbed && (!managementOnly || canShare) && (
                            <button
                                onClick={(e) => {
                                    e.preventDefault();
                                    e.stopPropagation();
                                    setMenuOpen(false);
                                    onEmbed();
                                }}
                                className="w-full text-start px-4 py-2 hover:fl-bg-sunken fl-text-text flex items-center justify-start"
                            >
                                <Icon name="editor-code" className="me-2 text-sm fl-text-muted" />
                                {__('Embed', 'free-library')}
                            </button>
                        )}

                        {showHighlight && (
                            <HighlightButton
                                item={highlightItem}
                                variant="menu"
                                onAction={() => setMenuOpen(false)}
                            />
                        )}
                        {(canEdit || canDelete) && (
                            <>
                                <div className="border-t fl-border-border my-1"></div>
                                {canEdit &&
                                    renderRoutedAction({
                                        to: `/edit-item/${data.id}`,
                                        href: getLibraryAbsolutePath(`/edit-item/${data.id}`),
                                        className:
                                            'w-full text-start px-4 py-2 hover:fl-bg-sunken fl-text-link flex items-center justify-start',
                                        onClick: (e) => e.stopPropagation(),
                                        children: (
                                            <>
                                                <Icon name="edit" className="me-2 text-sm" />
                                                {__('Edit Item', 'free-library')}
                                            </>
                                        ),
                                    })}
                                {mayAskWhoSees && (
                                    <button
                                        type="button"
                                        onClick={(event) => {
                                            event.stopPropagation();
                                            setMenuOpen(false);
                                            setAsksWhoSees(true);
                                        }}
                                        className="w-full text-start px-4 py-2 hover:fl-bg-sunken fl-text-link flex items-center justify-start"
                                    >
                                        <Icon name="groups" className="me-2 text-sm" />
                                        {__('Who sees it?', 'free-library')}
                                    </button>
                                )}
                                {canEdit &&
                                    onDetails &&
                                    (settings.is_editor_or_admin || !isRecommendation) && (
                                        <button
                                            type="button"
                                            onClick={(event) => {
                                                event.stopPropagation();
                                                setMenuOpen(false);
                                                // The dialog gives the focus back to where it was.
                                                menuButtonRef.current?.focus();
                                                onDetails();
                                            }}
                                            className="w-full text-start px-4 py-2 hover:fl-bg-sunken fl-text-link flex items-center justify-start"
                                        >
                                            <Icon name="search" className="me-2 text-sm" />
                                            {__('Details and cover', 'free-library')}
                                        </button>
                                    )}
                                {canEdit &&
                                    settings.is_editor_or_admin &&
                                    renderRoutedAction({
                                        to: `/manage?tab=doctor&item=${data.id}`,
                                        href: getLibraryAbsolutePath(
                                            `/manage?tab=doctor&item=${data.id}`,
                                        ),
                                        className:
                                            'w-full text-start px-4 py-2 hover:fl-bg-sunken fl-text-link flex items-center justify-start',
                                        onClick: (e) => e.stopPropagation(),
                                        children: (
                                            <>
                                                <Icon name="stethoscope" className="me-2 text-sm" />
                                                {__('Look for what is missing', 'free-library')}
                                            </>
                                        ),
                                    })}
                                {canDelete && (
                                    <button
                                        disabled={deletionDisabled}
                                        aria-disabled={
                                            deletionDisabled || deletionPhase === 'confirming'
                                        }
                                        aria-busy={isDeleting}
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            handleDelete(e);
                                        }}
                                        className="w-full text-start px-4 py-2 hover:fl-bg-danger-surface fl-text-danger flex items-center justify-start disabled:cursor-not-allowed disabled:opacity-60"
                                    >
                                        <Icon
                                            name={isDeleting ? 'update' : 'trash'}
                                            className={`me-2 text-sm ${isDeleting ? 'animate-spin' : ''}`}
                                        />{' '}
                                        {deletionLabel}
                                    </button>
                                )}
                            </>
                        )}
                    </ActionPopover>
                )}
                {whoSees}
                {isShareModalOpen && (
                    <ShareModal
                        isOpen={true}
                        onClose={() => setIsShareModalOpen(false)}
                        entityId={data.id}
                        entityType="item"
                        entityTitle={data.title}
                        entitySlug={data.slug}
                        visibility={sharingVisibility}
                        onVisibilityChange={setSharingVisibility}
                        canManageAccess={canShare}
                        canChangeVisibility={canEdit}
                        existingToken={isItemPath(location.pathname, data.slug) ? shareToken : ''}
                        returnFocus={menuButtonRef}
                    />
                )}
                {managementNotice}
                {mediaNotice}
                <ReaderFormatChooser
                    isOpen={isReaderChooserOpen}
                    onClose={closeReaderChoice}
                    files={readableFiles}
                    itemTitle={data.title}
                    getReaderPath={getReaderPath}
                    getReaderHref={getReaderHref}
                    isEmbedded={isEmbedded}
                />
            </div>
        );
    }

    // === STANDARD FULL VIEW BUTTONS ===
    const isCol = layout === 'col';
    const mainBtnClasses =
        'inline-flex flex-1 justify-center items-center px-3 py-2 rounded-lg text-sm font-medium transition-colors';

    return (
        <div
            className={`flex ${isCol ? 'flex-col gap-3' : 'flex-col sm:flex-row items-stretch sm:items-center gap-3 w-full'} ${className}`}
        >
            <div className="fl-item-main-actions">
                {recommendation && (
                    <a
                        href={recommendation.url}
                        target="_blank"
                        rel="noopener noreferrer"
                        className={`${mainBtnClasses} fl-bg-action fl-text-on-action hover:fl-bg-action-hover`}
                    >
                        <Icon name="external" className="me-2" />{' '}
                        {recommendation.isCourse
                            ? __('Continue to provider', 'free-library')
                            : __('View Resource', 'free-library')}
                    </a>
                )}

                {canReadItem &&
                    readableFile &&
                    (hasMultipleReadableFiles ? (
                        <button
                            type="button"
                            className={`${mainBtnClasses} fl-bg-surface fl-text-text border fl-border-border hover:fl-bg-sunken`}
                            onClick={() => openReaderChoice()}
                        >
                            <Icon name="book-alt" className="me-2" /> {__('Read', 'free-library')}
                        </button>
                    ) : (
                        renderRoutedAction({
                            to: getReaderPath(readableFile),
                            href: getReaderHref(readableFile),
                            className: `${mainBtnClasses} fl-bg-surface fl-text-text border fl-border-border hover:fl-bg-sunken`,
                            children: (
                                <>
                                    <Icon name="book-alt" className="me-2" />{' '}
                                    {__('Read', 'free-library')}
                                </>
                            ),
                        })
                    ))}

                {listenPath &&
                    renderRoutedAction({
                        to: listenPath,
                        href: getLibraryAbsolutePath(listenPath),
                        className: `${mainBtnClasses} fl-bg-surface fl-text-text border fl-border-border hover:fl-bg-sunken`,
                        children: (
                            <>
                                <Icon name={Headphones} className="me-2" />{' '}
                                {__('Listen', 'free-library')}
                            </>
                        ),
                    })}

                {requiresReadLogin && loginToReadUrl && (
                    <a
                        href={loginToReadUrl}
                        target={isEmbedded ? '_top' : undefined}
                        className={`${mainBtnClasses} fl-bg-selection fl-text-link border fl-border-border hover:fl-bg-selection`}
                    >
                        <Icon name="lock" className="me-2" /> {__('Log in to Read', 'free-library')}
                    </a>
                )}

                {canWatchItem &&
                    renderRoutedAction({
                        to: watchPath,
                        href: watchHref,
                        className: `${mainBtnClasses} fl-bg-action fl-text-on-action hover:fl-bg-action-hover`,
                        children: (
                            <>
                                <Icon name="video-alt3" className="me-2" />{' '}
                                {__('Watch Video', 'free-library')}
                            </>
                        ),
                    })}

                {requiresWatchLogin && loginToWatchUrl && (
                    <a
                        href={loginToWatchUrl}
                        target={isEmbedded ? '_top' : undefined}
                        className={`${mainBtnClasses} fl-bg-action fl-text-on-action hover:fl-bg-action-hover`}
                    >
                        <Icon name="lock" className="me-2" />{' '}
                        {__('Log in to Watch', 'free-library')}
                    </a>
                )}

                {!isRecommendation &&
                    showDownloads &&
                    files.length > 0 &&
                    canAccessFiles &&
                    renderRoutedAction({
                        to: downloadPath,
                        href: downloadHref,
                        className: `${mainBtnClasses} fl-bg-surface fl-text-text border fl-border-border hover:fl-border-control-border hover:fl-bg-sunken`,
                        children: (
                            <>
                                <Icon name="download" className="me-2" />{' '}
                                {__('Downloads', 'free-library')}
                            </>
                        ),
                    })}

                {requiresFileLogin && loginToDownloadUrl && (
                    <a
                        href={loginToDownloadUrl}
                        target={isEmbedded ? '_top' : undefined}
                        className={`${mainBtnClasses} fl-bg-surface fl-text-text border fl-border-border hover:fl-border-control-border hover:fl-bg-sunken`}
                    >
                        <Icon name="lock" className="me-2" />{' '}
                        {__('Log in to Download', 'free-library')}
                    </a>
                )}
            </div>

            {/* Utility Actions (Bookmark, Link, Edit, Delete) */}
            {!primaryOnly && (
                <div
                    className={`flex flex-wrap items-center gap-2 ${isCol ? 'justify-start w-full' : 'sm:ms-auto justify-start sm:justify-end border-t sm:border-t-0 fl-border-border pt-3 sm:pt-0'}`}
                >
                    {isLoggedIn && (
                        <button
                            onClick={handleBookmarkChange}
                            disabled={isBookmarkPending}
                            aria-busy={isBookmarkPending}
                            className={`flex items-center justify-center p-2 rounded-md border transition-all ${isBookmarked ? 'fl-bg-selection fl-text-link fl-border-border' : 'fl-bg-surface fl-text-muted fl-border-border hover:fl-bg-sunken'}`}
                            title={
                                isBookmarked === null
                                    ? __('Check saved status', 'free-library')
                                    : isBookmarked
                                      ? __('Remove from My Books', 'free-library')
                                      : __('Save to My Books', 'free-library')
                            }
                        >
                            <Icon
                                name={
                                    isBookmarked === null
                                        ? 'update'
                                        : isBookmarked
                                          ? 'book-check'
                                          : 'book-plus'
                                }
                            />
                        </button>
                    )}

                    {canCopyLink && (
                        <button
                            type="button"
                            disabled={clipboard.pending}
                            onClick={handleCopyLink}
                            className={`flex items-center justify-center p-2 rounded-md border transition-all ${copyState === 'copied' ? 'fl-bg-success-surface fl-text-success fl-border-border' : 'fl-bg-surface fl-text-muted fl-border-border hover:fl-bg-sunken'}`}
                            title={__('Copy Link', 'free-library')}
                        >
                            <Icon name={copyState === 'copied' ? 'yes' : 'admin-links'} />
                        </button>
                    )}

                    {data.slug && (
                        <button
                            onClick={(e) => {
                                e.preventDefault();
                                setIsShareModalOpen(true);
                            }}
                            className="flex items-center justify-center p-2 fl-bg-surface border fl-border-border rounded-md fl-text-muted hover:fl-text-link hover:fl-border-control-border transition-all"
                            title={__('Share', 'free-library')}
                        >
                            <Icon name="share" />
                        </button>
                    )}

                    {onEmbed && (
                        <button
                            onClick={(e) => {
                                e.preventDefault();
                                onEmbed();
                            }}
                            className="flex items-center justify-center p-2 fl-bg-surface border fl-border-border rounded-md fl-text-muted hover:fl-text-link hover:fl-border-control-border transition-all"
                            title={__('Embed', 'free-library')}
                        >
                            <Icon name="editor-code" />
                        </button>
                    )}

                    {showHighlight && <HighlightButton item={highlightItem} />}
                    {(canEdit || canDelete) && (
                        <>
                            {canEdit && (
                                <Link
                                    to={`/edit-item/${data.id}`}
                                    className="flex items-center justify-center p-2 fl-bg-surface border fl-border-border rounded-md fl-text-muted hover:fl-text-link hover:fl-border-control-border transition-all"
                                    title={__('Edit', 'free-library')}
                                >
                                    <Icon name="edit" />
                                </Link>
                            )}
                            {canDelete && (
                                <button
                                    disabled={deletionDisabled}
                                    aria-disabled={
                                        deletionDisabled || deletionPhase === 'confirming'
                                    }
                                    aria-busy={isDeleting}
                                    onClick={handleDelete}
                                    className="flex items-center justify-center p-2 fl-bg-surface border fl-border-border rounded-md fl-text-danger hover:fl-text-danger hover:fl-border-danger hover:fl-bg-danger-surface transition-all disabled:cursor-not-allowed disabled:opacity-60"
                                    title={deletionLabel}
                                >
                                    <Icon
                                        name={isDeleting ? 'update' : 'trash'}
                                        className={isDeleting ? 'animate-spin' : ''}
                                    />
                                </button>
                            )}
                        </>
                    )}
                </div>
            )}

            {whoSees}
            {isShareModalOpen && (
                <ShareModal
                    isOpen={true}
                    onClose={() => setIsShareModalOpen(false)}
                    entityId={data.id}
                    entityType="item"
                    entityTitle={data.title}
                    entitySlug={data.slug}
                    visibility={sharingVisibility}
                    onVisibilityChange={setSharingVisibility}
                    canManageAccess={canShare}
                    canChangeVisibility={canEdit}
                    existingToken={isItemPath(location.pathname, data.slug) ? shareToken : ''}
                />
            )}
            {managementNotice}
            {mediaNotice}
            <ReaderFormatChooser
                isOpen={isReaderChooserOpen}
                onClose={closeReaderChoice}
                files={readableFiles}
                itemTitle={data.title}
                getReaderPath={getReaderPath}
                getReaderHref={getReaderHref}
                isEmbedded={isEmbedded}
            />
        </div>
    );
};

const ItemCardActions = (props: ActionButtonsProps) => {
    const model = useMemo(() => {
        try {
            return {
                data: readItemActionPresentation(props.item),
                cardState: readItemActionState(props.item),
            };
        } catch {
            return null;
        }
    }, [props.item]);
    if (!model)
        return (
            <p role="status" className="text-xs fl-text-muted">
                {__(
                    'Some item actions are unavailable. Reload the library to check them.',
                    'free-library',
                )}
            </p>
        );
    return <CurrentItemCardActions key={model.data.id} {...props} {...model} />;
};

export default ItemCardActions;
