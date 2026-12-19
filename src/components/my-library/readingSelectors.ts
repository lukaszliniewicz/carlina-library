import { itemPath } from '../../utils/itemPath';
import {
    getReaderLocatorPercent,
    getReadingProgressLocationLabel,
    getReadingAnnotationLocationSortKey,
} from './readingLocator';
import {
    type CurrentRead,
    clampReadingPercent,
    formatReadingAnnotationDate,
    getReadingAnnotationDisplayType,
    getReadingAnnotationReaderPath,
    getReadingAnnotationSearchText,
    getReadingAnnotationTags,
    getReadingDate,
    getReadingItemId,
    getReadingProgressReaderPath,
    getReadingProgressSearchText,
    getReadingResourceKey,
    normalizeReadingTag,
} from './readingModel';
import {
    READING_ANNOTATION_FILTER_IDS,
    ReadingAnnotationFilter,
    ReadingDateFilter,
    SavedReadingSortOption,
} from './workspaceModel';
import type { ReadingAnnotation, ReadingProgress } from './workspaceRecords';

const annotationTime = (annotation: ReadingAnnotation): string =>
    annotation.updated_at || annotation.created_at;
const progressTime = (progress: ReadingProgress): string =>
    progress.last_read_at || progress.updated_at;
const activityTime = (value: string): number => getReadingDate(value)?.getTime() || 0;
const createTypeCounts = (): Record<ReadingAnnotation['annotation_type'], number> => ({
    bookmark: 0,
    highlight: 0,
    note: 0,
    citation: 0,
});

/** Sort a validated reading snapshot stably, computing metadata once per row. */
export function sortSavedReadingAnnotations(
    annotations: readonly ReadingAnnotation[],
    option: SavedReadingSortOption,
    untitledResource: string,
): ReadingAnnotation[] {
    const rows = annotations.map((annotation, index) => {
        const type = READING_ANNOTATION_FILTER_IDS.indexOf(
            getReadingAnnotationDisplayType(annotation),
        );
        return {
            annotation,
            index,
            title: (annotation.item?.title || untitledResource).trim().toLowerCase(),
            location: getReadingAnnotationLocationSortKey(annotation),
            time: activityTime(annotationTime(annotation)),
            type: type >= 0 ? type : READING_ANNOTATION_FILTER_IDS.length,
        };
    });
    rows.sort((a, b) => {
        if (option === 'resource')
            return (
                a.title.localeCompare(b.title) ||
                a.location.localeCompare(b.location) ||
                a.index - b.index
            );
        if (option === 'location')
            return (
                a.location.localeCompare(b.location) ||
                a.title.localeCompare(b.title) ||
                a.index - b.index
            );
        if (option === 'type')
            return (
                a.type - b.type ||
                a.title.localeCompare(b.title) ||
                a.location.localeCompare(b.location) ||
                a.index - b.index
            );
        return b.time - a.time || a.index - b.index;
    });
    return rows.map(({ annotation }) => annotation);
}

interface ReadingResourceOption {
    key: string;
    title: string;
    progressCount: number;
    annotationCount: number;
}

/** Options describe the loaded snapshot, with progress titles retaining precedence. */
export function buildReadingResourceOptions(
    annotations: readonly ReadingAnnotation[],
    progressRows: readonly ReadingProgress[],
    untitledResource: string,
): ReadingResourceOption[] {
    const options = new Map<string, ReadingResourceOption>();
    const add = (
        record: ReadingAnnotation | ReadingProgress,
        counter: 'progressCount' | 'annotationCount',
    ) => {
        const key = getReadingResourceKey(record);
        if (!key) return;
        const option = options.get(key) || {
            key,
            title: record.item?.title || untitledResource,
            progressCount: 0,
            annotationCount: 0,
        };
        option[counter]++;
        options.set(key, option);
    };
    for (const row of progressRows) add(row, 'progressCount');
    for (const row of annotations) add(row, 'annotationCount');
    return [...options.values()].sort((a, b) => a.title.localeCompare(b.title));
}

export function buildReadingAnnotationSearchIndex(
    annotations: readonly ReadingAnnotation[],
): Map<number, string> {
    const texts = new Map<number, string[]>();
    for (const annotation of annotations) {
        const itemId = getReadingItemId(annotation);
        if (!itemId) continue;
        const entries = texts.get(itemId) || [];
        entries.push(getReadingAnnotationSearchText(annotation));
        texts.set(itemId, entries);
    }
    return new Map([...texts].map(([id, entries]) => [id, entries.join(' ')]));
}

