import { LibraryListItem } from '../../utils/itemListRecords';
import type { CurrentRead } from './readingModel';
import { ReadingAnnotation } from './workspaceRecords';
import {
    SAVED_BOOK_STATUS_FILTER_IDS,
    SavedBookSortOption,
    SavedBookStatusFilter,
} from './workspaceModel';

export interface SavedBookReadingSummary {
    progress: CurrentRead | null;
    annotationCount: number;
    annotationCounts: Record<ReadingAnnotation['annotation_type'], number>;
    lastAnnotationAt: string;
}

const activityTime = (value?: string | null): number => {
    if (!value || value === '0000-00-00 00:00:00') return 0;
    const time = new Date(value.replace(' ', 'T')).getTime();
    return Number.isNaN(time) ? 0 : time;
};

/**
 * Build summaries for the saved snapshot without modifying reader records. `currentReads`
 * come from `selectCurrentReads`, so a book with saved items has a start even without a
 * progress row, and the status filters below need no rule of their own.
 */
export function summarizeSavedBooks(
    items: LibraryListItem[],
    annotations: ReadingAnnotation[],
    currentReads: readonly CurrentRead[],
): Map<number, SavedBookReadingSummary> {
    const summaries = new Map<number, SavedBookReadingSummary>();
    for (const item of items) {
        summaries.set(item.id, {
            progress: null,
            annotationCount: 0,
            annotationCounts: { bookmark: 0, highlight: 0, note: 0, citation: 0 },
            lastAnnotationAt: '',
        });
    }
    for (const progress of currentReads) {
        const summary = summaries.get(progress.item?.id || progress.item_id);
        if (!summary) continue;
        const previous = activityTime(
            summary.progress?.last_read_at || summary.progress?.updated_at,
        );
        const next = activityTime(progress.last_read_at || progress.updated_at);
        if (!summary.progress || next >= previous) summary.progress = progress;
    }
    for (const annotation of annotations) {
        const summary = summaries.get(annotation.item?.id || annotation.item_id || 0);
        if (!summary) continue;
        summary.annotationCount++;
        summary.annotationCounts[annotation.annotation_type]++;
        const next = annotation.updated_at || annotation.created_at;
        if (activityTime(next) > activityTime(summary.lastAnnotationAt))
            summary.lastAnnotationAt = next;
    }
    return summaries;
}

/** Search/count once per record, then sort the matching saved snapshot stably. */
export function selectSavedBooks(
    items: LibraryListItem[],
    summaries: ReadonlyMap<number, SavedBookReadingSummary>,
    annotationSearch: ReadonlyMap<number, string>,
    search: string,
    status: SavedBookStatusFilter,
    sort: SavedBookSortOption,
) {
    const query = search.trim().toLowerCase();
    const counts: Record<SavedBookStatusFilter, number> = {
        all: 0,
        'in-progress': 0,
        annotated: 0,
        'not-started': 0,
    };
    const rows = items.flatMap((item, index) => {
        const summary = summaries.get(item.id);
        if (
            query &&
            ![
                item.title,
                item.item_author,
                item.description,
                item.terms?.type?.[0]?.name,
                item.date_created,
                annotationSearch.get(item.id),
            ]
                .filter(Boolean)
                .join(' ')
                .toLowerCase()
                .includes(query)
        )
            return [];
        const started = Boolean(summary?.progress);
        const hasAnnotations = Boolean(summary?.annotationCount);
        const matches = {
            all: true,
            'in-progress': started,
            annotated: hasAnnotations,
            'not-started': !started,
        };
        for (const key of SAVED_BOOK_STATUS_FILTER_IDS) {
            if (matches[key]) counts[key]++;
        }
        if (!matches[status]) return [];
        return [
            {
                item,
                index,
                title: item.title.trim().toLowerCase(),
                progress: Math.min(100, Math.max(0, summary?.progress?.progress_percent || 0)),
                saved: summary?.annotationCount || 0,
                activity: Math.max(
                    activityTime(summary?.progress?.last_read_at || summary?.progress?.updated_at),
                    activityTime(summary?.lastAnnotationAt),
                    activityTime(item.date_modified || item.date_created),
                ),
            },
        ];
    });
    rows.sort((a, b) => {
        if (sort === 'title') return a.title.localeCompare(b.title) || a.index - b.index;
        if (sort === 'progress' && a.progress !== b.progress) return b.progress - a.progress;
        if (sort === 'saved' && a.saved !== b.saved) return b.saved - a.saved;
        return b.activity - a.activity || a.index - b.index;
    });
    return { counts, items: rows.map(({ item }) => item) };
}
