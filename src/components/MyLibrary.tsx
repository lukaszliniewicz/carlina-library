import { heldBySpeech, unlessSpoken } from '../speech/speaking';
import type { LibraryListItem } from '../utils/itemListRecords';
import { getLoginUrl } from '../utils/libraryAccess';
import AccountMenu from './AccountMenu';
import LibraryName from './LibraryName';
import AppearanceControl from './appearance/AppearanceControl';
import CreateCollectionDialog, {
    type CollectionSeedBook,
} from './my-library/CreateCollectionDialog';
import ReaderFormatChooser from './reader/ReaderFormatChooser';
import ShareModal from './modals/ShareModal';
import type { ActionReadingCopy } from './item-view/itemActionFiles';
import { deleteCollection } from '../services/collectionDeletion';
import { useState, useEffect, useCallback, useMemo, useRef } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { useHref, useSearchParams } from 'react-router-dom';
import { withLibraryReturn } from '../utils/libraryReturn';
import useAuth from '../hooks/useAuth';
import { useCollectionCreation } from '../hooks/useCollectionCreation';
import EditCollectionModal from './modals/EditCollectionModal';
import Modal from './Modal';
import Icon from './Icon';
import SearchableFilter from './ui/SearchableFilter';
import FilterChip from './ui/FilterChip';
import SelectField from './ui/SelectField';
import SelectionBar from './my-library/SelectionBar';
import {
    dangerButtonClass,
    primaryButtonClass,
    quietButtonClass,
    secondaryButtonClass,
} from './ui/buttonStyles';
import { WorkspaceSkeleton } from './ui/Skeleton';
import useShareToken from '../hooks/useShareToken';
import { useNotifications } from '../contexts/NotificationsContext';
import { useSettings } from '../contexts/SettingsContext';
import { BOOKMARKS_CHANGED, isBookmarkChange, setBookmarkState } from '../services/bookmarks';
import { useWorkspaceRead } from './my-library/useWorkspaceRead';
import { useListScrollMemory } from './my-library/useListScrollMemory';
import { useSavedBookCollection } from './my-library/useSavedBookCollection';
import {
    COLLECTION_MEMBERSHIP_LIMIT,
    CollectionMembershipFollowupError,
    mutateCollectionMembership,
} from '../services/collectionMembership';
import {
    formatReadingAnnotationsAsMarkdown,
    readAnnotationExport,
    ReadingExportLimitError,
    readingExportFileName,
} from './my-library/readingExport';
import { ReadingExportRequest, useReadingExport } from './my-library/useReadingExport';
import { readReadingReply, useReadingPagination } from './my-library/useReadingPagination';
import { useLibrarySidebarResize } from './my-library/useLibrarySidebarResize';
import { WorkspaceSidebar, WorkspaceSidebarTab } from './my-library/WorkspaceSidebar';
import {
    deleteReadingAnnotationById,
    useReadingAnnotationDeletion,
} from './my-library/useReadingAnnotationDeletion';
import { useDelayedAnnotationDeletion } from '../hooks/useDelayedAnnotationDeletion';
import { sendReaderAnnotationDeletion } from './reader/readerAnnotationDeletion';
import { ReaderToast, type ReaderToastMessage } from './ui/ReaderToast';
import {
    ReadingAnnotationChange,
    useReadingAnnotationSave,
} from './my-library/useReadingAnnotationSave';
import { READING_PAGE_SIZE, WorkspaceFamily, WorkspaceSnapshot } from './my-library/workspaceRead';
import { readWorkspaceCollectionItemIds } from './my-library/workspaceCollections';
import { selectWorkspaceCollections } from './my-library/collectionSelectors';
import { selectSavedBooks, summarizeSavedBooks } from './my-library/savedBookSelectors';
import { getReadingAnnotationFilterLabel } from './my-library/readingLabels';
import {
    buildReadingAnnotationSearchIndex,
    buildReadingResourceOptions,
    groupReadingAnnotations,
    selectCurrentReads,
    selectReadingActivities,
    selectNavigableCurrentReads,
    selectReadingResource,
    sortSavedReadingAnnotations,
    type ReadingTypeCounts,
} from './my-library/readingSelectors';
import {
    getReadingAnnotationDisplayType,
    getReadingAnnotationTags,
    getValidReadingCollectionFilter,
    normalizeReadingTag,
    parseReadingAnnotationTagsInput,
} from './my-library/readingModel';
import {
    ReadingAnnotation,
    ReadingProgress,
    readReadingAnnotations,
    readWorkspaceProfileSettings,
    WorkspaceCollection,
    WorkspaceProfileSettings,
} from './my-library/workspaceRecords';
import {
    CollectionSortOption,
    getAnnotationIdFromSearchParams,
    getMyLibraryTabFromSearchParams,
    getValidReadingAnnotationFilter,
    getValidReadingDateFilter,
    getValidSavedBookSortOption,
    getValidSavedBookStatusFilter,
    getValidSavedReadingSortOption,
    MyLibraryTab,
    ReadingAnnotationFilter,
    ReadingDateFilter,
    SAVED_READING_SORT_OPTION_IDS,
    SavedBookSortOption,
    SavedBookStatusFilter,
    SavedReadingSortOption,
    WorkspaceVisibilityFilter,
} from './my-library/workspaceModel';
import {
    persistLibrarySidebarWidth,
    readLibrarySidebarWidth,
} from './my-library/workspacePreferences';
import {
    ensureLibraryWorkspaceShellStyles,
    LIBRARY_WORKSPACE_BODY_CLASS,
    LIBRARY_WORKSPACE_HOST_CLASS,
} from './my-library/myLibraryShellStyles';
import { useMyLibraryAddressParams } from './my-library/useMyLibraryAddressParams';
import {
    libraryListRoute,
    resolveLibraryDestination as resolveLibraryDestinationAt,
} from './my-library/listAddress';
import SavedReadingCard from './my-library/SavedReadingCard';
import { ReaderNoteDismissContext, useReaderNoteDismissGuard } from './reader/ReaderNoteDismiss';
import SavedBooksTab from './my-library/SavedBooksTab';
import SavedReadingTab from './my-library/SavedReadingTab';
import AuthoredTab from './my-library/AuthoredTab';
import CollectionsTab from './my-library/CollectionsTab';
import SharedTab from './my-library/SharedTab';
import DraftsTab from './my-library/DraftsTab';
import AccountTab from './my-library/AccountTab';
import ReadingAppsTab from './my-library/ReadingAppsTab';
import SettingsTab from './my-library/SettingsTab';
import {
    getReadingDateFilterLabel,
    getSavedReadingSortOptionLabel,
} from './my-library/myLibraryLabels';
import type { WorkspaceItemSortOption } from './my-library/WorkspaceItemSortSelect';

interface MyLibraryProps {
    userId?: number | undefined;
    routeBaseUrl?: string | undefined;
}

type BulkReadingAction = 'copy' | 'download' | 'tag' | null;

const matchesTitleSearch =
    (term: string) =>
    (item: LibraryListItem): boolean =>
        !term.trim() || item.title.toLowerCase().includes(term.trim().toLowerCase());

const sortItemsByOption =
    (option: WorkspaceItemSortOption) =>
    (items: LibraryListItem[]): LibraryListItem[] =>
        option === 'title' ? [...items].sort((a, b) => a.title.localeCompare(b.title)) : items;

