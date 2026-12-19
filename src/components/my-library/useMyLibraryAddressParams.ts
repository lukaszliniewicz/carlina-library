import { useEffect, useRef } from '@wordpress/element';
import type { Dispatch, SetStateAction } from 'react';
import { normalizeReadingTag, getValidReadingCollectionFilter } from './readingModel';
import {
    getAnnotationIdFromSearchParams,
    getMyLibraryTabFromSearchParams,
    getValidReadingAnnotationFilter,
    getValidReadingDateFilter,
    getValidSavedBookSortOption,
    getValidSavedBookStatusFilter,
    getValidSavedReadingSortOption,
    type MyLibraryTab,
    type ReadingAnnotationFilter,
    type ReadingDateFilter,
    type SavedBookSortOption,
    type SavedBookStatusFilter,
    type SavedReadingSortOption,
} from './workspaceModel';

type Update<T> = Dispatch<SetStateAction<T>>;

interface MyLibraryAddressParams {
    searchParamsString: string;
    setSearchParams: (next: URLSearchParams, options?: { replace?: boolean }) => void;
    activeTab: MyLibraryTab;
    setActiveTab: Update<MyLibraryTab>;
    setSavedBookStatusFilter: Update<SavedBookStatusFilter>;
    savedBookStatusFilter: SavedBookStatusFilter;
    savedBookSortOption: SavedBookSortOption;
    setSavedBookSortOption: Update<SavedBookSortOption>;
    savedReadingSortOption: SavedReadingSortOption;
    setSavedReadingSortOption: Update<SavedReadingSortOption>;
    selectedReadingAnnotationId: number | null;
    setSelectedReadingAnnotationId: Update<number | null>;
    readingSearchTerm: string;
    setReadingSearchTerm: Update<string>;
    readingResourceFilter: string;
    setReadingResourceFilter: Update<string>;
    readingCollectionFilter: string;
    setReadingCollectionFilter: Update<string>;
    readingDateFilter: ReadingDateFilter;
    setReadingDateFilter: Update<ReadingDateFilter>;
    readingAnnotationFilter: ReadingAnnotationFilter;
    setReadingAnnotationFilter: Update<ReadingAnnotationFilter>;
    readingTagFilter: string;
    setReadingTagFilter: Update<string>;
}

