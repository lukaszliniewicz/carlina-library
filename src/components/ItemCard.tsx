import { __ } from '@wordpress/i18n';
import { useMemo, useState } from '@wordpress/element';
import { Link, useLocation } from 'react-router-dom';
import ItemCardActions from './ItemCardActions';
import { MyStars } from './MyRating';
import Icon from './Icon';
import KeptBadge from './KeptBadge';
import type { WorkAudience } from './sharing/audience';
import FauxCover from './FauxCover';
import CoverImage from './cover/CoverImage';
import {
    HighlightedText,
    queryHighlightTerms,
    searchSnippet,
    searchHtmlText,
} from '../utils/searchText';
import EditorialRecommendationInfo from './item-view/EditorialRecommendationInfo';
import { readItemCardPresentation } from '../utils/itemCardPresentation';
import type { KeptWork } from '../utils/keptWork';
import { getItemLanguageLabel } from './item-view/languagePresentation';
import { readContentLanguageChoice } from './item-view/contentLanguageChoice';
import useShareToken, { withShareTokenFragment } from '../hooks/useShareToken';
import {
    bareRouterBase,
    itemEquivalentUrl,
    prefixedPageHref,
    servedUnderPrefix,
} from '../utils/prefixedRoute';
import { itemLinkLanguage, itemPath, itemSourceLanguage } from '../utils/itemPath';

interface ItemCardProps {
    item: unknown;
    searchQuery?: string;
    viewMode?: 'default' | 'compact';
    layout?: 'horizontal' | 'vertical';
    catalogueCard?: boolean;
    context?: 'default' | 'draft' | 'bookmark' | 'my-library';
    useAbsoluteLinks?: boolean;
    isEmbedded?: boolean;
    onRemove?: () => void;
    onEmbed?: () => void;
    contentLanguage?: string | undefined;
    /** Prefix language of a prefixed listing: items link to their page under it. */
    prefixLanguage?: string | undefined;
    showLanguageCoverage?: boolean;
    hideHighlightAction?: boolean;
    actionLayout?: 'row' | 'col';
    /** Compact view only: a line under the credits, such as where the reader is. */
    detail?: React.ReactNode;
    /** Compact view only: the main action, beside the actions menu (below on phones). */
    action?: React.ReactNode;
}

interface TitleLinkProps {
    useAbsoluteLinks: boolean;
    isEmbedded: boolean;
    permalink: string;
    libraryPermalink?: string | undefined;
    slug: string;
    className?: string;
    contentLanguage?: string | undefined;
    sourceLanguage?: string | undefined;
    equivalentUrl?: string | undefined;
    /** Prefix language of the prefixed listing the card is on, if any. */
    prefixLanguage?: string | undefined;
    /** Whether the item can have a page under that prefix. */
    prefixServed?: boolean | undefined;
    children: React.ReactNode;
}

