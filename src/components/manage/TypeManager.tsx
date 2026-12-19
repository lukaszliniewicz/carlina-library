import { useState, useLayoutEffect, useRef, useId } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import EditTypeModal from './EditTypeModal';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useSettings } from '../../contexts/SettingsContext';
import { useTaxonomyRegistry } from '../../hooks/useTaxonomyRegistry';
import { isCurrentEditorSession } from '../../utils/editorSession';
import { libraryRestTransport } from '../../utils/libraryRestTransport';
import {
    readManagedTypeRegistry,
    readTypeCommandAcknowledgment,
    type ManagedTypeRegistry,
    type ManagedResourceType,
} from './typeManagementModel';

const TypeManagerEditor = () => {
    const read = useTaxonomyRegistry('type', readManagedTypeRegistry);
    const registry = read.model;
    const types = registry?.types || [];
    const isLoading = read.status === 'loading';
    const [editing, setEditing] = useState<{
        registry: ManagedTypeRegistry;
        resourceType: ManagedResourceType;
    } | null>(null);
    const [newName, setNewName] = useState('');
    const [newArchetype, setNewArchetype] = useState('singular');
    const [newMediaType, setNewMediaType] = useState('document');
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
            setPending(false);
            setRequiresReview(true);
        }
    }, [read.status]);
    const reloadAndReview = () => {
        if (operation.current || !read.current()) return;
        setRequiresReview(false);
        read.reload();
    };
    const command = async (
        kind: 'create' | 'update' | 'delete',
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
                path: `taxonomies/type/terms${id ? `/${id}` : ''}`,
                restUrl: read.restUrl,
                headers: { 'X-WP-Nonce': read.session.nonce },
                signal: owned.controller.signal,
                method: kind === 'delete' ? 'DELETE' : kind === 'update' ? 'PUT' : 'POST',
                ...(kind === 'delete' ? {} : { data: payload }),
            });
            if (!current()) return;
            if (!response.ok) throw new Error('Unconfirmed type command.');
            const result = readTypeCommandAcknowledgment(kind, id, response.status, response.data);
            operation.current = null;
            setPending(false);
            accepted();
            read.reload();
            notify(result.message, 'success');
        } catch {
            if (!current()) return;
            operation.current = null;
            setPending(false);
            setRequiresReview(true);
        }
    };
    const handleAdd = () => {
        if (!newName.trim()) return;
        const formats: Readonly<Record<string, string>> = {
            document: 'pdf,epub,mobi,docx,txt',
            video: 'mp4,mov,avi,mkv,webm',
            audio: 'mp3,wav,ogg,m4a',
            image: 'jpg,jpeg,png,webp,tiff',
        };
        const subsidiary = newArchetype === 'unit' || newArchetype === 'auxiliary';
        void command(
            'create',
            0,
            {
                name: newName,
                logical_archetype: newArchetype,
                media_type: newMediaType,
                allowed_formats: formats[newMediaType] || '',
                allowed_roles: 'Author,Editor',
                is_subsidiary: Number(subsidiary),
                show_in_catalogue: Number(!subsidiary),
            },
            () => {
                setNewName('');
                setNewArchetype('singular');
                setNewMediaType('document');
            },
        );
    };
    const handleDelete = async (id: number) => {
        if (
            !canWrite ||
            !read.current() ||
            operation.current ||
            !registry?.types.some((type) => type.id === id)
        )
            return;
        const reservation = { controller: new AbortController() };
        operation.current = reservation;
        setPending(true);
        let approved = false;
        try {
            approved = await confirm({
                message: __('Delete this type? Items will be detached.', 'free-library'),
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
                if (editing?.resourceType.id === id) setEditing(null);
            });
        }
    };
    const getArchetypeBadge = (archetype: string | null) => {
        const colors: Readonly<Record<string, string>> = {
            singular: 'fl-bg-selection fl-text-link',
            container: 'bg-purple-100 text-purple-800',
            unit: 'fl-bg-success-surface fl-text-success',
            auxiliary: 'fl-bg-sunken fl-text-text',
        };
        return (
            <span
                className={`rounded px-2 py-1 text-xs font-bold uppercase ${colors[archetype || ''] || 'fl-bg-selection fl-text-link'}`}
            >
                {archetype || __('Unspecified', 'free-library')}
            </span>
        );
    };

    return (
        <div className="space-y-8 animate-fade-in">
            {read.status === 'session' && (
                <p role="alert" className="rounded border fl-border-border fl-bg-sunken p-4">
                    {__(
                        'Your connection or account changed. Reload this page before editing types.',
                        'free-library',
                    )}
                </p>
            )}
            {read.status !== 'session' && (read.status === 'error' || requiresReview) && (
                <div
                    role="alert"
                    className="space-y-3 rounded border fl-border-border fl-bg-sunken p-4"
                >
                    <p>
                        {requiresReview
                            ? __(
                                  'The type change could not be confirmed. Your draft is kept. Reload and review the current list before making another change.',
                                  'free-library',
                              )
                            : __(
                                  'Type settings could not be loaded safely. Reload the list before making changes.',
                                  'free-library',
                              )}
                    </p>
                    <button
                        type="button"
                        className="button"
                        disabled={pending || !read.current()}
                        onClick={reloadAndReview}
                    >
                        {__('Reload and review', 'free-library')}
                    </button>
                </div>
            )}
            <div className="fl-bg-surface border fl-border-border rounded-lg p-6 shadow-sm">
                <h2 className="text-xl font-bold fl-text-text mb-2">
                    {__('Item Types Configuration', 'free-library')}
                </h2>
                <p className="fl-text-muted text-sm mb-6">
                    {__(
                        'Define the types of resources your library supports. "Archetypes" determine how the system handles the item (e.g. Courses have a curriculum; Books can optionally have parts).',
                        'free-library',
                    )}
                </p>

                <fieldset
                    disabled={pending}
                    aria-busy={pending}
                    className="grid grid-cols-1 md:grid-cols-12 gap-4 items-end fl-bg-sunken p-4 rounded border fl-border-border"
                >
                    <div className="md:col-span-4">
                        <label
                            htmlFor={`${idPrefix}-type-name`}
                            className="block text-xs font-bold fl-text-muted uppercase mb-1"
                        >
                            {__('New Type Name', 'free-library')}
                        </label>
                        <input
                            id={`${idPrefix}-type-name`}
                            type="text"
                            value={newName}
                            onChange={(e) => setNewName(e.target.value)}
                            placeholder={__('e.g. Podcast, Thesis...', 'free-library')}
                            className="w-full p-2 border fl-border-control-border rounded"
                        />
                    </div>
                    <div className="md:col-span-3">
                        <label
                            htmlFor={`${idPrefix}-archetype`}
                            className="block text-xs font-bold fl-text-muted uppercase mb-1"
                        >
                            {__('Archetype', 'free-library')}
                        </label>
                        <select
                            id={`${idPrefix}-archetype`}
                            value={newArchetype}
                            onChange={(e) => setNewArchetype(e.target.value)}
                            className="w-full p-2 border fl-border-control-border rounded"
                        >
                            <option value="singular">
                                {__('Singular (Book/Video)', 'free-library')}
                            </option>
                            <option value="container">
                                {__('Container (Course)', 'free-library')}
                            </option>
                            <option value="unit">
                                {__('Unit (Part/Session)', 'free-library')}
                            </option>
                            <option value="auxiliary">
                                {__('Auxiliary (Handout)', 'free-library')}
                            </option>
                        </select>
                    </div>
                    <div className="md:col-span-3">
                        <label
                            htmlFor={`${idPrefix}-media-type`}
                            className="block text-xs font-bold fl-text-muted uppercase mb-1"
                        >
                            {__('Media Format', 'free-library')}
                        </label>
                        <select
                            id={`${idPrefix}-media-type`}
                            value={newMediaType}
                            onChange={(e) => setNewMediaType(e.target.value)}
                            className="w-full p-2 border fl-border-control-border rounded"
                        >
                            <option value="document">{__('Document', 'free-library')}</option>
                            <option value="video">{__('Video', 'free-library')}</option>
                            <option value="audio">{__('Audio', 'free-library')}</option>
                            <option value="image">{__('Image', 'free-library')}</option>
                        </select>
                    </div>
                    <div className="md:col-span-2">
                        <button
                            onClick={handleAdd}
                            disabled={!canWrite || !newName.trim()}
                            className="button button-primary w-full h-[38px]"
                        >
                            {__('Add', 'free-library')}
                        </button>
                    </div>
                </fieldset>
            </div>

            <div className="fl-bg-surface rounded-lg border fl-border-border overflow-hidden shadow-sm">
                <div className="overflow-x-auto">
                    <table className="min-w-full divide-y divide-fl-border-border">
                        <thead className="fl-bg-sunken">
                            <tr>
                                <th className="px-6 py-3 text-left text-xs font-bold fl-text-muted uppercase tracking-wider">
                                    {__('Name', 'free-library')}
                                </th>
                                <th className="px-6 py-3 text-left text-xs font-bold fl-text-muted uppercase tracking-wider">
                                    {__('Archetype', 'free-library')}
                                </th>
                                <th className="px-6 py-3 text-left text-xs font-bold fl-text-muted uppercase tracking-wider">
                                    {__('Media', 'free-library')}
                                </th>
                                <th
                                    className="px-6 py-3 text-left text-xs font-bold fl-text-muted uppercase tracking-wider"
                                    title={__(
                                        'Items visible in the public catalogue. Drafts, private, members-only and unlisted items are not counted.',
                                        'free-library',
                                    )}
                                >
                                    {__('Public items', 'free-library')}
                                </th>
                                <th className="px-6 py-3 text-right text-xs font-bold fl-text-muted uppercase tracking-wider">
                                    {__('Actions', 'free-library')}
                                </th>
                            </tr>
                        </thead>
                        <tbody className="fl-bg-surface divide-y divide-fl-border-border">
                            {isLoading ? (
                                <tr>
                                    <td colSpan={5} className="p-8 text-center fl-text-muted">
                                        {__('Loading...', 'free-library')}
                                    </td>
                                </tr>
                            ) : read.status !== 'ready' ? (
                                <tr>
                                    <td colSpan={5} className="p-8 text-center fl-text-muted">
                                        {__('The type list is unavailable.', 'free-library')}
                                    </td>
                                </tr>
                            ) : types.length === 0 ? (
                                <tr>
                                    <td colSpan={5} className="p-8 text-center fl-text-muted">
                                        {__('No types defined.', 'free-library')}
                                    </td>
                                </tr>
                            ) : (
                                types.map((type) => (
                                    <tr key={type.id} className="hover:fl-bg-sunken">
                                        <td className="px-6 py-4 whitespace-nowrap">
                                            <div className="font-bold fl-text-text">
                                                {type.name}
                                            </div>
                                            <div className="text-xs fl-text-muted">{type.slug}</div>
                                        </td>
                                        <td className="px-6 py-4 whitespace-nowrap">
                                            {getArchetypeBadge(type.logical_archetype)}
                                            {String(type.is_subsidiary) === '1' && (
                                                <span className="ml-2 text-xs fl-text-muted">
                                                    ({__('Subsidiary', 'free-library')})
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-6 py-4 whitespace-nowrap text-sm fl-text-muted capitalize">
                                            {type.media_type || 'document'}
                                        </td>
                                        <td className="px-6 py-4 whitespace-nowrap text-sm fl-text-muted">
                                            {type.item_count || 0}
                                        </td>
                                        <td className="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                            <button
                                                disabled={!canWrite}
                                                onClick={() => {
                                                    if (canWrite && registry)
                                                        setEditing({
                                                            registry,
                                                            resourceType: type,
                                                        });
                                                }}
                                                className="fl-text-link hover:text-blue-900 fl-bg-selection px-3 py-1 rounded border fl-border-border hover:fl-border-control-border transition-all mr-2"
                                            >
                                                {__('Configure', 'free-library')}
                                            </button>
                                            <button
                                                disabled={!canWrite}
                                                onClick={() => {
                                                    void handleDelete(type.id);
                                                }}
                                                className="fl-text-danger hover:text-red-900 fl-bg-danger-surface px-3 py-1 rounded border fl-border-danger hover:border-red-300 transition-all"
                                            >
                                                {__('Delete', 'free-library')}
                                            </button>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            {editing && (
                <EditTypeModal
                    key={editing.resourceType.id}
                    resourceType={editing.resourceType}
                    registry={editing.registry}
                    pending={pending}
                    canSave={canWrite && registry === editing.registry}
                    {...(requiresReview && read.current() ? { onReload: reloadAndReview } : {})}
                    onClose={() => {
                        if (!operation.current) setEditing(null);
                    }}
                    onSave={(payload) => {
                        if (!canWrite || registry !== editing.registry) return;
                        void command('update', editing.resourceType.id, payload, () =>
                            setEditing(null),
                        );
                    }}
                />
            )}
        </div>
    );
};

const TypeManager = () => {
    const settings = useSettings();
    return <TypeManagerEditor key={settings.rest_url} />;
};
export default TypeManager;
