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
import { useNotifications } from '../contexts/NotificationsContext';
import { SINGLE } from './manage/reviewWording';
import { REVIEW_KEYS } from './manage/translations/reviewRoute';
import { SOURCES_KEYS } from './manage/sources/reviewPlace';
import { FILES_KEYS } from './manage/files/filesPlace';
import { DOCTOR_KEYS } from './manage/doctor/doctorPlace';
import { highlightsAreOn } from '../utils/highlightRecords';
import { useLeaveGuard } from '../hooks/useLeaveGuard';
import { primaryButtonClass } from './ui/buttonStyles';
import ManageMenu, { type ManageSection } from './manage/ManageMenu';
import { askedSection, openingSection, settingsSections } from './manage/settingsSections';

const LibrarySettings = lazy(() => import('./manage/LibrarySettings'));
const TranslationsManager = lazy(() => import('./manage/TranslationsManager'));
const LinksManager = lazy(() => import('./manage/LinksManager'));
const PeopleManager = lazy(() => import('./people/PeopleManager'));
const SourcesManager = lazy(() => import('./manage/SourcesManager'));
const FilesManager = lazy(() => import('./manage/FilesManager'));
const LibraryDoctor = lazy(() => import('./manage/LibraryDoctor'));
const WaitingEditions = lazy(() => import('./editions/WaitingEditions'));
const PendingComments = lazy(() => import('./manage/PendingComments'));
const HighlightManager = lazy(() => import('./highlights/HighlightManager'));

