import { useInitialViewReady } from '../hooks/useInitialViewReady';
import {
    lazy,
    Suspense,
    useEffect,
    useLayoutEffect,
    useState,
    useMemo,
    useRef,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useParams, useNavigate } from 'react-router-dom';
import ItemCard from './ItemCard';
import { useSettings } from '../contexts/SettingsContext';
import Icon from './Icon';
import { EntityPageSkeleton } from './ui/Skeleton';
import AuthorCourses from './AuthorCourses';
import AuthorContributions from './contents-entries/AuthorContributions';
import { BioCreditLine, PhotoCreditLine } from './people-lookup/Credits';
import { useContentsEntries } from './contents-entries/useContentsEntries';
import { schemeLabel } from '../utils/authorCertainty';
import { withoutAuthorCourseRoots } from '../utils/authorCourses';
import { typePluralLabel } from '../utils/typeLabels';
import { useNotifications } from '../contexts/NotificationsContext';
import { isCurrentEditorSession, readEditorSession } from '../utils/editorSession';
import { readAuthorProfileRecord } from './author-profile/records';
import { useAuthorProfileRead, type ProfileScope } from './author-profile/useAuthorProfileRead';
import { readLibraryItemPage, type LibraryListItem } from '../utils/itemListRecords';
import { isLibraryReadSessionError, libraryReadRequest } from '../utils/libraryReadRequest';

// The editor (and its rich-text dependency) is not needed to read a profile.
const EditAuthorModal = lazy(() => import('./modals/EditAuthorModal'));
const PersonLookupDialog = lazy(() => import('./people-lookup/PersonLookupDialog'));

const PROFILE_BUTTON =
    'fl-bg-surface hover:fl-bg-sunken fl-text-text hover:fl-text-link px-3 py-1.5 rounded-md text-sm font-medium shadow border fl-border-border transition-colors';

