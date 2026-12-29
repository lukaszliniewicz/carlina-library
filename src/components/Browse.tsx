import CatalogueIntro from './CatalogueIntro';
import AppearanceSurface from './appearance/AppearanceSurface';
import { useInitialViewReady } from '../hooks/useInitialViewReady';
import { useState, useEffect, useCallback, useId, useMemo, useRef } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Link, useSearchParams } from 'react-router-dom';
import {
    cataloguePage,
    cataloguePageNumbers,
    isCatalogueSeed,
    normalizeContentLanguage,
} from '../utils/catalogueNavigation';
import ItemCard from './ItemCard';
import CataloguePageLink from './CataloguePageLink';
import HighlightsSection from './highlights/HighlightsSection';
import EmbedModal from './modals/EmbedModal';
import ContentsSearchResults from './contents-entries/ContentsSearchResults';
import { useContentsEntries } from './contents-entries/useContentsEntries';
import Modal from './Modal';
import QuickFilters from './QuickFilters';
import { applyCatalogueQuickFilter } from '../utils/catalogueQuickFilter';
import { getDeepActiveElement } from '../utils/focusTrap';
import FilterPanel from './filters/FilterPanel';
import { catalogueDiscoveryParams } from '../services/catalogueFacets';
import { useCatalogueFacets } from '../hooks/useCatalogueFacets';
import { useCatalogueRead } from '../hooks/useCatalogueRead';
import {
    readCataloguePage,
    readCataloguePageSeed,
    readCatalogueFacetsSeed,
    readHighlightsSeed,
} from '../utils/cataloguePageRead';
import { useSettings } from '../contexts/SettingsContext';
import { recommendationsAreUsed } from '../utils/recommendationsUse';
import Icon from './Icon';
import { CatalogueResultsSkeleton } from './ui/Skeleton';
import SearchField from './ui/SearchField';
import { useDebounce } from '../hooks/useDebounce';
import { useTaxonomyRegistry } from '../hooks/useTaxonomyRegistry';
import { useLibraryRegistryRead } from '../hooks/useLibraryRegistryRead';
import {
    readCatalogueLanguages,
    readCatalogueTypes,
    type CatalogueFilterState as FilterState,
} from '../utils/catalogueMetadata';
import { useDisplayPolicy } from '../display/useLibraryDisplay';
import { isRecord } from '../utils/records';
import {
    readContentLanguageChoice,
    themeOwnsContentLanguage,
    writeContentLanguageChoice,
} from './item-view/contentLanguageChoice';
import { queryHighlightTerms } from '../utils/searchText';
import { documentNavigation } from '../utils/documentNavigation';
import { listingLanguageTarget, prefixedListingLanguage } from '../utils/prefixedRoute';

const readDraftsChoice = (value: string | null): FilterState['drafts'] =>
    value === 'with' || value === 'only' ? value : '';

interface BrowseProps {
    initialData?: unknown;
    isRecommendationView?: boolean;
}

