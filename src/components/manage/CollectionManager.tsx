import {
    useState,
    useEffect,
    useCallback,
    useMemo,
    useRef,
    useLayoutEffect,
} from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import EditCollectionModal from '../modals/EditCollectionModal';
import EmbedCollectionModal from '../modals/EmbedCollectionModal';
import Icon from '../Icon';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useSettings } from '../../contexts/SettingsContext';
import useAuth from '../../hooks/useAuth';
import { useCollectionCreation } from '../../hooks/useCollectionCreation';
import { deleteCollection } from '../../services/collectionDeletion';
import { isWorkspaceRecord } from '../my-library/workspaceRecords';

interface Collection {
    id: number;
    title: string;
    parent_id: number;
}

const COLLECTION_PAGE_SIZE = 100;
const COLLECTION_MAX_PAGES = 20;

const readCollections = (value: unknown): Collection[] => {
    if (!Array.isArray(value) || value.length > COLLECTION_PAGE_SIZE)
        throw new Error('Invalid collection list.');
    const ids = new Set<number>();
    const idValue = (entry: unknown) => {
        const number =
            typeof entry === 'string' && /^(0|[1-9]\d*)$/.test(entry) ? Number(entry) : entry;
        return typeof number === 'number' && Number.isSafeInteger(number) && number >= 0
            ? number
            : null;
    };
    return value.map((entry) => {
        if (!isWorkspaceRecord(entry)) throw new Error('Invalid collection list.');
        const id = idValue(entry.id);
        const parentId = idValue(entry.parent_id);
        if (
            id === null ||
            id === 0 ||
            ids.has(id) ||
            parentId === null ||
            typeof entry.title !== 'string'
        )
            throw new Error('Invalid collection list.');
        ids.add(id);
        return { id, title: entry.title, parent_id: parentId };
    });
};

const countHeader = (value: string | null): number | null => {
    if (value === null || !/^(0|[1-9][0-9]*)$/.test(value)) return null;
    const count = Number(value);
    return Number.isSafeInteger(count) ? count : null;
};

const isRawCollectionReply = (
    value: unknown,
): value is {
    ok: boolean;
    headers: { get: (name: string) => string | null };
    json: () => Promise<unknown>;
} =>
    typeof value === 'object' &&
    value !== null &&
    typeof (value as { json?: unknown }).json === 'function' &&
    typeof (value as { headers?: { get?: unknown } }).headers?.get === 'function';

const readCollectionPage = async (
    page: number,
    signal: AbortSignal,
): Promise<{ rows: Collection[]; totalPages: number | null }> => {
    const reply: unknown = await apiFetch({
        path: `collections?per_page=${COLLECTION_PAGE_SIZE}&page=${page}`,
        signal,
        parse: false,
    });
    if (isRawCollectionReply(reply)) {
        if (reply.ok !== true) throw new Error('Invalid collection list.');
        const data: unknown = await reply.json();
        return {
            rows: readCollections(data),
            totalPages: countHeader(reply.headers.get('X-WP-TotalPages')),
        };
    }
    return { rows: readCollections(reply), totalPages: null };
};

