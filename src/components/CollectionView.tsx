import { useInitialViewReady } from '../hooks/useInitialViewReady';
import { useEffect, useState, useId } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useLocation, useParams, Link } from 'react-router-dom';
import ItemCard from './ItemCard';
import CollectionCover from './collections/CollectionCover';
import EmbedModal from './modals/EmbedModal';
import ShareModal from './modals/ShareModal';
import Icon from './Icon';
import { EntityPageSkeleton } from './ui/Skeleton';
import useShareToken from '../hooks/useShareToken';
import { useSettings } from '../contexts/SettingsContext';
import { readEditorSession } from '../utils/editorSession';
import { slugSegment } from '../utils/itemPath';
import { LIBRARY_ITEM_PAGE_SIZE } from '../utils/itemListRecords';
import { sortChildItems } from '../utils/sorting';
import { useCollectionRead, type CollectionReadScope } from './collection-view/useCollectionRead';
import {
    entryScopeKey,
    readEntryControls,
    saveEntryControls,
} from './collection-view/entryControls';

interface CollectionViewProps {
    initialData?: unknown;
}

interface CollectionControls {
    scope: CollectionReadScope;
    collectionId: number | null;
    /** The history entry these controls belong to. */
    entryKey: string;
    query: string;
    sort: 'collection' | 'title' | 'newest';
    shown: number;
    embedItemId: number | null;
    shareOpen: boolean;
}
const emptyControls = (
    scope: CollectionReadScope,
    collectionId: number | null,
    entryKey: string,
): CollectionControls => ({
    scope,
    collectionId,
    entryKey,
    query: '',
    sort: 'collection',
    shown: LIBRARY_ITEM_PAGE_SIZE,
    embedItemId: null,
    shareOpen: false,
});

