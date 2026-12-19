import { __, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import Icon from '../Icon';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { getReadingAnnotationCountLabel } from './readingLabels';
import type { ReadingAnnotation } from './workspaceRecords';
import type { selectReadingResource } from './readingSelectors';

export function SavedReadingResourceContext({
    resource,
    continueDestination,
    latestSavedDestination,
    itemDestination,
    onAllResources,
}: {
    resource: NonNullable<ReturnType<typeof selectReadingResource>>;
    continueDestination: string;
    latestSavedDestination: string;
    itemDestination: string;
    onAllResources: () => void;
}) {
    const typeCounts = [
        {
            type: 'bookmark' as ReadingAnnotation['annotation_type'],
            className: 'fl-bg-sunken fl-text-text fl-border-border',
        },
        {
            type: 'highlight' as ReadingAnnotation['annotation_type'],
            className: 'fl-bg-warning-surface fl-text-warning fl-border-border',
        },
        {
            type: 'note' as ReadingAnnotation['annotation_type'],
            className: 'fl-bg-selection fl-text-link fl-border-border',
        },
        {
            type: 'citation' as ReadingAnnotation['annotation_type'],
            className: 'fl-bg-success-surface fl-text-success fl-border-border',
        },
    ];

    return (
        <section
            className="rounded-lg border fl-border-border fl-bg-selection p-4 shadow-sm"
            aria-label={__('Selected saved-note resource', 'free-library')}
        >
            <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_auto] xl:items-start">
                <div className="min-w-0">
                    <div className="mb-2 flex flex-wrap items-center gap-2">
                        <span className="rounded border fl-border-border fl-bg-surface px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider fl-text-link">
                            {__('Resource', 'free-library')}
                        </span>
                        {resource.lastReadLabel && (
                            <span className="text-xs font-medium fl-text-link">
                                {__('Last read', 'free-library')} {resource.lastReadLabel}
                            </span>
                        )}
                        {resource.lastSavedLabel && (
                            <span className="text-xs font-medium fl-text-muted">
                                {__('Last saved', 'free-library')} {resource.lastSavedLabel}
                            </span>
                        )}
                    </div>
                    <h3 className="truncate text-lg font-bold fl-text-text">{resource.title}</h3>
                    <div className="mt-3 grid gap-3 lg:grid-cols-[minmax(220px,320px)_minmax(0,1fr)]">
                        <div>
                            <div className="mb-1 flex items-center justify-between gap-3 text-xs font-semibold fl-text-muted">
                                <span>{__('Progress', 'free-library')}</span>
                                <span>
                                    {resource.latestProgress
                                        ? `${Math.round(resource.progressPercent)}%`
                                        : __('Not started', 'free-library')}
                                </span>
                            </div>
                            <div className="h-2 overflow-hidden rounded-full fl-bg-surface">
                                <div
                                    className="h-full rounded-full fl-bg-action"
                                    style={{ width: `${resource.progressPercent}%` }}
                                />
                            </div>
                            {resource.progressLocationLabel && (
                                <p className="mt-1 truncate text-xs font-medium fl-text-muted">
                                    {resource.progressLocationLabel}
                                </p>
                            )}
                        </div>
                        <div className="flex flex-wrap items-center gap-1.5 text-[11px] font-semibold">
                            <span className="rounded border fl-border-border fl-bg-surface px-2 py-1 fl-text-muted">
                                {sprintf(
                                    /* translators: 1: number of saved entries shown, 2: number of saved entries. */
                                    __('%1$d / %2$d shown', 'free-library'),
                                    resource.visibleCount,
                                    resource.savedCount,
                                )}
                            </span>
                            {typeCounts.map(
                                ({ type, className }) =>
                                    resource.annotationCounts[type] > 0 && (
                                        <Link
                                            key={type}
                                            to={`?view=saved-reading&resource=${encodeURIComponent(resource.key)}&type=${type}`}
                                            className={`rounded border px-2 py-1 transition-colors hover:fl-border-control-border hover:fl-bg-surface ${className}`}
                                        >
                                            {getReadingAnnotationCountLabel(
                                                type,
                                                resource.annotationCounts[type],
                                            )}
                                        </Link>
                                    ),
                            )}
                        </div>
                    </div>
                </div>
                <div className="flex flex-wrap gap-2 xl:justify-end">
                    {resource.continuePath && (
                        <Link to={continueDestination} className={primaryButtonClass}>
                            <Icon name="controls-play" className="mr-1 align-middle" />
                            {__('Continue', 'free-library')}
                        </Link>
                    )}
                    {resource.recentSavedPath && (
                        <Link to={latestSavedDestination} className={secondaryButtonClass}>
                            <Icon name="book-alt" className="mr-1 align-middle" />
                            {__('Open latest saved', 'free-library')}
                        </Link>
                    )}
                    {resource.itemPath && (
                        <Link to={itemDestination} className={secondaryButtonClass}>
                            <Icon name="media-document" className="mr-1 align-middle" />
                            {__('Open item', 'free-library')}
                        </Link>
                    )}
                    <button type="button" onClick={onAllResources} className={secondaryButtonClass}>
                        {__('All resources', 'free-library')}
                    </button>
                </div>
            </div>
        </section>
    );
}
