import { useInitialViewReady } from '../hooks/useInitialViewReady';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import Icon from './Icon';
import { CardGridSkeleton, SkeletonBlock } from './ui/Skeleton';
import CollectionCover from './collections/CollectionCover';
import NewCollection from './collections/NewCollection';
import { useSettings } from '../contexts/SettingsContext';
import { readEditorSession } from '../utils/editorSession';
import { slugSegment } from '../utils/itemPath';
import { useCollectionIndexRead } from './collection-view/useCollectionIndexRead';

const PublicCollectionsList = () => {
    const settings = useSettings();
    const {
        collections,
        loaded,
        isLoading,
        error,
        requiresReload,
        hasMore,
        loadMore,
        retry,
        refresh,
    } = useCollectionIndexRead(readEditorSession(settings), settings.rest_url);
    useInitialViewReady(!isLoading || loaded);
    const [viewMode, setViewMode] = useState<'grid' | 'compact'>('grid');
    // A saved presentation updates the bootstrap; the settings context is static.
    const presentation = window.freeLibrarySettings?.presentation ?? settings?.presentation ?? null;
    const collectionCount = sprintf(
        /* translators: %s: number of currently displayed collections. */
        _n('%s collection shown', '%s collections shown', collections.length, 'free-library'),
        String(collections.length),
    );
    const presentationSummary = presentation
        ? sprintf(
              /* translators: %s: configured public catalogue name. */
              __('Explore collections in the %s.', 'free-library'),
              presentation.catalogue_name,
          )
        : null;

    if (isLoading && !loaded) {
        return (
            <div className="free-library-collections-view">
                <div aria-hidden="true" className="mb-6 space-y-3 border-b fl-border-border pb-4">
                    <SkeletonBlock className="h-8 w-56" />
                    <SkeletonBlock className="w-96 max-w-full" />
                </div>
                <CardGridSkeleton
                    label={__('Loading collections...', 'free-library')}
                    className={
                        viewMode === 'grid'
                            ? 'grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3'
                            : 'flex flex-col gap-4'
                    }
                />
            </div>
        );
    }

    return (
        <div className="free-library-collections-view">
            {/* Header & Toolbar */}
            <div className="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-4 border-b fl-border-border pb-4">
                <div>
                    <h1 className="text-2xl font-bold fl-text-text">
                        {__('Collections', 'free-library')}
                    </h1>
                    {presentation && (
                        <p className="text-sm fl-text-muted mt-1">{presentationSummary}</p>
                    )}
                    {loaded && <p className="text-sm fl-text-muted mt-1">{collectionCount}</p>}
                </div>

                <div className="flex w-full flex-wrap items-center gap-3 sm:w-auto sm:flex-shrink-0">
                    {settings.is_logged_in && <NewCollection onCreated={refresh} />}
                    <div className="flex fl-bg-surface rounded-lg shadow-sm border fl-border-control-border p-1 gap-1">
                        <button
                            type="button"
                            onClick={() => setViewMode('grid')}
                            aria-pressed={viewMode === 'grid'}
                            className={`flex-1 sm:flex-none flex items-center justify-center px-3 py-1.5 rounded-md transition-colors text-sm font-medium ${viewMode === 'grid' ? 'fl-bg-sunken fl-text-link shadow-sm' : 'fl-text-muted hover:fl-text-text hover:fl-bg-sunken'}`}
                            title={__('Grid View', 'free-library')}
                            aria-label={__('Grid View', 'free-library')}
                        >
                            <Icon name="grid-view" className="sm:mr-1.5" />
                            <span className="hidden sm:inline">{__('Grid', 'free-library')}</span>
                        </button>
                        <button
                            type="button"
                            onClick={() => setViewMode('compact')}
                            aria-pressed={viewMode === 'compact'}
                            className={`flex-1 sm:flex-none flex items-center justify-center px-3 py-1.5 rounded-md transition-colors text-sm font-medium ${viewMode === 'compact' ? 'fl-bg-sunken fl-text-link shadow-sm' : 'fl-text-muted hover:fl-text-text hover:fl-bg-sunken'}`}
                            title={__('Compact View', 'free-library')}
                            aria-label={__('Compact View', 'free-library')}
                        >
                            <Icon name="list-view" className="sm:mr-1.5" />
                            <span className="hidden sm:inline">{__('List', 'free-library')}</span>
                        </button>
                    </div>
                </div>
            </div>

            {loaded && collections.length === 0 ? (
                <div className="text-center py-20 fl-bg-sunken rounded-lg border-2 border-dashed fl-border-border">
                    <p className="fl-text-muted text-lg">
                        {__('No collections found.', 'free-library')}
                    </p>
                </div>
            ) : collections.length > 0 ? (
                <div
                    className={
                        viewMode === 'grid'
                            ? 'grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4'
                            : 'flex flex-col gap-4'
                    }
                >
                    {collections.map((col) => (
                        <Link
                            key={col.id}
                            to={`/collection/${slugSegment(col.slug)}`}
                            className={`
                                group min-w-0 fl-bg-surface border fl-border-border rounded-lg overflow-hidden hover:fl-border-control-border hover:shadow-md transition-colors
                                ${viewMode === 'compact' ? 'flex flex-row items-center p-4 h-auto' : 'flex flex-col h-full'}
                            `}
                        >
                            {/* Thumbnail */}
                            <div
                                className={`
                                relative overflow-hidden flex-shrink-0 fl-bg-sunken
                                ${viewMode === 'compact' ? 'w-16 h-16 rounded-md me-4' : 'w-full aspect-[2/1] sm:aspect-video border-b fl-border-border'}
                            `}
                            >
                                <CollectionCover
                                    collection={col}
                                    className="absolute inset-0 h-full w-full"
                                />

                                {viewMode === 'grid' && (
                                    <div className="absolute top-2 right-2 bg-gray-900/80 text-white text-xs font-bold px-2 py-1 rounded backdrop-blur-sm shadow-sm z-10">
                                        {col.item_count}
                                    </div>
                                )}
                            </div>

                            {/* Content */}
                            <div
                                className={`${viewMode === 'compact' ? 'flex-grow min-w-0 flex flex-col items-start gap-2 sm:flex-row sm:justify-between sm:items-center' : 'p-5 flex-grow flex flex-col'}`}
                            >
                                <div
                                    className={
                                        viewMode === 'compact'
                                            ? 'min-w-0 w-full sm:w-auto sm:flex-1 sm:me-4'
                                            : 'mb-3 min-w-0'
                                    }
                                >
                                    <h3
                                        className={`break-words font-bold fl-text-text group-hover:fl-text-link transition-colors ${viewMode === 'compact' ? 'text-lg' : 'text-lg mb-2'}`}
                                    >
                                        {col.title}
                                    </h3>

                                    {/* Description - Hide in compact if too long, or truncate heavily */}
                                    {col.description && viewMode === 'grid' && (
                                        <div
                                            className="fl-text-muted text-sm line-clamp-3 mb-4"
                                            dangerouslySetInnerHTML={{ __html: col.description }}
                                        />
                                    )}
                                </div>

                                {viewMode === 'compact' ? (
                                    <div className="flex-shrink-0 flex items-center gap-4 self-stretch justify-between sm:self-auto">
                                        <span className="text-xs font-medium fl-text-muted fl-bg-sunken px-2 py-1 rounded">
                                            {sprintf(
                                                /* translators: %s: number of items in the collection. */
                                                _n(
                                                    '%s item',
                                                    '%s items',
                                                    col.item_count,
                                                    'free-library',
                                                ),
                                                String(col.item_count),
                                            )}
                                        </span>
                                        <Icon
                                            name="arrow-right-alt2"
                                            className="fl-text-muted group-hover:fl-text-link"
                                        />
                                    </div>
                                ) : (
                                    <div className="mt-auto pt-4 border-t fl-border-border flex justify-between items-center">
                                        <span className="text-xs font-medium fl-text-link uppercase tracking-wide group-hover:underline">
                                            {__('View Collection', 'free-library')}
                                        </span>
                                        <Icon
                                            name="arrow-right-alt2"
                                            className="fl-text-link transform group-hover:translate-x-1 transition-transform"
                                        />
                                    </div>
                                )}
                            </div>
                        </Link>
                    ))}
                </div>
            ) : null}
            <div className="mt-6 space-y-3 text-center">
                {error && (
                    <>
                        <p role="alert">
                            {requiresReload
                                ? __(
                                      'Your session could not be verified. Reload the library to continue.',
                                      'free-library',
                                  )
                                : __('The collections could not be loaded.', 'free-library')}
                        </p>
                        <button
                            type="button"
                            onClick={requiresReload ? () => window.location.reload() : retry}
                            className="rounded border fl-border-control-border fl-bg-surface px-4 py-2 fl-text-text hover:fl-bg-sunken"
                        >
                            {requiresReload
                                ? __('Reload library', 'free-library')
                                : __('Try again', 'free-library')}
                        </button>
                    </>
                )}
                {!error && hasMore && (
                    <button
                        type="button"
                        disabled={isLoading}
                        onClick={loadMore}
                        className="rounded border fl-border-control-border fl-bg-surface px-4 py-2 fl-text-text hover:fl-bg-sunken disabled:opacity-60"
                    >
                        {__('Load more collections', 'free-library')}
                    </button>
                )}
                {isLoading && loaded && (
                    <p role="status">{__('Loading collections...', 'free-library')}</p>
                )}
            </div>
        </div>
    );
};

export default PublicCollectionsList;
