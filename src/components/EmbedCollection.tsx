import { useState, useEffect, useId, useMemo } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, _n, sprintf } from '@wordpress/i18n';
import ItemCard from './ItemCard';
import Icon from './Icon';
import { CompactSkeleton } from './ui/Skeleton';
import { useDraggableScroll } from '../hooks/useDraggableScroll';
import { useInitialViewReady } from '../hooks/useInitialViewReady';
import { useViewportEmbedWidth } from '../hooks/useViewportEmbedWidth';
import { shareTokenHeaders, withShareTokenFragment } from '../hooks/useShareToken';
import {
    parseCollectionPreview,
    selectCollectionPreview,
    type CollectionPreviewSelection,
} from '../utils/collectionPreview';
import type { LibraryItem, ResponsiveImageData } from '../types';
import { useDisplayPolicy } from '../display/useLibraryDisplay';

interface CollectionSummary {
    id: number | string;
    title: string;
    description?: string;
    permalink?: string;
    display_mode?: string;
    item_count?: number;
    thumbnail_image?: ResponsiveImageData;
    thumbnail_url?: string;
    items?: Array<number | string | { id: number | string }>;
    subcollections?: CollectionSummary[];
}

interface EmbedCollectionProps {
    id: number;
    shareToken?: string;
    display?: string;
    view?: string;
    showHeader?: boolean;
    host?: HTMLElement;
    width?: string | undefined;
    limit?: string | undefined;
    itemIds?: string | undefined;
}