const Browse = ({ initialData, isRecommendationView = false }: BrowseProps) => {
    const displayPolicy = useDisplayPolicy();
    const [einkView, setEinkView] = useState<FilterState['viewMode']>('compact');
    const settings = useSettings();
    const localizationEnabled =
        isRecord(settings.features) && settings.features.localization === true;
    // With the theme's global control on the page this catalogue follows it.
    const contentLanguageOwned = themeOwnsContentLanguage(settings);
    // A language-prefixed listing reads its prefix language: the address,
    // not ?lang or a stored choice, names the language shown.
    const listingPrefix = isRecommendationView ? '' : prefixedListingLanguage();
    const [searchParams, setSearchParams] = useSearchParams();
    const usesRecommendations = recommendationsAreUsed(settings);
    const mayListDrafts = settings.is_editor_or_admin === true && !isRecommendationView;
    const bootstrapLanguageCodes = useMemo<string[]>(
        () =>
            Array.isArray(settings?.languages)
                ? (settings.languages as unknown[]).filter(
                      (code): code is string => typeof code === 'string' && code !== '',
                  )
                : [],
        [settings?.languages],
    );

    const [preferredLanguage, setPreferredLanguage] = useState(() => {
        // Settle on a registry code before the first query, so the catalogue
        // never asks in one language, cancels and asks again in another. The
        // theme forwards an explicit choice itself and never guesses from the
        // browser; the server names the language it preloaded the first page in.
        const named = [
            readContentLanguageChoice(),
            contentLanguageOwned ? settings.content_language : settings.catalogue_language,
            ...(contentLanguageOwned
                ? []
                : [navigator.language, settings.locale, document.documentElement.lang]),
        ];
        for (const raw of named) {
            const code = normalizeContentLanguage(raw || '', bootstrapLanguageCodes);
            if (bootstrapLanguageCodes.includes(code)) return code;
        }
        return bootstrapLanguageCodes[0] ?? '';
    });
    const filters = useMemo<FilterState>(
        () => ({
            keyword: searchParams.get('q') || searchParams.get('s') || '',
            searchIn: searchParams.get('search_in') || 'all',
            viewMode: searchParams.get('view') === 'compact' ? 'compact' : 'default',
            sortBy:
                searchParams.get('orderby') ||
                (searchParams.get('q') || searchParams.get('s')
                    ? 'search_relevance'
                    : 'date_created'),
            sortOrder: searchParams.get('order') || 'desc',
            category: searchParams.get('category') || '',
            type: searchParams.get('type') || '',
            language: searchParams.get('available_in') || searchParams.get('language') || '',
            contentLanguage: listingPrefix || searchParams.get('lang') || preferredLanguage,
            includeRecommendations:
                isRecommendationView ||
                (usesRecommendations && searchParams.get('include_recommendations') === '1'),
            drafts: mayListDrafts ? readDraftsChoice(searchParams.get('drafts')) : '',
        }),
        [
            searchParams,
            isRecommendationView,
            usesRecommendations,
            preferredLanguage,
            listingPrefix,
            mayListDrafts,
        ],
    );
    // Router navigation may render asynchronously. Keep consecutive user actions
    // based on the most recently requested selection rather than a stale closure.
    const filterSnapshot = useRef({ filters, searchParams });
    filterSnapshot.current = { filters, searchParams };
    const currentPage = cataloguePage(searchParams.get('fl_page'));
    const setFilters = useCallback(
        (
            update: FilterState | ((current: FilterState) => FilterState),
            resetPage = true,
            replace = false,
        ) => {
            const current = filterSnapshot.current;
            const next = typeof update === 'function' ? update(current.filters) : update;
            const params = new URLSearchParams(current.searchParams);
            const values = {
                q: next.keyword,
                search_in: next.searchIn === 'all' ? '' : next.searchIn,
                view: next.viewMode === 'default' ? '' : next.viewMode,
                orderby:
                    next.sortBy !== current.filters.sortBy
                        ? next.sortBy
                        : current.searchParams.get('orderby') || '',
                order: next.sortOrder === 'desc' ? '' : next.sortOrder,
                category: next.category,
                type: next.type,
                available_in: next.language,
                lang:
                    localizationEnabled &&
                    !listingPrefix &&
                    (current.searchParams.has('lang') ||
                        next.contentLanguage !== current.filters.contentLanguage)
                        ? next.contentLanguage
                        : '',
                include_recommendations:
                    next.includeRecommendations && !isRecommendationView ? '1' : '',
                drafts: next.drafts,
            };
            params.delete('s'); // WordPress reserves s for the site-wide search.
            params.delete('language');
            if (resetPage) params.delete('fl_page');
            Object.entries(values).forEach(([key, value]) =>
                value ? params.set(key, value) : params.delete(key),
            );
            filterSnapshot.current = { filters: next, searchParams: params };
            setSearchParams(params, { replace });
        },
        [setSearchParams, localizationEnabled, isRecommendationView, listingPrefix],
    );
    const pageSearch = (page: number) => {
        const params = new URLSearchParams(searchParams);
        if (page > 1) params.set('fl_page', String(page));
        else params.delete('fl_page');
        return `?${params.toString()}`;
    };

    const [isAdvancedFiltersOpen, setIsAdvancedFiltersOpen] = useState(false);
    const viewMode = displayPolicy.profile === 'eink' ? einkView : filters.viewMode;
    const selectViewMode = (view: FilterState['viewMode']) => {
        if (displayPolicy.profile === 'eink') setEinkView(view);
        else setFilters((previous) => ({ ...previous, viewMode: view }), false);
    };
    const [isDesktop, setIsDesktop] = useState(
        () => window.matchMedia('(min-width: 1024px)').matches,
    );
    const filterTrigger = useRef<HTMLButtonElement>(null);
    const filterSidebar = useRef<HTMLElement>(null);
    const drawerOpen = useRef(isAdvancedFiltersOpen);
    drawerOpen.current = isAdvancedFiltersOpen;
    useEffect(() => {
        const media = window.matchMedia('(min-width: 1024px)');
        let frame = 0;
        const resize = () => {
            // The active element inside the app is behind a shadow root, where
            // ownerDocument.activeElement only reports the host.
            const sidebar = filterSidebar.current;
            const active = sidebar ? getDeepActiveElement(sidebar.ownerDocument) : null;
            const moveFocus =
                drawerOpen.current || Boolean(sidebar && active && sidebar.contains(active));
            setIsDesktop(media.matches);
            setIsAdvancedFiltersOpen(false);
            window.cancelAnimationFrame(frame);
            if (moveFocus)
                frame = window.requestAnimationFrame(() => {
                    (media.matches ? filterSidebar.current : filterTrigger.current)?.focus();
                });
        };
        media.addEventListener('change', resize);
        return () => {
            media.removeEventListener('change', resize);
            window.cancelAnimationFrame(frame);
        };
    }, []);
    const typeRead = useTaxonomyRegistry('type', readCatalogueTypes);
    const languageRead = useLibraryRegistryRead(
        'languages',
        readCatalogueLanguages,
        localizationEnabled,
    );
    const types = typeRead.model || [];
    const languageRegistry = useMemo(() => languageRead.model || [], [languageRead.model]);
    const languages = useMemo(
        () =>
            !localizationEnabled
                ? []
                : languageRead.status === 'ready'
                  ? languageRegistry.map((language) => language.code)
                  : bootstrapLanguageCodes,
        [languageRegistry, languageRead.status, localizationEnabled, bootstrapLanguageCodes],
    );
    const languageLabels = useMemo(
        () =>
            Object.fromEntries(languageRegistry.map((language) => [language.code, language.label])),
        [languageRegistry],
    );
    // Bootstrap codes normalize the first request; the current registry replaces them once ready.
    const knownLanguageCodes = languages;
    const effectiveContentLanguage = useMemo(
        () => normalizeContentLanguage(filters.contentLanguage, knownLanguageCodes),
        [filters.contentLanguage, knownLanguageCodes],
    );
    const discoveryFilters = useMemo<FilterState>(
        () => ({ ...filters, contentLanguage: effectiveContentLanguage }),
        [filters, effectiveContentLanguage],
    );
    const catalogueSeed = isCatalogueSeed(initialData) ? initialData : null;
    // The server seeds only the unfiltered catalogue page it already
    // rendered. Any other query state, page, view, or language mismatch
    // keeps the established fetch path and never reuses the first page.
    const seedMatchesRoute = Boolean(
        catalogueSeed &&
        !isRecommendationView &&
        (catalogueSeed.page || 1) === currentPage &&
        (() => {
            const params = new URLSearchParams(searchParams);
            params.delete('fl_page');
            return params.toString() === '';
        })(),
    );
    const seedMatchesLanguage =
        !localizationEnabled ||
        !catalogueSeed ||
        normalizeContentLanguage(catalogueSeed.lang || '', knownLanguageCodes) ===
            effectiveContentLanguage;
    const [embedItemId, setEmbedItemId] = useState<number | null>(null);
    const [submittedKeyword, setSubmittedKeyword] = useState<string | null>(null);
    const debouncedKeyword = useDebounce(filters.keyword, 350);
    // The keyword the list last asked for. While the debounce catches up, an
    // edit must never step the request back behind it, and a change made
    // elsewhere (a quick filter, a cleared box) must not bring it back either.
    const issuedKeyword = useRef(debouncedKeyword);
    const activeKeyword =
        submittedKeyword === filters.keyword
            ? submittedKeyword
            : filters.keyword === debouncedKeyword
              ? debouncedKeyword
              : issuedKeyword.current;
    useEffect(() => {
        issuedKeyword.current = activeKeyword;
    }, [activeKeyword]);
    const effectiveSort =
        searchParams.get('orderby') || (activeKeyword ? 'search_relevance' : 'date_created');

    const facetQuery = catalogueDiscoveryParams(
        discoveryFilters,
        activeKeyword,
        localizationEnabled,
        isRecommendationView,
    ).toString();
    const facets = useCatalogueFacets(facetQuery, isDesktop || isAdvancedFiltersOpen, true, () =>
        seedMatchesRoute && seedMatchesLanguage
            ? readCatalogueFacetsSeed(initialData, Date.now() / 1000)
            : null,
    );

    useEffect(() => {
        if (!languages.length || listingPrefix) return;
        const exact = languages.find(
            (code) => code.toLowerCase() === filters.contentLanguage.toLowerCase(),
        );
        const [primary = ''] = filters.contentLanguage.split('-');
        const base = primary.toLowerCase();
        const baseMatch = languages.find((code) => code.toLowerCase() === base);
        const configuredDefault = languageRegistry.find((language) => language.isDefault);
        const normalized = exact || baseMatch || configuredDefault?.code || languages[0];
        if (normalized && normalized !== filters.contentLanguage) {
            if (searchParams.has('lang'))
                setFilters((current) => ({ ...current, contentLanguage: normalized }), false, true);
            else setPreferredLanguage(normalized);
        }
    }, [
        languages,
        languageRegistry,
        filters.contentLanguage,
        setFilters,
        searchParams,
        listingPrefix,
    ]);

    const listParams = new URLSearchParams(facetQuery);
    listParams.append('orderby', effectiveSort);
    listParams.append('order', filters.sortOrder);
    listParams.append('page', String(currentPage));
    listParams.append('per_page', '10');
    listParams.set('hierarchy', 'omit');
    // Only a prefixed listing links items to their pages in its language.
    if (listingPrefix) listParams.set('equivalents', '1');
    const pageRead = useCatalogueRead(
        'items',
        listParams.toString(),
        readCataloguePage,
        true,
        () =>
            seedMatchesRoute && seedMatchesLanguage
                ? readCataloguePageSeed(initialData, Date.now() / 1000)
                : null,
    );
    const isLoading = pageRead.status === 'loading';
    // The same question, asked of the published contents lists.
    const contentsRead = useContentsEntries(facetQuery, 20, {
        enabled:
            activeKeyword.trim() !== '' &&
            filters.searchIn !== 'description' &&
            filters.drafts !== 'only' &&
            !isRecommendationView,
        keepLast: true,
    });
    const contentsHeadingId = useId();
    const contentsHeading = useRef<HTMLHeadingElement>(null);
    useInitialViewReady(!isLoading);
    const items = pageRead.model?.items || [];
    const totalPages = pageRead.model?.pages || 1;
    const totalItems = pageRead.model?.total ?? null;
    const resultParams = new URLSearchParams(pageRead.modelQuery);
    const resultKeyword = resultParams.get('search') || '';
    const contentsTerms = queryHighlightTerms(
        new URLSearchParams(contentsRead.answered).get('search') || '',
    );
    const resultLanguage = resultParams.get('lang') || effectiveContentLanguage;
    // A stale bookmark can name a page past the end: the list is empty and Prev
    // would step back one page at a time. Move the address to the last real page
    // once the reply for this page says how many there are.
    const lastPage = Math.max(1, totalPages);
    const onMissingPage =
        pageRead.status === 'ready' &&
        pageRead.model !== null &&
        resultParams.get('page') === String(currentPage) &&
        currentPage > lastPage;
    useEffect(() => {
        if (!onMissingPage) return;
        const params = new URLSearchParams(searchParams);
        if (lastPage > 1) params.set('fl_page', String(lastPage));
        else params.delete('fl_page');
        setSearchParams(params, { replace: true });
    }, [onMissingPage, lastPage, searchParams, setSearchParams]);
    const searchError =
        pageRead.status === 'session'
            ? __('Your sign-in changed. Reload this page to load results.', 'free-library')
            : pageRead.status === 'error'
              ? __('Could not load results. Please try again.', 'free-library')
              : '';
    const fetchItems = pageRead.retry;
    const nothingFound =
        items.length === 0 &&
        !searchError &&
        !isLoading &&
        (contentsRead.status === 'ready' || contentsRead.status === 'idle') &&
        contentsRead.total === 0;

    const handleFilterChange = <Key extends keyof FilterState>(
        key: Key,
        value: FilterState[Key],
    ) => {
        // Only an explicit catalogue-language choice is stored; navigation and
        // normalisation never write.
        if (key === 'contentLanguage' && typeof value === 'string') {
            writeContentLanguageChoice(value);
            // Another language is another listing document.
            if (listingPrefix) {
                if (value !== effectiveContentLanguage) {
                    const params = new URLSearchParams(searchParams);
                    params.delete('fl_page');
                    documentNavigation.assign(
                        new URL(
                            listingLanguageTarget(value, params.toString()),
                            window.location.origin,
                        ).toString(),
                    );
                }
                return;
            }
        }
        setFilters((prev) => ({ ...prev, [key]: value }), true, key === 'keyword');
    };

    const handleQuickFilter = (params: Record<string, string> | null) => {
        setFilters((previous) => applyCatalogueQuickFilter(previous, params));
    };

    // Derived state for active filters count to show on the button
    const activeFilterCount = [
        filters.type,
        filters.category,
        filters.language,
        filters.includeRecommendations && !isRecommendationView,
        filters.drafts,
    ].filter(Boolean).length;

    const renderBrowseOptions = (variant: 'mobile' | 'desktop') => {
        const isMobile = variant === 'mobile';

        return (
            <div
                className={
                    isMobile
                        ? 'space-y-4 rounded-lg border fl-border-border fl-bg-surface p-3 shadow-sm lg:hidden'
                        : 'hidden flex-wrap items-center gap-3 lg:flex lg:w-auto'
                }
            >
                <div className="flex w-full items-center justify-between md:w-auto md:justify-start">
                    <span className="me-2 flex-shrink-0 text-xs font-bold uppercase fl-text-muted">
                        {__('Sort', 'free-library')}
                    </span>
                    <div className="relative min-w-0 flex-grow md:flex-grow-0">
                        <select
                            aria-label={__('Sort', 'free-library')}
                            value={`${filters.sortBy}-${filters.sortOrder}`}
                            onChange={(event) => {
                                const [sortBy, sortOrder] = event.target.value.split('-');
                                if (sortBy === undefined || sortOrder === undefined) return;
                                setFilters((prev) => ({ ...prev, sortBy, sortOrder }));
                            }}
                            className="block h-11 w-full min-w-0 rounded-md fl-border-control-border fl-bg-surface px-8 py-0 text-center text-sm [text-align-last:center] shadow-sm focus:fl-border-focus focus:outline-none focus:fl-ring-focus"
                        >
                            <option value="search_relevance-desc">
                                {__('Relevance', 'free-library')}
                            </option>
                            <option value="date_created-desc">
                                {__('Recently added', 'free-library')}
                            </option>
                            <option value="date_created-asc">
                                {__('Earliest added', 'free-library')}
                            </option>
                            <option value="title-asc">{__('Title (A-Z)', 'free-library')}</option>
                            <option value="title-desc">{__('Title (Z-A)', 'free-library')}</option>
                            {settings.personal_ratings && (
                                <option value="my_rating-desc">
                                    {__('My rating', 'free-library')}
                                </option>
                            )}
                        </select>
                        <Icon
                            name="arrow-down-alt2"
                            className="pointer-events-none absolute end-2 top-1/2 mt-[0.5px] -translate-y-1/2 fl-text-text"
                        />
                    </div>
                </div>

                {!isMobile && <div className="mx-2 h-6 border-s fl-border-control-border" />}

                <div
                    data-display-segmented=""
                    className="flex w-full gap-1 rounded-lg border fl-border-control-border fl-bg-surface p-1 shadow-sm md:w-auto"
                >
                    <button
                        type="button"
                        onClick={() => selectViewMode('default')}
                        className={`flex flex-1 items-center justify-center rounded-md px-3 py-1.5 text-sm font-medium transition-colors md:flex-none ${viewMode === 'default' ? 'fl-bg-sunken fl-text-link shadow-sm' : 'fl-text-muted hover:fl-bg-sunken hover:fl-text-text'}`}
                        title={__('Card View', 'free-library')}
                        aria-pressed={viewMode === 'default'}
                    >
                        <Icon name="grid-view" className="me-1.5" />
                        <span>{__('Cards', 'free-library')}</span>
                    </button>
                    <button
                        type="button"
                        onClick={() => selectViewMode('compact')}
                        className={`flex flex-1 items-center justify-center rounded-md px-3 py-1.5 text-sm font-medium transition-colors md:flex-none ${viewMode === 'compact' ? 'fl-bg-sunken fl-text-link shadow-sm' : 'fl-text-muted hover:fl-bg-sunken hover:fl-text-text'}`}
                        title={__('List View', 'free-library')}
                        aria-pressed={viewMode === 'compact'}
                    >
                        <Icon name="menu" className="me-1.5" />
                        <span>{__('List', 'free-library')}</span>
                    </button>
                </div>
            </div>
        );
    };

    const filterPanel = (
        <FilterPanel
            showHeading={isDesktop}
            types={types}
            facets={facets.data}
            availability={facets.status}
            onRetry={facets.retry}
            onClear={() =>
                setFilters((current) => ({
                    ...current,
                    type: '',
                    category: '',
                    language: '',
                    includeRecommendations: isRecommendationView,
                    drafts: '',
                }))
            }
            languageLabels={languageLabels}
            contentLanguages={localizationEnabled && !contentLanguageOwned ? languageRegistry : []}
            metadataStatus={
                typeRead.status === 'session' ||
                (localizationEnabled && languageRead.status === 'session')
                    ? 'session'
                    : typeRead.status === 'error' ||
                        (localizationEnabled && languageRead.status === 'error')
                      ? 'error'
                      : 'ready'
            }
            onRetryMetadata={() => {
                typeRead.reload();
                if (localizationEnabled) languageRead.reload();
            }}
            filters={filters}
            onChange={handleFilterChange}
            isRecommendationView={isRecommendationView}
            mayListDrafts={mayListDrafts}
        />
    );

    return (
        <AppearanceSurface className="free-library-browse">
            <div className="fl-catalogue-columns">
                {isDesktop && (
                    <aside
                        ref={filterSidebar}
                        tabIndex={-1}
                        aria-label={__('Catalogue filters', 'free-library')}
                        className="fl-catalogue-sidebar"
                    >
                        {settings.is_logged_in && (
                            <Link
                                to="/my-library"
                                className="mb-5 flex items-center gap-2 rounded-lg border fl-border-border px-4 py-3 font-medium fl-text-link hover:fl-bg-sunken"
                            >
                                <Icon name="bookmark" />
                                {__('My Library', 'free-library')}
                            </Link>
                        )}
                        {filterPanel}
                    </aside>
                )}
                <div className="fl-catalogue-main min-w-0">
                    <div className="mb-8 space-y-6">
                        <CatalogueIntro />
                        {/* Search Bar */}
                        <form
                            className="fl-bg-surface p-2 rounded-lg shadow-sm border fl-border-border flex flex-col sm:flex-row gap-2"
                            role="search"
                            onSubmit={(event) => {
                                event.preventDefault();
                                if (activeKeyword === filters.keyword) fetchItems();
                                else setSubmittedKeyword(filters.keyword);
                            }}
                        >
                            <SearchField
                                shellClassName="flex-grow"
                                inputClassName="border-none focus:ring-0 py-2.5 fl-text-text fl-placeholder-muted sm:text-sm"
                                placeholder={__('Search library…', 'free-library')}
                                value={filters.keyword}
                                onChange={(e) => handleFilterChange('keyword', e.target.value)}
                                type="search"
                                aria-label={__('Search library', 'free-library')}
                                aria-describedby="fl-search-help"
                                maxLength={200}
                            />

                            <div className="border-s fl-border-border hidden sm:block h-6 self-center mx-2"></div>

                            <div className="w-full sm:w-auto flex-shrink-0 min-w-[140px]">
                                <select
                                    aria-label={__('Search in', 'free-library')}
                                    className="block w-full border-none focus:ring-0 py-2.5 fl-text-muted sm:text-sm bg-transparent cursor-pointer"
                                    value={filters.searchIn}
                                    onChange={(e) => handleFilterChange('searchIn', e.target.value)}
                                >
                                    <option value="all">{__('All Fields', 'free-library')}</option>
                                    <option value="title">{__('Title', 'free-library')}</option>
                                    <option value="author">{__('Author', 'free-library')}</option>
                                    <option value="description">
                                        {__('Description', 'free-library')}
                                    </option>
                                </select>
                            </div>

                            <button
                                type="submit"
                                className="fl-bg-action hover:fl-bg-action-hover fl-text-on-action px-6 py-2 rounded-md font-medium text-sm transition-colors shadow-sm"
                            >
                                {__('Search', 'free-library')}
                            </button>
                        </form>
                        <p id="fl-search-help" className="text-xs fl-text-muted">
                            {__(
                                'Use words together, \"a quoted phrase\", or -word to exclude a term.',
                                'free-library',
                            )}
                        </p>

                        {!isRecommendationView &&
                            currentPage === 1 &&
                            !filters.keyword &&
                            !filters.category &&
                            !filters.type &&
                            !filters.language &&
                            !filters.drafts && (
                                <HighlightsSection
                                    contentLanguage={
                                        localizationEnabled ? effectiveContentLanguage : undefined
                                    }
                                    prefixLanguage={listingPrefix || undefined}
                                    preloaded={
                                        seedMatchesRoute && seedMatchesLanguage
                                            ? readHighlightsSeed(initialData, Date.now() / 1000)
                                            : null
                                    }
                                />
                            )}

                        <div className="mb-4">
                            <QuickFilters onApplyParams={handleQuickFilter} filters={filters} />
                        </div>

                        <div className="space-y-4">
                            {/* Controls Bar */}
                            <div className="fl-browse-controls flex flex-col items-stretch justify-between gap-3 rounded-lg border fl-border-border fl-bg-sunken p-2 sm:p-3 lg:flex-row lg:items-center">
                                <div className="flex items-center w-full lg:hidden">
                                    <button
                                        ref={filterTrigger}
                                        type="button"
                                        aria-haspopup="dialog"
                                        className={`
                                    inline-flex w-full items-center justify-center rounded-md border px-4 py-2 text-sm font-medium transition-all focus-visible:ring-2 focus-visible:fl-ring-focus md:w-auto
                                    ${
                                        isAdvancedFiltersOpen
                                            ? 'fl-bg-action fl-text-on-action fl-border-action shadow-md ring-2 fl-ring-focus'
                                            : 'fl-bg-surface fl-text-text fl-border-control-border hover:fl-bg-sunken hover:fl-border-control-border'
                                    }
                                `}
                                        aria-expanded={isAdvancedFiltersOpen}
                                        onClick={() =>
                                            setIsAdvancedFiltersOpen(!isAdvancedFiltersOpen)
                                        }
                                    >
                                        <Icon name="filter" className="me-2" />
                                        {__('Filters', 'free-library')}
                                        {activeFilterCount > 0 && (
                                            <span className="ms-2 fl-bg-selection fl-text-link text-xs font-bold px-2 py-0.5 rounded-full">
                                                {activeFilterCount}
                                            </span>
                                        )}
                                        <Icon
                                            name={
                                                isAdvancedFiltersOpen
                                                    ? 'arrow-up-alt2'
                                                    : 'arrow-down-alt2'
                                            }
                                            className="ms-2 opacity-50"
                                        />
                                    </button>
                                </div>

                                {renderBrowseOptions('desktop')}
                            </div>
                        </div>
                    </div>

                    <div
                        className={`space-y-4 ${contentsRead.total > 0 ? '' : 'min-h-[300px]'}`}
                        aria-busy={isLoading}
                    >
                        <div className="flex flex-wrap gap-x-2 text-sm fl-text-muted">
                            <p role="status" className="m-0">
                                {isLoading
                                    ? __('Updating results…', 'free-library')
                                    : searchError
                                      ? items.length
                                          ? __('Showing the previous results.', 'free-library')
                                          : __('Results are unavailable.', 'free-library')
                                      : totalItems !== null
                                        ? sprintf(
                                              /* translators: %d: number of catalogue results. */
                                              _n(
                                                  '%d result',
                                                  '%d results',
                                                  totalItems,
                                                  'free-library',
                                              ),
                                              totalItems,
                                          )
                                        : ''}
                            </p>
                            {contentsRead.total > 0 && !isLoading && (
                                <p role="status" className="m-0">
                                    <span aria-hidden="true">· </span>
                                    <button
                                        type="button"
                                        className="fl-text-link underline underline-offset-2"
                                        onClick={() => {
                                            contentsHeading.current?.scrollIntoView({
                                                block: 'start',
                                            });
                                            contentsHeading.current?.focus({ preventScroll: true });
                                        }}
                                    >
                                        {sprintf(
                                            /* translators: %d: number of papers and chapters found in tables of contents. */
                                            _n(
                                                '%d paper or chapter',
                                                '%d papers and chapters',
                                                contentsRead.total,
                                                'free-library',
                                            ),
                                            contentsRead.total,
                                        )}
                                    </button>
                                </p>
                            )}
                        </div>
                        {searchError && (
                            <div
                                role="alert"
                                className="rounded border fl-border-danger fl-bg-danger-surface p-4 fl-text-danger"
                            >
                                {searchError}{' '}
                                {pageRead.status !== 'session' && (
                                    <button
                                        type="button"
                                        className="underline"
                                        onClick={() => fetchItems()}
                                    >
                                        {__('Retry', 'free-library')}
                                    </button>
                                )}
                            </div>
                        )}
                        {isLoading && items.length === 0 ? (
                            // The status line above already announces the wait.
                            <CatalogueResultsSkeleton viewMode={viewMode} />
                        ) : items.length > 0 ? (
                            <div
                                className={
                                    viewMode === 'compact'
                                        ? 'flex flex-col gap-2'
                                        : 'fl-catalogue-cards'
                                }
                            >
                                {items.map((item) => (
                                    <ItemCard
                                        key={item.id}
                                        item={item.value}
                                        viewMode={viewMode}
                                        // Cover-left cards adapt to the available catalogue column.
                                        layout="horizontal"
                                        catalogueCard
                                        searchQuery={resultKeyword}
                                        contentLanguage={
                                            localizationEnabled ? resultLanguage : undefined
                                        }
                                        prefixLanguage={listingPrefix || undefined}
                                        showLanguageCoverage
                                        onEmbed={() => setEmbedItemId(item.id)}
                                    />
                                ))}
                            </div>
                        ) : nothingFound ? (
                            <div className="text-center py-16 fl-bg-sunken rounded-xl border-2 border-dashed fl-border-control-border">
                                <Icon name="search" className="text-4xl fl-text-muted mb-3" />
                                <p className="text-lg font-medium fl-text-text">
                                    {__('No items found.', 'free-library')}
                                </p>
                                <p className="fl-text-muted">
                                    {__(
                                        'Try adjusting your filters or search terms.',
                                        'free-library',
                                    )}
                                </p>
                                <button
                                    className="mt-4 fl-text-link hover:fl-text-link-hover font-medium"
                                    onClick={() => {
                                        setFilters({
                                            ...filters,
                                            keyword: '',
                                            category: '',
                                            type: '',
                                            language: '',
                                        });
                                    }}
                                >
                                    {__('Clear all filters', 'free-library')}
                                </button>
                            </div>
                        ) : null}
                    </div>

                    {totalPages > 1 && (
                        <nav
                            aria-label={__('Catalogue pages', 'free-library')}
                            className="scrollbar-hide -mx-1 mt-8 flex touch-pan-x items-center justify-start space-x-1 overflow-x-auto overscroll-x-contain px-1 pb-1 sm:mx-0 sm:mt-12 sm:justify-center sm:space-x-2 sm:px-0"
                        >
                            <CataloguePageLink
                                prefix={listingPrefix}
                                search={pageSearch(Math.max(1, currentPage - 1))}
                                aria-disabled={currentPage === 1}
                                tabIndex={currentPage === 1 ? -1 : undefined}
                                onClick={(event) => currentPage === 1 && event.preventDefault()}
                                className={`whitespace-nowrap rounded-md border px-3 py-2 text-sm font-medium transition-colors sm:px-4 ${currentPage === 1 ? 'cursor-not-allowed fl-border-border fl-text-muted' : 'fl-border-control-border fl-bg-surface fl-text-text hover:fl-bg-sunken hover:fl-text-link'}`}
                            >
                                &larr; {__('Prev', 'free-library')}
                            </CataloguePageLink>

                            <div className="flex space-x-1 px-1 sm:px-2">
                                {cataloguePageNumbers(totalPages, currentPage).map((pageNumber) => {
                                    if (
                                        pageNumber === 1 ||
                                        pageNumber === totalPages ||
                                        (pageNumber >= currentPage - 2 &&
                                            pageNumber <= currentPage + 2)
                                    ) {
                                        return (
                                            <CataloguePageLink
                                                key={pageNumber}
                                                prefix={listingPrefix}
                                                search={pageSearch(pageNumber)}
                                                onClick={(event) =>
                                                    currentPage === pageNumber &&
                                                    event.preventDefault()
                                                }
                                                aria-current={
                                                    currentPage === pageNumber ? 'page' : undefined
                                                }
                                                className={`px-3 py-1.5 border rounded-md text-sm font-medium transition-colors ${
                                                    currentPage === pageNumber
                                                        ? 'fl-bg-action fl-text-on-action fl-border-action'
                                                        : 'fl-bg-surface fl-text-text fl-border-control-border hover:fl-bg-sunken hover:fl-text-link'
                                                }`}
                                            >
                                                {pageNumber}
                                            </CataloguePageLink>
                                        );
                                    } else if (
                                        pageNumber === currentPage - 3 ||
                                        pageNumber === currentPage + 3
                                    ) {
                                        return (
                                            <span
                                                key={pageNumber}
                                                className="px-2 fl-text-muted self-center"
                                            >
                                                ...
                                            </span>
                                        );
                                    }
                                    return null;
                                })}
                            </div>

                            <CataloguePageLink
                                prefix={listingPrefix}
                                search={pageSearch(Math.min(totalPages, currentPage + 1))}
                                aria-disabled={currentPage >= totalPages}
                                tabIndex={currentPage >= totalPages ? -1 : undefined}
                                onClick={(event) =>
                                    currentPage >= totalPages && event.preventDefault()
                                }
                                className={`whitespace-nowrap rounded-md border px-3 py-2 text-sm font-medium transition-colors sm:px-4 ${currentPage === totalPages ? 'cursor-not-allowed fl-border-border fl-text-muted' : 'fl-border-control-border fl-bg-surface fl-text-text hover:fl-bg-sunken hover:fl-text-link'}`}
                            >
                                {__('Next', 'free-library')} &rarr;
                            </CataloguePageLink>
                        </nav>
                    )}

                    {/* When both reads fail, the message about the results is enough. */}
                    {!(
                        searchError &&
                        (contentsRead.status === 'error' || contentsRead.status === 'session')
                    ) && (
                        <ContentsSearchResults
                            read={contentsRead}
                            terms={contentsTerms}
                            headingId={contentsHeadingId}
                            headingRef={contentsHeading}
                        />
                    )}
                </div>
            </div>
            {!isDesktop && (
                <Modal
                    appearance="v1"
                    title={__('Catalogue filters', 'free-library')}
                    isOpen={isAdvancedFiltersOpen}
                    onClose={() => setIsAdvancedFiltersOpen(false)}
                    trapFocus
                    stickyHeader
                    className="fl-catalogue-drawer"
                >
                    {filterPanel}
                    <div className="mt-4">{renderBrowseOptions('mobile')}</div>
                    <button
                        type="button"
                        className="mt-4 w-full rounded-md fl-bg-action px-4 py-3 font-medium fl-text-on-action"
                        onClick={() => setIsAdvancedFiltersOpen(false)}
                    >
                        {__('Show results', 'free-library')}
                    </button>
                </Modal>
            )}

            {embedItemId && (
                <EmbedModal
                    isOpen={true}
                    itemId={embedItemId}
                    onClose={() => setEmbedItemId(null)}
                />
            )}
        </AppearanceSurface>
    );
};

export default Browse;
