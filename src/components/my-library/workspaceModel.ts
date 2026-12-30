export type MyLibraryTab =
    | 'saved'
    | 'saved-reading'
    | 'authored'
    | 'collections'
    | 'shared'
    | 'drafts'
    | 'reading-apps'
    | 'account'
    | 'settings';
export type ReadingAnnotationFilter = 'all' | 'bookmark' | 'highlight' | 'note' | 'citation';
export type ReadingDateFilter = 'all' | 'today' | 'week' | 'month';
export type SavedBookStatusFilter = 'all' | 'in-progress' | 'annotated' | 'not-started';
export type SavedBookSortOption = 'recent' | 'title' | 'progress' | 'saved';
export type SavedReadingSortOption = 'recent' | 'resource' | 'location' | 'type';
export type CollectionSortOption = 'recent' | 'title' | 'items' | 'visibility';
export type WorkspaceVisibilityFilter = 'all' | 'public' | 'private';

const MY_LIBRARY_TAB_IDS: MyLibraryTab[] = [
    'saved',
    'saved-reading',
    'authored',
    'collections',
    'shared',
    'drafts',
    'reading-apps',
    'account',
    'settings',
];
const READING_DATE_FILTER_IDS: ReadingDateFilter[] = ['all', 'today', 'week', 'month'];
export const READING_ANNOTATION_FILTER_IDS: ReadingAnnotationFilter[] = [
    'all',
    'bookmark',
    'highlight',
    'note',
    'citation',
];
export const SAVED_BOOK_STATUS_FILTER_IDS: SavedBookStatusFilter[] = [
    'all',
    'in-progress',
    'not-started',
    'annotated',
];
export const SAVED_BOOK_SORT_OPTION_IDS: SavedBookSortOption[] = [
    'recent',
    'title',
    'progress',
    'saved',
];
export const SAVED_READING_SORT_OPTION_IDS: SavedReadingSortOption[] = [
    'recent',
    'resource',
    'location',
    'type',
];

const getValidMyLibraryTab = (value?: string | null): MyLibraryTab | null =>
    MY_LIBRARY_TAB_IDS.includes(value as MyLibraryTab) ? (value as MyLibraryTab) : null;

export const getMyLibraryTabFromSearchParams = (params: URLSearchParams): MyLibraryTab | null => {
    // The retired reading view is not a tab: its old URLs fall through to the
    // annotation deep link check below, and otherwise to My Books.
    const view = getValidMyLibraryTab(params.get('view'));
    if (view) return view;
    return params.has('annotation') || params.has('type') || params.has('tag')
        ? 'saved-reading'
        : null;
};

export const getValidReadingDateFilter = (value?: string | null): ReadingDateFilter =>
    READING_DATE_FILTER_IDS.includes(value as ReadingDateFilter)
        ? (value as ReadingDateFilter)
        : 'all';

export const getValidReadingAnnotationFilter = (value?: string | null): ReadingAnnotationFilter =>
    READING_ANNOTATION_FILTER_IDS.includes(value as ReadingAnnotationFilter)
        ? (value as ReadingAnnotationFilter)
        : 'all';

export const getValidSavedBookStatusFilter = (value?: string | null): SavedBookStatusFilter =>
    SAVED_BOOK_STATUS_FILTER_IDS.includes(value as SavedBookStatusFilter)
        ? (value as SavedBookStatusFilter)
        : 'all';

export const getValidSavedBookSortOption = (value?: string | null): SavedBookSortOption =>
    SAVED_BOOK_SORT_OPTION_IDS.includes(value as SavedBookSortOption)
        ? (value as SavedBookSortOption)
        : 'recent';

export const getValidSavedReadingSortOption = (value?: string | null): SavedReadingSortOption =>
    SAVED_READING_SORT_OPTION_IDS.includes(value as SavedReadingSortOption)
        ? (value as SavedReadingSortOption)
        : 'recent';

export const getAnnotationIdFromSearchParams = (params: URLSearchParams) => {
    const annotationId = Number(params.get('annotation'));
    return Number.isFinite(annotationId) && annotationId > 0 ? annotationId : null;
};