/** Keep My Library's filters and selected note reflected in the route query. */
export function useMyLibraryAddressParams({
    searchParamsString,
    setSearchParams,
    activeTab,
    setActiveTab,
    setSavedBookStatusFilter,
    savedBookStatusFilter,
    savedBookSortOption,
    setSavedBookSortOption,
    savedReadingSortOption,
    setSavedReadingSortOption,
    selectedReadingAnnotationId,
    setSelectedReadingAnnotationId,
    readingSearchTerm,
    setReadingSearchTerm,
    readingResourceFilter,
    setReadingResourceFilter,
    readingCollectionFilter,
    setReadingCollectionFilter,
    readingDateFilter,
    setReadingDateFilter,
    readingAnnotationFilter,
    setReadingAnnotationFilter,
    readingTagFilter,
    setReadingTagFilter,
}: MyLibraryAddressParams) {
    const isApplyingSearchParamsRef = useRef(false);

    useEffect(() => {
        const params = new URLSearchParams(searchParamsString);
        const nextActiveTab = getMyLibraryTabFromSearchParams(params) || 'saved';
        const nextReadingSearchTerm = params.get('q') || '';
        const nextReadingResourceFilter = params.get('resource') || 'all';
        const nextReadingCollectionFilter = getValidReadingCollectionFilter(
            params.get('collection'),
        );
        const nextReadingDateFilter = getValidReadingDateFilter(params.get('date'));
        const nextReadingAnnotationFilter = getValidReadingAnnotationFilter(params.get('type'));
        const nextReadingTagFilter = normalizeReadingTag(params.get('tag') || '');
        const nextSavedBookStatusFilter = getValidSavedBookStatusFilter(params.get('status'));
        const nextSavedBookSortOption = getValidSavedBookSortOption(params.get('sort'));
        const nextSavedReadingSortOption = getValidSavedReadingSortOption(params.get('notes_sort'));
        const nextSelectedReadingAnnotationId = getAnnotationIdFromSearchParams(params);
        isApplyingSearchParamsRef.current = true;

        setActiveTab((current) => (current === nextActiveTab ? current : nextActiveTab));
        setReadingSearchTerm((current) =>
            current === nextReadingSearchTerm ? current : nextReadingSearchTerm,
        );
        setReadingResourceFilter((current) =>
            current === nextReadingResourceFilter ? current : nextReadingResourceFilter,
        );
        setReadingCollectionFilter((current) =>
            current === nextReadingCollectionFilter ? current : nextReadingCollectionFilter,
        );
        setReadingDateFilter((current) =>
            current === nextReadingDateFilter ? current : nextReadingDateFilter,
        );
        setReadingAnnotationFilter((current) =>
            current === nextReadingAnnotationFilter ? current : nextReadingAnnotationFilter,
        );
        setReadingTagFilter((current) =>
            current === nextReadingTagFilter ? current : nextReadingTagFilter,
        );
        setSavedBookStatusFilter((current) =>
            current === nextSavedBookStatusFilter ? current : nextSavedBookStatusFilter,
        );
        setSavedBookSortOption((current) =>
            current === nextSavedBookSortOption ? current : nextSavedBookSortOption,
        );
        setSavedReadingSortOption((current) =>
            current === nextSavedReadingSortOption ? current : nextSavedReadingSortOption,
        );
        setSelectedReadingAnnotationId((current) =>
            current === nextSelectedReadingAnnotationId ? current : nextSelectedReadingAnnotationId,
        );
    }, [
        searchParamsString,
        setActiveTab,
        setReadingAnnotationFilter,
        setReadingCollectionFilter,
        setReadingDateFilter,
        setReadingResourceFilter,
        setReadingSearchTerm,
        setReadingTagFilter,
        setSavedBookSortOption,
        setSavedBookStatusFilter,
        setSavedReadingSortOption,
        setSelectedReadingAnnotationId,
    ]);

    useEffect(() => {
        if (isApplyingSearchParamsRef.current) {
            isApplyingSearchParamsRef.current = false;
            return;
        }

        const nextParams = new URLSearchParams(searchParamsString);
        nextParams.delete('share_token');
        const setOrDelete = (key: string, value?: string | null) => {
            const cleanValue = (value || '').trim();
            if (cleanValue) {
                nextParams.set(key, cleanValue);
            } else {
                nextParams.delete(key);
            }
        };

        if (activeTab === 'saved') {
            nextParams.delete('view');
        } else {
            nextParams.set('view', activeTab);
        }

        if (activeTab === 'saved' || activeTab === 'saved-reading') {
            setOrDelete('q', readingSearchTerm);
        } else {
            nextParams.delete('q');
        }

        if (activeTab === 'saved-reading') {
            setOrDelete('resource', readingResourceFilter !== 'all' ? readingResourceFilter : '');
            setOrDelete(
                'collection',
                readingCollectionFilter !== 'all' ? readingCollectionFilter : '',
            );
            setOrDelete('date', readingDateFilter !== 'all' ? readingDateFilter : '');
        } else {
            nextParams.delete('resource');
            nextParams.delete('collection');
            nextParams.delete('date');
        }

        if (activeTab === 'saved') {
            setOrDelete('status', savedBookStatusFilter !== 'all' ? savedBookStatusFilter : '');
            setOrDelete('sort', savedBookSortOption !== 'recent' ? savedBookSortOption : '');
        } else {
            nextParams.delete('status');
            nextParams.delete('sort');
        }

        if (activeTab === 'saved-reading') {
            setOrDelete('type', readingAnnotationFilter !== 'all' ? readingAnnotationFilter : '');
            setOrDelete('tag', readingTagFilter);
            setOrDelete(
                'notes_sort',
                savedReadingSortOption !== 'recent' ? savedReadingSortOption : '',
            );
            setOrDelete(
                'annotation',
                selectedReadingAnnotationId ? String(selectedReadingAnnotationId) : '',
            );
        } else {
            nextParams.delete('type');
            nextParams.delete('tag');
            nextParams.delete('notes_sort');
            nextParams.delete('annotation');
        }

        if (nextParams.toString() !== searchParamsString) {
            setSearchParams(nextParams, { replace: true });
        }
    }, [
        activeTab,
        readingAnnotationFilter,
        readingCollectionFilter,
        readingDateFilter,
        readingResourceFilter,
        readingSearchTerm,
        readingTagFilter,
        savedBookSortOption,
        savedBookStatusFilter,
        savedReadingSortOption,
        selectedReadingAnnotationId,
        searchParamsString,
        setSearchParams,
    ]);
}
