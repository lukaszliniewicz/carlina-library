import { useState, useLayoutEffect, useRef, useId } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import CategoryEditor, { type CategoryEditDraft } from './CategoryEditor';
import type { CategoryRegistry } from '../../utils/categoryRegistry';
import { useCategoryRegistry } from '../../hooks/useCategoryRegistry';
import { useSettings } from '../../contexts/SettingsContext';
import { isCurrentEditorSession } from '../../utils/editorSession';
import { libraryRestTransport } from '../../utils/libraryRestTransport';
import Icon from '../Icon';
import { useNotifications } from '../../contexts/NotificationsContext';

const categoryCommandAcknowledged = (
    kind: string,
    id: number,
    value: unknown,
): value is { message: string } => {
    if (
        !value ||
        typeof value !== 'object' ||
        Array.isArray(value) ||
        !('message' in value) ||
        typeof value.message !== 'string' ||
        !value.message.trim()
    )
        return false;
    if (kind === 'bulk') return true;
    if (!('id' in value) || (typeof value.id !== 'number' && typeof value.id !== 'string'))
        return false;
    const returnedId = Number(value.id);
    return (
        Number.isSafeInteger(returnedId) &&
        returnedId > 0 &&
        String(returnedId) === String(value.id) &&
        (kind === 'create' || returnedId === id)
    );
};