const EmbedCollection = ({
    id,
    shareToken = '',
    display = 'list',
    view = 'default',
    showHeader = true,
    host,
    width = 'content',
    limit,
    itemIds,
}: EmbedCollectionProps) => {
    const displayPolicy = useDisplayPolicy();
    const preview = useMemo<CollectionPreviewSelection | null>(
        () => parseCollectionPreview(limit, itemIds),
        [limit, itemIds],
    );
    useViewportEmbedWidth(host, width === '90vw');
    const [collection, setCollection] = useState<CollectionSummary | null>(null);
    const [items, setItems] = useState<LibraryItem[]>([]);
    const [isLoading, setIsLoading] = useState(true);
    useInitialViewReady(!isLoading);
    const [error, setError] = useState('');
    const [attempt, setAttempt] = useState(0);
    const [scrollState, setScrollState] = useState({ previous: false, next: false });
    const { ref, events } = useDraggableScroll();
    const trackId = useId();
    const isCarousel = display === 'carousel' && displayPolicy.profile !== 'eink';
    const isCompact = view === 'compact';

    useEffect(() => {
        const controller = new AbortController();
        setIsLoading(true);
        setError('');
        setCollection(null);
        setItems([]);
        if (!preview) {
            setIsLoading(false);
            return () => controller.abort();
        }
        let shownCount = 0;
        const load = async () => {
            const data = await apiFetch<CollectionSummary>({
                path: `collections/${id}`,
                headers: shareTokenHeaders(shareToken),
                signal: controller.signal,
            });
            // Collection membership is a summary, even when each entry is an object.
            // Fetch complete, currently authorized cards in bounded batches.
            const membership = Array.from(
                new Set(
                    (data.items || [])
                        .map((item) => Number(typeof item === 'object' ? item.id : item))
                        .filter((itemId) => Number.isSafeInteger(itemId) && itemId > 0),
                ),
            );
            const ids = selectCollectionPreview(membership, preview);
            const resolved = new Map<number, LibraryItem>();
            const project = () =>
                ids
                    .map((itemId) => resolved.get(itemId))
                    .filter((item): item is LibraryItem => Boolean(item));
            if (controller.signal.aborted) return;
            setCollection(data);
            if (data.display_mode === 'subcollections' || ids.length === 0) {
                setItems([]);
                setIsLoading(false);
                return;
            }
            for (let offset = 0; offset < ids.length; offset += 100) {
                const batch = await apiFetch<LibraryItem[]>({
                    path: `items?include=${ids.slice(offset, offset + 100).join(',')}&per_page=100&collection_id=${id}&hierarchy=omit`,
                    headers: shareTokenHeaders(shareToken, true),
                    signal: controller.signal,
                });
                if (!Array.isArray(batch)) throw new Error('Invalid item response');
                batch.forEach((item) => resolved.set(Number(item.id), item));
                if (controller.signal.aborted) return;
                // Show each batch as it arrives; a later failure keeps these cards.
                shownCount = project().length;
                setItems(project());
                setIsLoading(false);
            }
        };
        void load().catch((failure: { code?: string; data?: { status?: number } }) => {
            if (controller.signal.aborted) return;
            setIsLoading(false);
            // A failed late batch keeps the cards already shown.
            if (shownCount > 0) return;
            const status = failure?.data?.status;
            setError(
                status === 401 || status === 403 || status === 404
                    ? __('This collection is not available to you.', 'free-library')
                    : __('The collection could not be loaded. Please try again.', 'free-library'),
            );
        });
        return () => controller.abort();
    }, [id, shareToken, attempt, preview]);

    useEffect(() => {
        const track = ref.current;
        if (!isCarousel || !track) return undefined;
        // Geometry, not scrollLeft: RTL tracks start at 0 and go negative, and the
        // legacy engines disagree on the sign.
        const update = () => {
            const first = track.firstElementChild?.getBoundingClientRect();
            const last = track.lastElementChild?.getBoundingClientRect();
            const viewport = track.getBoundingClientRect();
            const rtl = window.getComputedStyle(track).direction === 'rtl';
            const atStart =
                !first ||
                (rtl ? first.right <= viewport.right + 2 : first.left >= viewport.left - 2);
            const atEnd =
                !last || (rtl ? last.left >= viewport.left - 2 : last.right <= viewport.right + 2);
            setScrollState({ previous: !atStart, next: !atEnd });
        };
        update();
        const observer = new ResizeObserver(update);
        observer.observe(track);
        track.addEventListener('scroll', update, { passive: true });
        return () => {
            observer.disconnect();
            track.removeEventListener('scroll', update);
        };
    }, [isCarousel, isLoading, collection, ref]);

    const scroll = (direction: number) => {
        const track = ref.current;
        if (!track) return;
        // In RTL a growing scrollLeft moves back towards the start.
        const rtl = window.getComputedStyle(track).direction === 'rtl';
        track.scrollBy({
            left: (rtl ? -direction : direction) * Math.max(200, track.clientWidth * 0.85),
            behavior: displayPolicy.instantNavigation ? 'auto' : 'smooth',
        });
    };

    if (!preview)
        return (
            <p className="fl-collection-status" role="alert">
                {__('The collection preview settings are invalid.', 'free-library')}
            </p>
        );
    if (isLoading) return <CompactSkeleton label={__('Loading collection…', 'free-library')} />;
    if (error)
        return (
            <div className="fl-collection-status" role="alert">
                <p>{error}</p>
                <button
                    type="button"
                    className="button button-secondary"
                    onClick={() => setAttempt((value) => value + 1)}
                >
                    {__('Try again', 'free-library')}
                </button>
            </div>
        );
    if (!collection) return null;

    const subcollections =
        collection.display_mode === 'subcollections' ? collection.subcollections || [] : null;
    const isPreview = !subcollections && (preview.limit !== null || preview.itemIds !== null);
    const count = subcollections ? subcollections.length : items.length;
    const collectionHref = collection.permalink
        ? withShareTokenFragment(collection.permalink, shareToken)
        : '';
    const label = collection.title || __('Collection', 'free-library');

    return (
        <section
            className={`free-library-embed-collection-wrapper fl-collection-embed ${isCompact ? 'is-compact' : ''}`}
            aria-label={label}
        >
            {(showHeader || isCarousel || collectionHref) && (
                <div className="fl-collection-heading">
                    {showHeader && (
                        <div className="fl-collection-heading-copy">
                            <h3>{label}</h3>
                            {collection.description && (
                                <div
                                    className="fl-collection-description"
                                    dangerouslySetInnerHTML={{ __html: collection.description }}
                                />
                            )}
                        </div>
                    )}
                    <div className="fl-collection-controls">
                        {collectionHref && (
                            <a href={collectionHref} target="_top" rel="noopener noreferrer">
                                {isPreview
                                    ? __('View all', 'free-library')
                                    : __('View collection', 'free-library')}
                                <Icon name="arrow-right-alt2" />
                            </a>
                        )}
                        {isCarousel && count > 0 && (
                            <div className="fl-collection-arrows">
                                <button
                                    type="button"
                                    aria-label={__('Previous collection items', 'free-library')}
                                    aria-controls={trackId}
                                    disabled={!scrollState.previous}
                                    onClick={() => scroll(-1)}
                                >
                                    <Icon name="arrow-left-alt2" className="rtl:rotate-180" />
                                </button>
                                <button
                                    type="button"
                                    aria-label={__('Next collection items', 'free-library')}
                                    aria-controls={trackId}
                                    disabled={!scrollState.next}
                                    onClick={() => scroll(1)}
                                >
                                    <Icon name="arrow-right-alt2" className="rtl:rotate-180" />
                                </button>
                            </div>
                        )}
                    </div>
                </div>
            )}
            {count > 0 ? (
                <div
                    id={trackId}
                    className={isCarousel ? 'fl-collection-track' : 'fl-collection-grid'}
                    ref={isCarousel ? ref : null}
                    {...(isCarousel ? events : {})}
                    tabIndex={isCarousel ? 0 : undefined}
                    role={isCarousel ? 'region' : undefined}
                    aria-label={
                        isCarousel
                            ? sprintf(
                                  /* translators: %s: collection title. */
                                  __('%s items', 'free-library'),
                                  label,
                              )
                            : undefined
                    }
                    aria-roledescription={isCarousel ? __('carousel', 'free-library') : undefined}
                    onKeyDown={(event) => {
                        if (!isCarousel || event.target !== event.currentTarget) return;
                        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                            event.preventDefault();
                            scroll(event.key === 'ArrowRight' ? 1 : -1);
                        }
                    }}
                >
                    {subcollections
                        ? subcollections.map((child) => (
                              <article key={child.id} className="fl-collection-child">
                                  <Icon name="collection" className="text-2xl fl-text-link" />
                                  <h4>
                                      {child.permalink ? (
                                          <a
                                              // A parent secret link never opens a private
                                              // descendant automatically. Keep the plain
                                              // permalink so no credential leaks implicitly.
                                              href={child.permalink}
                                              target="_top"
                                              rel="noopener noreferrer"
                                          >
                                              {child.title}
                                          </a>
                                      ) : (
                                          child.title
                                      )}
                                  </h4>
                                  <p>
                                      {sprintf(
                                          /* translators: %s: number of items in the collection. */
                                          _n(
                                              '%s item',
                                              '%s items',
                                              child.item_count || 0,
                                              'free-library',
                                          ),
                                          String(child.item_count || 0),
                                      )}
                                  </p>
                              </article>
                          ))
                        : items.map((item) => (
                              <div key={item.id} className="fl-collection-entry">
                                  <ItemCard
                                      item={item}
                                      viewMode={isCompact ? 'compact' : 'default'}
                                      layout="vertical"
                                      useAbsoluteLinks
                                      isEmbedded
                                  />
                              </div>
                          ))}
                </div>
            ) : (
                <p className="fl-collection-status">
                    {subcollections
                        ? __('No subcollections are available.', 'free-library')
                        : isPreview
                          ? __('No items match this preview.', 'free-library')
                          : __('No items are available in this collection.', 'free-library')}
                </p>
            )}
        </section>
    );
};

export default EmbedCollection;
