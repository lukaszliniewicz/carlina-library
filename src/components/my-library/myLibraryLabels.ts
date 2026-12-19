import { _x, __ } from '@wordpress/i18n';
import type {
    CollectionSortOption,
    ReadingDateFilter,
    SavedBookSortOption,
    SavedBookStatusFilter,
    SavedReadingSortOption,
} from './workspaceModel';

export const getReadingDateFilterLabel = (filter: ReadingDateFilter) => {
    if (filter === 'today') return __('Today', 'free-library');
    if (filter === 'week') return __('Last 7 days', 'free-library');
    if (filter === 'month') return __('Last 30 days', 'free-library');
    return __('Any time', 'free-library');
};

export const getSavedBookStatusFilterLabel = (filter: SavedBookStatusFilter) => {
    if (filter === 'in-progress') return _x('Reading', 'book status: being read', 'free-library');
    if (filter === 'annotated') return __('With notes', 'free-library');
    if (filter === 'not-started') return __('Not started', 'free-library');
    return __('All', 'free-library');
};

export const getSavedBookSortOptionLabel = (sortOption: SavedBookSortOption) => {
    if (sortOption === 'title') return __('Title', 'free-library');
    if (sortOption === 'progress') return __('Progress', 'free-library');
    if (sortOption === 'saved') return __('Most notes', 'free-library');
    return __('Recent activity', 'free-library');
};

export const getSavedReadingSortOptionLabel = (sortOption: SavedReadingSortOption) => {
    if (sortOption === 'resource') return __('Resource', 'free-library');
    if (sortOption === 'location') return __('Reader location', 'free-library');
    if (sortOption === 'type') return __('Type', 'free-library');
    return __('Recent activity', 'free-library');
};

export const getCollectionSortOptionLabel = (sortOption: CollectionSortOption) => {
    if (sortOption === 'title') return __('Title', 'free-library');
    if (sortOption === 'items') return __('Items', 'free-library');
    if (sortOption === 'visibility') return __('Visibility', 'free-library');
    return __('Recent activity', 'free-library');
};