const TitleLink = ({
    useAbsoluteLinks,
    isEmbedded,
    permalink,
    libraryPermalink,
    slug,
    className,
    contentLanguage,
    sourceLanguage,
    equivalentUrl,
    prefixLanguage,
    prefixServed = false,
    children,
}: TitleLinkProps) => {
    const location = useLocation();
    const shareToken = useShareToken();
    const catalogueReturn = /^\/(?:recommendations\/?)?$/.test(location.pathname)
        ? `${location.pathname}${location.search}`
        : location.state?.catalogueReturn;
    const linkLanguage = itemLinkLanguage(
        contentLanguage,
        sourceLanguage,
        typeof window !== 'undefined' && window.freeLibrarySettings?.is_logged_in === true,
        readContentLanguageChoice(),
    );
    const localizedPermalink = (() => {
        if (!permalink) return '';
        if (!linkLanguage) return permalink;
        try {
            const url = new URL(permalink, window.location.origin);
            url.searchParams.set('lang', linkLanguage);
            return url.toString();
        } catch {
            return permalink;
        }
    })();
    const hasDifferentCanonical = Boolean(
        permalink &&
        libraryPermalink &&
        permalink.replace(/\/+$/, '') !== libraryPermalink.replace(/\/+$/, ''),
    );
    const hasConfiguredLibraryBase =
        typeof window !== 'undefined' &&
        Boolean(String(window.freeLibrarySettings?.library_page_url || '').trim());
    // On a prefixed listing every item link is a document of its own: the
    // published equivalent, or the item in its own text with this interface,
    // or, for an item that cannot have a page under the prefix, its bare page
    // (a router link would be taken under the prefix by the route guard and
    // redirected back). An item whose page is elsewhere (an LMS course) keeps
    // its own link below.
    const base = bareRouterBase();
    const prefixedUrl =
        prefixLanguage && slug && !hasDifferentCanonical && !useAbsoluteLinks && !isEmbedded
            ? equivalentUrl ||
              (prefixServed
                  ? prefixedPageHref(prefixLanguage, itemPath(slug))
                  : `${base === '/' ? '' : base}${itemPath(slug, linkLanguage)}`)
            : '';
    if (prefixedUrl) {
        return (
            <a href={prefixedUrl} className={className}>
                {children}
            </a>
        );
    }
    if ((useAbsoluteLinks || isEmbedded || hasDifferentCanonical) && !hasConfiguredLibraryBase) {
        return <span className={className}>{children}</span>;
    }
    if ((useAbsoluteLinks || isEmbedded || hasDifferentCanonical) && localizedPermalink) {
        return (
            <a
                href={localizedPermalink}
                className={className}
                target="_top"
                rel="noopener noreferrer"
            >
                {children}
            </a>
        );
    }
    if (!slug || ((useAbsoluteLinks || isEmbedded) && !localizedPermalink))
        return <span className={className}>{children}</span>;
    // Propagate a retained collection share token so items opened from a
    // shared collection keep their bearer credential. Without a token this
    // is a no-op returning the plain item path.
    const itemTarget = withShareTokenFragment(itemPath(slug, linkLanguage), shareToken);
    return (
        <Link to={itemTarget} className={className} state={{ catalogueReturn }}>
            {children}
        </Link>
    );
};

