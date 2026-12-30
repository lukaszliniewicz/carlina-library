import { canReadLibraryItemContent } from '../utils/libraryAccess';
import ItemResourceList from './item-view/ItemResourceList';
import { readItemResources } from './item-view/itemResources';
import { getItemLanguageLabel } from './item-view/languagePresentation';
import ItemContributors from './item-view/ItemContributors';
import ItemCardActions from './ItemCardActions';
import MyRating from './MyRating';
import { catalogueReturnPath } from '../utils/catalogueNavigation';
import { useInitialViewReady } from '../hooks/useInitialViewReady';
import { lazy, Suspense, useEffect, useId, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useParams, useNavigate, Link, useSearchParams, useLocation } from 'react-router-dom';
import { useScrollToAnchor } from '../hooks/useScrollToAnchor';
import CitationModal from './modals/CitationModal';
import { generateApaCitation } from '../utils/citation';
import VideoPlayer from './item-view/VideoPlayer';
import StructureRenderer from './item-view/StructureRenderer';
import ItemOutline from './item-view/ItemOutline';
import ItemNotFound from './item-view/ItemNotFound';
import CommentsSection from './comments/CommentsSection';
import EmbedModal from './modals/EmbedModal';
import ShareModal from './modals/ShareModal';
import { ItemCover, ItemCoverThumb, ItemHeader } from './item-view/HeroSection';
import ItemReadPanel from './item-view/ItemReadPanel';
import { readItemActionFiles } from './item-view/itemActionFiles';
import { selectReadCopies, selectReadingLayout, selectRecording } from './item-view/itemReadPanel';
import { isRecord } from '../utils/records';
import type { KeptWork } from '../utils/keptWork';
import ItemSidebarActions from './item-view/ItemSidebarActions';
import SectionHeading from './item-view/SectionHeading';
import ItemCollections from './item-view/ItemCollections';
import DynamicMetadataRenderer from './item-view/DynamicMetadataRenderer';
import DownloadSection from './item-view/DownloadSection';
import Icon from './Icon';
import { ItemPageSkeleton } from './ui/Skeleton';
import ItemTableOfContents from './toc/ItemTableOfContents';
import TranslationsAndEditionsPanel from './translation/TranslationsAndEditionsPanel';
import { useSettings } from '../contexts/SettingsContext';
import useShareToken from '../hooks/useShareToken';
import { useItemDetailRead } from './item-view/useItemDetailRead';
import { readItemPreload } from '../utils/itemPreload';
import { readItemDetailFields } from './item-view/itemDetailFields';
import { readEditorSession } from '../utils/editorSession';
import {
    readContentLanguageChoice,
    themeDecidedRoute,
    themeOwnsContentLanguage,
    writeContentLanguageChoice,
} from './item-view/contentLanguageChoice';
import {
    languageChoiceTarget,
    resolveRequestedLanguage,
    storedPreferenceTarget,
} from './item-view/publicLanguageSelection';
import { documentNavigation } from '../utils/documentNavigation';
import { fieldLabel } from '../utils/fieldLabels';
import useAuth from '../hooks/useAuth';

// For whoever may edit the item, when asked for.
const DetailsDialog = lazy(() => import('./details/DetailsDialog'));

const deliveryName = (level: string) =>
    level === 'dubbed'
        ? __('Dubbed audio', 'free-library')
        : level === 'subtitled'
          ? __('Subtitles', 'free-library')
          : __('Translated text', 'free-library');

const noVersions: readonly unknown[] = Object.freeze([]);