const AuthorProfile = () => {
    const settings = useSettings();
    const { slug } = useParams();
    const navigate = useNavigate();
    const { notify } = useNotifications();
    const { isLoggedIn, userId, nonce } = readEditorSession(settings);
    const [attempt, setAttempt] = useState(0);
    const restUrl = settings.rest_url;
    const profileScope = useMemo(
        () => ({ slug, session: { isLoggedIn, userId, nonce }, restUrl, attempt }),
        [slug, isLoggedIn, userId, nonce, restUrl, attempt],
    );
    const profileOwner = useRef<ProfileScope | null>(null);
    const resourceRefresh = useRef<AbortController | null>(null);

    useLayoutEffect(() => {
        profileOwner.current = profileScope;
        return () => {
            if (profileOwner.current === profileScope) profileOwner.current = null;
            resourceRefresh.current?.abort();
            resourceRefresh.current = null;
        };
    }, [profileScope]);

    // Check permissions
    const isEditorOrAdmin =
        settings?.is_editor_or_admin === true && isCurrentEditorSession(profileScope.session);

    const {
        author,
        items,
        total,
        status,
        hasMore,
        loadingMore,
        loadMore,
        current,
        applySavedAuthor,
        applyResourceItems,
        invalidateSession,
    } = useAuthorProfileRead(profileScope, profileOwner);
    useInitialViewReady(status !== 'loading');
    // The address of a record that was merged into this one leads here.
    const present = author?.slug;
    useEffect(() => {
        if (present && slug && present !== slug)
            navigate(`/author/${encodeURIComponent(present)}`, { replace: true });
    }, [present, slug, navigate]);
    const contributions = useContentsEntries(`author_id=${author?.id ?? 0}`, 50, {
        enabled: author !== null,
    });
    const [editIntent, setEditIntent] = useState<{ scope: ProfileScope; authorId: number } | null>(
        null,
    );
    const [lookingUp, setLookingUp] = useState<ProfileScope | null>(null);
    const isEditModalOpen =
        editIntent?.scope === profileScope && editIntent.authorId === author?.id;

    const handleAuthorUpdate = (value: unknown) => {
        const owner = profileOwner.current;
        if (
            !owner ||
            owner !== profileScope ||
            !current() ||
            !isCurrentEditorSession(owner.session)
        )
            return;
        const updatedAuthor = readAuthorProfileRecord(value, author?.id ?? 0);
        resourceRefresh.current?.abort();
        resourceRefresh.current = null;
        applySavedAuthor(updatedAuthor);
        // An entry without a printed name shows the person's own, which may have changed.
        contributions.retry();
        // A changed canonical slug starts a new route-owned read.
        if (updatedAuthor.slug !== slug) {
            navigate(`/author/${updatedAuthor.slug}`, { replace: true });
        } else {
            // Attribution is relationship-owned, so a profile-name edit does
            // not change which resources belong to this contributor.
            const operation = new AbortController();
            resourceRefresh.current = operation;
            const refreshCurrent = () =>
                profileOwner.current === owner &&
                resourceRefresh.current === operation &&
                !operation.signal.aborted &&
                current() &&
                isCurrentEditorSession(owner.session) &&
                window.freeLibrarySettings?.rest_url === owner.restUrl;
            void libraryReadRequest({
                path: `items?bibliographic_author_ids[]=${updatedAuthor.id}&per_page=100&hierarchy=omit`,
                restUrl: owner.restUrl,
                signal: operation.signal,
                headers: { 'X-WP-Nonce': owner.session.nonce },
            })
                .then((itemsData) => {
                    if (!refreshCurrent()) return;
                    applyResourceItems(readLibraryItemPage(itemsData));
                })
                .catch((error) => {
                    if (!refreshCurrent()) return;
                    if (isLibraryReadSessionError(error)) {
                        invalidateSession();
                        return;
                    }
                    notify(
                        __(
                            'The author was saved, but their resources could not be refreshed. Reload the profile to try again.',
                            'free-library',
                        ),
                        'error',
                    );
                })
                .finally(() => {
                    if (resourceRefresh.current === operation) resourceRefresh.current = null;
                });
        }
    };

    const lmsCourses = useMemo(() => author?.lms_courses ?? [], [author]);
    const resourceItems = useMemo(
        () => withoutAuthorCourseRoots(items, lmsCourses),
        [items, lmsCourses],
    );

    // Group Library resources by type, without repeating the LMS course roots.
    const groupedItems = useMemo(() => {
        const groups: Record<string, LibraryListItem[]> = {};

        resourceItems.forEach((item) => {
            const type = item.terms.type[0];
            const heading = type ? typePluralLabel(type) : __('Others', 'free-library');

            const group = groups[heading] || [];
            group.push(item);
            groups[heading] = group;
        });

        // Sort groups alphabetically
        return Object.fromEntries(
            Object.entries(groups).sort(([left], [right]) =>
                left < right ? -1 : left > right ? 1 : 0,
            ),
        );
    }, [resourceItems]);

    if (status === 'loading')
        return <EntityPageSkeleton label={__('Loading...', 'free-library')} avatar />;
    if (status === 'error' || status === 'session')
        return (
            <div className="mx-auto max-w-xl space-y-4 p-8 text-center">
                <p role="alert">
                    {status === 'session'
                        ? __(
                              'Your session could not be verified. Reload the library to continue.',
                              'free-library',
                          )
                        : __('The author profile could not be loaded.', 'free-library')}
                </p>
                <button
                    type="button"
                    onClick={
                        status === 'session'
                            ? () => window.location.reload()
                            : () => {
                                  if (current()) setAttempt((previous) => previous + 1);
                              }
                    }
                    className="rounded border fl-border-control-border fl-bg-surface px-4 py-2 fl-text-text hover:fl-bg-sunken"
                >
                    {status === 'session'
                        ? __('Reload library', 'free-library')
                        : __('Try again', 'free-library')}
                </button>
            </div>
        );
    if (!author)
        return (
            <div className="p-12 text-center fl-text-danger fl-bg-danger-surface rounded-lg mx-4 mt-8">
                {__('Author not found.', 'free-library')}
            </div>
        );

    return (
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 font-sans animate-fade-in">
            {/* Header / Bio */}
            <div className="relative mb-12">
                <button
                    className="mb-4 flex items-center text-sm font-medium fl-text-muted hover:fl-text-link transition-colors"
                    onClick={() => navigate('/authors')}
                >
                    <Icon name="arrow-left-alt2" className="me-1 rtl:rotate-180" />{' '}
                    {__('All Authors', 'free-library')}
                </button>

                <div className="fl-bg-surface rounded-xl overflow-hidden border fl-border-border shadow-sm relative group">
                    {/* Admin Edit Button */}
                    {isEditorOrAdmin && (
                        <div className="absolute end-4 top-4 z-10 flex flex-wrap justify-end gap-2">
                            {settings.people_lookup === true && !author.network_user_link && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        if (current()) setLookingUp(profileScope);
                                    }}
                                    className={PROFILE_BUTTON}
                                >
                                    <Icon name="search" className="me-1 align-middle" />
                                    {__('Look up', 'free-library')}
                                </button>
                            )}
                            <button
                                type="button"
                                onClick={() => {
                                    if (current())
                                        setEditIntent({ scope: profileScope, authorId: author.id });
                                }}
                                className={PROFILE_BUTTON}
                            >
                                <Icon name="edit" className="me-1 align-middle" />
                                {__('Edit Profile', 'free-library')}
                            </button>
                        </div>
                    )}

                    {/* Banner-like background for visual flair */}
                    <div className="h-32 fl-bg-action"></div>

                    <div className="px-8 pb-8 flex flex-col md:flex-row gap-8 items-start -mt-12">
                        <div className="flex-shrink-0">
                            {author.photo_url ? (
                                <img
                                    src={author.photo_url.replace(/sz=w\d+/, 'sz=w400')}
                                    alt={author.name}
                                    loading="eager"
                                    decoding="async"
                                    fetchPriority="high"
                                    width={160}
                                    height={160}
                                    className="w-40 !h-40 rounded-xl object-cover border-4 fl-border-surface shadow-md fl-bg-surface"
                                />
                            ) : (
                                <div className="w-40 h-40 rounded-xl fl-bg-sunken flex items-center justify-center fl-text-muted border-4 fl-border-surface shadow-md">
                                    <Icon name="businessman" className="text-6xl" />
                                </div>
                            )}
                            {author.photo_url && author.photo_credit && (
                                <div className="max-w-40">
                                    <PhotoCreditLine credit={author.photo_credit} />
                                </div>
                            )}
                        </div>

                        <div className="flex-grow pt-4 md:pt-14">
                            <h1 className="text-4xl font-bold fl-text-text mb-2">{author.name}</h1>

                            <div className="flex flex-wrap gap-3 mb-6">
                                {(total > 0 || contributions.total === 0) && (
                                    <span className="inline-flex items-center px-3 py-0.5 rounded-full text-sm font-medium fl-bg-selection fl-text-link border fl-border-border">
                                        {sprintf(
                                            /* translators: %d: number of catalogue items credited to the author. */
                                            _n(
                                                '%d resource',
                                                '%d resources',
                                                total,
                                                'free-library',
                                            ),
                                            total,
                                        )}
                                    </span>
                                )}
                                {contributions.total > 0 && (
                                    <span className="inline-flex items-center px-3 py-0.5 rounded-full text-sm font-medium fl-bg-selection fl-text-link border fl-border-border">
                                        {sprintf(
                                            /* translators: %d: number of papers and chapters found in tables of contents. */
                                            _n(
                                                '%d paper or chapter',
                                                '%d papers and chapters',
                                                contributions.total,
                                                'free-library',
                                            ),
                                            contributions.total,
                                        )}
                                    </span>
                                )}
                                {(author.network_user_link || author.network_profile_url) && (
                                    <a
                                        href={
                                            author.network_user_link || author.network_profile_url
                                        }
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="inline-flex items-center px-3 py-0.5 rounded-full text-sm font-medium fl-bg-info-surface fl-text-info border fl-border-border hover:fl-bg-info-surface transition-colors"
                                    >
                                        <Icon name="admin-users" className="me-1" />
                                        {__('View profile', 'free-library')}
                                    </a>
                                )}
                                {author.identifiers.length > 0 && (
                                    <span className="inline-flex flex-wrap gap-x-3">
                                        {author.identifiers.map(({ scheme, url }) => (
                                            <a
                                                key={scheme}
                                                href={url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="inline-flex items-center py-0.5 text-sm fl-text-link underline"
                                            >
                                                {schemeLabel(scheme)}
                                            </a>
                                        ))}
                                    </span>
                                )}
                            </div>

                            {author.bio && (
                                <div
                                    className="prose prose-sm fl-text-muted max-w-3xl"
                                    dangerouslySetInnerHTML={{ __html: author.bio }}
                                />
                            )}
                            {author.bio && author.bio_credit && (
                                <BioCreditLine credit={author.bio_credit} />
                            )}
                        </div>
                    </div>
                </div>
            </div>

            {/* Content Grouped by Type */}
            <div className="space-y-12">
                <AuthorCourses courses={lmsCourses} />
                {hasMore && (
                    <div className="mb-4 flex flex-wrap items-center gap-3 text-sm fl-text-muted">
                        <p className="m-0">
                            {sprintf(
                                /* translators: 1: resources shown, 2: total resources credited to the author. */
                                __('Showing %1$s of %2$s available resources.', 'free-library'),
                                String(items.length),
                                String(total),
                            )}
                        </p>
                        <button
                            type="button"
                            onClick={loadMore}
                            disabled={loadingMore}
                            className="rounded border fl-border-control-border fl-bg-surface px-3 py-1 fl-text-text hover:fl-bg-sunken disabled:opacity-60"
                        >
                            {loadingMore
                                ? __('Loading…', 'free-library')
                                : __('Load more', 'free-library')}
                        </button>
                    </div>
                )}
                {resourceItems.length > 0 ? (
                    Object.entries(groupedItems).map(([type, groupItems]) => (
                        <div key={type}>
                            <div className="flex items-center mb-4">
                                <h3 className="text-xl font-bold fl-text-text">{type}</h3>
                                <div className="flex-grow h-px fl-bg-sunken ms-4"></div>
                            </div>

                            {/* Changed from Grid to Flex Column for Compact List */}
                            <div className="flex flex-col gap-3">
                                {groupItems.map((item) => (
                                    <ItemCard key={item.id} item={item} viewMode="compact" />
                                ))}
                            </div>
                        </div>
                    ))
                ) : lmsCourses.length === 0 &&
                  contributions.status === 'ready' &&
                  contributions.total === 0 ? (
                    <div className="text-center py-16 fl-bg-sunken rounded-xl border-2 border-dashed fl-border-border">
                        <Icon name="search" className="text-4xl fl-text-muted mb-2" />
                        <p className="fl-text-muted font-medium">
                            {__('No resources found for this author yet.', 'free-library')}
                        </p>
                    </div>
                ) : null}
                <AuthorContributions read={contributions} person={author} />
            </div>

            {lookingUp === profileScope && (
                <Suspense fallback={null}>
                    <PersonLookupDialog
                        author={author}
                        onClose={(changed) => {
                            setLookingUp(null);
                            if (changed && current()) setAttempt((previous) => previous + 1);
                        }}
                    />
                </Suspense>
            )}
            {/* Edit Modal */}
            {isEditModalOpen && (
                <Suspense fallback={null}>
                    <EditAuthorModal
                        editorScope={slug}
                        isOpen={true}
                        onClose={() => {
                            if (current()) setEditIntent(null);
                        }}
                        authorSlug={author.slug}
                        onSuccess={handleAuthorUpdate}
                    />
                </Suspense>
            )}
        </div>
    );
};

export default AuthorProfile;