const CollectionView = ({ initialData }: CollectionViewProps) => {
    const { slug } = useParams();
    const { key: entryKey } = useLocation();
    const searchId = useId();
    const sortId = useId();
    const settings = useSettings();
    const session = readEditorSession(settings);
    const shareToken = useShareToken();
    const {
        scope,
        collection,
        items,
        status,
        incomplete,
        isCurrent,
        retry,
        applyVisibility,
        removeItem,
    } = useCollectionRead(initialData, slug, session, shareToken, settings.rest_url);
    useInitialViewReady(status !== 'loading');
    const collectionId = collection?.id ?? null;
    // Back from an item restores this entry's search, sort and depth.
    const scopeKey = entryScopeKey(scope);
    const startControls = (): CollectionControls => {
        const base = emptyControls(scope, collectionId, entryKey);
        const saved = readEntryControls(entryKey);
        return saved && saved.scopeKey === scopeKey && saved.collectionId === collectionId
            ? { ...base, query: saved.query, sort: saved.sort, shown: saved.shown }
            : base;
    };
    const [storedControls, setControls] = useState(startControls);
    // Controls belong to one read of one collection on one history entry; a jump
    // to another entry of the same collection (the browser's history menu) keeps
    // this view mounted but must show, and save, that entry's own controls.
    const owns = (candidate: CollectionControls) =>
        candidate.scope === scope &&
        candidate.collectionId === collectionId &&
        candidate.entryKey === entryKey;
    const controls = owns(storedControls) ? storedControls : startControls();
    const { query, sort, shown, embedItemId } = controls;
    useEffect(() => {
        if (collectionId === null) return;
        saveEntryControls(entryKey, { scopeKey, collectionId, query, sort, shown });
    }, [entryKey, scopeKey, collectionId, query, sort, shown]);
    const updateControls = (
        patch: Partial<Omit<CollectionControls, 'scope' | 'collectionId' | 'entryKey'>>,
    ) => {
        if (!isCurrent()) return;
        setControls((previous) => ({
            ...(owns(previous) ? previous : startControls()),
            ...patch,
            scope,
            collectionId,
            entryKey,
        }));
    };
    const updateSort = (value: string) => {
        if (value === 'collection' || value === 'title' || value === 'newest')
            updateControls({ sort: value });
    };

    if (status === 'loading')
        return <EntityPageSkeleton label={__('Loading...', 'free-library')} />;
    if (status === 'missing')
        return <p className="p-8 text-center">{__('Collection not found.', 'free-library')}</p>;
    if (status === 'error' || status === 'session' || !collection)
        return (
            <div className="mx-auto max-w-xl space-y-4 p-8 text-center">
                <p role="alert">
                    {status === 'session'
                        ? __(
                              'Your session could not be verified. Reload the library to continue.',
                              'free-library',
                          )
                        : __('The collection could not be loaded.', 'free-library')}
                </p>
                <button
                    type="button"
                    onClick={status === 'session' ? () => window.location.reload() : retry}
                    className="rounded border fl-border-border fl-bg-surface px-4 py-2 fl-text-text hover:fl-bg-sunken"
                >
                    {status === 'session'
                        ? __('Reload library', 'free-library')
                        : __('Try again', 'free-library')}
                </button>
            </div>
        );

    const canShare = collection.capabilities.share;
    const canManage = collection.capabilities.manage;
    const showShareButton = session.isLoggedIn && canShare;
    const isShareOpen = controls.shareOpen && showShareButton;

    // Subcollections and direct items are independent sections. A collection
    // in subcollections mode may still carry direct items (notably shared
    // collections), so never hide items behind the subcollection ternary.
    const subcollections =
        collection.display_mode === 'subcollections' && collection.subcollections.length > 0
            ? collection.subcollections
            : null;

    const needle = query.trim().toLocaleLowerCase();
    const visibleItems = items.filter(
        (item) =>
            !needle ||
            [
                item.title,
                item.description,
                item.item_author,
                ...item.authors_full.flatMap((author) => [author.name, author.display_name]),
            ]
                .filter(Boolean)
                .join(' ')
                .replace(/<[^>]*>/g, ' ')
                .toLocaleLowerCase()
                .includes(needle),
    );
    if (sort === 'title') visibleItems.sort((a, b) => a.title.localeCompare(b.title));
    if (sort === 'newest')
        // Publication date, the date the cards show; unparseable dates stay last.
        visibleItems.splice(
            0,
            visibleItems.length,
            ...sortChildItems(visibleItems, 'date', 'desc'),
        );
    const totalItems = collection.item_count;
    const itemCount = sprintf(
        /* translators: %s: number of visible collection items. */
        _n('%s item', '%s items', totalItems, 'free-library'),
        String(totalItems),
    );

    return (
        <div className="fl-collection-page max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 font-sans">
            <nav
                aria-label={__('Breadcrumb', 'free-library')}
                className="mb-6 flex flex-wrap items-center gap-2 text-sm fl-text-muted"
            >
                <Link to="/" className="hover:fl-text-link">
                    {__('Catalogue', 'free-library')}
                </Link>
                <span aria-hidden="true">/</span>
                <Link to="/collections" className="hover:fl-text-link">
                    {__('Collections', 'free-library')}
                </Link>
                <span aria-hidden="true">/</span>
                <span aria-current="page" className="min-w-0 truncate">
                    {collection.title}
                </span>
            </nav>

            <header className="mb-8 grid grid-cols-[6rem_minmax(0,1fr)] gap-4 border-b fl-border-border pb-7 sm:grid-cols-[12rem_minmax(0,1fr)] sm:gap-7">
                <CollectionCover
                    collection={collection}
                    items={items}
                    className="aspect-[4/5] rounded-lg border fl-border-border shadow-sm"
                />
                <div className="min-w-0">
                    <div className="mb-3 flex flex-wrap items-center gap-2 text-xs fl-text-muted">
                        <span>{itemCount}</span>
                        {collection.visibility === 'private' && (
                            <span className="inline-flex items-center gap-1 rounded border fl-border-border px-2 py-0.5">
                                <Icon name="lock" className="h-3 w-3" />
                                {__('Private', 'free-library')}
                            </span>
                        )}
                    </div>
                    <h1 className="m-0 text-2xl font-bold leading-tight fl-text-text sm:text-3xl lg:text-4xl">
                        {collection.title}
                    </h1>
                    {showShareButton && (
                        <button
                            type="button"
                            onClick={() => updateControls({ shareOpen: true })}
                            className="mt-4 inline-flex items-center gap-2 rounded border fl-border-border fl-bg-surface px-3 py-2 text-sm font-medium fl-text-text hover:fl-bg-sunken"
                        >
                            <Icon name="share" className="h-4 w-4" />
                            {__('Share', 'free-library')}
                        </button>
                    )}
                    {collection.description && (
                        <div
                            className="mt-4 hidden max-w-3xl text-sm leading-relaxed fl-text-muted sm:block"
                            dangerouslySetInnerHTML={{ __html: collection.description }}
                        />
                    )}
                </div>
                {collection.description && (
                    <div
                        className="col-span-2 text-sm leading-relaxed fl-text-muted sm:hidden"
                        dangerouslySetInnerHTML={{ __html: collection.description }}
                    />
                )}
            </header>

            {subcollections && (
                <section className="mb-8" aria-label={__('Collections', 'free-library')}>
                    <h2 className="mb-4 text-xl font-semibold fl-text-text">
                        {__('Collections', 'free-library')}
                    </h2>
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                        {subcollections.map((sub) => (
                            <Link
                                key={sub.id}
                                to={`/collection/${slugSegment(sub.slug)}`}
                                className="group flex min-w-0 overflow-hidden rounded-lg border fl-border-border fl-bg-surface hover:fl-border-control-border"
                            >
                                <CollectionCover
                                    collection={sub}
                                    className="w-24 min-h-32 flex-shrink-0 border-e fl-border-border"
                                />
                                <div className="min-w-0 p-4">
                                    <h3 className="m-0 text-base font-semibold fl-text-text group-hover:fl-text-link">
                                        {sub.title}
                                    </h3>
                                    {sub.description && (
                                        <div
                                            className="mt-2 line-clamp-3 text-sm fl-text-muted"
                                            dangerouslySetInnerHTML={{ __html: sub.description }}
                                        />
                                    )}
                                </div>
                            </Link>
                        ))}
                    </div>
                </section>
            )}

            {items.length > 0 ? (
                <section
                    className="fl-catalogue-main"
                    aria-label={__('Collection items', 'free-library')}
                >
                    <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
                        <h2 className="m-0 text-xl font-semibold fl-text-text">
                            {__('Items', 'free-library')}
                        </h2>
                        <div className="flex w-full flex-wrap items-center gap-3 sm:w-auto">
                            <label htmlFor={searchId} className="relative min-w-0 flex-1 sm:w-64">
                                <span className="sr-only">
                                    {__('Search this collection', 'free-library')}
                                </span>
                                <input
                                    id={searchId}
                                    type="search"
                                    value={query}
                                    onChange={(event) =>
                                        updateControls({ query: event.target.value })
                                    }
                                    placeholder={__('Search this collection', 'free-library')}
                                    className="w-full rounded border fl-border-border fl-bg-surface px-3 py-2 text-sm fl-text-text"
                                />
                            </label>
                            <label htmlFor={sortId}>
                                <span className="sr-only">{__('Sort items', 'free-library')}</span>
                                <select
                                    id={sortId}
                                    value={sort}
                                    onChange={(event) => updateSort(event.target.value)}
                                    className="rounded border fl-border-border fl-bg-surface px-3 py-2 text-sm fl-text-text"
                                >
                                    <option value="collection">
                                        {__('Collection order', 'free-library')}
                                    </option>
                                    <option value="title">{__('Title', 'free-library')}</option>
                                    <option value="newest">
                                        {__('Newest first', 'free-library')}
                                    </option>
                                </select>
                            </label>
                        </div>
                    </div>
                    {needle && (
                        <p role="status" className="mb-4 text-sm fl-text-muted">
                            {sprintf(
                                /* translators: %s: number of search results. */
                                _n(
                                    '%s matching item',
                                    '%s matching items',
                                    visibleItems.length,
                                    'free-library',
                                ),
                                String(visibleItems.length),
                            )}
                        </p>
                    )}
                    {incomplete && (
                        <div
                            role="status"
                            className="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border fl-border-border fl-bg-warning-surface px-4 py-3 text-sm fl-text-warning"
                        >
                            <span>{__('Some items could not be loaded.', 'free-library')}</span>
                            <button
                                type="button"
                                onClick={retry}
                                className="font-semibold underline"
                            >
                                {__('Try again', 'free-library')}
                            </button>
                        </div>
                    )}
                    <div className="fl-catalogue-cards">
                        {visibleItems.slice(0, shown).map((item) => (
                            <ItemCard
                                key={item.id}
                                item={item}
                                viewMode="default"
                                layout="horizontal"
                                catalogueCard
                                onEmbed={() => updateControls({ embedItemId: item.id })}
                                onRemove={() => removeItem(item.id)}
                            />
                        ))}
                    </div>
                    {visibleItems.length > shown && (
                        <div className="mt-6 text-center">
                            <button
                                type="button"
                                onClick={() =>
                                    updateControls({ shown: shown + LIBRARY_ITEM_PAGE_SIZE })
                                }
                                className="rounded border fl-border-border fl-bg-surface px-4 py-2 fl-text-text hover:fl-bg-sunken"
                            >
                                {__('Show more', 'free-library')}
                            </button>
                        </div>
                    )}
                    {!visibleItems.length && (
                        <p className="rounded-lg border fl-border-border p-6 text-center fl-text-muted">
                            {__('No items match your search.', 'free-library')}
                        </p>
                    )}
                </section>
            ) : (
                !subcollections && (
                    <p className="rounded-lg border fl-border-border p-8 text-center fl-text-muted">
                        {__('This collection has no items.', 'free-library')}
                    </p>
                )
            )}

            {embedItemId && (
                <EmbedModal
                    isOpen={true}
                    itemId={embedItemId}
                    onClose={() => updateControls({ embedItemId: null })}
                />
            )}

            {isShareOpen && collection.slug && (
                <ShareModal
                    isOpen={true}
                    onClose={() => updateControls({ shareOpen: false })}
                    entityId={collection.id}
                    entityType="collection"
                    entityTitle={collection.title}
                    entitySlug={collection.slug}
                    {...(collection.visibility === null
                        ? {}
                        : { visibility: collection.visibility })}
                    onVisibilityChange={(visibility) => applyVisibility(collection.id, visibility)}
                    canManageAccess={canShare}
                    canChangeVisibility={canManage}
                    existingToken={shareToken}
                />
            )}
        </div>
    );
};

export default CollectionView;
