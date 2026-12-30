import { __, _x, sprintf } from '@wordpress/i18n';
import type { ReaderAnnotation } from './readerAnnotations';
import { getPdfPageFromLocator } from './locatorUtils';
import { citationHtmlToText } from '../../utils/citationText';
import { formatShortDate } from '../../utils/date';
import { getReaderNotePlainText } from './readerNoteText';

export type ReaderAnnotationFilter = 'all' | 'bookmark' | 'highlight' | 'note' | 'citation';

export const formatDateLabel = (dateValue?: string) => formatShortDate(dateValue);

const getAnnotationLocatorValue = (locator: unknown, key: string): unknown =>
    locator !== null && typeof locator === 'object' ? Reflect.get(locator, key) : undefined;

/** One reading-progress alias as a number; 0 is a valid progress, unlike an absent one. */
const progressNumber = (value: unknown): number | undefined => {
    if (typeof value === 'number') return Number.isFinite(value) ? value : undefined;
    if (typeof value === 'string' && value.trim() !== '') {
        const parsed = Number(value);
        return Number.isFinite(parsed) ? parsed : undefined;
    }
    return undefined;
};

/** The first progress alias that is a finite number, so a 0 is kept rather than lost. */
const getAnnotationProgress = (locator: unknown): number | undefined => {
    for (const key of ['progress_percent', 'percentage', 'progress'] as const) {
        const value = progressNumber(getAnnotationLocatorValue(locator, key));
        if (value !== undefined) return value;
    }
    return undefined;
};

export const getBookmarkLocationLabel = (annotation: ReaderAnnotation) => {
    const locator = annotation.locator || {};
    const page = getPdfPageFromLocator(locator);
    if (page) {
        const rawVisiblePages = getAnnotationLocatorValue(locator, 'visible_pages');
        const visiblePages = Array.isArray(rawVisiblePages) ? rawVisiblePages.filter(Boolean) : [];
        if (visiblePages.length > 1) {
            const firstVisiblePage = visiblePages[0];
            const lastVisiblePage = visiblePages[visiblePages.length - 1];
            return sprintf(
                /* translators: 1: first visible page number, 2: last visible page number. */
                __('Pages %1$s-%2$s', 'free-library'),
                String(firstVisiblePage),
                String(lastVisiblePage),
            );
        }
        /* translators: %s: page number. */
        return sprintf(__('Page %s', 'free-library'), String(page));
    }

    const progress = Number(
        getAnnotationLocatorValue(locator, 'progress_percent') ||
            getAnnotationLocatorValue(locator, 'percentage') ||
            getAnnotationLocatorValue(locator, 'progress'),
    );
    if (Number.isFinite(progress) && progress > 0) {
        /* translators: %s: reading progress percentage. */
        return sprintf(__('%s%%', 'free-library'), String(Math.round(progress)));
    }

    return __('Saved location', 'free-library');
};

const getAnnotationTypeLabel = (annotationType: ReaderAnnotation['annotation_type']) => {
    if (annotationType === 'highlight')
        return _x('Highlight', 'a marked passage in the reader', 'free-library');
    if (annotationType === 'note') return __('Note', 'free-library');
    if (annotationType === 'citation') return __('Citation', 'free-library');
    return __('Bookmark', 'free-library');
};

export const isAnchoredReaderAnnotation = (annotation: ReaderAnnotation) =>
    annotation.annotation_type === 'highlight' || Boolean((annotation.selected_text || '').trim());

export const getReaderAnnotationCategory = (
    annotation: ReaderAnnotation,
): ReaderAnnotationFilter => {
    if (annotation.annotation_type === 'bookmark') return 'bookmark';
    if (annotation.annotation_type === 'citation') return 'citation';
    if (isAnchoredReaderAnnotation(annotation)) return 'highlight';
    return 'note';
};

export const getReaderAnnotationTypeLabel = (annotation: ReaderAnnotation) => {
    if (isAnchoredReaderAnnotation(annotation)) {
        return annotation.note
            ? __('Annotated highlight', 'free-library')
            : _x('Highlight', 'a marked passage in the reader', 'free-library');
    }
    if (annotation.annotation_type === 'note') return __('Page note', 'free-library');
    return getAnnotationTypeLabel(annotation.annotation_type);
};

export const getAnnotationFilterIcon = (filter: ReaderAnnotationFilter) => {
    if (filter === 'bookmark') return 'bookmark';
    if (filter === 'highlight') return 'editor-textcolor';
    if (filter === 'note') return 'edit-page';
    if (filter === 'citation') return 'editor-quote';
    return 'list-view';
};

export const normalizeAnnotationTag = (value?: string) =>
    (value || '').replace(/^#+/, '').replace(/\s+/g, ' ').trim();

export const getAnnotationTags = (annotation: ReaderAnnotation) => {
    if (!Array.isArray(annotation.tags)) return [];

    const seen = new Set<string>();
    const tags: string[] = [];
    annotation.tags.forEach((tagValue) => {
        const tag = normalizeAnnotationTag(tagValue);
        const key = tag.toLowerCase();
        if (!tag || seen.has(key)) return;

        seen.add(key);
        tags.push(tag);
    });

    return tags;
};

export const parseAnnotationTagsInput = (value: string) => {
    const seen = new Set<string>();
    const tags: string[] = [];

    value.split(/[,;\n]+/).forEach((tagValue) => {
        const tag = normalizeAnnotationTag(tagValue).slice(0, 40);
        const key = tag.toLowerCase();
        if (!tag || seen.has(key)) return;

        seen.add(key);
        tags.push(tag);
    });

    return tags.slice(0, 20);
};

export const getReaderAnnotationCopyText = (annotation: ReaderAnnotation) => {
    const tags = getAnnotationTags(annotation);

    return [
        (annotation.selected_text || '').trim(),
        getReaderNotePlainText(annotation.note),
        citationHtmlToText(annotation.citation_text || '').trim(),
        tags.length > 0 ? `${__('Tags', 'free-library')}: ${tags.join(', ')}` : '',
    ]
        .filter(Boolean)
        .join('\n\n');
};

export const getBookmarkSortValue = (annotation: ReaderAnnotation) => {
    const locator = annotation.locator || {};
    const page = getPdfPageFromLocator(locator);
    if (page) return page;

    const progress = getAnnotationProgress(locator);
    if (progress !== undefined) return progress + 10000;

    return annotation.id + 20000;
};

export const sortBookmarks = (bookmarks: ReaderAnnotation[]) =>
    [...bookmarks].sort((a, b) => getBookmarkSortValue(a) - getBookmarkSortValue(b));

export const getAnnotationFilterLabel = (filter: ReaderAnnotationFilter) => {
    if (filter === 'all') return __('All', 'free-library');
    if (filter === 'bookmark') return __('Bookmarks', 'free-library');
    if (filter === 'highlight')
        return _x('Highlights', 'filter: marked passages in the reader', 'free-library');
    if (filter === 'note') return __('Notes', 'free-library');
    return __('Citations', 'free-library');
};
