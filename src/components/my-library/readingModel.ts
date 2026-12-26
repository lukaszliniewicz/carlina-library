import { getReaderLocatorLocationLabel } from './readingLocator';
import { itemPath } from '../../utils/itemPath';
import { formatShortDate } from '../../utils/date';
import { readerSharePath } from '../reader/readerShareLinks';
import type { ReadingAnnotation, ReadingProgress } from './workspaceRecords';

export const clampReadingPercent = (value: number): number =>
    Math.min(100, Math.max(0, Number.isFinite(value) ? value : 0));

export const normalizeReadingTag = (value?: string | null): string =>
    (value || '').replace(/^#+/, '').replace(/\s+/g, ' ').trim();

/** Collection filters are positive numeric IDs; anything else means all collections. */
export const getValidReadingCollectionFilter = (value?: string | null): string =>
    typeof value === 'string' && /^[1-9]\d*$/.test(value) ? value : 'all';

export type ReadingAnnotationDisplayType = ReadingAnnotation['annotation_type'];

/**
 * A highlight carrying note text reads as a note: it is badged, counted and
 * filtered as one, so the type chips account for every saved item once.
 */
export const getReadingAnnotationDisplayType = (
    annotation: ReadingAnnotation,
): ReadingAnnotationDisplayType =>
    annotation.selected_text?.trim() && annotation.note?.trim()
        ? 'note'
        : annotation.annotation_type;

export function getReadingAnnotationTags(annotation: ReadingAnnotation): string[] {
    const seen = new Set<string>();
    return (annotation.tags || []).flatMap((value) => {
        const tag = normalizeReadingTag(value);
        const key = tag.toLowerCase();
        if (!tag || seen.has(key)) return [];
        seen.add(key);
        return [tag];
    });
}

export function parseReadingAnnotationTagsInput(value: string): string[] {
    const seen = new Set<string>();
    return value
        .split(/[,;\n]+/)
        .flatMap((tagValue) => {
            const tag = normalizeReadingTag(tagValue).slice(0, 40);
            const key = tag.toLowerCase();
            if (!tag || seen.has(key)) return [];
            seen.add(key);
            return [tag];
        })
        .slice(0, 20);
}

export function getReadingDate(value?: string): Date | null {
    if (!value || value === '0000-00-00 00:00:00') return null;
    const date = new Date(value.replace(' ', 'T'));
    return Number.isNaN(date.getTime()) ? null : date;
}

export const formatReadingAnnotationDate = (value?: string): string => formatShortDate(value);

type ReadingReference = Pick<ReadingAnnotation, 'item' | 'item_id' | 'version_id'>;

/** Identities have already passed the native-number workspace admission. */
export const getReadingItemId = (record: ReadingReference): number =>
    record.item?.id || record.item_id || 0;

export function getReadingResourceKey(record: ReadingReference): string {
    const itemId = getReadingItemId(record);
    if (itemId > 0) return `item:${itemId}`;
    return record.version_id > 0 ? `version:${record.version_id}` : '';
}

export const getReadingProgressSearchText = (progress: ReadingProgress): string =>
    [
        progress.item?.title,
        progress.format,
        getReaderLocatorLocationLabel(progress.locator, progress.format),
        progress.version?.variant_label,
    ]
        .filter(Boolean)
        .join(' ');

export const getReadingAnnotationSearchText = (annotation: ReadingAnnotation): string =>
    [
        annotation.item?.title,
        annotation.annotation_type,
        annotation.selected_text,
        annotation.note,
        annotation.citation_text,
        getReadingAnnotationTags(annotation).join(' '),
    ]
        .filter(Boolean)
        .join(' ');

export const getReadingAnnotationReaderPath = (annotation: ReadingAnnotation): string =>
    annotation.version_id > 0
        ? `/reader/${annotation.version_id}?annotation=${annotation.id}`
        : itemPath(annotation.item?.slug);

/**
 * A book the member has started: a progress row, or, for a book with saved items and
 * no progress row, a start at its most recently saved item (`savedStart`).
 */
export type CurrentRead = ReadingProgress & { savedStart?: ReadingAnnotation };

/**
 * Continue reads on from saved progress, or opens at the place of the saved item it started from.
 * That place carries `resume=1`: the reader's own saved place wins over it once read, so a
 * progress row this list had not loaded (or a stale tab) is not overwritten by the note's place.
 */
export const getReadingProgressReaderPath = (progress: CurrentRead): string => {
    if (progress.version_id <= 0) return itemPath(progress.item?.slug);
    if (progress.format === 'audio') return `/listen/${progress.version_id}`;
    if (!progress.savedStart) return `/reader/${progress.version_id}`;
    const path = `/${readerSharePath(progress.version_id, progress.locator)}`;
    return path.includes('?') ? `${path}&resume=1` : path;
};