const ItemView = () => {
    const contentLanguageId = useId();
    const settings = useSettings();
    const { isLoggedIn } = useAuth();
    const localizationEnabled = Boolean(settings?.features?.localization);
    // The theme's global control owns the choice; forwarding is then its job.
    const contentLanguageOwned = themeOwnsContentLanguage(settings);
    const { slug } = useParams();
    const [searchParams, setSearchParams] = useSearchParams();
    const navigate = useNavigate();
    const location = useLocation();
    const catalogueReturn = catalogueReturnPath(location.state?.catalogueReturn);

    const shareToken = useShareToken();
    const prefixedContentLanguage =
        typeof settings?.content_language === 'string' ? settings.content_language : '';
    const forwardedPreference = useRef('');
    const signedIn = Boolean(settings?.is_logged_in);
    const queryLanguage = searchParams.get('lang');
    // Under a prefix with no translation into its language the item is read
    // in its own text; the server names that language and preloads it.
    const itemTextLanguage =
        typeof settings?.item_text_language === 'string' ? settings.item_text_language : '';
    // The page is in the prefix language; the item's own text is marked as its own.
    const ownTextLanguage = (prefixedContentLanguage && itemTextLanguage) || undefined;
    const requestedLanguage = resolveRequestedLanguage({
        localizationEnabled,
        signedIn,
        contentLanguage: ownTextLanguage || prefixedContentLanguage,
        queryLanguage,
        storedPreference: readContentLanguageChoice(),
        // The theme never guesses a language from the browser.
        browserLanguage: contentLanguageOwned ? undefined : navigator.language,
        locale: settings.locale,
        documentLanguage: document.documentElement.lang,
    });

    useScrollToAnchor();

    // The server's read of this item, when it is the read made below.
    const [itemPreload] = useState(() =>
        readItemPreload(window.freeLibraryInitialState, {
            slug,
            requestedLanguage: localizationEnabled ? requestedLanguage : '',
            signedIn,
            shareToken,
            now: Date.now() / 1000,
        }),
    );

    const {
        item: readItem,
        languagePresentation,
        headerPresentation,
        coverPresentation,
        structurePresentation,
        outlinePresentation,
        outlineRequest,
        status,
        error,
        retry,
        reload,
        current,
        updateVisibility,
    } = useItemDetailRead({
        slug,
        preloaded: itemPreload,
        localizationEnabled,
        requestedLanguage,
        shareToken,
        session: readEditorSession(settings),
        restUrl: settings.rest_url,
    });
    const item = readItem;
    // On an anonymous bare visit a stored explicit preference that has a
    // published equivalent continues on the prefixed page exactly once.
    // Where the theme's runtime is on the page, the route the document loaded
    // at is the theme's call (it forwards before first paint, or deliberately
    // stays); this forwarder only follows in-app navigation to another item.
    useEffect(() => {
        if (!localizationEnabled || !readItem || themeDecidedRoute(settings)) return;
        const preference = readContentLanguageChoice();
        if (!preference || forwardedPreference.current === preference) return;
        const target = storedPreferenceTarget(readItem, prefixedContentLanguage, preference, {
            signedIn,
            shareToken,
            queryLanguage,
            search: window.location.search,
            hash: window.location.hash,
        });
        if (!target) return;
        forwardedPreference.current = preference;
        documentNavigation.replace(target);
    }, [
        localizationEnabled,
        prefixedContentLanguage,
        queryLanguage,
        readItem,
        settings,
        shareToken,
        signedIn,
    ]);
    const isLoading = status === 'loading';
    useInitialViewReady(!isLoading);
    /** Who sees it, once that was changed here; it holds for the item that was read. */
    const [changed, setChanged] = useState<{ item: unknown; kept: KeptWork | null } | null>(null);
    const [modalIntent, setModalIntent] = useState<{
        owner: typeof current;
        itemId: number;
        kind: 'citation' | 'share' | 'embed' | 'details';
    } | null>(null);
    const modalKind =
        modalIntent?.owner === current && modalIntent.itemId === readItem?.id && current()
            ? modalIntent.kind
            : null;
    const citation = useMemo(
        () => (modalKind === 'citation' ? generateApaCitation(readItem) : ''),
        [modalKind, readItem],
    );
    const openModal = (kind: 'citation' | 'share' | 'embed' | 'details') => {
        if (current() && readItem) setModalIntent({ owner: current, itemId: readItem.id, kind });
    };
    const closeModal = () => {
        setModalIntent((previous) => (current() && previous === modalIntent ? null : previous));
    };

    if (isLoading) return <ItemPageSkeleton label={__('Loading Resource...', 'free-library')} />;

    if (status === 'missing') return <ItemNotFound slug={slug} />;

    if (error)
        return (
            <div className="max-w-4xl mx-auto mt-12 p-8 text-center fl-bg-danger-surface fl-text-danger rounded-lg border fl-border-danger shadow-sm">
                <Icon name="warning" className="text-4xl mb-2" />
                <h2 className="text-lg font-bold mb-2 fl-text-danger">
                    {__('Unable to load item', 'free-library')}
                </h2>
                <p role="alert">{error}</p>
                {(status === 'error' || status === 'session') && (
                    <button
                        type="button"
                        onClick={status === 'session' ? () => window.location.reload() : retry}
                        className="mt-4 me-3 button fl-bg-surface border fl-border-danger fl-text-danger hover:fl-bg-danger-surface"
                    >
                        {status === 'session'
                            ? __('Reload library', 'free-library')
                            : __('Try again', 'free-library')}
                    </button>
                )}
                <button
                    type="button"
                    onClick={() => navigate('/')}
                    className="mt-4 button fl-bg-surface border fl-border-danger fl-text-danger hover:fl-bg-danger-surface"
                >
                    {__('Return to Catalogue', 'free-library')}
                </button>
            </div>
        );

    const structureContext = structurePresentation ?? outlinePresentation;
    if (!item || !headerPresentation || !coverPresentation || !structureContext) return null;

    // --- Type Checks & Variables ---
    const typeSlug = coverPresentation.typeSlug;
    const isPeriodical = typeSlug === 'periodical';
    const isCourse = typeSlug === 'course';
    const isRecommendation = headerPresentation.isRecommendation;
    const isEditorialRecommendation = isRecommendation && item.recommendation_kind === 'editorial';
    const {
        slug: itemSlug,
        description,
        visibility,
        canShare,
        canEdit,
    } = readItemDetailFields(item);
    const availableLanguages = languagePresentation?.options ?? [];
    const currentLanguage = languagePresentation?.currentLanguage ?? 'und';
    const sourceLanguage = languagePresentation?.sourceLanguage ?? '';
    const selectLanguage = (language: string) => {
        writeContentLanguageChoice(language);
        const choice = languageChoiceTarget(
            item as Record<string, unknown> | null | undefined,
            language,
            prefixedContentLanguage,
        );
        if (choice.kind === 'navigate') {
            documentNavigation.assign(choice.url);
            return;
        }
        const next = new URLSearchParams(searchParams);
        if (choice.language === null) next.delete('lang');
        else next.set('lang', choice.language);
        setSearchParams(next);
    };

    const canReadContent = canReadLibraryItemContent(item);
    const sharedResources = readItemResources(canReadContent ? item.auxiliary : undefined);

    const config = structureContext.config;

    // Dynamic Labels
    const labelStructure =
        fieldLabel(config.label_structure) ||
        (isCourse
            ? __('Curriculum', 'free-library')
            : config.display_style === 'parts'
              ? __('Available parts', 'free-library')
              : __('Contents', 'free-library'));
    const labelAuxiliary =
        fieldLabel(config.label_auxiliary) || __('Shared Resources', 'free-library');
    const displayStyle = config.display_style || 'accordion';
    // Books (anything with a PDF or EPUB to read, or one behind a login) get the
    // Read panel; videos, courses, periodicals and recommendations keep the sidebar.
    const itemLanguage = typeof item.language_code === 'string' ? item.language_code : '';
    const itemPermalink = typeof item.permalink === 'string' ? item.permalink : '';
    const actionFiles = readItemActionFiles(item, Boolean(settings.features?.variant_player));
    // A signed-out visitor is offered the login in the panel. A signed-in member who may not
    // read the book keeps the sidebar actions (Save, Copy Link) instead of an empty panel.
    // The panel itself makes the same decision, so the two can never disagree.
    const readCopies = selectReadCopies(actionFiles.readable, itemLanguage);
    const readingTileIds = new Set(readCopies.tiles.map((copy) => copy.id));
    const recordingTile = selectRecording(actionFiles.listenable, itemLanguage);
    if (recordingTile) readingTileIds.add(recordingTile.id);
    const readingLayout =
        !isRecommendation &&
        !isCourse &&
        !isPeriodical &&
        selectReadingLayout(readCopies, {
            isLoggedIn,
            canRead: canReadContent,
            hasReadableFiles: actionFiles.readable.length > 0,
            summaryReadable:
                isRecord(item.content_summary) && item.content_summary.readable === true,
        });

    return (
        <div className="mx-auto max-w-7xl px-3 py-5 font-sans animate-fade-in sm:px-6 sm:py-8 lg:px-8">
            {availableLanguages.length > 1 && (
                <div className="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-lg border fl-border-border fl-bg-selection p-3">
                    <div className="text-sm font-medium fl-text-link">
                        {__('Choose the language for this resource.', 'free-library')}
                    </div>
                    <label
                        htmlFor={contentLanguageId}
                        className="text-xs font-bold uppercase fl-text-link"
                    >
                        {__('Content language', 'free-library')}
                        <select
                            id={contentLanguageId}
                            value={currentLanguage}
                            onChange={(event) => selectLanguage(event.target.value)}
                            className="ml-2 rounded-md border fl-border-border fl-bg-surface px-3 py-2 text-sm font-medium normal-case fl-text-text"
                        >
                            {availableLanguages.map((language) => (
                                <option key={language.code} value={language.code}>
                                    {getItemLanguageLabel(language.code)} —{' '}
                                    {language.code === sourceLanguage
                                        ? __('Original text', 'free-library')
                                        : deliveryName(language.level)}
                                </option>
                            ))}
                        </select>
                    </label>
                </div>
            )}

            {/* Breadcrumb */}
            <div className="mb-6 flex min-w-0 flex-col items-stretch gap-3 border-b fl-border-border pb-4 sm:mb-8 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex min-w-0 items-center gap-1.5 overflow-hidden text-base fl-text-muted sm:gap-2">
                    <Link
                        to={catalogueReturn}
                        className="flex flex-shrink-0 items-center transition-colors hover:fl-text-link"
                    >
                        <Icon name="arrow-left-alt2" className="mr-1" />
                        {__('Catalogue', 'free-library')}
                    </Link>
                    {structureContext.parent && (
                        <>
                            <span className="fl-text-muted">/</span>
                            <Link
                                to={structureContext.parent.target}
                                state={{ catalogueReturn }}
                                className="max-w-[32vw] truncate font-medium transition-colors hover:fl-text-link sm:max-w-[200px]"
                                title={structureContext.parent.title}
                            >
                                {structureContext.parent.title}
                            </Link>
                        </>
                    )}
                    <span className="fl-text-muted">/</span>
                    <span
                        className="min-w-0 flex-1 truncate fl-text-muted sm:max-w-[200px]"
                        title={headerPresentation.title}
                    >
                        {headerPresentation.title}
                    </span>
                </div>
                <div className="flex w-fit items-center gap-2 self-start sm:self-auto">
                    {itemSlug && (
                        <button
                            onClick={() => openModal('share')}
                            className="button button-small fl-item-toolbar-button flex items-center gap-1"
                        >
                            <Icon name="share" />
                            {__('Share', 'free-library')}
                        </button>
                    )}
                    <button
                        onClick={() => openModal('citation')}
                        className="button button-small fl-item-toolbar-button flex items-center gap-1 fl-bg-surface fl-text-link hover:fl-bg-sunken"
                    >
                        <Icon name="editor-quote" />
                        {__('Citation', 'free-library')}
                    </button>
                    <ItemCardActions
                        item={item}
                        compact
                        secondaryOnly
                        managementOnly
                        onEmbed={() => openModal('embed')}
                        onDetails={() => openModal('details')}
                        onDelete={() => {
                            if (current()) navigate('/', { replace: true });
                        }}
                        onAudience={({ kept }) => setChanged({ item, kept })}
                    />
                </div>
            </div>

            {/* --- GRID LAYOUT START --- */}
            <div className={`fl-item-grid mb-12${readingLayout ? ' fl-item-grid--reading' : ''}`}>
                {/* 1. Header Area: Title & Authors */}
                <div className="fl-area-header">
                    <ItemHeader
                        header={
                            changed?.item === item
                                ? { ...headerPresentation, kept: changed.kept, isUnlisted: false }
                                : headerPresentation
                        }
                        textLanguage={ownTextLanguage}
                        thumbnail={
                            readingLayout ? <ItemCoverThumb cover={coverPresentation} /> : undefined
                        }
                    />
                    <MyRating itemId={item.id} className="mt-4" />
                </div>

                {/* A book's page reads from one panel under its title. */}
                {readingLayout && (
                    <div className="fl-area-read">
                        <ItemReadPanel
                            item={item}
                            itemId={item.id}
                            itemLanguage={itemLanguage}
                            permalink={itemPermalink}
                        />
                    </div>
                )}

                {/* 2. Sidebar Area: Cover & Actions */}
                <div className="fl-area-sidebar">
                    <ItemCover cover={coverPresentation}>
                        {!readingLayout && <ItemSidebarActions item={item} />}
                    </ItemCover>
                </div>

                {/* 3. Content Area: Details, Description, Media */}
                <div className="fl-area-content">
                    {/* Metadata - Logic moved inside component to handle visibility */}
                    {!isPeriodical && !(isCourse && isEditorialRecommendation) && (
                        <DynamicMetadataRenderer item={item} />
                    )}

                    <ItemCollections
                        collections={item.visible_collections}
                        shareToken={shareToken}
                    />

                    {/* Description */}
                    {description && (
                        <section className="mb-10">
                            <SectionHeading
                                title={__('Description', 'free-library')}
                                icon="text-page"
                            />
                            <div
                                lang={ownTextLanguage}
                                className="prose prose-lg prose-blue max-w-none fl-text-text leading-relaxed"
                                dangerouslySetInnerHTML={{ __html: description }}
                            />
                        </section>
                    )}

                    {!isRecommendation && <TranslationsAndEditionsPanel itemId={item.id} />}

                    {!isRecommendation && (
                        <ItemTableOfContents
                            key={item.id}
                            versions={item.versions ?? item.assets ?? noVersions}
                            shareToken={shareToken}
                            languageCode={currentLanguage}
                        />
                    )}

                    {/* Canonical player admission owns its heading; empty media has no wrapper. */}
                    {!isCourse && !isRecommendation && (
                        <VideoPlayer item={item} heading={__('Watch', 'free-library')} />
                    )}

                    {!isRecommendation && (
                        <DownloadSection
                            item={item}
                            {...(readingLayout ? { exclude: readingTileIds } : {})}
                        />
                    )}

                    {/* Canonical root resources retain their own content-filtered file buckets. */}
                    {(sharedResources.resources.length > 0 || sharedResources.unavailable) && (
                        <section className="mb-12">
                            <SectionHeading title={labelAuxiliary} icon="category" />
                            <ItemResourceList model={sharedResources} />
                        </section>
                    )}

                    {/* Structure (Courses/Periodicals) */}
                    {!isEditorialRecommendation &&
                        (Boolean(outlineRequest) ||
                            (structurePresentation?.nodes.length ?? 0) > 0) && (
                            <section className="mb-12">
                                <SectionHeading
                                    title={labelStructure}
                                    icon={displayStyle === 'grid' ? 'grid-view' : 'list-view'}
                                    {...(displayStyle === 'grid' && structurePresentation
                                        ? { badge: structurePresentation.nodes.length }
                                        : {})}
                                />
                                {outlineRequest ? (
                                    <ItemOutline request={outlineRequest} />
                                ) : structurePresentation ? (
                                    <StructureRenderer
                                        model={structurePresentation}
                                        shareToken={shareToken}
                                    />
                                ) : null}
                            </section>
                        )}

                    <ItemContributors authors={headerPresentation.credits} />
                </div>
                {/* --- END CONTENT AREA --- */}
            </div>
            {/* --- END GRID --- */}

            {/* Footer: Comments (Full Width) */}
            <div className="mt-16">
                <CommentsSection itemId={item.id} />
            </div>

            {/* Modals */}
            <CitationModal
                isOpen={modalKind === 'citation'}
                onClose={closeModal}
                citation={citation}
                item={item}
            />

            {itemSlug && (
                <ShareModal
                    isOpen={modalKind === 'share'}
                    onClose={closeModal}
                    entityId={item.id}
                    entityType="item"
                    entityTitle={headerPresentation.title}
                    entitySlug={itemSlug}
                    {...(visibility ? { visibility } : {})}
                    onVisibilityChange={updateVisibility}
                    canManageAccess={canShare}
                    canChangeVisibility={canEdit}
                    existingToken={shareToken}
                />
            )}

            {modalKind === 'details' && (
                <Suspense fallback={null}>
                    <DetailsDialog
                        itemId={item.id}
                        onClose={(saved) => {
                            closeModal();
                            if (saved) reload();
                        }}
                    />
                </Suspense>
            )}

            {item && (
                <EmbedModal isOpen={modalKind === 'embed'} onClose={closeModal} itemId={item.id} />
            )}
        </div>
    );
};

export default ItemView;