const Manage = () => {
    const [params, setParams] = useSearchParams();
    const location = useLocation();
    const askedTab = params.get('tab') || 'moderation';
    // Its name until invitations and accounts came together on one screen.
    const activeTab = askedTab === 'invitations' ? 'people' : askedTab;
    const [settingsDirty, setSettingsDirty] = useState(false);
    /** The settings of this page are from before the setup that was finished on it. */
    const [setUp, setSetUp] = useState(false);
    const [showHighlights, setShowHighlights] = useState(false);
    const asked = params.get('section');
    // Set by the Translations and Sources tabs: whether they may be left, asking first about
    // unsaved corrections.
    const screenLeave = useRef<(() => Promise<boolean>) | null>(null);
    // Whether one of them holds unsaved corrections, so the leave guard arms only then.
    const [screenDirty, setScreenDirty] = useState(false);
    const { confirm } = useNotifications();
    const settings = useSettings();
    // Not in the address: a section that is left keeps its unsaved changes, and an address would ask.
    const [settingsSection, setSettingsSection] = useState(() =>
        openingSection(settings.settings_notice, asked),
    );
    const highlightsOn = highlightsAreOn(settings.highlight_settings);
    const isEditorOrAdmin = settings?.is_editor_or_admin;
    const canManageSettings = Boolean(settings.can_manage_settings);
    const canReviewTranslations = settings.translation_review?.access === true;
    const canManageSources = settings.can_manage_sources === true;
    const canManageFiles = settings.can_manage_files === true;
    const hasFullManageAccess = Boolean(isEditorOrAdmin || canManageSettings);
    const translationsTab = {
        id: 'translations',
        label: SINGLE.Translations(),
        icon: 'translation',
        group: 'work' as const,
    };
    // For people who look after sources or translations and nothing else here.
    const ownTabs: ManageSection[] = [
        ...(canManageSources
            ? [
                  {
                      id: 'sources',
                      label: __('Sources', 'free-library'),
                      icon: 'folder',
                      group: 'work' as const,
                  },
              ]
            : []),
        ...(canManageFiles
            ? [
                  {
                      id: 'files',
                      label: __('Files', 'free-library'),
                      icon: 'database',
                      group: 'work' as const,
                  },
              ]
            : []),
        ...(canReviewTranslations ? [translationsTab] : []),
    ];
    const tabs: ManageSection[] = !hasFullManageAccess
        ? ownTabs
        : [
              {
                  id: 'moderation',
                  label: __('Moderation', 'free-library'),
                  icon: 'shield',
                  group: 'work',
              },
              ...ownTabs,
              // For editors, as the server has it: somebody who only changes settings is refused there.
              ...(isEditorOrAdmin
                  ? [
                        {
                            id: 'doctor',
                            label: __('Library Doctor', 'free-library'),
                            icon: 'stethoscope',
                            group: 'work' as const,
                        },
                    ]
                  : []),
              {
                  id: 'collections',
                  label: __('Collections', 'free-library'),
                  icon: 'portfolio',
                  group: 'catalogue',
              },
              {
                  id: 'authors',
                  label: __('Authors', 'free-library'),
                  icon: 'businessman',
                  group: 'catalogue',
              },
              {
                  id: 'categories',
                  label: __('Categories', 'free-library'),
                  icon: 'category',
                  group: 'catalogue',
              },
              {
                  id: 'types',
                  label: __('Item Types', 'free-library'),
                  icon: 'networking',
                  group: 'catalogue',
              },
              {
                  id: 'filters',
                  label: __('Quick Filters', 'free-library'),
                  icon: 'filter',
                  group: 'catalogue',
              },
              ...(isEditorOrAdmin
                  ? [
                        {
                            id: 'links',
                            label: __('Links', 'free-library'),
                            icon: 'admin-links',
                            group: 'catalogue' as const,
                        },
                    ]
                  : []),
              // Said only to administrators, and only where the Library itself takes people in.
              ...(typeof settings.invitations === 'boolean' || settings.private_works
                  ? [
                        {
                            id: 'people',
                            label: __('People', 'free-library'),
                            icon: 'admin-users',
                            group: 'library' as const,
                        },
                    ]
                  : []),
              ...(canManageSettings
                  ? [
                        {
                            id: 'settings',
                            label: __('Settings', 'free-library'),
                            icon: 'admin-generic',
                            group: 'library' as const,
                        },
                    ]
                  : []),
          ];
    const selectedTab = tabs.some((tab) => tab.id === activeTab)
        ? activeTab
        : hasFullManageAccess
          ? 'moderation'
          : (tabs[0]?.id ?? '');
    // Someone with a single screen here sees it named for what it is.
    const onlyTab = !hasFullManageAccess && tabs.length === 1 ? tabs[0] : undefined;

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
        if (screenLeave.current && !(await screenLeave.current())) return false;
        return true;
    }, [confirm, settingsDirty]);
    useLeaveGuard(confirmLeave, settingsDirty || screenDirty);

    // The settings open where they always do, unless somebody is led to the setup.
    const ledTo = useRef(`${selectedTab} ${asked}`);
    useEffect(() => {
        // Where they opened first stands: an answer from Google goes before the part in the address.
        if (ledTo.current === `${selectedTab} ${asked}`) return;
        ledTo.current = `${selectedTab} ${asked}`;
        if (selectedTab !== 'settings') setSettingsSection('general');
        else setSettingsSection((now) => askedSection(asked) ?? now);
    }, [selectedTab, asked]);

    if (!tabs.length)
        return (
            <div
                role="alert"
                className="p-8 fl-text-danger text-center fl-bg-danger-surface rounded-lg m-4 border fl-border-danger"
            >
                {__('You do not have permission to manage this Library.', 'free-library')}
            </div>
        );

    const changeTab = async (tab: string, section?: string) => {
        if (tab === selectedTab) return;
        if (!(await confirmLeave())) return;
        setParams((previous) => {
            const next = new URLSearchParams(previous);
            // A tab's own views do not follow the person to another tab.
            for (const key of [
                ...REVIEW_KEYS,
                ...SOURCES_KEYS,
                ...FILES_KEYS,
                ...DOCTOR_KEYS,
                'merge',
                'section',
            ])
                next.delete(key);
            next.set('tab', tab);
            if (section) next.set('section', section);
            return next;
        });
    };

    return (
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 font-sans">
            <div className="flex flex-col md:flex-row md:items-center justify-between mb-8">
                <div>
                    <h1 className="text-3xl font-bold fl-text-text">
                        {onlyTab?.label ?? __('Library Management', 'free-library')}
                    </h1>
                    {!onlyTab && (
                        <p className="fl-text-muted mt-1">
                            {__(
                                'Manage your content, structure, and settings from one place.',
                                'free-library',
                            )}
                        </p>
                    )}
                </div>
                {isEditorOrAdmin && highlightsOn && (
                    <button
                        type="button"
                        onClick={() => setShowHighlights(true)}
                        className="mt-4 rounded-lg border fl-border-border fl-bg-surface px-4 py-2 text-sm font-semibold fl-text-text md:mt-0"
                    >
                        {__('Manage highlights', 'free-library')}
                    </button>
                )}
            </div>

            {canManageSettings &&
                settings.setup_offered &&
                !setUp &&
                selectedTab !== 'settings' && (
                    <section
                        aria-labelledby="fl-setup-card"
                        className="mb-8 flex flex-wrap items-center justify-between gap-x-8 gap-y-4 rounded-lg border fl-border-border p-6"
                    >
                        <div className="min-w-0 flex-1 basis-80">
                            <h2 id="fl-setup-card" className="m-0 text-xl font-bold fl-text-text">
                                {__('Set up your library', 'free-library')}
                            </h2>
                            <p className="m-0 mt-1 max-w-2xl fl-text-muted">
                                {__(
                                    'Seven short questions, from what kind of library this is to who looks after it. Your site stays as it is until you apply the answers at the end.',
                                    'free-library',
                                )}
                            </p>
                        </div>
                        <button
                            type="button"
                            className={primaryButtonClass}
                            onClick={() => void changeTab('settings', 'setup')}
                        >
                            {__('Start the setup', 'free-library')}
                        </button>
                    </section>
                )}

            <div
                className={
                    tabs.length > 1
                        ? 'lg:grid lg:grid-cols-[13rem_minmax(0,1fr)] lg:gap-10'
                        : undefined
                }
            >
                {tabs.length > 1 && (
                    <ManageMenu
                        sections={tabs}
                        selected={selectedTab}
                        onSelect={(tab) => void changeTab(tab)}
                        {...(selectedTab === 'settings' && {
                            parts: settingsSections(),
                            part: settingsSection,
                            onSelectPart: setSettingsSection,
                        })}
                    />
                )}
                <div className="animate-fade-in min-h-[500px] min-w-0">
                    {selectedTab === 'moderation' && (
                        <>
                            {isEditorOrAdmin && (
                                <Suspense fallback={null}>
                                    <WaitingEditions />
                                </Suspense>
                            )}
                            <ModerationQueue />
                            {isEditorOrAdmin && (
                                <Suspense fallback={null}>
                                    <PendingComments />
                                </Suspense>
                            )}
                        </>
                    )}

                    {selectedTab === 'types' && <TypeManager />}

                    {selectedTab === 'categories' && <CategoryManager />}

                    {selectedTab === 'authors' && (
                        <AuthorManager
                            lookFor={(params.get('q') ?? '').slice(0, 100)}
                            compare={(params.get('merge') ?? '').split(',')}
                        />
                    )}

                    {selectedTab === 'collections' && <CollectionManager />}

                    {selectedTab === 'filters' && <QuickFiltersManager />}

                    {selectedTab === 'links' && (
                        <Suspense
                            fallback={<LoadingStatus label={__('Loading…', 'free-library')} />}
                        >
                            <LinksManager />
                        </Suspense>
                    )}

                    {selectedTab === 'people' && (
                        <Suspense
                            fallback={<LoadingStatus label={__('Loading…', 'free-library')} />}
                        >
                            <PeopleManager
                                invitations={settings.invitations}
                                privateWorks={settings.private_works === true}
                                me={Number(settings.user_id)}
                                accountsHere={settings.accounts_here === true}
                                address={String(
                                    settings.library_page_url || window.location.origin,
                                )}
                            />
                        </Suspense>
                    )}

                    {selectedTab === 'doctor' && (
                        <Suspense
                            fallback={<LoadingStatus label={__('Loading…', 'free-library')} />}
                        >
                            <LibraryDoctor />
                        </Suspense>
                    )}

                    {selectedTab === 'sources' && canManageSources && (
                        <Suspense
                            fallback={<LoadingStatus label={__('Loading…', 'free-library')} />}
                        >
                            <SourcesManager
                                leaveGuard={screenLeave}
                                onDirtyChange={setScreenDirty}
                            />
                        </Suspense>
                    )}

                    {selectedTab === 'files' && canManageFiles && (
                        <Suspense
                            fallback={<LoadingStatus label={__('Loading…', 'free-library')} />}
                        >
                            <FilesManager />
                        </Suspense>
                    )}

                    {selectedTab === 'translations' && canReviewTranslations && (
                        <Suspense
                            fallback={<LoadingStatus label={__('Loading…', 'free-library')} />}
                        >
                            <TranslationsManager
                                leaveGuard={screenLeave}
                                onDirtyChange={setScreenDirty}
                            />
                        </Suspense>
                    )}

                    {selectedTab === 'settings' && canManageSettings && (
                        <Suspense
                            fallback={
                                <LoadingStatus label={__('Loading settings…', 'free-library')} />
                            }
                        >
                            <LibrarySettings
                                onDirtyChange={setSettingsDirty}
                                section={settingsSection}
                                onSetUp={() => setSetUp(true)}
                                onSection={setSettingsSection}
                                {...(isEditorOrAdmin && {
                                    onHighlights: () => setShowHighlights(true),
                                })}
                            />
                        </Suspense>
                    )}
                </div>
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
