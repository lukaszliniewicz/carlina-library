import { readItemActionFiles, type ActionReadingCopy } from './itemActionFiles';
import { selectRecording } from './itemReadPanel';
import ItemActionDownloads from './ItemActionDownloads';
import { __ } from '@wordpress/i18n';
import { useState, useMemo } from '@wordpress/element';
import { Link } from 'react-router-dom';
import useAuth from '../../hooks/useAuth';
import { useSettings } from '../../contexts/SettingsContext';
import { canReadLibraryItemContent, getLibraryUrl, getLoginUrl } from '../../utils/libraryAccess';

import { Headphones } from 'lucide-react';
import Icon from '../Icon';
import { getRecommendationDestination } from '../../utils/recommendations';
import useShareToken, { withShareTokenFragment } from '../../hooks/useShareToken';
import ReaderFormatChooser from '../reader/ReaderFormatChooser';
import { useCopyFeedback } from '../../hooks/useCopyFeedback';
import { useNotifications } from '../../contexts/NotificationsContext';
import { readItemActionPresentation, type ItemActionPresentation } from './itemActionPresentation';

interface ActionButtonsProps {
    item: unknown;
}

const CurrentItemSidebarActions = ({
    item,
    data,
}: ActionButtonsProps & { data: ItemActionPresentation }) => {
    const [readerChoiceOwner, setReaderChoiceOwner] = useState<object | null>(null);

    // Basic auth check
    const { isLoggedIn, userId: currentUserId } = useAuth();

    // Logic for downloading/accessing
    const settings = useSettings();
    const media = useMemo(
        () => readItemActionFiles(item, Boolean(settings.features?.variant_player)),
        [item, settings.features?.variant_player],
    );
    const isRecommendation = media.isRecommendation;
    const files = media.downloads;
    const readableFiles = media.readable;
    const readableFile = readableFiles[0];
    const recording = selectRecording(media.listenable, '');
    const hasMultipleReadableFiles = readableFiles.length > 1;
    const contentSummary = data.summary;
    const shareToken = useShareToken();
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
    const hasWatchItem = media.watchable;
    const requiresReadLogin = Boolean(
        !isRecommendation &&
        !isLoggedIn &&
        !canAccessFiles &&
        (readableFile || contentSummary?.readable),
    );
    const requiresWatchLogin = Boolean(
        !isRecommendation &&
        !isLoggedIn &&
        !canAccessFiles &&
        (hasWatchItem || contentSummary?.watchable),
    );
    const requiresDownloadLogin = Boolean(
        !isRecommendation &&
        !isLoggedIn &&
        !canAccessFiles &&
        (files.length > 0 || contentSummary?.downloadable),
    );
    const hasCanonicalBase =
        typeof settings.library_page_url === 'string' && settings.library_page_url.trim() !== '';

    const getReaderPath = (file: ActionReadingCopy) => {
        return withShareTokenFragment(`/reader/${file.id}`, shareToken);
    };
    const getLoginToReadUrl = (file?: ActionReadingCopy) => {
        const returnUrl = file
            ? getLibraryUrl(settings, getReaderPath(file))
            : data.permalink.split('#')[0];
        return returnUrl ? getLoginUrl(settings.login_url, returnUrl) : '';
    };
    const watchUrl =
        hasCanonicalBase && data.permalink ? `${data.permalink.split('#')[0]}#watch-section` : '';
    const loginToWatchUrl = watchUrl ? getLoginUrl(settings.login_url, watchUrl) : '';
    const loginToDownloadUrl = hasCanonicalBase ? getLoginUrl(settings.login_url) : '';
    const canCopyLink = hasCanonicalBase && data.permalink !== '';
    const { notify } = useNotifications();
    const copyScope = useMemo(
        () => ({ id: data.id, url: data.permalink }),
        [data.id, data.permalink],
    );
    const copyOwner = useMemo(() => ({ isCurrent: () => canCopyLink }), [canCopyLink]);
    const clipboard = useCopyFeedback(copyOwner, copyScope, (copied) => {
        if (!copied) notify(__('Could not copy to the clipboard.', 'free-library'), 'error');
    });
    const copyState = clipboard.copiedKey === 'link' ? 'copied' : 'idle';

    const handleCopyLink = (e: React.MouseEvent) => {
        e.preventDefault();
        if (!canCopyLink) return;
        void clipboard.copy(data.permalink, 'link');
    };

    return (
        <div className="flex flex-col gap-3 w-full">
            {/* Recommendation - External Link */}
            {recommendation ? (
                <a
                    href={recommendation.url}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="inline-flex items-center justify-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm fl-text-on-action fl-bg-action hover:fl-bg-action-hover w-full"
                >
                    <Icon name="external" className="mr-2 align-middle" />{' '}
                    {recommendation.isCourse
                        ? __('Continue to provider', 'free-library')
                        : __('View Resource', 'free-library')}
                </a>
            ) : null}

            {(recommendation?.isCourse || recommendation?.isEditorial) && (
                <p className="text-xs leading-relaxed fl-text-muted">
                    <span className="block break-all font-medium">{recommendation.host}</span>
                    {recommendation.isCourse
                        ? __(
                              'This course is hosted externally. The provider’s registration and pricing rules apply.',
                              'free-library',
                          )
                        : __(
                              'This resource is hosted externally. The provider’s terms apply.',
                              'free-library',
                          )}
                </p>
            )}

            {/* Watch Link - Anchor to player */}
            {hasWatchItem && !isRecommendation && canAccessFiles && (
                <a
                    href="#watch-section"
                    className="inline-flex items-center justify-center px-4 py-2 border fl-border-control-border text-sm font-medium rounded-md shadow-sm fl-text-text fl-bg-surface hover:fl-bg-sunken w-full"
                >
                    <Icon name="video-alt3" className="mr-2 align-middle" />{' '}
                    {__('Watch Video', 'free-library')}
                </a>
            )}

            {requiresWatchLogin && loginToWatchUrl && (
                <a
                    href={loginToWatchUrl}
                    className="inline-flex items-center justify-center px-4 py-2 border fl-border-control-border text-sm font-medium rounded-md shadow-sm fl-text-text fl-bg-sunken hover:fl-bg-sunken w-full"
                >
                    <Icon name="lock" className="mr-2 align-middle" />{' '}
                    {__('Log in to Watch', 'free-library')}
                </a>
            )}

            {!isRecommendation &&
                readableFile &&
                (canAccessFiles ? (
                    hasMultipleReadableFiles ? (
                        <button
                            type="button"
                            onClick={() => openReaderChoice()}
                            className="inline-flex items-center justify-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm fl-text-on-action fl-bg-action hover:fl-bg-action-hover w-full"
                        >
                            <Icon name="book-alt" className="mr-2 align-middle" />
                            {__('Read', 'free-library')}
                        </button>
                    ) : (
                        <Link
                            to={getReaderPath(readableFile)}
                            className="inline-flex items-center justify-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm fl-text-on-action fl-bg-action hover:fl-bg-action-hover w-full"
                        >
                            <Icon name="book-alt" className="mr-2 align-middle" />
                            {__('Read', 'free-library')}
                        </Link>
                    )
                ) : null)}

            {!isRecommendation && recording && canAccessFiles && (
                <Link
                    to={withShareTokenFragment(`/listen/${recording.id}`, shareToken)}
                    className={`inline-flex items-center justify-center px-4 py-2 border text-sm font-medium rounded-md shadow-sm w-full ${
                        readableFile
                            ? 'fl-border-control-border fl-text-text fl-bg-surface hover:fl-bg-sunken'
                            : 'border-transparent fl-text-on-action fl-bg-action hover:fl-bg-action-hover'
                    }`}
                >
                    <Icon name={Headphones} className="mr-2 align-middle" />
                    {__('Listen', 'free-library')}
                </Link>
            )}

            {requiresReadLogin && getLoginToReadUrl(readableFile) && (
                <a
                    href={getLoginToReadUrl(readableFile)}
                    className="inline-flex items-center justify-center px-4 py-2 border fl-border-border text-sm font-medium rounded-md fl-text-link fl-bg-selection hover:fl-bg-selection w-full"
                >
                    <Icon name="lock" className="mr-2 align-middle" />
                    {__('Log in to Read', 'free-library')}
                </a>
            )}

            {!isRecommendation && canAccessFiles && <ItemActionDownloads files={files} />}
            {media.unavailable && canAccessFiles && (
                <p role="status" className="text-xs fl-text-muted">
                    {__('Some file actions are unavailable.', 'free-library')}
                </p>
            )}

            {requiresDownloadLogin && loginToDownloadUrl && (
                <a
                    href={loginToDownloadUrl}
                    className="inline-flex items-center justify-center px-4 py-2 border fl-border-control-border text-sm font-medium rounded-md fl-text-text fl-bg-sunken hover:fl-bg-sunken w-full"
                >
                    <Icon name="lock" className="mr-2 align-middle" />
                    {__('Log in to Download', 'free-library')}
                </a>
            )}

            {canCopyLink && (
                <button
                    type="button"
                    disabled={clipboard.pending}
                    onClick={handleCopyLink}
                    className={`inline-flex items-center justify-center px-4 py-2 border text-sm font-medium rounded-md w-full ${copyState === 'copied' ? 'fl-bg-success-surface fl-text-success fl-border-border' : 'fl-bg-sunken fl-text-text fl-border-control-border hover:fl-bg-sunken'}`}
                    title={__('Copy Link', 'free-library')}
                >
                    <Icon
                        name={copyState === 'copied' ? 'yes' : 'admin-links'}
                        className="mr-2 align-middle"
                    />
                    {copyState === 'copied'
                        ? __('Copied!', 'free-library')
                        : __('Copy Link', 'free-library')}
                </button>
            )}

            <ReaderFormatChooser
                isOpen={isReaderChooserOpen}
                onClose={closeReaderChoice}
                files={readableFiles}
                itemTitle={data.title}
                getReaderPath={getReaderPath}
            />
        </div>
    );
};

const ItemSidebarActions = ({ item }: ActionButtonsProps) => {
    const data = useMemo(() => {
        try {
            return readItemActionPresentation(item);
        } catch {
            return null;
        }
    }, [item]);
    if (!data)
        return (
            <p role="status" className="text-xs fl-text-muted">
                {__(
                    'Some item actions are unavailable. Reload the library to check them.',
                    'free-library',
                )}
            </p>
        );
    return <CurrentItemSidebarActions key={data.id} item={item} data={data} />;
};

export default ItemSidebarActions;