const ItemCard = ({
    item,
    searchQuery = '',
    viewMode = 'default',
    layout = 'horizontal',
    catalogueCard = false,
    context = 'default',
    useAbsoluteLinks = false,
    isEmbedded = false,
    onRemove,
    onEmbed,
    contentLanguage,
    prefixLanguage,
    showLanguageCoverage = false,
    hideHighlightAction = false,
    actionLayout = 'row',
    detail,
    action,
}: ItemCardProps) => {
    const [isDeleted, setIsDeleted] = useState(false);
    const [failedThumbnail, setFailedThumbnail] = useState('');
    const [changed, setChanged] = useState<{ item: unknown; kept: KeptWork | null } | null>(null);
    const presentation = useMemo(() => {
        try {
            return readItemCardPresentation(item, showLanguageCoverage);
        } catch {
            return null;
        }
    }, [item, showLanguageCoverage]);
    if (isDeleted) return null;
    if (!presentation)
        return (
            <div role="status" className="p-4 text-sm fl-text-muted">
                {__('Item is unavailable.', 'free-library')}
            </div>
        );
    // Who sees it may have been changed from its menu since the list was read.
    const now = changed?.item === item ? changed : null;
    const kept = now ? now.kept : presentation.kept;
    const isPrivate = now ? now.kept !== null : presentation.isPrivate;
    const handleAudience = (audience: WorkAudience) => setChanged({ item, kept: audience.kept });

    const {
        thumbnailImage,
        thumbnailUrl,
        mediaType,
        editorial,
        typeLabel,
        author,
        languages: coverage,
    } = presentation;
    const dateLabel = presentation.date;
    const isDraft = context === 'draft' || presentation.isDraft;
    const equivalentUrl = prefixLanguage ? itemEquivalentUrl(item, prefixLanguage) : '';
    // Only an item that can have a page under the prefix links there.
    const prefixServed = Boolean(prefixLanguage) && servedUnderPrefix(item);
    const sourceLanguage = itemSourceLanguage(item);
    const getThumbnailProps = (sizes: string) => ({
        src: thumbnailUrl || '',
        srcSet: thumbnailImage?.srcset,
        sizes: thumbnailImage?.sizes || sizes,
        width: thumbnailImage?.width,
        height: thumbnailImage?.height,
    });
    const highlightTerms = queryHighlightTerms(searchQuery);
    const fauxCover = {
        id: presentation.id,
        title: presentation.title,
        item_author: author,
        authors_full: presentation.credits,
        date_display: dateLabel,
    };

    const handleCardDelete = () => {
        setIsDeleted(true);
        if (onRemove) onRemove();
    };

    // --- SLEEK COMPACT VIEW ---
    if (viewMode === 'compact') {
        const actions = (
            <ItemCardActions
                item={item}
                hideHighlightAction={hideHighlightAction}
                compact={true}
                onEmbed={onEmbed}
                onDelete={handleCardDelete}
                onAudience={handleAudience}
                isEmbedded={isEmbedded}
            />
        );
        return (
            <div
                className={`min-w-0 max-w-full fl-bg-surface border-b fl-border-border p-3 flex gap-3 sm:gap-4 hover:fl-bg-sunken transition-colors items-center group first:rounded-t-lg last:rounded-b-lg last:border-b-0 ${action ? 'flex-wrap sm:flex-nowrap' : ''} ${isEmbedded ? 'fl-item-card-compact--embedded' : ''}`}
            >
                {/* Tiny Thumbnail: a 2:3 jacket like every other cover */}
                <div className="fl-cover-frame w-12 sm:w-16 flex-shrink-0 rounded shadow-sm">
                    <TitleLink
                        useAbsoluteLinks={useAbsoluteLinks}
                        isEmbedded={isEmbedded}
                        permalink={presentation.permalink}
                        libraryPermalink={presentation.libraryPermalink}
                        slug={presentation.slug}
                        contentLanguage={contentLanguage}
                        sourceLanguage={sourceLanguage}
                        equivalentUrl={equivalentUrl}
                        prefixLanguage={prefixLanguage}
                        prefixServed={prefixServed}
                        className="block w-full h-full"
                    >
                        {thumbnailUrl && thumbnailUrl !== failedThumbnail ? (
                            <CoverImage
                                {...getThumbnailProps('(max-width: 640px) 48px, 64px')}
                                alt={thumbnailImage?.alt || presentation.title || ''}
                                onError={() => setFailedThumbnail(thumbnailUrl || '')}
                            />
                        ) : (
                            <FauxCover item={fauxCover} compact />
                        )}
                    </TitleLink>
                </div>

                {/* Meta */}
                <div className="flex flex-col min-w-0 flex-1 basis-0 justify-center">
                    <h3 className="text-sm font-semibold fl-text-text leading-snug line-clamp-2 break-words mb-0.5">
                        <TitleLink
                            useAbsoluteLinks={useAbsoluteLinks}
                            isEmbedded={isEmbedded}
                            permalink={presentation.permalink}
                            libraryPermalink={presentation.libraryPermalink}
                            slug={presentation.slug}
                            contentLanguage={contentLanguage}
                            sourceLanguage={sourceLanguage}
                            equivalentUrl={equivalentUrl}
                            prefixLanguage={prefixLanguage}
                            prefixServed={prefixServed}
                            className="hover:fl-text-link"
                        >
                            <HighlightedText
                                text={presentation.title || ''}
                                terms={highlightTerms}
                            />
                        </TitleLink>
                    </h3>
                    {editorial && (
                        <EditorialRecommendationInfo recommendation={editorial} compact />
                    )}
                    <div className="fl-metadata-row text-[11px] fl-text-muted min-w-0 flex flex-wrap items-center gap-y-1">
                        {kept ? (
                            <KeptBadge kept={kept} />
                        ) : (
                            isPrivate && (
                                <span className="fl-bg-warning-surface fl-text-warning px-1.5 py-0.5 rounded font-bold uppercase text-[9px] border fl-border-border">
                                    {__('Private', 'free-library')}
                                </span>
                            )
                        )}
                        {isDraft && (
                            <span className="fl-bg-warning-surface fl-text-warning px-1.5 py-0.5 rounded font-bold uppercase text-[9px] border fl-border-border">
                                {__('Draft', 'free-library')}
                            </span>
                        )}
                        {typeLabel && (
                            <span className="fl-metadata-label fl-metadata-label--badge fl-bg-sunken px-1.5 py-0.5 rounded font-medium fl-text-muted border fl-border-border">
                                {typeLabel}
                            </span>
                        )}
                        {author && (
                            <span className="fl-metadata-item truncate">
                                <HighlightedText text={author} terms={highlightTerms} />
                            </span>
                        )}
                        {dateLabel && (
                            <span className="fl-metadata-item whitespace-nowrap">{dateLabel}</span>
                        )}
                        <MyStars itemId={presentation.id} />
                        {coverage.length > 0 && (
                            <span className="fl-metadata-item whitespace-nowrap">
                                {coverage.map((code) => getItemLanguageLabel(code)).join(', ')}
                            </span>
                        )}
                    </div>
                    {detail}
                </div>

                {/* Main action and kebab: a full-width row of their own on phones. */}
                {action ? (
                    <div className="flex w-full flex-shrink-0 items-center gap-2 sm:w-auto">
                        {action}
                        {actions}
                    </div>
                ) : (
                    <div className="flex-shrink-0 ms-2">{actions}</div>
                )}
            </div>
        );
    }

    // --- STANDARD CARD VIEW ---
    const isVertical = layout === 'vertical';
    // Every jacket is the same 2:3 frame, at most about 11rem wide (cover.css).
    const cardImageSizes = '(max-width: 767px) 176px, 160px';

    return (
        <div
            className={`fl-item-card relative ${catalogueCard ? 'fl-item-card--catalogue' : ''} ${isEmbedded ? 'fl-item-card--embedded' : ''} fl-bg-surface border fl-border-border rounded-xl group hover:shadow-lg transition-all duration-300 flex overflow-hidden mb-4 ${isVertical ? 'flex-col h-full' : 'flex-col sm:flex-row'}`}
        >
            {!isEmbedded && (
                <div className="fl-item-card-menu absolute top-2 end-2 z-20 rounded-lg fl-bg-surface border fl-border-border">
                    <ItemCardActions
                        item={item}
                        compact
                        secondaryOnly
                        hideHighlightAction={hideHighlightAction}
                        onEmbed={onEmbed}
                        onDelete={handleCardDelete}
                        onAudience={handleAudience}
                        isEmbedded={useAbsoluteLinks}
                    />
                </div>
            )}
            {/* Cover: a fixed 2:3 jacket, on a shelf above or beside the text */}
            <div
                data-media-type={mediaType}
                className={`fl-item-card-cover fl-bg-sunken fl-border-border ${isVertical ? 'fl-item-card-cover--stage border-b' : 'fl-item-card-cover--side border-b sm:border-b-0 sm:border-e'}`}
            >
                {typeLabel && (
                    <div className="fl-metadata-label fl-metadata-label--badge absolute top-0 left-0 bg-gray-900/80 text-[white] text-[10px] uppercase font-bold px-2.5 py-1 rounded-br-lg z-10 shadow-sm backdrop-blur-sm tracking-wider">
                        {typeLabel}
                    </div>
                )}
                <TitleLink
                    useAbsoluteLinks={useAbsoluteLinks}
                    isEmbedded={isEmbedded}
                    permalink={presentation.permalink}
                    libraryPermalink={presentation.libraryPermalink}
                    slug={presentation.slug}
                    contentLanguage={contentLanguage}
                    sourceLanguage={sourceLanguage}
                    equivalentUrl={equivalentUrl}
                    prefixLanguage={prefixLanguage}
                    prefixServed={prefixServed}
                    className="fl-cover-frame group-hover:opacity-95 transition-opacity"
                >
                    {thumbnailUrl && thumbnailUrl !== failedThumbnail ? (
                        <CoverImage
                            {...getThumbnailProps(cardImageSizes)}
                            alt={thumbnailImage?.alt || presentation.title || ''}
                            onError={() => setFailedThumbnail(thumbnailUrl || '')}
                        />
                    ) : (
                        <FauxCover item={fauxCover} />
                    )}
                </TitleLink>
            </div>

            {/* Content Box */}
            <div className="fl-item-card-body flex flex-col flex-grow p-4 sm:p-5 min-w-0">
                <div className="flex-grow">
                    <h3
                        className={`font-semibold fl-text-text leading-tight mb-1.5 ${!isVertical && !isEmbedded ? 'pe-9' : ''} ${isVertical ? 'text-lg' : 'text-xl'}`}
                    >
                        <TitleLink
                            useAbsoluteLinks={useAbsoluteLinks}
                            isEmbedded={isEmbedded}
                            permalink={presentation.permalink}
                            libraryPermalink={presentation.libraryPermalink}
                            slug={presentation.slug}
                            contentLanguage={contentLanguage}
                            sourceLanguage={sourceLanguage}
                            equivalentUrl={equivalentUrl}
                            prefixLanguage={prefixLanguage}
                            prefixServed={prefixServed}
                            className="hover:fl-text-link transition-colors"
                        >
                            <HighlightedText
                                text={presentation.title || ''}
                                terms={highlightTerms}
                            />
                        </TitleLink>
                    </h3>
                    {editorial && (
                        <EditorialRecommendationInfo recommendation={editorial} compact />
                    )}

                    <div className="fl-metadata-row text-xs fl-text-muted flex flex-wrap items-center mb-3">
                        {kept ? (
                            <KeptBadge kept={kept} />
                        ) : (
                            isPrivate && (
                                <span className="fl-bg-warning-surface fl-text-warning px-2 py-0.5 rounded-full font-bold uppercase text-[10px] border fl-border-border">
                                    {__('Private', 'free-library')}
                                </span>
                            )
                        )}
                        {isDraft && (
                            <span className="fl-bg-warning-surface fl-text-warning px-2 py-0.5 rounded-full font-bold uppercase text-[10px] border fl-border-border">
                                {__('Draft', 'free-library')}
                            </span>
                        )}
                        {author && (
                            <span className="fl-metadata-item font-semibold fl-text-text">
                                <HighlightedText text={author || ''} terms={highlightTerms} />
                            </span>
                        )}
                        {dateLabel && (
                            <span className="fl-metadata-item whitespace-nowrap">{dateLabel}</span>
                        )}
                        <MyStars itemId={presentation.id} />
                    </div>
                    {coverage.length > 0 && (
                        <div
                            className="mb-3 flex flex-wrap gap-1.5"
                            aria-label={__('Resource languages', 'free-library')}
                        >
                            {coverage.map((code) => (
                                <span
                                    key={code}
                                    title={getItemLanguageLabel(code)}
                                    className="fl-metadata-label inline-flex items-center gap-1 rounded-full border fl-border-border fl-bg-selection px-2 py-1 text-[10px] font-bold fl-text-link"
                                >
                                    <Icon name="media-document" />
                                    {getItemLanguageLabel(code)}
                                </span>
                            ))}
                        </div>
                    )}

                    {searchQuery ? (
                        <p className="text-sm fl-text-muted line-clamp-3 leading-relaxed mb-4">
                            <HighlightedText
                                text={searchSnippet(
                                    searchHtmlText(presentation.description || ''),
                                    highlightTerms,
                                )}
                                terms={highlightTerms}
                            />
                        </p>
                    ) : (
                        <div
                            className="text-sm fl-text-muted line-clamp-2 leading-relaxed mb-4"
                            dangerouslySetInnerHTML={{ __html: presentation.description || '' }}
                        />
                    )}
                </div>

                {/* Embedded previews navigate through the canonical item boundary. */}
                {isEmbedded && (
                    <div className="fl-embed-card-link">
                        <TitleLink
                            useAbsoluteLinks
                            isEmbedded
                            permalink={presentation.permalink}
                            libraryPermalink={presentation.libraryPermalink}
                            slug={presentation.slug}
                            contentLanguage={contentLanguage}
                            sourceLanguage={sourceLanguage}
                        >
                            {__('View resource', 'free-library')}
                            <Icon name="arrow-right-alt2" />
                        </TitleLink>
                    </div>
                )}
                {/* Footer Actions */}
                {!isEmbedded && (
                    <div className="fl-item-card-footer mt-auto pt-3 border-t fl-border-border flex items-center justify-end">
                        <ItemCardActions
                            item={item}
                            hideHighlightAction={hideHighlightAction}
                            onEmbed={onEmbed}
                            onDelete={handleCardDelete}
                            onAudience={handleAudience}
                            layout={actionLayout}
                            className="w-full"
                            primaryOnly
                            isEmbedded={useAbsoluteLinks}
                        />
                    </div>
                )}
            </div>
        </div>
    );
};

export default ItemCard;