const CategoryManagerEditor = () => {
    const read = useCategoryRegistry();
    const registry = read.model;
    const [newName, setNewName] = useState('');
    const [newParent, setNewParent] = useState(0);
    const [bulkMode, setBulkMode] = useState(false);
    const [bulkText, setBulkText] = useState('');
    const [editing, setEditing] = useState<{
        registry: CategoryRegistry;
        draft: CategoryEditDraft;
    } | null>(null);
    const [pending, setPending] = useState(false);
    const [requiresReview, setRequiresReview] = useState(false);
    const operation = useRef<{ controller: AbortController } | null>(null);
    const idPrefix = useId();
    const { confirm, notify } = useNotifications();
    const canWrite =
        read.status === 'ready' &&
        registry !== null &&
        read.current() &&
        isCurrentEditorSession(read.session) &&
        !pending &&
        !requiresReview;
    useLayoutEffect(
        () => () => {
            operation.current?.controller.abort();
            operation.current = null;
        },
        [read.restUrl],
    );
    useLayoutEffect(() => {
        if (read.status === 'session') {
            operation.current?.controller.abort();
            operation.current = null;
        }
    }, [read.status]);

    const reloadAndReview = () => {
        if (operation.current || !read.current()) return;
        setRequiresReview(false);
        read.reload();
    };
    const command = async (
        kind: 'create' | 'bulk' | 'update' | 'delete',
        id: number,
        payload: unknown,
        accepted: () => void,
    ) => {
        if (
            !canWrite ||
            !read.current() ||
            !isCurrentEditorSession(read.session) ||
            operation.current
        )
            return;
        const owned = { controller: new AbortController() };
        operation.current = owned;
        setPending(true);
        const current = () =>
            operation.current === owned && read.current() && isCurrentEditorSession(read.session);
        try {
            const response = await libraryRestTransport({
                path:
                    kind === 'bulk'
                        ? 'taxonomies/content_category/bulk-add'
                        : `taxonomies/content_category/terms${id ? `/${id}` : ''}`,
                restUrl: read.restUrl,
                headers: { 'X-WP-Nonce': read.session.nonce },
                signal: owned.controller.signal,
                method: kind === 'delete' ? 'DELETE' : kind === 'update' ? 'PUT' : 'POST',
                ...(kind === 'delete' ? {} : { data: payload }),
            });
            if (!current()) return;
            if (
                !response.ok ||
                response.status !== (kind === 'create' ? 201 : 200) ||
                !categoryCommandAcknowledged(kind, id, response.data)
            )
                throw new Error('Unconfirmed category command.');
            operation.current = null;
            setPending(false);
            accepted();
            read.reload();
            notify(response.data.message, 'success');
        } catch {
            if (!current()) return;
            operation.current = null;
            setPending(false);
            setRequiresReview(true);
        }
    };
    const handleAdd = () => {
        if (
            !newName.trim() ||
            (newParent !== 0 && !registry?.terms.some((term) => term.id === newParent))
        )
            return;
        void command('create', 0, { name: newName, parent: newParent }, () => {
            setNewName('');
            setNewParent(0);
        });
    };
    const handleBulkAdd = () => {
        if (!bulkText.trim()) return;
        const terms = bulkText
            .split('\n')
            .filter((line) => line.trim().length > 0)
            .map((line) => {
                const prefix = line.match(/^-*/)?.[0] || '';
                return { name: line.slice(prefix.length).trim(), level: prefix.length };
            });
        void command('bulk', 0, { terms }, () => {
            setBulkText('');
            setBulkMode(false);
        });
    };
    const handleDelete = async (id: number) => {
        if (
            !canWrite ||
            !read.current() ||
            operation.current ||
            !registry?.terms.some((term) => term.id === id)
        )
            return;
        const reservation = { controller: new AbortController() };
        operation.current = reservation;
        setPending(true);
        let approved = false;
        try {
            approved = await confirm({
                message: __('Delete this category? Items will be detached.', 'free-library'),
                destructive: true,
                confirmLabel: __('Delete', 'free-library'),
                cancelLabel: __('Cancel', 'free-library'),
            });
        } catch {
            approved = false;
        } finally {
            if (operation.current === reservation) {
                operation.current = null;
                if (read.current()) setPending(false);
            }
        }
        if (approved && read.current() && isCurrentEditorSession(read.session)) {
            await command('delete', id, undefined, () => {
                if (editing?.draft.id === id) setEditing(null);
            });
        }
    };
    const validNewParent =
        newParent === 0 || registry?.terms.some((term) => term.id === newParent) === true;
    const renderTree = () =>
        registry?.rows.map(({ category: node, depth }) => (
            <div key={node.id} className="group">
                <div
                    className="flex items-center justify-between gap-3 p-3 border-b fl-border-border hover:fl-bg-sunken"
                    style={{ paddingInlineStart: `${depth * 20 + 16}px` }}
                >
                    <div className="flex min-w-0 items-center gap-2">
                        {depth > 0 && <span className="fl-text-muted">↳</span>}
                        <span className="min-w-0 break-words font-medium fl-text-text">
                            {node.name}
                        </span>
                        <span className="text-xs fl-text-muted fl-bg-sunken px-2 rounded-full">
                            {node.item_count}
                        </span>
                    </div>
                    <div className="flex shrink-0 gap-2 opacity-100 md:opacity-0 md:group-hover:opacity-100 md:group-focus-within:opacity-100 transition-opacity">
                        <button
                            type="button"
                            disabled={!canWrite}
                            onClick={() => {
                                if (!canWrite || !registry) return;
                                setEditing({
                                    registry,
                                    draft: {
                                        id: node.id,
                                        name: node.name,
                                        description: node.description || '',
                                        parent: node.parent,
                                    },
                                });
                            }}
                            className="fl-text-link hover:fl-bg-selection p-1 rounded disabled:opacity-50"
                            title={__('Edit', 'free-library')}
                            aria-label={sprintf(
                                /* translators: %s: category name. */
                                __('Edit %s', 'free-library'),
                                node.name,
                            )}
                        >
                            <Icon name="edit" />
                        </button>
                        <button
                            type="button"
                            disabled={!canWrite}
                            onClick={() => {
                                void handleDelete(node.id);
                            }}
                            className="fl-text-danger hover:fl-bg-danger-surface p-1 rounded disabled:opacity-50"
                            title={__('Delete', 'free-library')}
                            aria-label={sprintf(
                                /* translators: %s: category name. */
                                __('Delete %s', 'free-library'),
                                node.name,
                            )}
                        >
                            <Icon name="trash" />
                        </button>
                    </div>
                </div>
            </div>
        ));
    const renderOptions = () =>
        registry?.rows.map(({ category, depth }) => (
            <option key={category.id} value={category.id}>
                {'- '.repeat(depth) + category.name}
            </option>
        ));

    return (
        <div className="space-y-6 animate-fade-in">
            <div className="flex justify-between items-center">
                <div>
                    <h2 className="text-xl font-bold fl-text-text">
                        {__('Content Categories', 'free-library')}
                    </h2>
                    <p className="fl-text-muted text-sm">
                        {__('Organize content by subject matter.', 'free-library')}
                    </p>
                </div>
                <button
                    onClick={() => setBulkMode(!bulkMode)}
                    disabled={pending}
                    className="fl-text-link hover:underline text-sm font-medium"
                >
                    {bulkMode
                        ? __('Switch to Simple Add', 'free-library')
                        : __('Bulk Import Mode', 'free-library')}
                </button>
            </div>

            <div className="fl-bg-sunken p-5 rounded-lg border fl-border-border">
                {bulkMode ? (
                    <div>
                        <label
                            htmlFor={`${idPrefix}-bulk-text`}
                            className="block text-sm font-bold fl-text-text mb-2"
                        >
                            {__('Bulk Import (Hierarchy via dashes)', 'free-library')}
                        </label>
                        <textarea
                            id={`${idPrefix}-bulk-text`}
                            value={bulkText}
                            readOnly={pending}
                            onChange={(e) => setBulkText(e.target.value)}
                            rows={6}
                            placeholder="Science&#10;- Physics&#10;-- Quantum Mechanics&#10;- Biology"
                            className="w-full p-3 border fl-border-control-border rounded mb-3 font-mono text-sm fl-bg-surface fl-text-text"
                        />
                        <button
                            onClick={handleBulkAdd}
                            disabled={!bulkText.trim() || !canWrite}
                            className="button button-primary disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            {__('Import Categories', 'free-library')}
                        </button>
                    </div>
                ) : (
                    <div className="grid grid-cols-1 sm:grid-cols-12 gap-4 items-end">
                        <div className="sm:col-span-5">
                            <label
                                htmlFor={`${idPrefix}-category-name`}
                                className="block text-xs font-bold fl-text-muted uppercase mb-1"
                            >
                                {__('Category Name', 'free-library')}
                            </label>
                            <input
                                id={`${idPrefix}-category-name`}
                                type="text"
                                value={newName}
                                readOnly={pending}
                                onChange={(e) => setNewName(e.target.value)}
                                className="w-full p-2 border fl-border-control-border rounded fl-bg-surface fl-text-text"
                                placeholder="e.g. Philosophy"
                            />
                        </div>
                        <div className="sm:col-span-5">
                            <label
                                htmlFor={`${idPrefix}-parent-category`}
                                className="block text-xs font-bold fl-text-muted uppercase mb-1"
                            >
                                {__('Parent Category', 'free-library')}
                            </label>
                            <select
                                id={`${idPrefix}-parent-category`}
                                value={newParent}
                                disabled={!canWrite}
                                onChange={(e) => setNewParent(parseInt(e.target.value))}
                                className="w-full p-2 border fl-border-control-border rounded fl-bg-surface fl-text-text"
                            >
                                <option value="0">{__('None (Top Level)', 'free-library')}</option>
                                {!validNewParent && (
                                    <option value={newParent} disabled>
                                        {sprintf(
                                            /* translators: %d: ID of the unavailable parent category. */
                                            __('Unavailable parent (#%d)', 'free-library'),
                                            newParent,
                                        )}
                                    </option>
                                )}
                                {renderOptions()}
                            </select>
                        </div>
                        <div className="sm:col-span-2">
                            <button
                                onClick={handleAdd}
                                disabled={!newName.trim() || !canWrite || !validNewParent}
                                className="button button-primary w-full h-[38px] disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                {__('Add', 'free-library')}
                            </button>
                        </div>
                    </div>
                )}
            </div>

            <div className="fl-bg-surface rounded-lg border fl-border-border overflow-hidden min-h-[200px]">
                {read.status === 'session' ? (
                    <p role="alert" className="p-8 text-center fl-text-muted">
                        {__(
                            'Your sign-in changed. Reload this page to manage categories.',
                            'free-library',
                        )}
                    </p>
                ) : read.status === 'error' ? (
                    <div role="alert" className="p-8 text-center fl-text-muted">
                        <p>
                            {__(
                                'Could not load categories. Your draft has been kept.',
                                'free-library',
                            )}
                        </p>
                        <button
                            type="button"
                            onClick={reloadAndReview}
                            className="mt-2 fl-text-link underline"
                        >
                            {__('Reload categories', 'free-library')}
                        </button>
                    </div>
                ) : read.status !== 'ready' ? (
                    <div role="status" className="p-8 text-center fl-text-muted">
                        {__('Loading...', 'free-library')}
                    </div>
                ) : registry?.terms.length === 0 ? (
                    <div className="p-8 text-center fl-text-muted">
                        {__('No categories found.', 'free-library')}
                    </div>
                ) : (
                    renderTree()
                )}
            </div>

            {requiresReview && (
                <div role="alert" className="p-4 border fl-border-border rounded text-sm">
                    <p>
                        {__(
                            'The change could not be confirmed. Reload categories and review their current state before trying again.',
                            'free-library',
                        )}
                    </p>
                    <button
                        type="button"
                        onClick={reloadAndReview}
                        disabled={pending}
                        className="mt-2 fl-text-link underline"
                    >
                        {__('Reload categories', 'free-library')}
                    </button>
                </div>
            )}
            {editing && (
                <CategoryEditor
                    draft={editing.draft}
                    registry={editing.registry}
                    pending={pending}
                    canSave={
                        read.status === 'ready' &&
                        read.current() &&
                        isCurrentEditorSession(read.session) &&
                        !requiresReview &&
                        registry === editing.registry
                    }
                    onChange={(draft) =>
                        setEditing((previous) => previous && { ...previous, draft })
                    }
                    onClose={() => {
                        if (!operation.current) setEditing(null);
                    }}
                    onSave={() => {
                        if (!canWrite || registry !== editing.registry) return;
                        const { id, name, description, parent } = editing.draft;
                        void command('update', id, { name, description, parent }, () =>
                            setEditing(null),
                        );
                    }}
                />
            )}
        </div>
    );
};

const CategoryManager = () => {
    const settings = useSettings();
    return <CategoryManagerEditor key={settings.rest_url} />;
};
export default CategoryManager;