interface ReadingActivityFilters {
    collectionId: string;
    collectionItemIds: ReadonlySet<number> | null;
    resource: string;
    date: ReadingDateFilter;
    search: string;
    type: ReadingAnnotationFilter;
    tag: string;
    /**
     * Complete per-type counts from the server for the same filters, with the
     * active type ignored. They keep every chip while only one type is loaded.
     */
    serverCounts?: ReadingTypeCounts | null;
}

/** Counts of the displayed annotation types, as the reading list reports them. */
export type ReadingTypeCounts = Record<'bookmark' | 'citation' | 'highlight' | 'note', number>;

function matchesDate(value: string, filter: ReadingDateFilter, now: Date): boolean {
    if (filter === 'all') return true;
    const date = getReadingDate(value);
    if (!date) return false;
    if (filter === 'today')
        return (
            date.getFullYear() === now.getFullYear() &&
            date.getMonth() === now.getMonth() &&
            date.getDate() === now.getDate()
        );
    const days = filter === 'week' ? 7 : 30;
    return date.getTime() >= now.getTime() - days * 24 * 60 * 60 * 1000;
}

/** Tags/counts have deliberately different scopes; neither claims an unread page. */
export function selectReadingActivities(
    annotations: readonly ReadingAnnotation[],
    progressRows: readonly CurrentRead[],
    filters: ReadingActivityFilters,
    now: Date = new Date(),
) {
    const search = filters.search.trim().toLowerCase();
    const tagFilter = normalizeReadingTag(filters.tag).toLowerCase();
    const matchesBase = (
        record: ReadingAnnotation | ReadingProgress,
        date: string,
        searchText: string,
    ) =>
        (filters.collectionId === 'all' ||
            Boolean(filters.collectionItemIds?.has(getReadingItemId(record)))) &&
        (filters.resource === 'all' || getReadingResourceKey(record) === filters.resource) &&
        matchesDate(date, filters.date, now) &&
        (!search || searchText.toLowerCase().includes(search));
    const progress = progressRows.filter((record) =>
        matchesBase(
            record,
            progressTime(record),
            search ? getReadingProgressSearchText(record) : '',
        ),
    );
    const counts = { all: 0, ...createTypeCounts() };
    const tagCounts = new Map<string, { tag: string; count: number }>();
    const selected: ReadingAnnotation[] = [];
    for (const annotation of annotations) {
        if (
            !matchesBase(
                annotation,
                annotationTime(annotation),
                search ? getReadingAnnotationSearchText(annotation) : '',
            )
        )
            continue;
        const displayType = getReadingAnnotationDisplayType(annotation);
        const typeMatches = filters.type === 'all' || displayType === filters.type;
        const tags = getReadingAnnotationTags(annotation);
        // Suggestions ignore the active tag; type counts ignore the active type.
        if (typeMatches)
            for (const tag of tags) {
                const key = tag.toLowerCase();
                const entry = tagCounts.get(key) || { tag, count: 0 };
                entry.count++;
                tagCounts.set(key, entry);
            }
        if (tagFilter && !tags.some((tag) => tag.toLowerCase() === tagFilter)) continue;
        counts.all++;
        counts[displayType]++;
        if (typeMatches) selected.push(annotation);
    }
    const tagSummaries = [...tagCounts.values()].sort(
        (a, b) => b.count - a.count || a.tag.localeCompare(b.tag),
    );
    if (filters.serverCounts) {
        // Keep the larger of the loaded rows and the server's complete count:
        // a stale server answer can then only add a chip, never hide one.
        let everyType = 0;
        for (const type of ['bookmark', 'citation', 'highlight', 'note'] as const) {
            counts[type] = Math.max(counts[type], filters.serverCounts[type]);
            everyType += counts[type];
        }
        counts.all = Math.max(counts.all, everyType);
    }
    return { progress, annotations: selected, counts, tagSummaries };
}

export function groupReadingAnnotations(
    annotations: readonly ReadingAnnotation[],
    untitledResource: string,
) {
    const groups = new Map<
        string,
        { key: string; title: string; annotations: ReadingAnnotation[] }
    >();
    for (const annotation of annotations) {
        const key = getReadingResourceKey(annotation) || `annotation:${annotation.id}`;
        const group = groups.get(key) || {
            key,
            title: annotation.item?.title || untitledResource,
            annotations: [],
        };
        group.annotations.push(annotation);
        groups.set(key, group);
    }
    return [...groups.values()].sort((a, b) => a.title.localeCompare(b.title));
}

/**
 * My Library's one rule for a started book: it has a progress row, or the member saved
 * a note, highlight, bookmark or citation in it. A book with saved items and no progress
 * row starts at its most recently saved item. Several formats of one book collapse to
 * the most recently read row. Newest activity first, as the server orders progress.
 */