const MyLibrary = ({ userId, routeBaseUrl }: MyLibraryProps) => {
    const { notify, confirm } = useNotifications();
    const settings = useSettings();
    const { userId: currentUserId, isLoggedIn } = useAuth();
    const [searchParams, setSearchParams] = useSearchParams();
    const shareToken = useShareToken();
    const searchParamsString = searchParams.toString();
    const hasInitialWorkspaceView = useRef(Boolean(getMyLibraryTabFromSearchParams(searchParams)));
    const initialTabHeuristicApplied = useRef(false);
    const resolveLibraryDestination = useCallback(
        (destination: string) => resolveLibraryDestinationAt(routeBaseUrl, destination),
        [routeBaseUrl],
    );
    // Plain links leave the app's router, which would have put the Library page in front.
    const libraryPageUrl = settings.library_page_url;
    const resolvePlainDestination = useCallback(
        (destination: string) =>
            resolveLibraryDestinationAt(routeBaseUrl || libraryPageUrl, destination),
        [libraryPageUrl, routeBaseUrl],
    );
    // Reader links carry this list's address so "Back to My Library" returns to it as it was.
    // Embedded in a profile, the reader can only return to the Library's own My Library page.
    const listRoute = libraryListRoute(searchParamsString);
    const listHref = useHref(listRoute);
    const listAddress = routeBaseUrl
        ? resolveLibraryDestinationAt(routeBaseUrl, listRoute)
        : listHref;
    const listAddressRef = useRef(listAddress);
    listAddressRef.current = listAddress;
    const readerDestination = useCallback(
        (readerPath: string) =>
            resolveLibraryDestinationAt(
                routeBaseUrl,
                withLibraryReturn(readerPath, listAddressRef.current),
            ),
        [routeBaseUrl],
    );

    // Determine target user (prop overrides logged in user for viewing others' profiles)
    const targetUserId = userId || (isLoggedIn ? currentUserId : 0);
    const hasReadingApps = settings.reading_apps === true;
    const hasAccount = settings.accounts_here === true;
    const isOwner =
        isLoggedIn &&
        Number.isSafeInteger(currentUserId) &&
        currentUserId > 0 &&
        currentUserId === targetUserId;

    const [activeTab, setActiveTab] = useState<MyLibraryTab>(
        () => getMyLibraryTabFromSearchParams(searchParams) || 'saved',
    );
    const [isLibrarySidebarCollapsed, setIsLibrarySidebarCollapsed] = useState(false);
    const [librarySidebarWidth, setLibrarySidebarWidth] = useState(readLibrarySidebarWidth);
    const [resourceFilter, setResourceFilter] = useState<WorkspaceVisibilityFilter>('all');
    const [collectionFilter, setCollectionFilter] = useState<WorkspaceVisibilityFilter>('all');
    const [collectionSearchTerm, setCollectionSearchTerm] = useState('');
    const [collectionSortOption, setCollectionSortOption] =
        useState<CollectionSortOption>('recent');
    const [resourceSearchTerm, setResourceSearchTerm] = useState('');
    const [resourceSortOption, setResourceSortOption] = useState<WorkspaceItemSortOption>('recent');
    const [sharedSearchTerm, setSharedSearchTerm] = useState('');
    const [sharedSortOption, setSharedSortOption] = useState<WorkspaceItemSortOption>('recent');
    const [draftSearchTerm, setDraftSearchTerm] = useState('');
    const [draftSortOption, setDraftSortOption] = useState<WorkspaceItemSortOption>('recent');
    const [isBooksFilterOpen, setIsBooksFilterOpen] = useState(false);
    const [isResourcesFilterOpen, setIsResourcesFilterOpen] = useState(false);
    const [isCollectionsFilterOpen, setIsCollectionsFilterOpen] = useState(false);
    const [isSharedFilterOpen, setIsSharedFilterOpen] = useState(false);
    const [isDraftsFilterOpen, setIsDraftsFilterOpen] = useState(false);
    const [readingSearchTerm, setReadingSearchTerm] = useState(() => searchParams.get('q') || '');
    const [readingResourceFilter, setReadingResourceFilter] = useState(
        () => searchParams.get('resource') || 'all',
    );
    const [readingCollectionFilter, setReadingCollectionFilter] = useState(() =>
        getValidReadingCollectionFilter(searchParams.get('collection')),
    );
    const [readingDateFilter, setReadingDateFilter] = useState<ReadingDateFilter>(() =>
        getValidReadingDateFilter(searchParams.get('date')),
    );
    const [readingAnnotationFilter, setReadingAnnotationFilter] = useState<ReadingAnnotationFilter>(
        () => getValidReadingAnnotationFilter(searchParams.get('type')),
    );
    const [readingTagFilter, setReadingTagFilter] = useState(() =>
        normalizeReadingTag(searchParams.get('tag') || ''),
    );
    const [requestedStatusFilter, setSavedBookStatusFilter] = useState<SavedBookStatusFilter>(() =>
        getValidSavedBookStatusFilter(searchParams.get('status')),
    );
    // Reading status is the owner's own data; a visitor's list is never filtered by it.
    const savedBookStatusFilter: SavedBookStatusFilter = isOwner ? requestedStatusFilter : 'all';
    const [savedBookSortOption, setSavedBookSortOption] = useState<SavedBookSortOption>(() =>
        getValidSavedBookSortOption(searchParams.get('sort')),
    );
    const [savedReadingSortOption, setSavedReadingSortOption] = useState<SavedReadingSortOption>(
        () => getValidSavedReadingSortOption(searchParams.get('notes_sort')),
    );

    const [bookmarks, setBookmarks] = useState<LibraryListItem[]>([]);
    const [readingAnnotations, setReadingAnnotations] = useState<ReadingAnnotation[]>([]);
    const readingAnnotationsRef = useRef<ReadingAnnotation[]>([]);
    const pendingDeletionIds = useRef(new Set<number>());
    const isMountedRef = useRef(true);
    const [readingProgress, setReadingProgress] = useState<ReadingProgress[]>([]);
    const [initialReadingPageSizes, setInitialReadingPageSizes] = useState({
        annotations: 0,
        progress: 0,
    });
    const [readingCollectionItemIdsById, setReadingCollectionItemIdsById] = useState<
        Record<string, number[]>
    >({});
    const [failedReadingCollectionFilter, setFailedReadingCollectionFilter] = useState<
        string | null
    >(null);
    const [authoredItems, setAuthoredItems] = useState<LibraryListItem[]>([]);
    const [userCollections, setUserCollections] = useState<WorkspaceCollection[]>([]);
    const [sharedItems, setSharedItems] = useState<LibraryListItem[]>([]);
    const [drafts, setDrafts] = useState<LibraryListItem[]>([]);
    const [profileSettings, setProfileSettings] = useState<WorkspaceProfileSettings | null>(null);
    const [isSavingProfileVisibility, setIsSavingProfileVisibility] = useState(false);
    const [failedWorkspaceFamilies, setFailedWorkspaceFamilies] = useState<WorkspaceFamily[]>([]);
    const [truncatedWorkspaceFamilies, setTruncatedWorkspaceFamilies] = useState<WorkspaceFamily[]>(
        [],
    );
    const [readingAnnotationsTotal, setReadingAnnotationsTotal] = useState<number | null>(null);
    const [isReadingTypeReloading, setIsReadingTypeReloading] = useState(false);
    // Complete per-type counts for the current non-type filters, so every chip stays
    // while only one type is loaded. Reset whenever another filter changes.
    const [readingServerCounts, setReadingServerCounts] = useState<ReadingTypeCounts | null>(null);
    const [readingProgressTotal, setReadingProgressTotal] = useState<number | null>(null);
    const [undoToast, setUndoToast] = useState<ReaderToastMessage | null>(null);
    const undoToastId = useRef(0);
    const undoToastExpire = useRef<(() => void) | null>(null);
    const deleteFocusTarget = useRef<number | null>(null);

    const [editingCollectionId, setEditingCollectionId] = useState<number | null>(null);
    const [isCreateCollectionModalOpen, setIsCreateCollectionModalOpen] = useState(false);
    const [newCollectionTitle, setNewCollectionTitle] = useState('');
    const [newCollectionDescription, setNewCollectionDescription] = useState('');
    const [newCollectionVisibility, setNewCollectionVisibility] = useState<'private' | 'public'>(
        'private',
    );
    const [newCollectionDisplayMode, setNewCollectionDisplayMode] = useState<
        'items' | 'subcollections'
    >('items');
    const [editingReadingAnnotationId, setEditingReadingAnnotationId] = useState<number | null>(
        null,
    );
    const [editingReadingNote, setEditingReadingNote] = useState('');
    const [editingReadingCitationAnnotationId, setEditingReadingCitationAnnotationId] = useState<
        number | null
    >(null);
    const [editingReadingCitation, setEditingReadingCitation] = useState('');
    const [editingReadingTagsAnnotationId, setEditingReadingTagsAnnotationId] = useState<
        number | null
    >(null);
    const [editingReadingTags, setEditingReadingTags] = useState('');
    const [copiedReadingTargetId, setCopiedReadingTargetId] = useState<number | null>(null);
    const [selectedSavedBookIds, setSelectedSavedBookIds] = useState<number[]>([]);
    const [isSelectingBooks, setIsSelectingBooks] = useState(false);
    const [isSelectingNotes, setIsSelectingNotes] = useState(false);
    const [isRemovingBooks, setIsRemovingBooks] = useState(false);
    const [collectionSeed, setCollectionSeed] = useState<CollectionSeedBook[]>([]);
    const [startChoice, setStartChoice] = useState<{
        title: string;
        copies: readonly ActionReadingCopy[];
    } | null>(null);
    const [sharingCollectionId, setSharingCollectionId] = useState<number | null>(null);
    const [deletingCollectionId, setDeletingCollectionId] = useState<number | null>(null);
    const [isNotesFilterOpen, setIsNotesFilterOpen] = useState(false);
    // Book writes (seeding a new collection, bulk removal) stop only when My Library unmounts;
    // they never cancel one another.
    const bookWrites = useRef<AbortController | null>(null);
    useEffect(() => {
        const controller = new AbortController();
        bookWrites.current = controller;
        isMountedRef.current = true;
        return () => {
            isMountedRef.current = false;
            controller.abort();
        };
    }, []);
    const bookWriteSignal = () => bookWrites.current?.signal ?? new AbortController().signal;
    // Select and Done unmount themselves, so focus moves to what replaces them.
    // The target is focused when it mounts, which may be after a refresh shows the skeleton.
    const selectionFocus = useRef<'toolbar' | 'select' | null>(null);
    const focusOnMount = (target: 'toolbar' | 'select') => (node: HTMLElement | null) => {
        if (!node || selectionFocus.current !== target) return;
        selectionFocus.current = null;
        node.focus();
    };
    const [bulkSavedBookCollectionId, setBulkSavedBookCollectionId] = useState('');
    const [bulkSavedBookMessage, setBulkSavedBookMessage] = useState('');
    const [selectedReadingAnnotationId, setSelectedReadingAnnotationId] = useState<number | null>(
        () => getAnnotationIdFromSearchParams(searchParams),
    );
    const [selectedReadingAnnotationIds, setSelectedReadingAnnotationIds] = useState<number[]>([]);
    const [bulkReadingTags, setBulkReadingTags] = useState('');
    const [selectedReadingExportKind, setSelectedReadingExportKind] = useState<'copy' | 'download'>(
        'copy',
    );

    readingAnnotationsRef.current = readingAnnotations;

    const applyWorkspaceSnapshot = useCallback(
        (snapshot: WorkspaceSnapshot) => {
            // A family that failed keeps whatever the member already sees.
            const failed = new Set(snapshot.failedFamilies);
            // The read covers every row the workspace showed, so its list is the truth.
            if (!failed.has('bookmarks')) setBookmarks(snapshot.bookmarks);
            if (!failed.has('authoredItems')) setAuthoredItems(snapshot.authoredItems);
            if (!failed.has('sharedItems')) setSharedItems(snapshot.sharedItems);
            if (!failed.has('collections')) {
                setUserCollections(snapshot.collections);
                setReadingCollectionItemIdsById(
                    Object.fromEntries(
                        snapshot.collections.map((collection) => [
                            String(collection.id),
                            collection.item_ids,
                        ]),
                    ),
                );
            }
            if (!failed.has('profileSettings')) setProfileSettings(snapshot.profileSettings);
            if (!failed.has('drafts')) setDrafts(snapshot.drafts);
            let loadedAnnotationCount = snapshot.annotations.length;
            if (!failed.has('annotations')) {
                const pending = pendingDeletionIds.current;
                const serverAnnotations = snapshot.annotations;
                const visibleServer = serverAnnotations.filter(
                    (annotation) => !pending.has(annotation.id),
                );
                const hiddenCount = serverAnnotations.length - visibleServer.length;
                readingAnnotationsRef.current = visibleServer;
                loadedAnnotationCount = visibleServer.length;
                setReadingAnnotations(visibleServer);
                setReadingAnnotationsTotal(
                    snapshot.annotationsTotal === null
                        ? null
                        : Math.max(0, snapshot.annotationsTotal - hiddenCount),
                );
            }
            if (!failed.has('progress')) {
                setReadingProgress(snapshot.progress);
                setReadingProgressTotal(snapshot.progressTotal);
            }
            setFailedWorkspaceFamilies(snapshot.failedFamilies);
            setTruncatedWorkspaceFamilies((previous) => [
                ...snapshot.truncatedFamilies,
                ...previous.filter(
                    (family) => failed.has(family) && !snapshot.truncatedFamilies.includes(family),
                ),
            ]);
            setInitialReadingPageSizes((previous) => ({
                annotations: failed.has('annotations')
                    ? previous.annotations
                    : loadedAnnotationCount,
                progress: failed.has('progress') ? previous.progress : snapshot.progress.length,
            }));

            if (!isOwner) {
                setActiveTab((current) =>
                    current === 'saved' || current === 'authored' ? current : 'saved',
                );
                return;
            }
            if (snapshot.failedFamilies.length > 0 || initialTabHeuristicApplied.current) return;
            initialTabHeuristicApplied.current = true;
            // Current reads open on My Books, so only a member with neither starts elsewhere.
            if (
                !hasInitialWorkspaceView.current &&
                snapshot.bookmarks.length === 0 &&
                snapshot.progress.length === 0
            ) {
                if (snapshot.annotations.length > 0) setActiveTab('saved-reading');
                else if (snapshot.drafts.length > 0) setActiveTab('drafts');
            }
        },
        [isOwner],
    );

    const {
        reload: fetchData,
        refreshQuietly: refreshDataQuietly,
        captureReadGuard,
        isLoading,
        error: workspaceReadError,
    } = useWorkspaceRead({
        targetUserId,
        userId: currentUserId,
        restNonce: settings.rest_nonce,
        isOwner,
        shareToken,
        annotationRows: () => readingAnnotationsRef.current.length,
        onLoaded: applyWorkspaceSnapshot,
        onRefreshFailure: () =>
            notify(__('My Library could not be refreshed.', 'free-library'), 'error'),
    });
    const { list: listScroller, remember: rememberListScroll } = useListScrollMemory(
        listAddress,
        !isLoading && !workspaceReadError,
    );

    // A different section starts at its top; returning to a list by its address
    // still restores the remembered place above.
    useEffect(() => {
        if (listScroller.current) listScroller.current.scrollTop = 0;
    }, [activeTab, listScroller]);

    useEffect(() => {
        if (!isOwner) return;
        const changed = (event: Event) => {
            const change: unknown = (event as CustomEvent<unknown>).detail;
            if (
                isBookmarkChange(change) &&
                change.userId === currentUserId &&
                change.userId === targetUserId
            ) {
                void refreshDataQuietly();
            }
        };
        window.addEventListener(BOOKMARKS_CHANGED, changed);
        return () => window.removeEventListener(BOOKMARKS_CHANGED, changed);
    }, [isOwner, currentUserId, targetUserId, refreshDataQuietly]);

    const filteredAuthoredItems = useMemo(
        () =>
            sortItemsByOption(resourceSortOption)(
                authoredItems.filter(
                    (item) =>
                        (resourceFilter === 'all' || item.visibility === resourceFilter) &&
                        matchesTitleSearch(resourceSearchTerm)(item),
                ),
            ),
        [authoredItems, resourceFilter, resourceSearchTerm, resourceSortOption],
    );
    const filteredSharedItems = useMemo(
        () =>
            sortItemsByOption(sharedSortOption)(
                sharedItems.filter((item) => matchesTitleSearch(sharedSearchTerm)(item)),
            ),
        [sharedItems, sharedSearchTerm, sharedSortOption],
    );
    const filteredDraftsItems = useMemo(
        () =>
            sortItemsByOption(draftSortOption)(
                drafts.filter((item) => matchesTitleSearch(draftSearchTerm)(item)),
            ),
        [drafts, draftSearchTerm, draftSortOption],
    );
    const { counts: collectionCounts, collections: filteredUserCollections } = useMemo(
        () =>
            selectWorkspaceCollections(
                userCollections,
                collectionSearchTerm,
                collectionFilter,
                collectionSortOption,
            ),
        [userCollections, collectionSearchTerm, collectionFilter, collectionSortOption],
    );
    const bulkSavedBookCollectionOptions = useMemo(
        () => userCollections.filter((collection) => collection.display_mode !== 'subcollections'),
        [userCollections],
    );
    const readingCollectionOptions = useMemo(
        () =>
            userCollections
                .filter((collection) => collection.display_mode !== 'subcollections')
                .slice()
                .sort((a, b) => a.title.localeCompare(b.title)),
        [userCollections],
    );
    const normalizedReadingSearchTerm = readingSearchTerm.trim().toLowerCase();
    const readingResourceOptions = useMemo(
        () =>
            buildReadingResourceOptions(
                readingAnnotations,
                readingProgress,
                __('Untitled resource', 'free-library'),
            ),
        [readingAnnotations, readingProgress],
    );
    // Every view of what the member is reading uses this, so a book with saved items counts as started.
    const currentReads = useMemo(
        () => selectCurrentReads(readingProgress, readingAnnotations),
        [readingProgress, readingAnnotations],
    );
    const savedBookReadingSummaries = useMemo(
        () => summarizeSavedBooks(bookmarks, readingAnnotations, currentReads),
        [bookmarks, readingAnnotations, currentReads],
    );
    const savedBookAnnotationSearchText = useMemo(
        () => buildReadingAnnotationSearchIndex(readingAnnotations),
        [readingAnnotations],
    );
    const { counts: savedBookStatusCounts, items: filteredSavedBooks } = useMemo(
        () =>
            selectSavedBooks(
                bookmarks,
                savedBookReadingSummaries,
                savedBookAnnotationSearchText,
                readingSearchTerm,
                savedBookStatusFilter,
                savedBookSortOption,
            ),
        [
            bookmarks,
            savedBookReadingSummaries,
            savedBookAnnotationSearchText,
            readingSearchTerm,
            savedBookStatusFilter,
            savedBookSortOption,
        ],
    );
    const selectedSavedBookIdSet = useMemo(
        () => new Set(selectedSavedBookIds),
        [selectedSavedBookIds],
    );
    const selectedFilteredSavedBooks = useMemo(
        () => filteredSavedBooks.filter((item) => selectedSavedBookIdSet.has(item.id)),
        [filteredSavedBooks, selectedSavedBookIdSet],
    );
    const allFilteredSavedBooksSelected =
        filteredSavedBooks.length > 0 &&
        selectedFilteredSavedBooks.length === filteredSavedBooks.length;
    const readingCollectionItemIdSet = useMemo(() => {
        if (readingCollectionFilter === 'all') return null;

        const itemIds = readingCollectionItemIdsById[readingCollectionFilter];
        return Array.isArray(itemIds) ? new Set(itemIds) : null;
    }, [readingCollectionFilter, readingCollectionItemIdsById]);
    const {
        annotations: matchingReadingAnnotations,
        counts: readingAnnotationCounts,
        tagSummaries: savedReadingTagSummaries,
    } = useMemo(
        () =>
            selectReadingActivities(readingAnnotations, currentReads, {
                collectionId: readingCollectionFilter,
                collectionItemIds: readingCollectionItemIdSet,
                resource: readingResourceFilter,
                date: readingDateFilter,
                search: readingSearchTerm,
                type: readingAnnotationFilter,
                tag: readingTagFilter,
                serverCounts: readingServerCounts,
            }),
        [
            readingServerCounts,
            readingAnnotations,
            currentReads,
            readingCollectionFilter,
            readingCollectionItemIdSet,
            readingResourceFilter,
            readingDateFilter,
            readingSearchTerm,
            readingAnnotationFilter,
            readingTagFilter,
        ],
    );
    const filteredReadingAnnotations = useMemo(
        () =>
            sortSavedReadingAnnotations(
                matchingReadingAnnotations,
                savedReadingSortOption,
                __('Untitled resource', 'free-library'),
            ),
        [matchingReadingAnnotations, savedReadingSortOption],
    );
    const selectedReadingAnnotationIdSet = useMemo(
        () => new Set(selectedReadingAnnotationIds),
        [selectedReadingAnnotationIds],
    );
    const selectedFilteredReadingAnnotations = useMemo(
        () =>
            filteredReadingAnnotations.filter((annotation) =>
                selectedReadingAnnotationIdSet.has(annotation.id),
            ),
        [filteredReadingAnnotations, selectedReadingAnnotationIdSet],
    );
    const allFilteredReadingAnnotationsSelected =
        filteredReadingAnnotations.length > 0 &&
        selectedFilteredReadingAnnotations.length === filteredReadingAnnotations.length;
    const groupedFilteredReadingAnnotations = useMemo(
        () =>
            groupReadingAnnotations(
                filteredReadingAnnotations,
                __('Untitled resource', 'free-library'),
            ),
        [filteredReadingAnnotations],
    );
    const activeReadingAnnotationId = selectedReadingAnnotationId;
    const hasSavedReadingItems = readingAnnotations.length > 0;
    const hasFilteredSavedReadingItems = filteredReadingAnnotations.length > 0;
    const selectedSavedReadingResource = useMemo(
        () =>
            selectReadingResource(
                readingAnnotations,
                currentReads,
                readingResourceOptions,
                readingResourceFilter,
                filteredReadingAnnotations.length,
                __('Untitled resource', 'free-library'),
            ),
        [
            readingAnnotations,
            currentReads,
            readingResourceOptions,
            readingResourceFilter,
            filteredReadingAnnotations.length,
        ],
    );
    const hasActiveReadingBaseFilters = Boolean(
        normalizedReadingSearchTerm ||
        readingResourceFilter !== 'all' ||
        readingCollectionFilter !== 'all' ||
        readingDateFilter !== 'all',
    );
    const hasActiveReadingFilters = Boolean(
        hasActiveReadingBaseFilters || readingAnnotationFilter !== 'all' || readingTagFilter,
    );
    const isReadingCollectionFilterFailed =
        readingCollectionFilter !== 'all' &&
        failedReadingCollectionFilter === readingCollectionFilter;
    const isReadingCollectionFilterLoading =
        readingCollectionFilter !== 'all' &&
        !isReadingCollectionFilterFailed &&
        !Array.isArray(readingCollectionItemIdsById[readingCollectionFilter]);
    const buildReadingListPath = useCallback(
        (endpoint: 'reader/progress' | 'reader/annotations', offset: number) => {
            const query = new URLSearchParams({
                limit: String(READING_PAGE_SIZE),
                offset: String(offset),
            });
            const searchTerm = readingSearchTerm.trim();

            if (searchTerm) {
                query.set('search', searchTerm);
            }
            if (readingDateFilter !== 'all') {
                query.set('date_filter', readingDateFilter);
            }
            if (readingResourceFilter.startsWith('item:')) {
                query.set('item_id', readingResourceFilter.replace('item:', ''));
            } else if (readingResourceFilter.startsWith('version:')) {
                query.set('version_id', readingResourceFilter.replace('version:', ''));
            }
            if (readingCollectionFilter !== 'all') {
                query.set('collection_id', readingCollectionFilter);
            }
            if (endpoint === 'reader/annotations' && readingAnnotationFilter !== 'all') {
                query.set('annotation_type', readingAnnotationFilter);
            }
            if (endpoint === 'reader/annotations' && readingTagFilter) {
                query.set('tag', readingTagFilter);
            }

            if (endpoint === 'reader/progress') query.set('with_recordings', '1');

            return `${endpoint}?${query.toString()}`;
        },
        [
            readingAnnotationFilter,
            readingCollectionFilter,
            readingDateFilter,
            readingResourceFilter,
            readingSearchTerm,
            readingTagFilter,
        ],
    );
    const {
        loadMore: handleLoadMoreReadingAnnotations,
        hasMore: canLoadMoreReadingAnnotations,
        isLoadingMore: isLoadingMoreReadingAnnotations,
    } = useReadingPagination({
        queryPath: buildReadingListPath('reader/annotations', 0),
        unfiltered: !hasActiveReadingFilters,
        enabled: isOwner && !isLoading && !workspaceReadError,
        initialOffset: initialReadingPageSizes.annotations,
        initialTotal: readingAnnotationsTotal,
        captureReadGuard,
        readPage: readReadingAnnotations,
        setRows: setReadingAnnotations,
        excludedIds: () => pendingDeletionIds.current,
        onError: () =>
            notify(__('Could not load more saved reading items.', 'free-library'), 'error'),
        // The server still counts rows whose deletion is pending; keep them out of the total.
        onTotal: (total) =>
            setReadingAnnotationsTotal(Math.max(0, total - pendingDeletionIds.current.size)),
        onTypeCounts: setReadingServerCounts,
    });
    useEffect(() => {
        setReadingServerCounts(null);
    }, [
        readingCollectionFilter,
        readingDateFilter,
        readingResourceFilter,
        readingSearchTerm,
        readingTagFilter,
    ]);
    // A type chip changes the server query. Rows of the previous type go at once, and
    // the first page of the new type is read so the list does not depend on what the
    // unfiltered workspace page happened to hold. Pending deletions stay out.
    const previousReadingType = useRef(readingAnnotationFilter);
    const readingListPathRef = useRef(buildReadingListPath);
    readingListPathRef.current = buildReadingListPath;
    useEffect(() => {
        if (previousReadingType.current === readingAnnotationFilter) return undefined;
        previousReadingType.current = readingAnnotationFilter;
        const controller = new AbortController();
        const isCurrentRead = captureReadGuard();
        setReadingAnnotations((previous) =>
            previous.filter(
                (annotation) =>
                    readingAnnotationFilter === 'all' ||
                    getReadingAnnotationDisplayType(annotation) === readingAnnotationFilter,
            ),
        );
        setIsReadingTypeReloading(true);
        apiFetch({
            path: readingListPathRef.current('reader/annotations', 0),
            signal: controller.signal,
            parse: false,
        })
            .then(readReadingReply)
            .then(({ body, typeCounts }) => {
                if (controller.signal.aborted || !isCurrentRead() || !isMountedRef.current) return;
                const page = readReadingAnnotations(body);
                if (typeCounts) setReadingServerCounts(typeCounts);
                const pending = pendingDeletionIds.current;
                setReadingAnnotations((previous) => {
                    const existing = new Set(previous.map((annotation) => annotation.id));
                    return [
                        ...previous,
                        ...page.filter(
                            (annotation) =>
                                !existing.has(annotation.id) && !pending.has(annotation.id),
                        ),
                    ];
                });
            })
            .catch(() => undefined)
            .finally(() => {
                if (!controller.signal.aborted) setIsReadingTypeReloading(false);
            });
        return () => controller.abort();
    }, [readingAnnotationFilter, captureReadGuard]);
    const readingAnnotationQuery = buildReadingListPath('reader/annotations', 0);
    const editingContext = useMemo(
        () => ({
            readingAnnotationQuery,
            activeTab,
            editingReadingAnnotationId,
            editingReadingNote,
            editingReadingCitationAnnotationId,
            editingReadingCitation,
            editingReadingTagsAnnotationId,
            editingReadingTags,
        }),
        [
            readingAnnotationQuery,
            activeTab,
            editingReadingAnnotationId,
            editingReadingNote,
            editingReadingCitationAnnotationId,
            editingReadingCitation,
            editingReadingTagsAnnotationId,
            editingReadingTags,
        ],
    );
    const committedEditingContext = useRef<typeof editingContext | null>(null);
    useEffect(() => {
        committedEditingContext.current = editingContext;
        return () => {
            if (committedEditingContext.current === editingContext)
                committedEditingContext.current = null;
        };
    }, [editingContext]);
    const {
        save: saveReadingAnnotation,
        tagMany: saveReadingTags,
        savingId: savingReadingAnnotationId,
        isTagging: isBulkReadingTagging,
    } = useReadingAnnotationSave({
        enabled: isOwner && !isLoading && !workspaceReadError,
        captureReadGuard,
        onUpdated: (updated) => {
            const byId = new Map(updated.map((annotation) => [annotation.id, annotation]));
            setReadingAnnotations((previous) =>
                previous.map((annotation) => byId.get(annotation.id) || annotation),
            );
        },
        onFailure: (bulk) =>
            notify(
                bulk
                    ? __(
                          'Could not save all selected reading tags. Please try again.',
                          'free-library',
                      )
                    : __(
                          'Could not save the reading annotation. Please try again.',
                          'free-library',
                      ),
                'error',
            ),
        reload: refreshDataQuietly,
    });
    const selectedReadingAnnotationKey = selectedFilteredReadingAnnotations
        .map((annotation) => annotation.id)
        .join(',');
    const {
        begin: beginSelectedReadingExport,
        isPreparing: isPreparingSelectedReadingExport,
        copied: copiedBulkReadingExport,
    } = useReadingExport({
        contextKey: JSON.stringify([
            readingAnnotationQuery,
            savedReadingSortOption,
            activeTab,
            selectedReadingAnnotationKey,
        ]),
        enabled: isOwner && !isLoading && !workspaceReadError,
        captureReadGuard,
    });
    const { begin: beginReadingTextCopy, copied: copiedReadingText } = useReadingExport({
        contextKey: JSON.stringify([readingAnnotationQuery, savedReadingSortOption, activeTab]),
        enabled: isOwner && !isLoading && !workspaceReadError,
        captureReadGuard,
    });
    const copiedReadingAnnotationId = copiedReadingText ? copiedReadingTargetId : null;
    const bulkReadingAction: BulkReadingAction = isBulkReadingTagging
        ? 'tag'
        : isPreparingSelectedReadingExport
          ? selectedReadingExportKind
          : null;
    const bulkTagContext = useMemo(
        () => ({
            readingAnnotationQuery,
            activeTab,
            selectedReadingAnnotationKey,
            bulkReadingTags,
        }),
        [readingAnnotationQuery, activeTab, selectedReadingAnnotationKey, bulkReadingTags],
    );
    const committedBulkTagContext = useRef<typeof bulkTagContext | null>(null);
    useEffect(() => {
        committedBulkTagContext.current = bulkTagContext;
        return () => {
            if (committedBulkTagContext.current === bulkTagContext)
                committedBulkTagContext.current = null;
        };
    }, [bulkTagContext]);
    const { removeSelected: deleteSelectedReadingAnnotations, phase: readingDeletePhase } =
        useReadingAnnotationDeletion({
            contextKey: JSON.stringify([
                buildReadingListPath('reader/annotations', 0),
                savedReadingSortOption,
                activeTab,
            ]),
            annotationIds: selectedFilteredReadingAnnotations.map((annotation) => annotation.id),
            enabled: isOwner && !isLoading && !workspaceReadError,
            captureReadGuard,
            confirm: () =>
                confirm({
                    title: __('Delete from Notes & highlights?', 'free-library'),
                    message: sprintf(
                        /* translators: %d: number of selected bookmarks, highlights, notes and citations. */
                        _n(
                            'Delete %d selected item? This cannot be undone.',
                            'Delete %d selected items? This cannot be undone.',
                            selectedFilteredReadingAnnotations.length,
                            'free-library',
                        ),
                        selectedFilteredReadingAnnotations.length,
                    ),
                    confirmLabel: __('Delete', 'free-library'),
                    cancelLabel: __('Cancel', 'free-library'),
                    destructive: true,
                }),
            onDeleted: (ids) => {
                const deleted = new Set(ids);
                setReadingAnnotations((previous) =>
                    previous.filter((annotation) => !deleted.has(annotation.id)),
                );
                setSelectedReadingAnnotationIds((previous) =>
                    previous.filter((id) => !deleted.has(id)),
                );
                const retain = (id: number | null) => (id !== null && deleted.has(id) ? null : id);
                setSelectedReadingAnnotationId(retain);
                setEditingReadingAnnotationId(retain);
                setEditingReadingCitationAnnotationId(retain);
                setEditingReadingTagsAnnotationId(retain);
            },
            onFailure: () =>
                notify(__('Could not delete the saved reading items.', 'free-library'), 'error'),
            reload: refreshDataQuietly,
        });
    const isReadingDeletePending = readingDeletePhase !== null;
    const hiddenAnnotationIndex = useRef(new Map<number, number>());
    const restoreHiddenAnnotation = useCallback((annotation: ReadingAnnotation) => {
        pendingDeletionIds.current.delete(annotation.id);
        const present = readingAnnotationsRef.current.some((row) => row.id === annotation.id);
        if (!present) {
            setReadingAnnotations((previous) => {
                if (previous.some((row) => row.id === annotation.id)) return previous;
                const next = [...previous];
                const index = Math.min(
                    hiddenAnnotationIndex.current.get(annotation.id) ?? next.length,
                    next.length,
                );
                next.splice(index, 0, annotation);
                return next;
            });
            setReadingAnnotationsTotal((total) => (total === null ? total : total + 1));
        }
        deleteFocusTarget.current = annotation.id;
    }, []);
    const dismissUndoToast = useCallback(() => {
        const expire = undoToastExpire.current;
        undoToastExpire.current = null;
        setUndoToast(null);
        expire?.();
    }, []);
    const showUndoToast = useCallback(
        (message: string, onUndo: () => void, onExpire: () => void) => {
            const previousExpire = undoToastExpire.current;
            undoToastId.current += 1;
            undoToastExpire.current = onExpire;
            setUndoToast({
                id: undoToastId.current,
                message,
                actions: [{ label: __('Undo', 'free-library'), onClick: onUndo }],
            });
            previousExpire?.();
        },
        [],
    );
    // A single delete waits for its Undo toast, like in the reader; only expiry commits it.
    const { deleteWithUndo } = useDelayedAnnotationDeletion<ReadingAnnotation>({
        commitDeletion: async (annotation) => {
            await deleteReadingAnnotationById(annotation.id, bookWriteSignal());
            hiddenAnnotationIndex.current.delete(annotation.id);
            await refreshDataQuietly();
            pendingDeletionIds.current.delete(annotation.id);
        },
        onHide: (annotation) => {
            pendingDeletionIds.current.add(annotation.id);
            const index = readingAnnotations.findIndex((row) => row.id === annotation.id);
            if (index >= 0) hiddenAnnotationIndex.current.set(annotation.id, index);
            const filteredIndex = filteredReadingAnnotations.findIndex(
                (row) => row.id === annotation.id,
            );
            const nextAnnotation =
                filteredReadingAnnotations[filteredIndex + 1] ??
                filteredReadingAnnotations[filteredIndex - 1];
            deleteFocusTarget.current =
                filteredIndex >= 0 ? (nextAnnotation?.id ?? null) : annotation.id;
            setReadingAnnotationsTotal((total) =>
                total === null ? total : Math.max(0, total - 1),
            );
            setReadingAnnotations((previous) => previous.filter((row) => row.id !== annotation.id));
            setSelectedReadingAnnotationIds((previous) =>
                previous.filter((id) => id !== annotation.id),
            );
            const clearIfDeleted = (id: number | null) => (id === annotation.id ? null : id);
            setSelectedReadingAnnotationId(clearIfDeleted);
            setEditingReadingAnnotationId(clearIfDeleted);
            setEditingReadingCitationAnnotationId(clearIfDeleted);
            setEditingReadingTagsAnnotationId(clearIfDeleted);
        },
        onRestore: restoreHiddenAnnotation,
        onFailure: (annotation) => {
            if (!isMountedRef.current) return;
            restoreHiddenAnnotation(annotation);
            notify(
                __('Could not delete. It is back in Notes & highlights.', 'free-library'),
                'error',
            );
        },
        onFlushOnLeave: (annotation) => {
            sendReaderAnnotationDeletion(annotation.id, {
                userId: currentUserId,
                nonce: settings.rest_nonce,
                shareToken,
            });
            dismissUndoToast();
        },
        showUndoToast,
        messageFor: (annotation) =>
            annotation.annotation_type === 'bookmark'
                ? __('Bookmark removed', 'free-library')
                : annotation.annotation_type === 'highlight'
                  ? __('Highlight deleted', 'free-library')
                  : annotation.annotation_type === 'citation'
                    ? __('Citation deleted', 'free-library')
                    : __('Note deleted', 'free-library'),
    });
    useEffect(() => {
        const target = deleteFocusTarget.current;
        if (target === null) return;
        const button = listScroller.current?.querySelector<HTMLElement>(
            `[data-annotation-id="${target}"] [data-menu-button]`,
        );
        if (button) {
            deleteFocusTarget.current = null;
            button.focus();
        }
    }, [readingAnnotations, listScroller]);
    const {
        begin: beginReadingExport,
        isPreparing: isPreparingReadingExport,
        copied: copiedReadingExport,
    } = useReadingExport({
        contextKey: JSON.stringify([
            buildReadingListPath('reader/annotations', 0),
            savedReadingSortOption,
        ]),
        enabled: isOwner && !isLoading && !workspaceReadError,
        captureReadGuard,
    });
    const libraryWorkspaceTabs = useMemo<[WorkspaceSidebarTab, ...WorkspaceSidebarTab[]]>(
        () => [
            {
                id: 'saved',
                label: __('My Books', 'free-library'),
                icon: 'book',
                count: bookmarks.length,
            },
            {
                id: 'saved-reading',
                label: __('Notes & highlights', 'free-library'),
                icon: 'clipboard',
                count: readingAnnotationsTotal ?? readingAnnotations.length,
            },
            {
                id: 'authored',
                label: __('My Resources', 'free-library'),
                icon: 'media-document',
                count: authoredItems.length,
            },
            {
                id: 'collections',
                label: __('My collections', 'free-library'),
                icon: 'category',
                count: userCollections.length,
            },
            {
                id: 'shared',
                label: __('Shared with Me', 'free-library'),
                icon: 'share',
                count: sharedItems.length,
            },
            {
                id: 'drafts',
                label: __('Drafts', 'free-library'),
                icon: 'edit-page',
                count: drafts.length,
            },
            {
                id: 'reading-apps',
                label: __('Reading apps', 'free-library'),
                icon: 'smartphone',
            },
            {
                id: 'account',
                label: __('My account', 'free-library'),
                icon: 'businessman',
            },
            {
                id: 'settings',
                label: __('Settings', 'free-library'),
                icon: 'admin-generic',
            },
        ],
        [
            authoredItems.length,
            bookmarks.length,
            drafts.length,
            readingAnnotations.length,
            readingAnnotationsTotal,
            sharedItems.length,
            userCollections.length,
        ],
    );
    const activeWorkspaceTab =
        libraryWorkspaceTabs.find((tab) => tab.id === activeTab) || libraryWorkspaceTabs[0];
    // Sections that hold nothing stay out of the way, and so does one the site has switched off.
    const sidebarTabs = libraryWorkspaceTabs.filter((tab) =>
        tab.id === 'reading-apps' || tab.id === 'account'
            ? { 'reading-apps': hasReadingApps, account: hasAccount }[tab.id]
            : !['authored', 'shared', 'drafts'].includes(tab.id) ||
              Boolean(tab.count) ||
              tab.id === activeTab,
    );
    const bookmarksById = useMemo(
        () => new Map(bookmarks.map((book) => [book.id, book] as const)),
        [bookmarks],
    );
    const workspaceItemsById = useMemo(
        () =>
            new Map(
                [...bookmarks, ...authoredItems, ...sharedItems, ...drafts].map(
                    (item) => [item.id, item] as const,
                ),
            ),
        [authoredItems, bookmarks, drafts, sharedItems],
    );
    const navigableCurrentReads = useMemo(
        () => selectNavigableCurrentReads(currentReads, Number.POSITIVE_INFINITY),
        [currentReads],
    );

    const authoredCounts = useMemo(
        () => ({
            all: authoredItems.length,
            public: authoredItems.filter((i) => i.visibility === 'public').length,
            private: authoredItems.filter((i) => i.visibility === 'private').length,
        }),
        [authoredItems],
    );

    const workspaceFamilyLabel = (family: WorkspaceFamily): string => {
        const tabId = {
            bookmarks: 'saved',
            authoredItems: 'authored',
            sharedItems: 'shared',
            collections: 'collections',
            profileSettings: 'settings',
            drafts: 'drafts',
            annotations: 'saved-reading',
            progress: 'saved',
        }[family];
        return libraryWorkspaceTabs.find((tab) => tab.id === tabId)?.label ?? family;
    };

    const renderTruncatedLine = (
        family: WorkspaceFamily,
        shown: number,
        total: number | null = null,
    ) =>
        truncatedWorkspaceFamilies.includes(family) ? (
            <p className="text-sm fl-text-muted">
                {total !== null
                    ? sprintf(
                          /* translators: 1: number of items shown, 2: total number of items. */
                          __('Showing the first %1$d of %2$d.', 'free-library'),
                          shown,
                          total,
                      )
                    : sprintf(
                          /* translators: %d: number of items shown before the rest. */
                          __('Showing the first %d.', 'free-library'),
                          shown,
                      )}
            </p>
        ) : null;

    const saveProfileVisibility = async (value: 'public' | 'private') => {
        const previous = profileSettings;
        if (!previous || previous.profile_visibility === value || isSavingProfileVisibility) return;
        setIsSavingProfileVisibility(true);
        setProfileSettings({ ...previous, profile_visibility: value });
        try {
            const saved = await apiFetch<unknown>({
                path: 'users/me/settings',
                method: 'POST',
                data: { profile_visibility: value },
            });
            setProfileSettings(readWorkspaceProfileSettings(saved));
        } catch {
            setProfileSettings(previous);
            notify(
                __('Your profile setting could not be saved. Please try again.', 'free-library'),
                'error',
            );
        } finally {
            setIsSavingProfileVisibility(false);
        }
    };

    useEffect(() => {
        if (!isOwner || typeof document === 'undefined') return;

        ensureLibraryWorkspaceShellStyles();
        const libraryHost = document.getElementById('free-library-app-root');
        const previousOverflow = document.body.style.overflow;

        document.body.style.overflow = 'hidden';
        document.body.classList.add(LIBRARY_WORKSPACE_BODY_CLASS);
        libraryHost?.classList.add(LIBRARY_WORKSPACE_HOST_CLASS);

        return () => {
            document.body.style.overflow = previousOverflow;
            document.body.classList.remove(LIBRARY_WORKSPACE_BODY_CLASS);
            libraryHost?.classList.remove(LIBRARY_WORKSPACE_HOST_CLASS);
        };
    }, [isOwner]);

    useMyLibraryAddressParams({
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
    });

    useEffect(() => {
        persistLibrarySidebarWidth(librarySidebarWidth);
    }, [librarySidebarWidth]);

    useEffect(() => {
        setReadingCollectionItemIdsById({});
    }, [targetUserId]);

    useEffect(() => {
        setFailedReadingCollectionFilter(null);
    }, [readingCollectionFilter]);

    useEffect(() => {
        if (
            !isOwner ||
            isLoading ||
            workspaceReadError ||
            readingCollectionFilter === 'all' ||
            readingCollectionItemIdsById[readingCollectionFilter] ||
            failedReadingCollectionFilter === readingCollectionFilter
        )
            return;

        let cancelled = false;
        const controller = new AbortController();
        const isCurrentRead = captureReadGuard();

        apiFetch<unknown>({
            path: `collections/${encodeURIComponent(readingCollectionFilter)}?include_item_ids=1`,
            signal: controller.signal,
        })
            .then((response) => {
                const itemIds = readWorkspaceCollectionItemIds(response, readingCollectionFilter);
                if (cancelled || !isCurrentRead()) return;
                setFailedReadingCollectionFilter(null);
                setReadingCollectionItemIdsById((prev) => ({
                    ...prev,
                    [readingCollectionFilter]: itemIds,
                }));
            })
            .catch(() => {
                if (cancelled || !isCurrentRead()) return;
                notify(
                    __('Could not load the reading collection filter.', 'free-library'),
                    'error',
                );
                setFailedReadingCollectionFilter(readingCollectionFilter);
            });

        return () => {
            cancelled = true;
            controller.abort();
        };
    }, [
        readingCollectionFilter,
        readingCollectionItemIdsById,
        failedReadingCollectionFilter,
        isOwner,
        isLoading,
        workspaceReadError,
        captureReadGuard,
        notify,
    ]);

    useEffect(() => {
        const visibleIds = new Set(filteredSavedBooks.map((item) => item.id));
        setSelectedSavedBookIds((prev) => prev.filter((itemId) => visibleIds.has(itemId)));
    }, [filteredSavedBooks]);

    useEffect(() => {
        if (!bulkSavedBookCollectionId) return;
        if (
            !bulkSavedBookCollectionOptions.some(
                (collection) => String(collection.id) === bulkSavedBookCollectionId,
            )
        ) {
            setBulkSavedBookCollectionId('');
        }
    }, [bulkSavedBookCollectionId, bulkSavedBookCollectionOptions]);

    useEffect(() => {
        const visibleIds = new Set(filteredReadingAnnotations.map((annotation) => annotation.id));
        setSelectedReadingAnnotationIds((prev) =>
            prev.filter((annotationId) => visibleIds.has(annotationId)),
        );
    }, [filteredReadingAnnotations]);

    // Loaded options and visible annotations are partial pages. Explicit navigation
    // survives their absence and is cleared only by the existing user actions.

    const toggleSavedBookSelection = (itemId: number) => {
        setSelectedSavedBookIds((prev) =>
            prev.includes(itemId)
                ? prev.filter((selectedId) => selectedId !== itemId)
                : [...prev, itemId],
        );
        setBulkSavedBookMessage('');
    };

    const handleSelectVisibleSavedBooks = () => {
        setSelectedSavedBookIds(
            allFilteredSavedBooksSelected ? [] : filteredSavedBooks.map((item) => item.id),
        );
        setBulkSavedBookMessage('');
    };

    const savedBookCollection = useSavedBookCollection({
        enabled:
            isOwner &&
            !isLoading &&
            !workspaceReadError &&
            bulkSavedBookCollectionOptions.some(
                (collection) => Number(collection.id) === Number(bulkSavedBookCollectionId),
            ),
        collectionId: Number(bulkSavedBookCollectionId),
        itemIds: selectedFilteredSavedBooks.map((item) => item.id),
        captureReadGuard,
        onSaved: (addedCount) => {
            setSelectedSavedBookIds([]);
            setBulkSavedBookMessage(
                addedCount > 0
                    ? sprintf(
                          /* translators: %d: number of saved books added to the collection. */
                          _n(
                              '%d book added to the collection.',
                              '%d books added to the collection.',
                              addedCount,
                              'free-library',
                          ),
                          addedCount,
                      )
                    : __('Selected books were already in this collection.', 'free-library'),
            );
        },
        onFollowupFailure: () => {
            setSelectedSavedBookIds([]);
            setBulkSavedBookMessage(
                __(
                    'Collection members were saved, but the catalogue refresh is incomplete.',
                    'free-library',
                ),
            );
        },
        onFailure: () =>
            setBulkSavedBookMessage(
                __(
                    'Collection changes could not be confirmed. The library is being refreshed before another attempt.',
                    'free-library',
                ),
            ),
        reload: refreshDataQuietly,
    });
    const bulkSavedBookAction = savedBookCollection.isAdding ? 'collection' : null;
    const hasSelectedBooks = selectedFilteredSavedBooks.length > 0;
    const isBookBulkWorking = Boolean(bulkSavedBookAction) || isRemovingBooks;
    const selectedBooksTooMany = selectedFilteredSavedBooks.length > COLLECTION_MEMBERSHIP_LIMIT;
    const handleAddSelectedBooksToCollection = () => {
        if (selectedFilteredSavedBooks.length > COLLECTION_MEMBERSHIP_LIMIT) {
            setBulkSavedBookMessage(
                sprintf(
                    /* translators: %d: the most books one change can add or remove. */
                    __('Select no more than %d books at a time.', 'free-library'),
                    COLLECTION_MEMBERSHIP_LIMIT,
                ),
            );
            return;
        }
        void savedBookCollection.add();
    };

    const handleDeleteReadingAnnotation = (annotation: ReadingAnnotation) => {
        if (
            bulkReadingAction ||
            savingReadingAnnotationId !== null ||
            !readingAnnotations.some((row) => row.id === annotation.id)
        )
            return;
        deleteWithUndo(annotation);
    };

    const toggleReadingAnnotationSelection = (annotationId: number) => {
        setSelectedReadingAnnotationIds((prev) =>
            prev.includes(annotationId)
                ? prev.filter((selectedId) => selectedId !== annotationId)
                : [...prev, annotationId],
        );
    };

    const handleSelectVisibleReadingAnnotations = () => {
        setSelectedReadingAnnotationIds(
            allFilteredReadingAnnotationsSelected
                ? []
                : filteredReadingAnnotations.map((annotation) => annotation.id),
        );
    };

    const handleCopySelectedReadingAnnotations = async () => {
        if (
            selectedFilteredReadingAnnotations.length === 0 ||
            typeof navigator === 'undefined' ||
            !navigator.clipboard ||
            bulkReadingAction ||
            isReadingDeletePending
        )
            return;
        const request = beginSelectedReadingExport();
        if (!request) return;
        setSelectedReadingExportKind('copy');
        try {
            const markdown = formatReadingAnnotationsAsMarkdown(selectedFilteredReadingAnnotations);
            if (!request.isCurrent()) return;
            await navigator.clipboard.writeText(markdown);
            if (request.isCurrent()) request.markCopied();
        } catch {
            if (request.isCurrent())
                notify(
                    __('Could not copy the saved reading items. Please try again.', 'free-library'),
                    'error',
                );
        } finally {
            request.finish();
        }
    };

    const handleDownloadSelectedReadingAnnotations = () => {
        if (
            selectedFilteredReadingAnnotations.length === 0 ||
            typeof document === 'undefined' ||
            bulkReadingAction ||
            isReadingDeletePending
        )
            return;
        const request = beginSelectedReadingExport();
        if (!request) return;
        setSelectedReadingExportKind('download');
        let url: string | null = null;
        let link: HTMLAnchorElement | null = null;
        try {
            const markdown = formatReadingAnnotationsAsMarkdown(selectedFilteredReadingAnnotations);
            url = URL.createObjectURL(
                new Blob([markdown], { type: 'text/markdown;charset=utf-8' }),
            );
            link = document.createElement('a');
            link.href = url;
            link.download = readingExportFileName(selectedFilteredReadingAnnotations);
            if (!request.isCurrent()) return;
            document.body.appendChild(link);
            link.click();
        } catch {
            if (request.isCurrent())
                notify(
                    __(
                        'Could not download the selected reading items. Please try again.',
                        'free-library',
                    ),
                    'error',
                );
        } finally {
            link?.remove();
            if (url) URL.revokeObjectURL(url);
            request.finish();
        }
    };

    const handleApplyBulkReadingTags = async () => {
        const nextTags = parseReadingAnnotationTagsInput(bulkReadingTags);
        if (
            selectedFilteredReadingAnnotations.length === 0 ||
            nextTags.length === 0 ||
            bulkReadingAction ||
            isReadingDeletePending ||
            savingReadingAnnotationId !== null
        )
            return;
        const targets = selectedFilteredReadingAnnotations.map((annotation) => ({
            annotation,
            tags: parseReadingAnnotationTagsInput(
                [...getReadingAnnotationTags(annotation), ...nextTags].join(', '),
            ),
        }));
        await saveReadingTags(targets, () => {
            if (committedBulkTagContext.current === bulkTagContext) setBulkReadingTags('');
        });
    };

    const handleDeleteSelectedReadingAnnotations = async () => {
        if (bulkReadingAction || savingReadingAnnotationId !== null) return;
        await deleteSelectedReadingAnnotations();
    };

    const noteGuard = useReaderNoteDismissGuard();
    /** The note whose own save is under way. It is safe, and asks nothing. */
    const savingNoteId = useRef<number | null>(null);
    /** A note that is written asks before another editor takes its place. */
    const afterNote = (begin: () => void) => {
        const isSafe =
            editingReadingAnnotationId !== null &&
            savingNoteId.current === editingReadingAnnotationId;
        if (isSafe) begin();
        else noteGuard.dismiss(begin);
    };
    const beginEditReadingAnnotationNote = (annotation: ReadingAnnotation) => {
        if (heldBySpeech()) return;
        setSelectedReadingAnnotationId(annotation.id);
        setEditingReadingAnnotationId(annotation.id);
        setEditingReadingNote(annotation.note || '');
        setEditingReadingCitationAnnotationId(null);
        setEditingReadingCitation('');
        setEditingReadingTagsAnnotationId(null);
        setEditingReadingTags('');
    };

    const saveReadingEditor = async (
        annotationId: number,
        change: ReadingAnnotationChange,
        onSaved: () => void,
    ) => {
        if (bulkReadingAction || isReadingDeletePending) return;
        const annotation = readingAnnotations.find((candidate) => candidate.id === annotationId);
        if (!annotation) return;
        await saveReadingAnnotation(annotation, change, () => {
            if (committedEditingContext.current === editingContext) onSaved();
        });
    };

    const handleSaveReadingAnnotationNote = async (annotationId: number) => {
        if (editingReadingAnnotationId !== annotationId || savingReadingAnnotationId !== null)
            return;
        savingNoteId.current = annotationId;
        await saveReadingEditor(annotationId, { field: 'note', value: editingReadingNote }, () => {
            setEditingReadingAnnotationId(null);
            setEditingReadingNote('');
        });
        savingNoteId.current = null;
    };

    const beginEditReadingAnnotationCitation = (annotation: ReadingAnnotation) => {
        if (heldBySpeech()) return;
        setSelectedReadingAnnotationId(annotation.id);
        setEditingReadingCitationAnnotationId(annotation.id);
        setEditingReadingCitation(annotation.citation_text || '');
        setEditingReadingAnnotationId(null);
        setEditingReadingNote('');
        setEditingReadingTagsAnnotationId(null);
        setEditingReadingTags('');
    };

    const handleSaveReadingAnnotationCitation = async (annotationId: number) => {
        if (editingReadingCitationAnnotationId !== annotationId) return;
        await saveReadingEditor(
            annotationId,
            { field: 'citation_text', value: editingReadingCitation },
            () => {
                setEditingReadingCitationAnnotationId(null);
                setEditingReadingCitation('');
            },
        );
    };

    const beginEditReadingAnnotationTags = (annotation: ReadingAnnotation) => {
        if (heldBySpeech()) return;
        setSelectedReadingAnnotationId(annotation.id);
        setEditingReadingTagsAnnotationId(annotation.id);
        setEditingReadingTags(getReadingAnnotationTags(annotation).join(', '));
        setEditingReadingAnnotationId(null);
        setEditingReadingNote('');
        setEditingReadingCitationAnnotationId(null);
        setEditingReadingCitation('');
    };

    const handleSaveReadingAnnotationTags = async (annotationId: number) => {
        if (editingReadingTagsAnnotationId !== annotationId) return;
        await saveReadingEditor(
            annotationId,
            { field: 'tags', value: parseReadingAnnotationTagsInput(editingReadingTags) },
            () => {
                setEditingReadingTagsAnnotationId(null);
                setEditingReadingTags('');
            },
        );
    };

    const handleCopyReadingText = async (copyText: string, annotationId: number) => {
        if (
            !copyText ||
            typeof navigator === 'undefined' ||
            !navigator.clipboard ||
            !readingAnnotations.some((annotation) => annotation.id === annotationId)
        )
            return;
        const request = beginReadingTextCopy();
        if (!request) return;
        try {
            if (!request.isCurrent()) return;
            await navigator.clipboard.writeText(copyText);
            if (!request.isCurrent()) return;
            setCopiedReadingTargetId(annotationId);
            request.markCopied();
        } catch {
            if (request.isCurrent())
                notify(
                    __('Could not copy the saved reading items. Please try again.', 'free-library'),
                    'error',
                );
        } finally {
            request.finish();
        }
    };

    const handleCopyReadingAnnotation = async (annotation: ReadingAnnotation) => {
        await handleCopyReadingText(
            formatReadingAnnotationsAsMarkdown([annotation]),
            annotation.id,
        );
    };

    const fetchCompleteFilteredReadingAnnotations = async (request: ReadingExportRequest) => {
        const annotations = await readAnnotationExport({
            buildPath: (offset) => buildReadingListPath('reader/annotations', offset),
            signal: request.signal,
        });
        if (!request.isCurrent()) return null;
        // The request carries every active filter, so the pages are not filtered again
        // here; a row whose deletion is still pending must not be exported.
        const pending = pendingDeletionIds.current;
        return sortSavedReadingAnnotations(
            annotations.filter((annotation) => !pending.has(annotation.id)),
            savedReadingSortOption,
            __('Untitled resource', 'free-library'),
        );
    };

    const reportReadingExportFailure = (error: unknown, request: ReadingExportRequest) => {
        if (!request.isCurrent()) return;
        notify(
            error instanceof ReadingExportLimitError
                ? __('Export limit reached. Narrow the filters and try again.', 'free-library')
                : __('Could not prepare the reading export. Please try again.', 'free-library'),
            'error',
        );
    };

    const reportEmptyReadingExport = (request: ReadingExportRequest) => {
        if (!request.isCurrent()) return;
        notify(__('No saved reading items match these filters.', 'free-library'), 'info');
    };

    const handleCopyFilteredReadingAnnotations = async () => {
        if (
            filteredReadingAnnotations.length === 0 ||
            typeof navigator === 'undefined' ||
            !navigator.clipboard ||
            isPreparingReadingExport
        )
            return;
        const request = beginReadingExport();
        if (!request) return;
        try {
            const exportAnnotations = await fetchCompleteFilteredReadingAnnotations(request);
            if (!request.isCurrent()) return;
            if (!exportAnnotations?.length) {
                reportEmptyReadingExport(request);
                return;
            }
            await navigator.clipboard.writeText(
                formatReadingAnnotationsAsMarkdown(exportAnnotations),
            );
            request.markCopied();
        } catch (error) {
            reportReadingExportFailure(error, request);
        } finally {
            request.finish();
        }
    };

    const handleDownloadFilteredReadingAnnotations = async () => {
        if (
            filteredReadingAnnotations.length === 0 ||
            typeof document === 'undefined' ||
            isPreparingReadingExport
        )
            return;
        const request = beginReadingExport();
        if (!request) return;
        try {
            const exportAnnotations = await fetchCompleteFilteredReadingAnnotations(request);
            if (!request.isCurrent()) return;
            if (!exportAnnotations?.length) {
                reportEmptyReadingExport(request);
                return;
            }
            const markdown = formatReadingAnnotationsAsMarkdown(exportAnnotations);
            const blob = new Blob([markdown], { type: 'text/markdown;charset=utf-8' });
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            try {
                link.href = url;
                link.download = readingExportFileName(exportAnnotations);
                document.body.appendChild(link);
                link.click();
            } finally {
                link.remove();
                URL.revokeObjectURL(url);
            }
        } catch (error) {
            reportReadingExportFailure(error, request);
        } finally {
            request.finish();
        }
    };

    const handleLibrarySidebarResizeStart = useLibrarySidebarResize({
        width: librarySidebarWidth,
        onWidthChange: setLibrarySidebarWidth,
        enabled: isOwner && !isLibrarySidebarCollapsed,
        ownerId: targetUserId,
    });

    const resetCollectionDraft = useCallback(() => {
        setNewCollectionTitle('');
        setNewCollectionDescription('');
        setNewCollectionVisibility('private');
        setNewCollectionDisplayMode('items');
    }, []);
    const resetCreationContext = useCallback(() => {
        resetCollectionDraft();
        setIsCreateCollectionModalOpen(false);
    }, [resetCollectionDraft]);
    const collectionCreation = useCollectionCreation({
        contextKey: JSON.stringify([
            currentUserId,
            isLoggedIn,
            settings.rest_nonce,
            targetUserId,
            shareToken,
            routeBaseUrl,
        ]),
        // Chosen books keep delivery alive after the dialog closes, so they are still added.
        enabled: isOwner && (isCreateCollectionModalOpen || collectionSeed.length > 0),
        input: {
            title: newCollectionTitle,
            description: newCollectionDescription,
            parent_id: 0,
            visibility: newCollectionVisibility,
            display_mode: newCollectionDisplayMode,
        },
        onContextChange: resetCreationContext,
        onCreated: ({ id, followup }) => {
            resetCollectionDraft();
            setIsCreateCollectionModalOpen(false);
            if (collectionSeed.length > 0) {
                const seedIds = collectionSeed.map((book) => book.id);
                setCollectionSeed([]);
                setIsSelectingBooks(false);
                setSelectedSavedBookIds([]);
                setActiveTab('collections');
                void addSeedBooks(id, seedIds);
            }
            if (followup !== 'complete')
                notify(
                    followup === 'cache'
                        ? __(
                              'The collection was created, but the catalogue refresh is incomplete.',
                              'free-library',
                          )
                        : __(
                              'The collection was created, but its details could not be refreshed.',
                              'free-library',
                          ),
                    'info',
                );
        },
        onRefused: () =>
            notify(
                __(
                    'The collection could not be created. Check the details and your permissions before trying again.',
                    'free-library',
                ),
                'error',
            ),
        onReviewRequired: () =>
            notify(
                __(
                    'Creation could not be confirmed. Review the collection list before starting another.',
                    'free-library',
                ),
                'error',
            ),
        onRefreshFailure: () =>
            notify(__('The collection list could not be refreshed.', 'free-library'), 'error'),
        reload: refreshDataQuietly,
    });
    const closeCollectionCreation = () => {
        // Close without pretending the server-side write was cancelled. A plain create's
        // delivery is dismissed; one made from chosen books is still delivered (see `enabled`).
        if (collectionCreation.isCreating) {
            setIsCreateCollectionModalOpen(false);
            return;
        }
        if (!collectionCreation.reset()) return;
        resetCollectionDraft();
        setCollectionSeed([]);
        setIsCreateCollectionModalOpen(false);
    };
    const openCollectionCreation = (seed: CollectionSeedBook[]) => {
        setCollectionSeed(seed);
        setIsCreateCollectionModalOpen(true);
    };
    // A new collection made from a selection receives those books once it exists.
    async function addSeedBooks(collectionId: number, itemIds: number[]) {
        const signal = bookWriteSignal();
        try {
            const receipt = await mutateCollectionMembership(
                collectionId,
                { add_item_ids: itemIds, remove_item_ids: [] },
                signal,
            );
            if (signal.aborted) return;
            notify(
                sprintf(
                    /* translators: %d: number of books added to the new collection. */
                    _n(
                        'The collection was created with %d book.',
                        'The collection was created with %d books.',
                        receipt.added_count,
                        'free-library',
                    ),
                    receipt.added_count,
                ),
                'success',
            );
        } catch (error) {
            if (signal.aborted) return;
            notify(
                error instanceof CollectionMembershipFollowupError
                    ? __(
                          'The books were added, but the catalogue refresh is incomplete.',
                          'free-library',
                      )
                    : __(
                          'The collection was created, but the books could not be added. Add them from My Books.',
                          'free-library',
                      ),
                error instanceof CollectionMembershipFollowupError ? 'info' : 'error',
            );
        }
        await refreshDataQuietly();
    }
    const startBookSelection = () => {
        selectionFocus.current = 'toolbar';
        setIsSelectingBooks(true);
    };
    const finishBookSelection = () => {
        selectionFocus.current = 'select';
        setIsSelectingBooks(false);
        setSelectedSavedBookIds([]);
        setBulkSavedBookMessage('');
    };
    const startNotesSelection = () => {
        selectionFocus.current = 'toolbar';
        setIsSelectingNotes(true);
    };
    const finishNotesSelection = () => {
        selectionFocus.current = 'select';
        setIsSelectingNotes(false);
        setSelectedReadingAnnotationIds([]);
        setBulkReadingTags('');
    };
    const handleRemoveSelectedBooks = async () => {
        const ids = selectedFilteredSavedBooks.map((book) => book.id);
        if (ids.length === 0 || isRemovingBooks || bulkSavedBookAction) return;
        const confirmed = await confirm({
            title: sprintf(
                /* translators: %d: number of books to remove from My Books. */
                _n(
                    'Remove %d book from My Books?',
                    'Remove %d books from My Books?',
                    ids.length,
                    'free-library',
                ),
                ids.length,
            ),
            message: __('Your notes and reading places are kept.', 'free-library'),
            confirmLabel: __('Remove', 'free-library'),
            cancelLabel: __('Cancel', 'free-library'),
            destructive: true,
        });
        if (!confirmed) return;
        const signal = bookWriteSignal();
        setIsRemovingBooks(true);
        let failed = 0;
        for (const id of ids) {
            try {
                await setBookmarkState(id, false, signal);
            } catch {
                if (signal.aborted) return;
                failed++;
            }
        }
        if (signal.aborted) return;
        setIsRemovingBooks(false);
        finishBookSelection();
        notify(
            failed > 0
                ? sprintf(
                      /* translators: %d: number of books that could not be removed. */
                      _n(
                          '%d book could not be removed. The list has been refreshed.',
                          '%d books could not be removed. The list has been refreshed.',
                          failed,
                          'free-library',
                      ),
                      failed,
                  )
                : sprintf(
                      /* translators: %d: number of books removed from My Books. */
                      _n(
                          '%d book removed from My Books.',
                          '%d books removed from My Books.',
                          ids.length,
                          'free-library',
                      ),
                      ids.length,
                  ),
            failed > 0 ? 'error' : 'success',
        );
        await refreshDataQuietly();
    };
    const sharingCollection =
        sharingCollectionId === null
            ? null
            : userCollections.find((collection) => Number(collection.id) === sharingCollectionId) ||
              null;
    const handleDeleteCollection = async (collection: WorkspaceCollection) => {
        if (deletingCollectionId !== null) return;
        const confirmed = await confirm({
            title: sprintf(
                /* translators: %s: collection title. */
                __('Delete “%s”?', 'free-library'),
                collection.title,
            ),
            message: __(
                'The books in it and your notes are kept. Only the collection goes, and this cannot be undone.',
                'free-library',
            ),
            confirmLabel: __('Delete collection', 'free-library'),
            cancelLabel: __('Keep it', 'free-library'),
            destructive: true,
        });
        if (!confirmed) return;
        setDeletingCollectionId(Number(collection.id));
        const outcome = await deleteCollection(Number(collection.id));
        setDeletingCollectionId(null);
        if (outcome.kind === 'committed')
            notify(
                outcome.followup === 'complete'
                    ? __('Collection deleted.', 'free-library')
                    : __(
                          'The collection was deleted, but the catalogue refresh is incomplete.',
                          'free-library',
                      ),
                outcome.followup === 'complete' ? 'success' : 'info',
            );
        else
            notify(
                outcome.kind === 'refused' && outcome.children
                    ? __(
                          'This collection holds other collections. Move or delete them first.',
                          'free-library',
                      )
                    : outcome.kind === 'refused'
                      ? __('The collection could not be deleted.', 'free-library')
                      : __(
                            'Deletion could not be confirmed. The list has been refreshed.',
                            'free-library',
                        ),
                'error',
            );
        await refreshDataQuietly();
    };

    const activeNoteFilterCount = [
        readingAnnotationFilter !== 'all',
        readingResourceFilter !== 'all',
        readingCollectionFilter !== 'all',
        readingDateFilter !== 'all',
        readingTagFilter !== '',
    ].filter(Boolean).length;
    // Another filter loads another list. While somebody speaks a note, the one with its card stays.
    const showNotesOf = unlessSpoken(setReadingResourceFilter);
    const searchNotes = unlessSpoken(setReadingSearchTerm);
    const showNotesWithTag = unlessSpoken(setReadingTagFilter);
    const loadMoreNotes = unlessSpoken(handleLoadMoreReadingAnnotations);
    const clearNoteFilters = unlessSpoken(() => {
        setReadingSearchTerm('');
        setReadingResourceFilter('all');
        setReadingCollectionFilter('all');
        setReadingDateFilter('all');
        setReadingAnnotationFilter('all');
        setReadingTagFilter('');
        setSavedReadingSortOption('recent');
    });
    const renderNoteTypeChips = () => (
        <div
            role="group"
            aria-label={__('Show', 'free-library')}
            className="scrollbar-hide flex flex-nowrap items-center gap-2 overflow-x-auto md:flex-wrap md:overflow-visible"
        >
            {(['all', 'highlight', 'note', 'bookmark', 'citation'] as ReadingAnnotationFilter[])
                .filter(
                    (filter) =>
                        filter === 'all' ||
                        readingAnnotationCounts[filter] > 0 ||
                        readingAnnotationFilter === filter,
                )
                .map((filter) => (
                    <FilterChip
                        key={filter}
                        pressed={readingAnnotationFilter === filter}
                        count={readingAnnotationCounts[filter]}
                        onClick={unlessSpoken(() => setReadingAnnotationFilter(filter))}
                    >
                        {getReadingAnnotationFilterLabel(filter)}
                    </FilterChip>
                ))}
        </div>
    );
    const renderNoteFilterControls = () => (
        <>
            <div className="w-full min-w-0 md:w-40">
                <SearchableFilter
                    label={__('Filter by resource', 'free-library')}
                    value={readingResourceFilter}
                    onChange={showNotesOf}
                    options={[
                        { value: 'all', label: __('All resources', 'free-library') },
                        ...readingResourceOptions
                            .filter(
                                (option) =>
                                    option.annotationCount > 0 ||
                                    option.key === readingResourceFilter,
                            )
                            .map((option) => ({
                                value: option.key,
                                label: `${option.title} (${option.annotationCount})`,
                            })),
                    ]}
                />
            </div>
            <div className="w-full min-w-0 md:w-40">
                <SearchableFilter
                    label={__('Filter by collection', 'free-library')}
                    value={readingCollectionFilter}
                    onChange={unlessSpoken(setReadingCollectionFilter)}
                    options={[
                        { value: 'all', label: __('All collections', 'free-library') },
                        ...readingCollectionOptions.map((collection) => ({
                            value: String(collection.id),
                            label: `${collection.title} (${collection.item_count})`,
                        })),
                    ]}
                />
            </div>
            <label htmlFor="saved-reading-filter-date" className="block w-full md:w-40">
                <span className="sr-only">{__('Filter by date', 'free-library')}</span>
                <SelectField
                    id="saved-reading-filter-date"
                    value={readingDateFilter}
                    onChange={(event) => {
                        if (!heldBySpeech())
                            setReadingDateFilter(event.target.value as ReadingDateFilter);
                    }}
                    className="h-11 w-full rounded-md border fl-border-control-border fl-bg-surface px-3 text-sm fl-text-text shadow-sm focus:fl-border-focus focus:outline-none focus:ring-1 focus:fl-ring-focus"
                >
                    {(['all', 'today', 'week', 'month'] as ReadingDateFilter[]).map((filter) => (
                        <option key={filter} value={filter}>
                            {getReadingDateFilterLabel(filter)}
                        </option>
                    ))}
                </SelectField>
            </label>
            <label htmlFor="saved-reading-filter-tag" className="block w-full md:w-40">
                <span className="sr-only">{__('Filter by tag', 'free-library')}</span>
                <SelectField
                    id="saved-reading-filter-tag"
                    value={readingTagFilter}
                    onChange={(event) => showNotesWithTag(normalizeReadingTag(event.target.value))}
                    className="h-11 w-full rounded-md border fl-border-control-border fl-bg-surface px-3 text-sm fl-text-text shadow-sm focus:fl-border-focus focus:outline-none focus:ring-1 focus:fl-ring-focus"
                >
                    <option value="">{__('All tags', 'free-library')}</option>
                    {readingTagFilter &&
                        !savedReadingTagSummaries.some(
                            (summary) => summary.tag === readingTagFilter,
                        ) && <option value={readingTagFilter}>{readingTagFilter}</option>}
                    {savedReadingTagSummaries.map((summary) => (
                        <option key={summary.tag.toLowerCase()} value={summary.tag}>
                            {`${summary.tag} (${summary.count})`}
                        </option>
                    ))}
                </SelectField>
            </label>
        </>
    );
    const renderNoteSortControl = () => (
        <label htmlFor="saved-reading-sort-option" className="block w-full md:w-40">
            <span className="sr-only">{__('Sort saved reading items', 'free-library')}</span>
            <SelectField
                id="saved-reading-sort-option"
                value={savedReadingSortOption}
                onChange={(event) =>
                    setSavedReadingSortOption(event.target.value as SavedReadingSortOption)
                }
                className="h-11 w-full rounded-md border fl-border-control-border fl-bg-surface px-3 text-sm fl-text-text shadow-sm focus:fl-border-focus focus:outline-none focus:ring-1 focus:fl-ring-focus"
            >
                {SAVED_READING_SORT_OPTION_IDS.map((sortOption) => (
                    <option key={sortOption} value={sortOption}>
                        {getSavedReadingSortOptionLabel(sortOption)}
                    </option>
                ))}
            </SelectField>
        </label>
    );
    const renderNotesFilterSheet = () => (
        <Modal
            title={__('Filter', 'free-library')}
            isOpen={isNotesFilterOpen}
            onClose={() => setIsNotesFilterOpen(false)}
            trapFocus
        >
            <div className="space-y-4">
                {renderNoteTypeChips()}
                <div className="grid gap-3">
                    {renderNoteFilterControls()}
                    {renderNoteSortControl()}
                </div>
                <div className="flex flex-wrap items-center justify-between gap-2 border-t fl-border-border pt-4">
                    <button type="button" onClick={clearNoteFilters} className={quietButtonClass}>
                        {__('Clear all', 'free-library')}
                    </button>
                    <button
                        type="button"
                        onClick={() => setIsNotesFilterOpen(false)}
                        className={primaryButtonClass}
                    >
                        {sprintf(
                            /* translators: %d: number of saved items the filters show. */
                            _n(
                                'Show %d item',
                                'Show %d items',
                                filteredReadingAnnotations.length,
                                'free-library',
                            ),
                            filteredReadingAnnotations.length,
                        )}
                    </button>
                </div>
            </div>
        </Modal>
    );
    const renderSavedReadingAnnotationCard = (annotation: ReadingAnnotation) => (
        <ReaderNoteDismissContext.Provider key={annotation.id} value={noteGuard.register}>
            <SavedReadingCard
                annotation={annotation}
                selected={activeReadingAnnotationId === annotation.id}
                bulkSelected={selectedReadingAnnotationIdSet.has(annotation.id)}
                selecting={isSelectingNotes}
                editing={{
                    note: editingReadingAnnotationId === annotation.id,
                    citation: editingReadingCitationAnnotationId === annotation.id,
                    tags: editingReadingTagsAnnotationId === annotation.id,
                }}
                values={{
                    note: editingReadingNote,
                    citation: editingReadingCitation,
                    tags: editingReadingTags,
                }}
                copied={copiedReadingAnnotationId === annotation.id}
                savingAnnotationId={savingReadingAnnotationId}
                deletePending={isReadingDeletePending}
                bulkWorking={Boolean(bulkReadingAction)}
                routeBaseUrl={routeBaseUrl}
                onSelectToggle={() =>
                    setSelectedReadingAnnotationId((current) =>
                        current === annotation.id ? null : annotation.id,
                    )
                }
                onBulkToggle={() => toggleReadingAnnotationSelection(annotation.id)}
                onTagClick={showNotesWithTag}
                onCopyCitation={(text) => void handleCopyReadingText(text, annotation.id)}
                onBeginCitation={() =>
                    afterNote(() => beginEditReadingAnnotationCitation(annotation))
                }
                onCitationChange={setEditingReadingCitation}
                onCancelCitation={() => {
                    setEditingReadingCitationAnnotationId(null);
                    setEditingReadingCitation('');
                }}
                onSaveCitation={() => void handleSaveReadingAnnotationCitation(annotation.id)}
                onBeginNote={() => afterNote(() => beginEditReadingAnnotationNote(annotation))}
                onNoteChange={setEditingReadingNote}
                onCancelNote={() => {
                    setEditingReadingAnnotationId(null);
                    setEditingReadingNote('');
                }}
                onSaveNote={() => void handleSaveReadingAnnotationNote(annotation.id)}
                onBeginTags={() => afterNote(() => beginEditReadingAnnotationTags(annotation))}
                onTagsChange={setEditingReadingTags}
                onCancelTags={() => {
                    setEditingReadingTagsAnnotationId(null);
                    setEditingReadingTags('');
                }}
                onSaveTags={() => void handleSaveReadingAnnotationTags(annotation.id)}
                onCopy={() => void handleCopyReadingAnnotation(annotation)}
                onDelete={() => handleDeleteReadingAnnotation(annotation)}
            />
        </ReaderNoteDismissContext.Provider>
    );

    const renderSavedReadingItems = () => {
        if (isReadingTypeReloading) {
            return (
                <p role="status" className="py-16 text-center fl-text-muted italic">
                    {__('Loading saved items…', 'free-library')}
                </p>
            );
        }
        if (!hasFilteredSavedReadingItems) {
            return (
                <div className="rounded-lg border border-dashed fl-border-border fl-bg-surface py-16 text-center fl-text-muted italic">
                    <p>{__('No saved reading items match these filters.', 'free-library')}</p>
                    {canLoadMoreReadingAnnotations && (
                        <div className="mt-4 flex justify-center">
                            <button
                                type="button"
                                onClick={loadMoreNotes}
                                disabled={isLoadingMoreReadingAnnotations}
                                className={secondaryButtonClass}
                            >
                                {isLoadingMoreReadingAnnotations
                                    ? __('Loading...', 'free-library')
                                    : __('Load more saved items', 'free-library')}
                            </button>
                        </div>
                    )}
                </div>
            );
        }

        const notesBulkAction = isReadingDeletePending ? 'delete' : bulkReadingAction;
        const notesBulkWorking = Boolean(notesBulkAction);
        const hasSelectedNotes = selectedFilteredReadingAnnotations.length > 0;

        return (
            <section>
                {isSelectingNotes && (
                    <div className="mb-4">
                        <SelectionBar
                            label={__('Selected items', 'free-library')}
                            selectedCount={selectedFilteredReadingAnnotations.length}
                            allSelected={allFilteredReadingAnnotationsSelected}
                            onSelectAll={handleSelectVisibleReadingAnnotations}
                            onDone={finishNotesSelection}
                            rootRef={focusOnMount('toolbar')}
                        >
                            <button
                                type="button"
                                onClick={handleCopySelectedReadingAnnotations}
                                disabled={notesBulkWorking || !hasSelectedNotes}
                                className={secondaryButtonClass}
                            >
                                <Icon
                                    name={notesBulkAction === 'copy' ? 'update' : 'clipboard'}
                                    className={`mr-1 align-middle ${notesBulkAction === 'copy' ? 'animate-spin' : ''}`}
                                />
                                {notesBulkAction === 'copy'
                                    ? __('Copying...', 'free-library')
                                    : copiedBulkReadingExport
                                      ? __('Copied', 'free-library')
                                      : __('Copy selected', 'free-library')}
                            </button>
                            <button
                                type="button"
                                onClick={handleDownloadSelectedReadingAnnotations}
                                disabled={notesBulkWorking || !hasSelectedNotes}
                                className={secondaryButtonClass}
                            >
                                <Icon
                                    name={notesBulkAction === 'download' ? 'update' : 'download'}
                                    className={`mr-1 align-middle ${notesBulkAction === 'download' ? 'animate-spin' : ''}`}
                                />
                                {notesBulkAction === 'download'
                                    ? __('Preparing...', 'free-library')
                                    : __('Download selected', 'free-library')}
                            </button>
                            <label
                                htmlFor="saved-reading-bulk-tags"
                                className="min-w-0 flex-1 xl:w-56 xl:flex-none"
                            >
                                <span className="sr-only">{__('Tags to add', 'free-library')}</span>
                                <input
                                    id="saved-reading-bulk-tags"
                                    type="text"
                                    value={bulkReadingTags}
                                    onChange={(event) => setBulkReadingTags(event.target.value)}
                                    placeholder={__('Add tags...', 'free-library')}
                                    className="h-11 w-full rounded-md border fl-border-border fl-bg-surface px-3 text-sm fl-text-text shadow-sm focus:fl-border-focus focus:outline-none focus:ring-1 focus:fl-ring-focus"
                                />
                            </label>
                            <button
                                type="button"
                                onClick={handleApplyBulkReadingTags}
                                disabled={
                                    notesBulkWorking ||
                                    !hasSelectedNotes ||
                                    parseReadingAnnotationTagsInput(bulkReadingTags).length === 0
                                }
                                className={primaryButtonClass}
                            >
                                <Icon
                                    name={notesBulkAction === 'tag' ? 'update' : 'tag'}
                                    className={`mr-1 align-middle ${notesBulkAction === 'tag' ? 'animate-spin' : ''}`}
                                />
                                {notesBulkAction === 'tag'
                                    ? __('Tagging...', 'free-library')
                                    : __('Add tags', 'free-library')}
                            </button>
                            <button
                                type="button"
                                onClick={handleDeleteSelectedReadingAnnotations}
                                disabled={notesBulkWorking || !hasSelectedNotes}
                                className={dangerButtonClass}
                            >
                                <Icon
                                    name={notesBulkAction === 'delete' ? 'update' : 'trash'}
                                    className={`mr-1 align-middle ${notesBulkAction === 'delete' ? 'animate-spin' : ''}`}
                                />
                                {readingDeletePhase === 'confirming'
                                    ? __('Confirming...', 'free-library')
                                    : notesBulkAction === 'delete'
                                      ? __('Deleting...', 'free-library')
                                      : __('Delete selected', 'free-library')}
                            </button>
                        </SelectionBar>
                    </div>
                )}
                <div className="grid gap-5">
                    {readingResourceFilter === 'all' &&
                    savedReadingSortOption === 'resource' &&
                    groupedFilteredReadingAnnotations.length > 1 ? (
                        groupedFilteredReadingAnnotations.map((group) => (
                            <section key={group.key} className="space-y-3">
                                <div className="flex items-center justify-between gap-3 border-b fl-border-border pb-2">
                                    <h3 className="truncate text-sm font-bold fl-text-text">
                                        {group.title}
                                    </h3>
                                    <span className="flex-shrink-0 rounded fl-bg-sunken px-2 py-0.5 text-[11px] font-semibold fl-text-muted">
                                        {group.annotations.length}
                                    </span>
                                </div>
                                <div className="grid gap-3">
                                    {group.annotations.map((annotation) =>
                                        renderSavedReadingAnnotationCard(annotation),
                                    )}
                                </div>
                            </section>
                        ))
                    ) : (
                        <div className="grid gap-3">
                            {filteredReadingAnnotations.map((annotation) =>
                                renderSavedReadingAnnotationCard(annotation),
                            )}
                        </div>
                    )}
                </div>
                {canLoadMoreReadingAnnotations && (
                    <div className="mt-4 flex flex-col items-center gap-2 text-center">
                        <button
                            type="button"
                            onClick={loadMoreNotes}
                            disabled={isLoadingMoreReadingAnnotations}
                            className={secondaryButtonClass}
                        >
                            <Icon name="update" className="mr-1 align-middle" />
                            {isLoadingMoreReadingAnnotations
                                ? __('Loading...', 'free-library')
                                : __('Load more saved items', 'free-library')}
                        </button>
                        {hasActiveReadingFilters && (
                            <p className="text-xs fl-text-muted">
                                {__(
                                    'More loaded items may appear only if they match the current filters.',
                                    'free-library',
                                )}
                            </p>
                        )}
                    </div>
                )}
            </section>
        );
    };

    if (!isLoggedIn && !userId)
        return (
            <div className="p-8 text-center fl-bg-danger-surface fl-text-danger">
                <a href={getLoginUrl(settings.login_url)} className="underline">
                    {__('Please log in.', 'free-library')}
                </a>
            </div>
        );
    // The name stays in its place while the shelves are read, and when they cannot be.
    const name = <LibraryName catalogue={routeBaseUrl} />;
    if (isLoading)
        return (
            <>
                {settings.name_in_bar === true && (
                    <div className="flex px-3 pt-2 sm:px-4 sm:pt-3 lg:px-5">{name}</div>
                )}
                <WorkspaceSkeleton label={__('Loading library...', 'free-library')} />
            </>
        );
    if (workspaceReadError)
        return (
            <div className="p-8 text-center fl-bg-canvas fl-text-text">
                {name}
                <p role="alert" className="mb-4 fl-text-danger">
                    {workspaceReadError}
                </p>
                <button
                    type="button"
                    className={primaryButtonClass}
                    onClick={() => void fetchData()}
                >
                    {__('Try again', 'free-library')}
                </button>
            </div>
        );

    return (
        <div
            className={`${isOwner ? 'flex h-full min-h-0 w-full flex-col overflow-hidden fl-bg-sunken px-3 py-2 sm:px-4 sm:py-3 lg:px-5' : 'max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8'} relative font-sans animate-fade-in`}
            onClickCapture={rememberListScroll}
        >
            <div className="flex shrink-0 items-center justify-end">
                {name}
                <AppearanceControl />
                <AccountMenu />
            </div>
            {!isOwner && (
                <div className="mb-6 flex flex-shrink-0 flex-col justify-between gap-3 border-b fl-border-border pb-6 md:flex-row md:items-center">
                    <div>
                        <h1 className="text-3xl font-bold fl-text-text">
                            {__('User Library', 'free-library')}
                        </h1>
                    </div>
                </div>
            )}

            <div
                className={isOwner ? 'flex min-h-0 flex-1 flex-col gap-3 lg:flex-row lg:gap-4' : ''}
            >
                {isOwner && (
                    <WorkspaceSidebar
                        isCollapsed={isLibrarySidebarCollapsed}
                        width={librarySidebarWidth}
                        activeTab={activeTab}
                        tabs={sidebarTabs}
                        catalogueDestination={resolveLibraryDestination('/')}
                        onToggleCollapse={() => setIsLibrarySidebarCollapsed((current) => !current)}
                        onTabChange={unlessSpoken(setActiveTab)}
                        onResizeStart={handleLibrarySidebarResizeStart}
                        onWidthChange={setLibrarySidebarWidth}
                    />
                )}

                <main
                    ref={listScroller}
                    className="min-h-0 min-w-0 flex-1 overflow-y-auto px-4 pb-4 pt-3 sm:rounded-lg sm:border fl-border-border sm:fl-bg-surface sm:pt-4 sm:shadow-sm"
                >
                    {failedWorkspaceFamilies.length > 0 && (
                        <div
                            role="alert"
                            className="mb-4 flex flex-wrap items-center gap-3 rounded border fl-border-danger fl-bg-danger-surface px-3 py-2 text-sm fl-text-danger"
                        >
                            <span>
                                {sprintf(
                                    /* translators: %s: comma-separated names of the library sections that could not be loaded. */
                                    __(
                                        'Some of My Library could not be loaded: %s.',
                                        'free-library',
                                    ),
                                    failedWorkspaceFamilies
                                        .map((family) => workspaceFamilyLabel(family))
                                        .join(', '),
                                )}
                            </span>
                            <button
                                type="button"
                                className={secondaryButtonClass}
                                onClick={() => void refreshDataQuietly()}
                            >
                                {__('Try again', 'free-library')}
                            </button>
                        </div>
                    )}
                    {isOwner && (
                        <div className="mb-3 flex flex-col gap-3 border-b fl-border-border pb-3 sm:mb-5 sm:flex-row sm:items-center sm:justify-between sm:pb-4">
                            <div className="min-w-0">
                                <h2 className="truncate text-xl font-bold fl-text-text">
                                    {activeWorkspaceTab.label}
                                </h2>
                            </div>
                        </div>
                    )}

                    <div className="min-h-[400px] space-y-4 max-sm:pb-24">
                        {activeTab === 'saved' && (
                            <SavedBooksTab
                                isOwner={isOwner}
                                bookmarks={bookmarks}
                                bookmarksById={bookmarksById}
                                filteredSavedBooks={filteredSavedBooks}
                                selectedFilteredSavedBooks={selectedFilteredSavedBooks}
                                selectedSavedBookIdSet={selectedSavedBookIdSet}
                                savedBookReadingSummaries={savedBookReadingSummaries}
                                savedBookStatusFilter={savedBookStatusFilter}
                                onStatusFilterChange={setSavedBookStatusFilter}
                                savedBookStatusCounts={savedBookStatusCounts}
                                savedBookSortOption={savedBookSortOption}
                                onSortChange={setSavedBookSortOption}
                                readingSearchTerm={readingSearchTerm}
                                onSearchChange={searchNotes}
                                normalizedReadingSearchTerm={normalizedReadingSearchTerm}
                                navigableCurrentReads={navigableCurrentReads}
                                readerDestination={readerDestination}
                                truncatedNotice={
                                    isOwner
                                        ? renderTruncatedLine(
                                              'progress',
                                              readingProgress.length,
                                              readingProgressTotal,
                                          )
                                        : null
                                }
                                isSelectingBooks={isSelectingBooks}
                                onStartSelecting={startBookSelection}
                                onFinishSelecting={finishBookSelection}
                                onToggleSelection={toggleSavedBookSelection}
                                onSelectVisible={handleSelectVisibleSavedBooks}
                                allSelected={allFilteredSavedBooksSelected}
                                bulkSavedBookMessage={bulkSavedBookMessage}
                                hasSelectedBooks={hasSelectedBooks}
                                isBookBulkWorking={isBookBulkWorking}
                                selectedBooksTooMany={selectedBooksTooMany}
                                bulkSavedBookCollectionOptions={bulkSavedBookCollectionOptions}
                                bulkSavedBookCollectionId={bulkSavedBookCollectionId}
                                onBulkCollectionChange={setBulkSavedBookCollectionId}
                                onAddSelectedToCollection={handleAddSelectedBooksToCollection}
                                bulkSavedBookAction={bulkSavedBookAction}
                                onRemoveSelectedBooks={() => void handleRemoveSelectedBooks()}
                                isRemovingBooks={isRemovingBooks}
                                onOpenCollectionCreation={openCollectionCreation}
                                focusOnMount={focusOnMount}
                                onRefresh={() => void refreshDataQuietly()}
                                onStartChoice={setStartChoice}
                                filterOpen={isBooksFilterOpen}
                                onFilterOpenChange={setIsBooksFilterOpen}
                            />
                        )}

                        {activeTab === 'saved-reading' && isOwner && (
                            <SavedReadingTab
                                hasSavedReadingItems={
                                    hasSavedReadingItems || isReadingTypeReloading
                                }
                                searchTerm={readingSearchTerm}
                                onSearchChange={searchNotes}
                                filterControls={renderNoteFilterControls()}
                                sortControl={renderNoteSortControl()}
                                typeChips={renderNoteTypeChips()}
                                notesFilterSheet={renderNotesFilterSheet()}
                                filteredCount={filteredReadingAnnotations.length}
                                selectedFilteredCount={selectedFilteredReadingAnnotations.length}
                                totalCount={readingAnnotations.length}
                                annotationsTotal={readingAnnotationsTotal}
                                savedReadingSortOption={savedReadingSortOption}
                                hasActiveReadingFilters={hasActiveReadingFilters}
                                activeNoteFilterCount={activeNoteFilterCount}
                                isSelectingNotes={isSelectingNotes}
                                bulkWorking={Boolean(bulkReadingAction)}
                                isReadingDeletePending={isReadingDeletePending}
                                isPreparingReadingExport={isPreparingReadingExport}
                                copiedReadingExport={copiedReadingExport}
                                onCopy={() =>
                                    isSelectingNotes
                                        ? handleCopySelectedReadingAnnotations()
                                        : handleCopyFilteredReadingAnnotations()
                                }
                                onDownload={() =>
                                    isSelectingNotes
                                        ? handleDownloadSelectedReadingAnnotations()
                                        : handleDownloadFilteredReadingAnnotations()
                                }
                                onToggleSelect={startNotesSelection}
                                onClearFilters={clearNoteFilters}
                                filterOpen={isNotesFilterOpen}
                                onFilterOpenChange={setIsNotesFilterOpen}
                                focusOnMount={focusOnMount}
                                isReadingCollectionFilterLoading={isReadingCollectionFilterLoading}
                                isReadingCollectionFilterFailed={isReadingCollectionFilterFailed}
                                onRetryReadingCollectionFilter={() =>
                                    setFailedReadingCollectionFilter(null)
                                }
                                selectedResource={selectedSavedReadingResource}
                                readerDestination={readerDestination}
                                resolveDestination={resolveLibraryDestination}
                                onAllResources={() => showNotesOf('all')}
                                items={renderSavedReadingItems()}
                            />
                        )}

                        {activeTab === 'authored' && (
                            <AuthoredTab
                                items={authoredItems}
                                filteredItems={filteredAuthoredItems}
                                searchTerm={resourceSearchTerm}
                                onSearchChange={setResourceSearchTerm}
                                sortOption={resourceSortOption}
                                onSortChange={setResourceSortOption}
                                filter={resourceFilter}
                                onFilterChange={setResourceFilter}
                                counts={authoredCounts}
                                filterOpen={isResourcesFilterOpen}
                                onFilterOpenChange={setIsResourcesFilterOpen}
                                resolveDestination={resolvePlainDestination}
                                truncatedNotice={renderTruncatedLine(
                                    'authoredItems',
                                    authoredItems.length,
                                )}
                            />
                        )}

                        {activeTab === 'collections' && isOwner && (
                            <CollectionsTab
                                collections={userCollections}
                                filteredCollections={filteredUserCollections}
                                counts={collectionCounts}
                                searchTerm={collectionSearchTerm}
                                onSearchChange={setCollectionSearchTerm}
                                sortOption={collectionSortOption}
                                onSortChange={setCollectionSortOption}
                                filter={collectionFilter}
                                onFilterChange={setCollectionFilter}
                                filterOpen={isCollectionsFilterOpen}
                                onFilterOpenChange={setIsCollectionsFilterOpen}
                                libraryPageUrl={profileSettings?.library_page_url || ''}
                                routeBaseUrl={routeBaseUrl}
                                workspaceItemsById={workspaceItemsById}
                                deletingCollectionId={deletingCollectionId}
                                onCreateCollection={() => openCollectionCreation([])}
                                onEditCollection={setEditingCollectionId}
                                onShareCollection={setSharingCollectionId}
                                onDeleteCollection={(collection) =>
                                    void handleDeleteCollection(collection)
                                }
                                truncatedNotice={renderTruncatedLine(
                                    'collections',
                                    userCollections.length,
                                )}
                            />
                        )}

                        {activeTab === 'shared' && isOwner && (
                            <SharedTab
                                items={sharedItems}
                                filteredItems={filteredSharedItems}
                                searchTerm={sharedSearchTerm}
                                onSearchChange={setSharedSearchTerm}
                                sortOption={sharedSortOption}
                                onSortChange={setSharedSortOption}
                                filterOpen={isSharedFilterOpen}
                                onFilterOpenChange={setIsSharedFilterOpen}
                                resolveDestination={resolvePlainDestination}
                                truncatedNotice={renderTruncatedLine(
                                    'sharedItems',
                                    sharedItems.length,
                                )}
                            />
                        )}

                        {activeTab === 'drafts' && isOwner && (
                            <DraftsTab
                                items={drafts}
                                filteredItems={filteredDraftsItems}
                                searchTerm={draftSearchTerm}
                                onSearchChange={setDraftSearchTerm}
                                sortOption={draftSortOption}
                                onSortChange={setDraftSortOption}
                                filterOpen={isDraftsFilterOpen}
                                onFilterOpenChange={setIsDraftsFilterOpen}
                                routeBaseUrl={routeBaseUrl}
                                resolveDestination={resolvePlainDestination}
                                truncatedNotice={renderTruncatedLine('drafts', drafts.length)}
                            />
                        )}

                        {activeTab === 'reading-apps' &&
                            isOwner &&
                            (hasReadingApps ? (
                                <ReadingAppsTab key={settings.user_id} />
                            ) : (
                                <p className="fl-text-muted">
                                    {__(
                                        'Reading apps are switched off on this site.',
                                        'free-library',
                                    )}
                                </p>
                            ))}

                        {activeTab === 'account' &&
                            isOwner &&
                            (hasAccount ? (
                                <AccountTab key={settings.user_id} />
                            ) : (
                                <p className="fl-text-muted">
                                    {__(
                                        'Accounts are looked after in WordPress on this site.',
                                        'free-library',
                                    )}
                                </p>
                            ))}

                        {activeTab === 'settings' && isOwner && profileSettings && (
                            <SettingsTab
                                userId={settings.user_id}
                                profileSettings={profileSettings}
                                isSavingProfileVisibility={isSavingProfileVisibility}
                                onSaveVisibility={(value) => void saveProfileVisibility(value)}
                            />
                        )}
                    </div>
                </main>
            </div>

            {isOwner && (
                <CreateCollectionDialog
                    isOpen={isCreateCollectionModalOpen}
                    onClose={closeCollectionCreation}
                    title={newCollectionTitle}
                    onTitleChange={setNewCollectionTitle}
                    description={newCollectionDescription}
                    onDescriptionChange={setNewCollectionDescription}
                    visibility={newCollectionVisibility}
                    onVisibilityChange={setNewCollectionVisibility}
                    displayMode={newCollectionDisplayMode}
                    onDisplayModeChange={setNewCollectionDisplayMode}
                    canPublish={Boolean(settings.is_editor_or_admin)}
                    seedBooks={collectionSeed}
                    isCreating={collectionCreation.isCreating}
                    needsReview={collectionCreation.needsReview}
                    onCreate={() => void collectionCreation.create()}
                />
            )}
            {startChoice && (
                <ReaderFormatChooser
                    isOpen={true}
                    onClose={() => setStartChoice(null)}
                    files={startChoice.copies}
                    itemTitle={startChoice.title}
                    getReaderPath={(file) => readerDestination(`/reader/${file.id}`)}
                />
            )}
            {sharingCollection && (
                <ShareModal
                    isOpen={true}
                    onClose={() => setSharingCollectionId(null)}
                    entityId={Number(sharingCollection.id)}
                    entityType="collection"
                    entityTitle={sharingCollection.title}
                    entitySlug={sharingCollection.slug}
                    {...(sharingCollection.visibility
                        ? { visibility: sharingCollection.visibility }
                        : {})}
                    canManageAccess={true}
                    canChangeVisibility={false}
                    existingToken={sharingCollection.sharing_token || ''}
                />
            )}
            {editingCollectionId && (
                <EditCollectionModal
                    isOpen={true}
                    collectionId={editingCollectionId}
                    onClose={() => setEditingCollectionId(null)}
                    onUpdate={() => void refreshDataQuietly()}
                    canPublish={Boolean(settings.is_editor_or_admin)}
                />
            )}
            <ReaderToast toast={undoToast} position="plain" onDismiss={dismissUndoToast} />
        </div>
    );
};

export default MyLibrary;
