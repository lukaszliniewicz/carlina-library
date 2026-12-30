import { useLayoutEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import EditAuthorModal from '../modals/EditAuthorModal';
import MergeAuthorsModal from '../modals/MergeAuthorsModal';
import Icon from '../Icon';
import SearchField from '../ui/SearchField';
import PeopleLookupPanel from '../people-lookup/PeopleLookupPanel';
import { useSettings } from '../../contexts/SettingsContext';
import { readEditorSession } from '../../utils/editorSession';
import { useDebounce } from '../../hooks/useDebounce';
import { certaintyLabel } from '../../utils/authorCertainty';
import { readMergeAuthorId } from '../../utils/authorMergeCompletion';
import { AUTHOR_MANAGER_LIMIT, type ManagedAuthor } from './authorManagerRecords';
import {
    useAuthorManagerRead,
    type AuthorFilter,
    type AuthorManagerSnapshot,
} from './useAuthorManagerRead';

interface Selection {
    snapshot: AuthorManagerSnapshot;
    ids: readonly number[];
}
type Intent = { sequence: number; snapshot: AuthorManagerSnapshot } & (
    { kind: 'edit'; author: ManagedAuthor } | { kind: 'merge'; selection: Selection }
);

/** `lookFor` is a name that an address brings, as Library Doctor's do. Else the review queue is shown. */
const AuthorManager = ({
    lookFor = '',
    compare = [],
}: {
    lookFor?: string;
    /** Numbers of people whom an address asks to compare. */
    compare?: readonly string[];
}) => {
    const [filter, setFilter] = useState<AuthorFilter>(lookFor ? 'all' : 'unstructured');
    const [search, setSearch] = useState(lookFor);
    const settings = useSettings();
    const { isLoggedIn, userId, nonce } = readEditorSession(settings);
    const restUrl = settings.rest_url;
    const context = useMemo(
        () => ({ restUrl, session: { isLoggedIn, userId, nonce } }),
        [restUrl, isLoggedIn, userId, nonce],
    );
    const scope = useMemo(() => ({ context, filter, search }), [context, filter, search]);
    const read = useAuthorManagerRead(scope, useDebounce(search, 350));
    const { snapshot, status } = read;
    const authors = snapshot?.authors ?? [];
    const isLoading = status === 'loading';
    const [selection, setSelection] = useState<Selection | null>(null);
    const selected = snapshot && selection?.snapshot === snapshot ? selection : null;
    const selectedIds = selected?.ids ?? [];
    const [intent, setIntent] = useState<Intent | null>(null);
    const [asked, setAsked] = useState(() => {
        const ids = compare.map(readMergeAuthorId).filter((id) => id !== null);
        return new Set(ids).size > 1 ? [...new Set(ids)] : [];
    });
    const intentOwner = useRef<Intent | null>(null);
    const sequence = useRef(0);
    useLayoutEffect(
        () => () => {
            intentOwner.current = null;
        },
        [],
    );
    const visibleIntent =
        intent &&
        intent.snapshot === snapshot &&
        (intent.kind === 'edit' || intent.selection === selected)
            ? intent
            : null;
    const retireIntent = () => {
        intentOwner.current = null;
        setIntent(null);
    };
    const retireQuery = () => {
        read.retire();
        retireIntent();
        setSelection(null);
    };
    const changeFilter = (value: typeof filter) => {
        if (value !== filter) {
            retireQuery();
            setFilter(value);
        }
    };
    const changeSearch = (value: string) => {
        if (value !== search) {
            retireQuery();
            setSearch(value);
        }
    };
    const hasLiveIntent = () => {
        const active = intentOwner.current;
        return (
            active !== null &&
            read.isCurrentSnapshot(active.snapshot) &&
            (active.kind === 'edit' || active.selection === selected)
        );
    };
    const openEditor = (author: ManagedAuthor) => {
        if (
            !snapshot ||
            !read.acceptSnapshot(snapshot) ||
            !authors.includes(author) ||
            hasLiveIntent()
        )
            return;
        const next: Intent = { kind: 'edit', sequence: ++sequence.current, snapshot, author };
        intentOwner.current = next;
        setIntent(next);
    };
    const openMerge = () => {
        if (
            !snapshot ||
            !selected ||
            selected.ids.length < 1 ||
            !read.acceptSnapshot(snapshot) ||
            hasLiveIntent()
        )
            return;
        const next: Intent = {
            kind: 'merge',
            sequence: ++sequence.current,
            snapshot,
            selection: selected,
        };
        intentOwner.current = next;
        setIntent(next);
    };
    const toggleSelect = (author: ManagedAuthor) => {
        if (!snapshot || !read.acceptSnapshot(snapshot) || !authors.includes(author)) return;
        if (intentOwner.current?.kind === 'merge') retireIntent();
        setSelection((previous) => {
            const ids = previous?.snapshot === snapshot ? previous.ids : [];
            return {
                snapshot,
                ids: ids.includes(author.id)
                    ? ids.filter((id) => id !== author.id)
                    : [...ids, author.id],
            };
        });
    };
    const clearSelection = () => {
        if (!snapshot || !read.acceptSnapshot(snapshot)) return;
        if (intentOwner.current?.kind === 'merge') retireIntent();
        setSelection(null);
    };
    const closeIntent = (value: Intent) => {
        if (intentOwner.current !== value) return;
        read.acceptSnapshot(value.snapshot);
        retireIntent();
        if (value.kind === 'merge') setSelection(null);
    };
    const completeIntent = (value: Intent) => {
        if (intentOwner.current !== value || !read.refresh(value.snapshot)) return;
        retireIntent();
        setSelection(null);
    };

    return (
        <div className="space-y-6">
            {settings.people_lookup === true && (
                <PeopleLookupPanel
                    mayStart={settings.can_manage_settings === true}
                    onChanged={() => {
                        if (snapshot) read.refresh(snapshot);
                    }}
                />
            )}
            <div className="flex flex-col sm:flex-row justify-between items-center gap-4 fl-bg-surface p-4 rounded-lg border fl-border-border shadow-sm">
                {/* View Toggles */}
                <div className="flex fl-bg-sunken p-1 rounded-lg">
                    {(
                        [
                            ['unstructured', __('Needs Review', 'free-library')],
                            ['probable', certaintyLabel('probable')],
                            ['all', __('All Authors', 'free-library')],
                        ] as const
                    ).map(([value, label]) => (
                        <button
                            key={value}
                            disabled={status === 'session'}
                            onClick={() => changeFilter(value)}
                            className={`px-4 py-2 text-sm font-medium rounded-md transition-all ${
                                filter !== value
                                    ? 'fl-text-muted hover:fl-text-text'
                                    : value === 'unstructured'
                                      ? 'fl-bg-surface shadow fl-text-danger'
                                      : 'fl-bg-surface shadow fl-text-link'
                            }`}
                        >
                            {label}
                        </button>
                    ))}
                </div>

                {/* Search & Actions */}
                <div className="flex flex-wrap items-center gap-3 w-full sm:w-auto justify-end">
                    {selectedIds.length > 0 && (
                        <div className="fl-bg-selection border fl-border-border p-1.5 rounded-lg flex items-center gap-3 animate-fade-in">
                            <span className="text-xs font-bold fl-text-link ml-1">
                                {sprintf(
                                    /* translators: %d: number of selected entries. */
                                    _n(
                                        '%d selected',
                                        '%d selected',
                                        selectedIds.length,
                                        'free-library',
                                    ),
                                    selectedIds.length,
                                )}
                            </span>
                            {selectedIds.length > 0 && (
                                <button
                                    onClick={openMerge}
                                    className="button button-small fl-bg-surface fl-text-link fl-border-control-border hover:fl-bg-action-hover hover:fl-text-on-action !py-0 !h-7"
                                >
                                    <Icon name="randomize" className="mr-1 !text-sm" />{' '}
                                    {__('Merge', 'free-library')}
                                </button>
                            )}
                            <button
                                onClick={clearSelection}
                                className="text-[10px] fl-text-muted hover:fl-text-text underline uppercase font-bold"
                            >
                                {__('Cancel', 'free-library')}
                            </button>
                        </div>
                    )}

                    {/* Fixed Search Input Styling */}
                    <SearchField
                        shellClassName="w-full sm:w-64"
                        inputClassName="pr-4 py-2 border fl-border-control-border rounded text-sm shadow-sm focus:fl-ring-focus focus:fl-border-focus"
                        placeholder={__('Search authors...', 'free-library')}
                        aria-label={__('Search authors...', 'free-library')}
                        disabled={status === 'session'}
                        value={search}
                        onChange={(e) => changeSearch(e.target.value)}
                    />
                </div>
            </div>

            {/* Responsive Table Wrapper */}
            <div
                aria-busy={isLoading}
                className="fl-bg-surface border fl-border-border rounded-lg overflow-hidden shadow-sm"
            >
                {status === 'session' || status === 'error' ? (
                    <div role="alert" className="p-6 fl-text-danger">
                        <p>
                            {status === 'session'
                                ? __(
                                      'Your session could not be verified. Reload the library to continue.',
                                      'free-library',
                                  )
                                : __('Could not load authors. Please try again.', 'free-library')}
                        </p>
                        <button
                            type="button"
                            className="button mt-3"
                            onClick={
                                status === 'session' ? () => window.location.reload() : read.retry
                            }
                        >
                            {status === 'session'
                                ? __('Reload library', 'free-library')
                                : __('Try again', 'free-library')}
                        </button>
                    </div>
                ) : isLoading ? (
                    <div role="status" className="p-12 text-center fl-text-muted">
                        {__('Loading...', 'free-library')}
                    </div>
                ) : authors.length === 0 ? (
                    <div className="p-12 text-center fl-text-muted italic">
                        {filter === 'unstructured' && !search
                            ? __('Great! No authors need review.', 'free-library')
                            : __('No authors found.', 'free-library')}
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-fl-border-border">
                            <thead className="fl-bg-sunken">
                                <tr>
                                    <th className="w-12 px-6 py-3"></th>
                                    <th className="px-6 py-3 text-left text-xs font-bold fl-text-muted uppercase tracking-wider w-full">
                                        {__('Name', 'free-library')}
                                    </th>
                                    <th className="px-6 py-3 text-left text-xs font-bold fl-text-muted uppercase tracking-wider whitespace-nowrap min-w-[140px]">
                                        {__('Status', 'free-library')}
                                    </th>
                                    <th className="px-6 py-3 text-left text-xs font-bold fl-text-muted uppercase tracking-wider whitespace-nowrap min-w-[120px]">
                                        {__('Type', 'free-library')}
                                    </th>
                                    <th className="px-6 py-3 text-right text-xs font-bold fl-text-muted uppercase tracking-wider whitespace-nowrap min-w-[100px]">
                                        {__('Actions', 'free-library')}
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="fl-bg-surface divide-y divide-fl-border-border">
                                {authors.map((author) => (
                                    <tr
                                        key={author.id}
                                        className={`hover:fl-bg-selection transition-colors ${selectedIds.includes(author.id) ? 'fl-bg-selection' : ''}`}
                                    >
                                        <td className="px-6 py-4 whitespace-nowrap">
                                            <input
                                                type="checkbox"
                                                aria-label={sprintf(
                                                    /* translators: %s: author name or slug. */ __(
                                                        'Select %s',
                                                        'free-library',
                                                    ),
                                                    author.name || author.slug,
                                                )}
                                                checked={selectedIds.includes(author.id)}
                                                onChange={() => toggleSelect(author)}
                                                className="rounded fl-border-control-border fl-text-link focus:fl-ring-focus h-4 w-4"
                                            />
                                        </td>
                                        <td className="px-6 py-4">
                                            <div className="flex items-center">
                                                <div className="flex-shrink-0 h-10 w-10">
                                                    {author.photo_url ? (
                                                        <img
                                                            className="h-10 w-10 rounded-full object-cover fl-avatar border fl-border-border"
                                                            src={author.photo_url}
                                                            alt=""
                                                            loading="lazy"
                                                            decoding="async"
                                                            width={40}
                                                            height={40}
                                                        />
                                                    ) : (
                                                        <div className="h-10 w-10 rounded-full fl-bg-sunken flex items-center justify-center fl-text-muted border fl-border-border">
                                                            <Icon name="businessman" />
                                                        </div>
                                                    )}
                                                </div>
                                                <div className="ml-4">
                                                    {/* Linked Name */}
                                                    <Link
                                                        to={`/author/${author.slug}`}
                                                        className="text-sm font-medium fl-text-text hover:fl-text-link hover:underline block"
                                                    >
                                                        {author.name || author.slug}
                                                    </Link>
                                                    <div className="text-xs fl-text-muted">
                                                        Slug: {author.slug}
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td className="px-6 py-4 whitespace-nowrap">
                                            {!author.is_structured ? (
                                                <span
                                                    className="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full fl-bg-warning-surface fl-text-warning"
                                                    title={__(
                                                        'Name is a simple string. Edit to split into First/Last names for correct sorting.',
                                                        'free-library',
                                                    )}
                                                >
                                                    {__('Needs Formatting', 'free-library')}
                                                </span>
                                            ) : (
                                                <span className="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full fl-bg-success-surface fl-text-success">
                                                    {__('Structured', 'free-library')}
                                                </span>
                                            )}
                                            {author.certainty !== 'printed' && (
                                                <span className="ml-2 text-xs fl-text-muted">
                                                    {certaintyLabel(author.certainty)}
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-6 py-4 whitespace-nowrap text-sm fl-text-muted">
                                            {author.entity_type === 'corporate' ? (
                                                <span className="flex items-center gap-1">
                                                    <Icon name="groups" />{' '}
                                                    {__('Organization', 'free-library')}
                                                </span>
                                            ) : (
                                                <span className="flex items-center gap-1">
                                                    <Icon name="admin-users" />{' '}
                                                    {__('Person', 'free-library')}
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                            <button
                                                aria-label={sprintf(
                                                    /* translators: %s: author name or slug. */ __(
                                                        'Edit %s',
                                                        'free-library',
                                                    ),
                                                    author.name || author.slug,
                                                )}
                                                onClick={() => openEditor(author)}
                                                className="fl-text-link hover:text-blue-900 fl-bg-selection px-3 py-1 rounded border fl-border-border hover:fl-border-control-border transition-all"
                                            >
                                                {__('Edit', 'free-library')}
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>

            {snapshot && authors.length === AUTHOR_MANAGER_LIMIT && (
                <p className="text-sm fl-text-muted" role="status">
                    {sprintf(
                        /* translators: %d: maximum number of displayed authors. */ __(
                            'Showing up to %d matches. Use search to refine this list.',
                            'free-library',
                        ),
                        AUTHOR_MANAGER_LIMIT,
                    )}
                </p>
            )}

            {visibleIntent?.kind === 'edit' && (
                <EditAuthorModal
                    key={visibleIntent.sequence}
                    isOpen
                    authorSlug={visibleIntent.author.slug}
                    onClose={() => closeIntent(visibleIntent)}
                    onSuccess={() => completeIntent(visibleIntent)}
                />
            )}

            {asked.length > 1 && status === 'ready' && (
                <MergeAuthorsModal
                    isOpen
                    isCurrentScope={() => read.isCurrentSnapshot(snapshot)}
                    onClose={() => setAsked([])}
                    authorsToMerge={asked.map((id) => ({
                        id,
                        name: authors.find((author) => author.id === id)?.name ?? '',
                    }))}
                    onSuccess={() => {
                        setAsked([]);
                        if (snapshot) read.refresh(snapshot);
                    }}
                />
            )}

            {visibleIntent?.kind === 'merge' && (
                <MergeAuthorsModal
                    key={visibleIntent.sequence}
                    isOpen
                    isCurrentScope={() =>
                        intentOwner.current === visibleIntent &&
                        read.isCurrentSnapshot(visibleIntent.snapshot)
                    }
                    onClose={() => closeIntent(visibleIntent)}
                    authorsToMerge={visibleIntent.snapshot.authors.filter((author) =>
                        visibleIntent.selection.ids.includes(author.id),
                    )}
                    onSuccess={() => completeIntent(visibleIntent)}
                />
            )}
        </div>
    );
};

export default AuthorManager;