const CollectionManager = () => {
    const settings = useSettings();
    const { userId, isLoggedIn } = useAuth();
    const contextKey = JSON.stringify([userId, isLoggedIn, settings.rest_nonce, settings.rest_url]);
    const context = useMemo(() => ({ contextKey }), [contextKey]);
    const current = useRef<typeof context | null>(null);
    const read = useRef<AbortController | null>(null);
    const [list, setList] = useState<{
        context: typeof context;
        rows: Collection[];
        loading: boolean;
        error: boolean;
    } | null>(null);
    const collections = list?.context === context ? list.rows : [];
    const isLoading = list?.context === context ? list.loading : isLoggedIn;
    const readError = list?.context === context && list.error;
    const [title, setTitle] = useState('');
    const [parent, setParent] = useState(0);
    const [description, setDescription] = useState('');
    const [editingId, setEditingId] = useState<number | null>(null);
    const [embedCollectionId, setEmbedCollectionId] = useState<number | null>(null);
    const { confirm, notify } = useNotifications();
    const pendingDeletion = useRef<object | null>(null);
    const deletionReview = useRef<typeof context | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);
    const [deleteReviewContext, setDeleteReviewContext] = useState<typeof context | null>(null);
    const needsDeleteReview = deleteReviewContext === context;
    const deletionTargets = useRef<{ context: typeof context; ids: number[] } | null>(null);
    useLayoutEffect(() => {
        deletionTargets.current = {
            context,
            ids: list?.context === context ? list.rows.map(({ id }) => id) : [],
        };
        return () => {
            deletionTargets.current = null;
        };
    }, [context, list]);

    useLayoutEffect(() => {
        current.current = context;
        return () => {
            current.current = null;
            read.current?.abort();
        };
    }, [context]);
    const fetchCollections = useCallback(async () => {
        if (current.current !== context || !isLoggedIn) return;
        read.current?.abort();
        const controller = new AbortController();
        const reviewingDeletion = deletionReview.current === context;
        read.current = controller;
        setList({ context, rows: [], loading: true, error: false });
        const isCurrent = () =>
            current.current === context &&
            read.current === controller &&
            !controller.signal.aborted;
        try {
            const rows: Collection[] = [];
            const seen = new Set<number>();
            let page = 1;
            let totalPages: number | null = null;
            let hasMore = true;
            while (hasMore && page <= COLLECTION_MAX_PAGES) {
                const reply = await readCollectionPage(page, controller.signal);
                if (!isCurrent()) return;
                for (const row of reply.rows) {
                    if (seen.has(row.id)) throw new Error('Invalid collection list.');
                    seen.add(row.id);
                    rows.push(row);
                }
                if (totalPages === null) totalPages = reply.totalPages;
                hasMore =
                    totalPages !== null
                        ? page < totalPages
                        : reply.rows.length >= COLLECTION_PAGE_SIZE;
                page += 1;
            }
            if (hasMore) throw new Error('Collection list is too large.');
            if (!isCurrent()) return;
            setList({ context, rows, loading: false, error: false });
            // Only a read started after uncertainty may release its explicit review hold.
            if (
                reviewingDeletion &&
                deletionReview.current === context &&
                !pendingDeletion.current
            ) {
                deletionReview.current = null;
                setDeleteReviewContext(null);
            }
        } catch (error) {
            if (!isCurrent()) return;
            setList({ context, rows: [], loading: false, error: true });
            throw error;
        }
    }, [context, isLoggedIn]);
    useEffect(() => {
        void fetchCollections().catch(() => undefined);
    }, [fetchCollections]);
    const resetDraft = useCallback(() => {
        setTitle('');
        setParent(0);
        setDescription('');
    }, []);
    const resetCreationContext = useCallback(() => {
        resetDraft();
        setEditingId(null);
        setEmbedCollectionId(null);
    }, [resetDraft]);
    const creation = useCollectionCreation({
        contextKey,
        enabled: isLoggedIn,
        input: {
            title,
            description,
            parent_id: parent,
            visibility: 'public',
            display_mode: 'items',
        },
        onContextChange: resetCreationContext,
        onCreated: ({ followup }) => {
            resetDraft();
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
        reload: fetchCollections,
    });

    const handleDelete = async (id: number) => {
        const hasTarget = () =>
            deletionTargets.current?.context === context &&
            deletionTargets.current.ids.includes(id);
        if (
            current.current !== context ||
            settings.is_logged_in !== true ||
            !Number.isSafeInteger(settings.user_id) ||
            settings.user_id <= 0 ||
            !Number.isSafeInteger(id) ||
            id <= 0 ||
            isLoading ||
            readError ||
            deletionReview.current === context ||
            pendingDeletion.current ||
            !hasTarget()
        )
            return;
        // Reserve before confirmation; an in-flight mutation settles even after unmount.
        const operation = {};
        pendingDeletion.current = operation;
        setIsDeleting(true);
        const isCurrent = () =>
            current.current === context && pendingDeletion.current === operation;
        const reviewRequired = () => {
            deletionReview.current = context;
            setDeleteReviewContext(context);
            notify(
                __(
                    'Deletion could not be confirmed. Refresh collections before another deletion.',
                    'free-library',
                ),
                'error',
            );
        };
        let submitted = false;
        try {
            if (
                (await confirm({
                    message: __('Are you sure you want to delete this collection?', 'free-library'),
                    destructive: true,
                    confirmLabel: __('Delete', 'free-library'),
                    cancelLabel: __('Cancel', 'free-library'),
                })) !== true ||
                !isCurrent() ||
                !hasTarget()
            )
                return;
            submitted = true;
            const outcome = await deleteCollection(id);
            if (!isCurrent()) return;
            if (outcome.kind === 'unverified') {
                reviewRequired();
                return;
            }
            if (outcome.kind === 'refused') {
                notify(
                    outcome.children
                        ? __(
                              'Move or delete this collection’s subcollections before deleting it.',
                              'free-library',
                          )
                        : __(
                              'The collection could not be deleted. Review the collection and your permissions.',
                              'free-library',
                          ),
                    'error',
                );
                return;
            }
            setEditingId((value) => (value === id ? null : value));
            setEmbedCollectionId((value) => (value === id ? null : value));
            if (outcome.followup === 'cache')
                notify(
                    __(
                        'The collection was deleted, but the catalogue refresh is incomplete.',
                        'free-library',
                    ),
                    'info',
                );
            try {
                await fetchCollections();
            } catch {
                if (isCurrent())
                    notify(
                        __(
                            'The collection was deleted, but the collection list could not be refreshed.',
                            'free-library',
                        ),
                        'error',
                    );
            }
        } catch {
            if (isCurrent() && submitted) reviewRequired();
        } finally {
            if (pendingDeletion.current === operation) {
                pendingDeletion.current = null;
                if (current.current) setIsDeleting(false);
            }
        }
    };

    const renderList = (parentId = 0, level = 0) => {
        const levelItems = collections.filter((c) => Number(c.parent_id) === Number(parentId));

        if (levelItems.length === 0) return null;

        return levelItems.map((col) => (
            <div key={col.id} className="group">
                <div
                    className="flex items-center justify-between p-3 border-b fl-border-border hover:fl-bg-sunken transition-colors"
                    style={{ paddingInlineStart: `${level * 24 + 16}px` }}
                >
                    <div className="flex items-center gap-3">
                        {level > 0 && <span className="fl-text-muted text-lg">↳</span>}
                        <Icon name="portfolio" className="fl-text-muted" />
                        <span className="font-semibold fl-text-text">{col.title}</span>
                    </div>
                    <div className="flex shrink-0 gap-2 opacity-100 md:opacity-0 md:group-hover:opacity-100 md:group-focus-within:opacity-100 transition-opacity">
                        <button
                            type="button"
                            className="fl-text-muted hover:fl-bg-sunken p-1.5 rounded"
                            onClick={() => setEmbedCollectionId(col.id)}
                            title={__('Embed Collection', 'free-library')}
                            aria-label={sprintf(
                                /* translators: %s: collection title. */
                                __('Embed %s', 'free-library'),
                                col.title,
                            )}
                        >
                            <Icon name="shortcode" />
                        </button>
                        <button
                            type="button"
                            className="fl-text-link hover:fl-bg-selection p-1.5 rounded"
                            onClick={() => setEditingId(col.id)}
                            title={__('Edit', 'free-library')}
                            aria-label={sprintf(
                                /* translators: %s: collection title. */
                                __('Edit %s', 'free-library'),
                                col.title,
                            )}
                        >
                            <Icon name="edit" />
                        </button>
                        <button
                            type="button"
                            className="fl-text-danger hover:fl-bg-danger-surface p-1.5 rounded"
                            onClick={() => void handleDelete(col.id)}
                            disabled={
                                !isLoggedIn ||
                                isDeleting ||
                                needsDeleteReview ||
                                isLoading ||
                                readError
                            }
                            title={__('Delete', 'free-library')}
                            aria-label={sprintf(
                                /* translators: %s: collection title. */
                                __('Delete %s', 'free-library'),
                                col.title,
                            )}
                        >
                            <Icon name="trash" />
                        </button>
                    </div>
                </div>
                {renderList(col.id, level + 1)}
            </div>
        ));
    };

    // Helper to generate flattened list for the select dropdown
    const renderOptions = (parentId = 0, level = 0): JSX.Element[] => {
        const levelItems = collections.filter((c) => Number(c.parent_id) === Number(parentId));
        let options: JSX.Element[] = [];
        levelItems.forEach((c) => {
            options.push(
                <option key={c.id} value={c.id}>
                    {'- '.repeat(level) + c.title}
                </option>,
            );
            options = [...options, ...renderOptions(c.id, level + 1)];
        });
        return options;
    };

    return (
        <div className="animate-fade-in">
            <div className="flex justify-between items-center mb-6">
                <div>
                    <h3 className="text-xl font-bold fl-text-text">
                        {__('Collections', 'free-library')}
                    </h3>
                    <p className="text-sm fl-text-muted mt-1">
                        {__('Organize items into curated groups.', 'free-library')}
                    </p>
                </div>
            </div>

            <div className="fl-bg-sunken rounded-xl p-5 border fl-border-border mb-8">
                <h4 className="text-sm font-bold fl-text-muted uppercase tracking-wide mb-3">
                    {__('Create New', 'free-library')}
                </h4>
                <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <input
                        type="text"
                        value={title}
                        disabled={creation.isCreating}
                        onChange={(e) => setTitle(e.target.value)}
                        aria-label={__('Collection Title', 'free-library')}
                        placeholder={__('Collection Title', 'free-library')}
                        className="md:col-span-1"
                    />
                    <select
                        value={parent}
                        aria-label={__('Parent collection', 'free-library')}
                        disabled={creation.isCreating}
                        onChange={(e) => setParent(Number(e.target.value))}
                        className="md:col-span-1"
                    >
                        <option value="0">{__('No Parent', 'free-library')}</option>
                        {renderOptions(0, 0)}
                    </select>
                    <button
                        onClick={creation.create}
                        disabled={
                            !isLoggedIn ||
                            !title.trim() ||
                            creation.isCreating ||
                            creation.needsReview
                        }
                        className="button button-primary w-full md:w-auto h-[42px] self-end"
                    >
                        {creation.isCreating
                            ? __('Creating...', 'free-library')
                            : __('Add Collection', 'free-library')}
                    </button>
                </div>
                {creation.needsReview && (
                    <div role="alert" className="mt-3">
                        <p>
                            {__(
                                'Review the collection list before starting another.',
                                'free-library',
                            )}
                        </p>
                        <button
                            type="button"
                            className="button"
                            onClick={() => {
                                if (creation.reset()) resetDraft();
                            }}
                        >
                            {__('Discard draft', 'free-library')}
                        </button>
                    </div>
                )}
                <textarea
                    value={description}
                    disabled={creation.isCreating}
                    onChange={(e) => setDescription(e.target.value)}
                    aria-label={__('Description (optional)', 'free-library')}
                    placeholder={__('Description (optional)', 'free-library')}
                    className="w-full mt-4"
                    rows={2}
                />
            </div>

            <div className="fl-bg-surface rounded-lg border fl-border-border overflow-hidden">
                {needsDeleteReview && (
                    <div role="alert" className="p-4 border-b fl-border-border">
                        <p>
                            {__(
                                'Review the collection list before another deletion.',
                                'free-library',
                            )}
                        </p>
                        <button
                            type="button"
                            className="button"
                            disabled={isDeleting || isLoading}
                            onClick={() => void fetchCollections().catch(() => undefined)}
                        >
                            {__('Refresh collections', 'free-library')}
                        </button>
                    </div>
                )}
                {readError ? (
                    <div role="alert" className="p-8">
                        <p>{__('Could not load collections.', 'free-library')}</p>
                        <button
                            type="button"
                            className="button"
                            onClick={() => void fetchCollections().catch(() => undefined)}
                        >
                            {__('Retry', 'free-library')}
                        </button>
                    </div>
                ) : isLoading ? (
                    <div className="p-12 text-center fl-text-muted">
                        {__('Loading...', 'free-library')}
                    </div>
                ) : (
                    <div className="divide-y divide-fl-border-border">
                        {renderList(0, 0)}
                        {!isLoading && collections.length === 0 && (
                            <div className="p-8 text-center fl-text-muted italic">
                                {__('No collections found.', 'free-library')}
                            </div>
                        )}
                    </div>
                )}
            </div>

            {editingId && (
                <EditCollectionModal
                    isOpen={true}
                    collectionId={editingId}
                    onClose={() => setEditingId(null)}
                    onUpdate={() => void fetchCollections().catch(() => undefined)}
                    canPublish={Boolean(settings.is_editor_or_admin)}
                />
            )}

            {embedCollectionId && (
                <EmbedCollectionModal
                    collectionId={embedCollectionId}
                    onClose={() => setEmbedCollectionId(null)}
                />
            )}
        </div>
    );
};

export default CollectionManager;