export function selectCurrentReads(
    progressRows: readonly ReadingProgress[],
    annotations: readonly ReadingAnnotation[],
): CurrentRead[] {
    // One card per book, not per format: the EPUB and PDF rows of one item share
    // its resource key, so the most recently read row carries the card.
    const groupedProgress = new Map<string, ReadingProgress>();
    for (const row of progressRows) {
        const key = getReadingResourceKey(row) || `progress:${row.id}`;
        const previous = groupedProgress.get(key);
        if (!previous || activityTime(progressTime(row)) > activityTime(progressTime(previous)))
            groupedProgress.set(key, row);
    }
    const uniqueProgress = [...groupedProgress.values()];
    const withProgress = new Set(progressRows.map(getReadingResourceKey));
    const latest = new Map<string, ReadingAnnotation>();
    for (const annotation of annotations) {
        const key = getReadingResourceKey(annotation);
        if (!key || withProgress.has(key)) continue;
        const previous = latest.get(key);
        if (
            !previous ||
            activityTime(annotationTime(annotation)) > activityTime(annotationTime(previous))
        )
            latest.set(key, annotation);
    }
    const starts = [...latest.values()].map((annotation): CurrentRead => ({
        id: 0,
        item_id: getReadingItemId(annotation),
        version_id: annotation.version_id,
        format: annotation.format,
        locator: annotation.locator,
        progress_percent: getReaderLocatorPercent(annotation.locator),
        last_read_at: annotationTime(annotation),
        created_at: annotation.created_at,
        updated_at: annotation.updated_at,
        ...(annotation.item ? { item: annotation.item } : {}),
        savedStart: annotation,
    }));
    return [...uniqueProgress, ...starts]
        .map((record, index) => ({ record, index, time: activityTime(progressTime(record)) }))
        .sort((a, b) => b.time - a.time || a.index - b.index)
        .map(({ record }) => record);
}

/** A stable list key: a start taken from a saved item has no progress row id of its own. */
export const getCurrentReadKey = (read: CurrentRead): string =>
    read.savedStart ? `saved-${read.savedStart.id}` : `progress-${read.id}`;

function latestRecord<T>(records: readonly T[], date: (record: T) => string): T | null {
    let latest: T | null = null;
    let latestTime = -Infinity;
    for (const record of records) {
        const time = activityTime(date(record));
        if (latest === null || time > latestTime) {
            latest = record;
            latestTime = time;
        }
    }
    return latest;
}

export function selectReadingResource(
    annotations: readonly ReadingAnnotation[],
    progress: readonly CurrentRead[],
    options: readonly ReadingResourceOption[],
    resource: string,
    visibleCount: number,
    untitledResource: string,
) {
    if (resource === 'all') return null;
    const notes = annotations.filter((record) => getReadingResourceKey(record) === resource);
    const reads = progress.filter((record) => getReadingResourceKey(record) === resource);
    if (!notes.length && !reads.length) return null;
    const annotationCounts = createTypeCounts();
    for (const note of notes) annotationCounts[getReadingAnnotationDisplayType(note)]++;
    const latestProgress = latestRecord(reads, progressTime);
    const latestAnnotation = latestRecord(notes, annotationTime);
    const title =
        latestProgress?.item?.title ||
        latestAnnotation?.item?.title ||
        options.find((option) => option.key === resource)?.title ||
        untitledResource;
    const slug = latestProgress?.item?.slug || latestAnnotation?.item?.slug || '';
    return {
        key: resource,
        title,
        itemPath: itemPath(slug),
        continuePath: latestProgress ? getReadingProgressReaderPath(latestProgress) : '',
        recentSavedPath: latestAnnotation ? getReadingAnnotationReaderPath(latestAnnotation) : '',
        latestProgress,
        latestAnnotation,
        progressPercent: latestProgress ? clampReadingPercent(latestProgress.progress_percent) : 0,
        progressLocationLabel: latestProgress
            ? getReadingProgressLocationLabel(latestProgress)
            : '',
        lastReadLabel: latestProgress
            ? formatReadingAnnotationDate(progressTime(latestProgress))
            : '',
        lastSavedLabel: latestAnnotation
            ? formatReadingAnnotationDate(annotationTime(latestAnnotation))
            : '',
        savedCount: notes.length,
        visibleCount,
        annotationCounts,
    };
}

/** The member's current reads with somewhere to open, newest first. */
export function selectNavigableCurrentReads(
    progress: readonly CurrentRead[],
    limit: number,
): CurrentRead[] {
    return progress
        .filter((record) => Boolean(getReadingProgressReaderPath(record)))
        .map((record, index) => ({ record, index, time: activityTime(progressTime(record)) }))
        .sort((a, b) => b.time - a.time || a.index - b.index)
        .slice(0, limit)
        .map(({ record }) => record);
}
