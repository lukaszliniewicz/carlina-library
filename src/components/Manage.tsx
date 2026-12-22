import { lazy, Suspense, useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { useLocation, useSearchParams } from 'react-router-dom';
import { __ } from '@wordpress/i18n';
import { LoadingStatus } from './ui/LoadingStatus';
import TypeManager from './manage/TypeManager';
import CategoryManager from './manage/CategoryManager';
import CollectionManager from './manage/CollectionManager';
import AuthorManager from './manage/AuthorManager';
import ModerationQueue from './manage/ModerationQueue';
import QuickFiltersManager from './manage/QuickFiltersManager';
import { useSettings } from '../contexts/SettingsContext';
import Icon from './Icon';
import { useNotifications } from '../contexts/NotificationsContext';
import { SINGLE } from './manage/reviewWording';
import { REVIEW_KEYS } from './manage/translations/reviewRoute';
import { useLeaveGuard } from '../hooks/useLeaveGuard';

const LibrarySettings = lazy(() => import('./manage/LibrarySettings'));
const TranslationsManager = lazy(() => import('./manage/TranslationsManager'));
const SourcesManager = lazy(() => import('./manage/SourcesManager'));
const HighlightManager = lazy(() => import('./highlights/HighlightManager'));

const Manage = () => {
    const [params, setParams] = useSearchParams();
    const location = useLocation();
    const activeTab = params.get('tab') || 'moderation';
    const [settingsDirty, setSettingsDirty] = useState(false);
    const [showHighlights, setShowHighlights] = useState(false);
    // Set by the Translations tab: whether it may be left, asking first about unsaved corrections.
    const translationsLeave = useRef<(() => Promise<boolean>) | null>(null);
    // Whether the Translations tab holds unsaved corrections, so the leave guard arms only then.
    const [translationsDirty, setTranslationsDirty] = useState(false);
    const { confirm } = useNotifications();
    const settings = useSettings();
    const isEditorOrAdmin = settings?.is_editor_or_admin;
    const canManageSettings = Boolean(settings.can_manage_settings);
    const canReviewTranslations = settings.translation_review?.access === true;
    const canManageSources = settings.can_manage_sources === true;
    const hasFullManageAccess = Boolean(isEditorOrAdmin || canManageSettings || canManageSources);
    const isReviewOnly = canReviewTranslations && !hasFullManageAccess;
    const translationsTab = {
        id: 'translations',
        label: SINGLE.Translations(),
        icon: 'translation',
    };
    const tabs = isReviewOnly
        ? [translationsTab]
        : [
              ...(canManageSettings
                  ? [
                        {
                            id: 'settings',
                            label: __('Settings', 'free-library'),
                            icon: 'admin-generic',
                        },
                    ]
                  : []),
              { id: 'moderation', label: __('Moderation', 'free-library'), icon: 'shield' },
              { id: 'types', label: __('Item Types', 'free-library'), icon: 'networking' },
              { id: 'categories', label: __('Categories', 'free-library'), icon: 'category' },
              { id: 'authors', label: __('Authors', 'free-library'), icon: 'businessman' },
              { id: 'collections', label: __('Collections', 'free-library'), icon: 'portfolio' },
              { id: 'filters', label: __('Quick Filters', 'free-library'), icon: 'filter' },
              ...(canManageSources
                  ? [{ id: 'sources', label: __('Sources', 'free-library'), icon: 'folder' }]
                  : []),
              ...(canReviewTranslations ? [translationsTab] : []),
          ];
    const selectedTab = tabs.some((tab) => tab.id === activeTab)
        ? activeTab
        : isReviewOnly
          ? 'translations'
          : 'moderation';

    const locationId = `${location.key}|${location.pathname}${location.search}${location.hash}`;
    const previousLocation = useRef(locationId);
    useEffect(() => {
        if (previousLocation.current === locationId) return;
        previousLocation.current = locationId;
        if (settingsDirty) setSettingsDirty(false);
    }, [locationId, settingsDirty]);

    const confirmLeave = useCallback(async () => {
        if (
            settingsDirty &&
            !(await confirm({
                message: __('Discard your unsaved settings before changing tabs?', 'free-library'),
                confirmLabel: __('Discard changes', 'free-library'),
            }))
        )
            return false;
        if (translationsLeave.current && !(await translationsLeave.current())) return false;
        return true;
    }, [confirm, settingsDirty]);
    useLeaveGuard(
        confirmLeave,
        settingsDirty || (selectedTab === 'translations' && translationsDirty),
    );

    // In a narrow column the bar scrolls sideways, and an address can name a tab beyond its edge.
    const tabBar = useRef<HTMLElement>(null);
    useEffect(() => {
        const bar = tabBar.current;
        const tab = bar?.querySelector('[aria-current="page"]');
        if (!bar || !tab) return;
        const outer = bar.getBoundingClientRect();
        const inner = tab.getBoundingClientRect();
        if (inner.left < outer.left || inner.right > outer.right)
            bar.scrollLeft += inner.left - outer.left - (outer.width - inner.width) / 2;
    }, [selectedTab]);

    if (!hasFullManageAccess && !canReviewTranslations)
        return (
            <div
                role="alert"
                className="p-8 fl-text-danger text-center fl-bg-danger-surface rounded-lg m-4 border fl-border-danger"
            >
                {__('You do not have permission to manage this Library.', 'free-library')}
            </div>
        );

    const changeTab = async (tab: string) => {
        if (tab === selectedTab) return;
        if (!(await confirmLeave())) return;
        setParams((previous) => {
            const next = new URLSearchParams(previous);
            // The Translations tab's own views do not follow the person to another tab.
            for (const key of REVIEW_KEYS) next.delete(key);
            next.set('tab', tab);
            return next;
        });
    };

    return (
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 font-sans">
            <div className="flex flex-col md:flex-row md:items-center justify-between mb-8">
                <div>
                    {/* Someone who only reviews translations has one screen here, named for it. */}
                    <h1 className="text-3xl font-bold fl-text-text">
                        {isReviewOnly
                            ? SINGLE.Translations()
                            : __('Library Management', 'free-library')}
                    </h1>
                    {!isReviewOnly && (
                        <p className="fl-text-muted mt-1">
                            {__(
                                'Manage your content, structure, and settings from one place.',
                                'free-library',
                            )}
                        </p>
                    )}
                </div>
                {isEditorOrAdmin && (
                    <button
                        type="button"
                        onClick={() => setShowHighlights(true)}
                        className="mt-4 rounded-lg border fl-border-border fl-bg-surface px-4 py-2 text-sm font-semibold fl-text-text md:mt-0"
                    >
                        {__('Manage highlights', 'free-library')}
                    </button>
                )}
            </div>

            {/* Elegant Tab Navigation, left out when there is only the one tab */}
            <div className="border-b fl-border-border mb-8" hidden={tabs.length < 2}>
                <nav
                    ref={tabBar}
                    className="-mb-px flex space-x-8 overflow-x-auto scrollbar-hide"
                    aria-label={__('Tabs', 'free-library')}
                >
                    {tabs.map((tab) => {
                        const isActive = selectedTab === tab.id;
                        return (
                            <button
                                key={tab.id}
                                type="button"
                                aria-current={selectedTab === tab.id ? 'page' : undefined}
                                onClick={() => changeTab(tab.id)}
                                className={`
                                    group inline-flex items-center py-4 px-1 border-b-2 font-medium text-sm whitespace-nowrap transition-colors duration-200
                                    ${
                                        isActive
                                            ? 'fl-border-action fl-text-link'
                                            : 'border-transparent fl-text-muted hover:fl-text-text hover:fl-border-control-border'
                                    }
                                `}
                            >
                                <Icon
                                    name={tab.icon}
                                    className={`mr-2.5 text-lg ${isActive ? 'fl-text-link' : 'fl-text-muted group-hover:fl-text-muted'}`}
                                />
                                {tab.label}
                            </button>
                        );
                    })}
                </nav>
            </div>

            {/* Content Area */}
            <div className="animate-fade-in min-h-[500px]">
                {selectedTab === 'moderation' && <ModerationQueue />}

                {selectedTab === 'types' && <TypeManager />}

                {selectedTab === 'categories' && <CategoryManager />}

                {selectedTab === 'authors' && <AuthorManager />}

                {selectedTab === 'collections' && <CollectionManager />}

                {selectedTab === 'filters' && <QuickFiltersManager />}

                {selectedTab === 'sources' && canManageSources && (
                    <Suspense fallback={<LoadingStatus label={__('Loading…', 'free-library')} />}>
                        <SourcesManager />
                    </Suspense>
                )}

                {selectedTab === 'translations' && canReviewTranslations && (
                    <Suspense fallback={<LoadingStatus label={__('Loading…', 'free-library')} />}>
                        <TranslationsManager
                            leaveGuard={translationsLeave}
                            onDirtyChange={setTranslationsDirty}
                        />
                    </Suspense>
                )}

                {selectedTab === 'settings' && canManageSettings && (
                    <Suspense
                        fallback={<LoadingStatus label={__('Loading settings…', 'free-library')} />}
                    >
                        <LibrarySettings onDirtyChange={setSettingsDirty} />
                    </Suspense>
                )}
            </div>
            {showHighlights && (
                <Suspense
                    fallback={<LoadingStatus label={__('Loading highlights…', 'free-library')} />}
                >
                    <HighlightManager onClose={() => setShowHighlights(false)} />
                </Suspense>
            )}
        </div>
    );
};

export default Manage;
