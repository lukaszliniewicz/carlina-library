import { __, _n, _nx, _x, sprintf } from '@wordpress/i18n';
import type { ReadingAnnotationFilter } from './workspaceModel';
import type { ReadingAnnotation } from './workspaceRecords';
import { getReaderLocatorPlace } from './readingLocator';
import { getReadingAnnotationDisplayType } from './readingModel';

export const getReadingAnnotationTypeLabel = (
    annotationType: ReadingAnnotation['annotation_type'],
) => {
    if (annotationType === 'highlight')
        return _x('Highlight', 'a marked passage in the reader', 'free-library');
    if (annotationType === 'note') return __('Note', 'free-library');
    if (annotationType === 'citation') return __('Citation', 'free-library');
    return __('Bookmark', 'free-library');
};

export const getReadingAnnotationDisplayTypeLabel = (annotation: ReadingAnnotation) =>
    getReadingAnnotationTypeLabel(getReadingAnnotationDisplayType(annotation));

export const getReadingAnnotationFilterLabel = (filter: ReadingAnnotationFilter) => {
    if (filter === 'all') return __('All', 'free-library');
    if (filter === 'highlight')
        return _x('Highlights', 'filter: marked passages in the reader', 'free-library');
    if (filter === 'note') return __('Notes', 'free-library');
    if (filter === 'citation') return __('Citations', 'free-library');
    return __('Bookmarks', 'free-library');
};

export const getReadingAnnotationCountLabel = (
    annotationType: ReadingAnnotation['annotation_type'],
    count: number,
) => {
    if (annotationType === 'highlight') {
        return sprintf(
            /* translators: %d: number of passages marked in the reader. */
            _nx(
                '%d highlight',
                '%d highlights',
                count,
                'marked passages in the reader',
                'free-library',
            ),
            count,
        );
    }
    if (annotationType === 'note') {
        return sprintf(
            /* translators: %d: number of reader notes. */
            _n('%d note', '%d notes', count, 'free-library'),
            count,
        );
    }
    if (annotationType === 'citation') {
        return sprintf(
            /* translators: %d: number of saved citations. */
            _n('%d citation', '%d citations', count, 'free-library'),
            count,
        );
    }
    return sprintf(
        /* translators: %d: number of reader bookmarks. */
        _n('%d bookmark', '%d bookmarks', count, 'free-library'),
        count,
    );
};

export const getReadingInProgressCountLabel = (count: number) =>
    sprintf(
        /* translators: %d: number of books the member has started reading. */
        _n('%d in progress', '%d in progress', count, 'free-library'),
        count,
    );

/** The chapter and page of a saved item; empty when the reader saved neither. */
export const getReadingAnnotationLocationLabel = (annotation: ReadingAnnotation) => {
    const { chapter, page, displayed } = getReaderLocatorPlace(annotation.locator);
    let place = '';
    if (page > 0) {
        place = chapter
            ? sprintf(
                  /* translators: %s: PDF page number, after a chapter title. */
                  __('page %s', 'free-library'),
                  String(page),
              )
            : sprintf(
                  /* translators: %s: PDF page number. */
                  __('Page %s', 'free-library'),
                  String(page),
              );
    } else if (displayed) {
        place = chapter
            ? sprintf(
                  /* translators: 1: page shown in the e-book reader, 2: number of pages, after a chapter title. */
                  __('page %1$s of %2$s', 'free-library'),
                  String(displayed.page),
                  String(displayed.total),
              )
            : sprintf(
                  /* translators: 1: page shown in the e-book reader, 2: number of pages. */
                  __('Page %1$s of %2$s', 'free-library'),
                  String(displayed.page),
                  String(displayed.total),
              );
    }
    return [chapter, place].filter(Boolean).join(' \u00b7 ');
};
