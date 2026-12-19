import { useCallback, useEffect, useLayoutEffect, useRef } from '@wordpress/element';
import { isReaderTocId } from './readerShareLinks';
import type { ReaderAnnotationFilter } from './readerAnnotationPresentation';
import type { ReaderAnnotation } from './readerAnnotations';
import type { ReaderContentEntry } from './readerNavigationTypes';

export interface ReaderDeepLinkActions {
    openAnnotation?: (annotation: ReaderAnnotation) => void;
    openContent?: (entry: ReaderContentEntry) => void;
}

type SearchParamsUpdate = URLSearchParams | ((current: URLSearchParams) => URLSearchParams);

const findReaderContentEntry = (
    entries: ReaderContentEntry[],
    entryId: string,
): ReaderContentEntry | null => {
    for (const entry of entries) {
        if (entry.id === entryId) return entry;
        const child = findReaderContentEntry(entry.children, entryId);
        if (child) return child;
    }
    return null;
};

interface ReaderUrlSyncOptions {
    versionId: string | undefined;
    searchParams: URLSearchParams;
    setSearchParams: (next: SearchParamsUpdate, options?: { replace?: boolean }) => void;
    setFocusedAnnotationId: (id: number | null) => void;
    setAnnotationFilter: (filter: ReaderAnnotationFilter) => void;
    setAnnotationTagFilter: (tag: string) => void;
    bookmarks: ReaderAnnotation[];
    selectionAnnotations: ReaderAnnotation[];
    isReadingStateLoading: boolean;
    contents: ReaderContentEntry[];
    /** Filled by the reader's annotation actions once they are composed. */
    deepLinkActions: { current: ReaderDeepLinkActions };
}

/**
 * Keeps the reader's focused-annotation and contents URL parameters in step
 * with the open highlight, chapter destination and deep links.
 */
export function useReaderUrlSync({
    versionId,
    searchParams,
    setSearchParams,
    setFocusedAnnotationId,
    setAnnotationFilter,
    setAnnotationTagFilter,
    bookmarks,
    selectionAnnotations,
    isReadingStateLoading,
    contents,
    deepLinkActions,
}: ReaderUrlSyncOptions) {
    const annotationSearchSetter = useRef(setSearchParams);
    useLayoutEffect(() => {
        annotationSearchSetter.current = setSearchParams;
    }, [setSearchParams]);

    const appliedUrlAnnotationIdRef = useRef<number | null>(null);
    const appliedUrlTocIdRef = useRef('');
    const urlAnnotationId = Number(
        searchParams.get('annotation') || searchParams.get('annotation_id') || 0,
    );
    const focusedUrlAnnotationId =
        Number.isFinite(urlAnnotationId) && urlAnnotationId > 0 ? urlAnnotationId : null;
    const requestedTocId = String(searchParams.get('toc') || '').trim();
    const focusedUrlTocId = isReaderTocId(requestedTocId) ? requestedTocId : '';

    const updateFocusedAnnotationParam = useCallback(
        (annotationId: number | null, removedId?: number) => {
            // The caller has already moved the reader (or retired the item):
            // its URL update must not re-enter the deep-link jump below.
            appliedUrlAnnotationIdRef.current = annotationId;
            annotationSearchSetter.current(
                (current) => {
                    if (
                        removedId !== undefined &&
                        Number(current.get('annotation') || current.get('annotation_id') || 0) !==
                            removedId
                    )
                        return current;
                    const nextParams = new URLSearchParams(current);
                    if (annotationId) {
                        nextParams.set('annotation', String(annotationId));
                        nextParams.delete('annotation_id');
                        nextParams.delete('reader_page');
                        nextParams.delete('resume');
                        nextParams.delete('cfi');
                        nextParams.delete('toc');
                    } else {
                        nextParams.delete('annotation');
                        nextParams.delete('annotation_id');
                        nextParams.delete('reader_page');
                        nextParams.delete('resume');
                        nextParams.delete('cfi');
                    }
                    return nextParams;
                },
                { replace: true },
            );
        },
        [],
    );

    const updateFocusedTocParam = useCallback(
        (tocId: string | null) => {
            // Same as the annotation parameter: the contents jump already happened.
            appliedUrlTocIdRef.current = tocId ?? '';
            const nextParams = new URLSearchParams(searchParams);
            nextParams.delete('annotation');
            nextParams.delete('annotation_id');
            nextParams.delete('reader_page');
            nextParams.delete('resume');
            nextParams.delete('cfi');
            if (tocId) {
                nextParams.set('toc', tocId);
            } else {
                nextParams.delete('toc');
            }
            setSearchParams(nextParams, { replace: true });
        },
        [searchParams, setSearchParams],
    );

    useEffect(() => {
        setFocusedAnnotationId(focusedUrlAnnotationId);
        // A value the reader put there itself is already handled; anything else
        // (a pasted or history URL) still needs its jump.
        if (appliedUrlAnnotationIdRef.current !== focusedUrlAnnotationId) {
            appliedUrlAnnotationIdRef.current = null;
        }
        if (!focusedUrlAnnotationId) {
            setAnnotationFilter('all');
            setAnnotationTagFilter('');
        }
    }, [
        focusedUrlAnnotationId,
        versionId,
        setFocusedAnnotationId,
        setAnnotationFilter,
        setAnnotationTagFilter,
    ]);

    useEffect(() => {
        if (
            !focusedUrlAnnotationId ||
            isReadingStateLoading ||
            appliedUrlAnnotationIdRef.current === focusedUrlAnnotationId
        )
            return;
        const savedAnnotation = [...bookmarks, ...selectionAnnotations].find(
            (annotation) => annotation.id === focusedUrlAnnotationId,
        );
        if (!savedAnnotation) return;

        appliedUrlAnnotationIdRef.current = focusedUrlAnnotationId;
        setAnnotationFilter('all');
        setAnnotationTagFilter('');
        deepLinkActions.current.openAnnotation?.(savedAnnotation);
    }, [
        bookmarks,
        deepLinkActions,
        focusedUrlAnnotationId,
        isReadingStateLoading,
        selectionAnnotations,
        setAnnotationFilter,
        setAnnotationTagFilter,
    ]);

    useEffect(() => {
        if (!focusedUrlTocId) {
            appliedUrlTocIdRef.current = '';
        }
    }, [focusedUrlTocId]);

    useEffect(() => {
        if (
            !focusedUrlTocId ||
            focusedUrlAnnotationId ||
            appliedUrlTocIdRef.current === focusedUrlTocId
        )
            return;

        const entry = findReaderContentEntry(contents, focusedUrlTocId);
        if (!entry?.locator) return;
        appliedUrlTocIdRef.current = focusedUrlTocId;
        deepLinkActions.current.openContent?.(entry);
    }, [contents, deepLinkActions, focusedUrlAnnotationId, focusedUrlTocId]);

    return {
        updateFocusedAnnotationParam,
        updateFocusedTocParam,
        appliedUrlAnnotationIdRef,
    };
}
