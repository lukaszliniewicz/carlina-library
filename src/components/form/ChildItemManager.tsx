import { useEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import {
    DndContext,
    closestCenter,
    KeyboardSensor,
    PointerSensor,
    useSensor,
    useSensors,
    type DragEndEvent,
} from '@dnd-kit/core';
import {
    SortableContext,
    sortableKeyboardCoordinates,
    verticalListSortingStrategy,
    useSortable,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import Icon from '../Icon';
import { useChildArchive } from './useChildArchive';
import type { ChildArchiveItem } from './childArchive';
import type { EditorResourceType } from './editorTypeRegistry';

interface ChildItemManagerProps {
    parentId: number;
    childType: Pick<EditorResourceType, 'name' | 'slug'>;
}

const SortableRow = ({ item, disabled }: { item: ChildArchiveItem; disabled: boolean }) => {
    const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({
        id: item.id,
        disabled,
    });
    const style = {
        transform: CSS.Transform.toString(transform),
        transition,
        zIndex: isDragging ? 10 : 1,
    };
    return (
        <div
            role="listitem"
            ref={setNodeRef}
            style={style}
            className={`mb-2 flex items-center justify-between gap-3 rounded-md border p-3 fl-bg-surface ${isDragging ? 'opacity-90 shadow-lg fl-border-action' : 'fl-border-border'}`}
        >
            <div className="flex min-w-0 items-center gap-3">
                <button
                    type="button"
                    {...attributes}
                    {...listeners}
                    disabled={disabled}
                    aria-label={sprintf(
                        /* translators: %s: Child item title. */
                        __('Move %s', 'free-library'),
                        item.title,
                    )}
                    className="shrink-0 touch-none cursor-move p-1 fl-text-muted hover:fl-text-text disabled:cursor-default"
                >
                    <Icon name="menu" />
                </button>
                <div className="min-w-0 break-words">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="block font-bold leading-tight fl-text-text">
                            {item.title}
                        </span>
                        {item.status !== 'publish' && (
                            <span className="rounded fl-bg-warning-surface px-1.5 py-0.5 text-[10px] font-bold uppercase fl-text-warning">
                                {item.status === 'draft'
                                    ? __('Draft', 'free-library')
                                    : __('Pending', 'free-library')}
                            </span>
                        )}
                    </div>
                    <span className="text-xs fl-text-muted">{item.date}</span>
                </div>
            </div>
            {item.canEdit && (
                <Link
                    to={`/edit-item/${item.id}`}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="shrink-0 rounded px-2 py-1 text-sm fl-text-link transition-colors hover:fl-bg-selection"
                >
                    <Icon name="edit" className="mr-1" /> {__('Edit', 'free-library')}
                </Link>
            )}
        </div>
    );
};

const ChildItemManager = ({ parentId, childType }: ChildItemManagerProps) => {
    const editor = useChildArchive(parentId, childType.slug);
    const sensors = useSensors(
        useSensor(PointerSensor),
        useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
    );
    // A new record is made in a tab of its own. Back here, the list should have it.
    const adding = useRef(false);
    const reload = useRef(editor.reload);
    useEffect(() => {
        // An order that could not be saved is kept until somebody has looked at it.
        reload.current = editor.requiresReview ? () => undefined : editor.reload;
    });
    useEffect(() => {
        const back = () => {
            if (document.visibilityState !== 'visible' || !adding.current) return;
            reload.current();
        };
        document.addEventListener('visibilitychange', back);
        return () => document.removeEventListener('visibilitychange', back);
    }, []);
    const handleDragEnd = ({ active, over }: DragEndEvent) => {
        void editor.move(active.id, over?.id);
    };
    if (editor.status === 'idle') {
        return (
            <div className="rounded border p-4 text-sm fl-border-border fl-bg-warning-surface fl-text-warning">
                {__(
                    'Save the parent record before adding separately catalogued parts or issues.',
                    'free-library',
                )}
            </div>
        );
    }
    return (
        <div className="space-y-4">
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <h4 className="text-lg font-bold fl-text-text">{childType.name}s</h4>
                {editor.canCreate && (
                    <Link
                        to={`/add-item?type=${encodeURIComponent(childType.slug)}&parent_id=${parentId}`}
                        target="_blank"
                        rel="noopener noreferrer"
                        onClick={() => {
                            adding.current = true;
                        }}
                        className="button button-primary flex items-center"
                    >
                        <Icon name="plus" className="mr-1" /> {__('Create New', 'free-library')}{' '}
                        {childType.name}
                    </Link>
                )}
            </div>
            <div className="rounded-lg border p-4 fl-border-border fl-bg-sunken">
                {editor.status === 'session' ? (
                    <div role="alert" className="text-sm fl-text-danger">
                        <p>
                            {__(
                                'Your account or connection changed. Reload the library before editing child records.',
                                'free-library',
                            )}
                        </p>
                        <button
                            type="button"
                            className="button mt-2"
                            onClick={() => window.location.reload()}
                        >
                            {__('Reload library', 'free-library')}
                        </button>
                    </div>
                ) : editor.requiresReview ? (
                    <div role="alert" className="mb-3 text-sm fl-text-warning">
                        <p>
                            {__(
                                'The order could not be confirmed. Reload and review the saved order before changing it again.',
                                'free-library',
                            )}
                        </p>
                        {editor.status === 'error' && (
                            <p className="mt-2">
                                {__(
                                    'The reload failed. The proposed order is still shown below.',
                                    'free-library',
                                )}
                            </p>
                        )}
                        <button
                            type="button"
                            className="button mt-2"
                            disabled={editor.status === 'loading' || editor.busy}
                            onClick={editor.reload}
                        >
                            {__('Reload and review', 'free-library')}
                        </button>
                    </div>
                ) : (
                    editor.status === 'error' && (
                        <div role="alert" className="mb-3 text-sm fl-text-danger">
                            <p>
                                {__('The complete child list could not be loaded.', 'free-library')}
                            </p>
                            <button type="button" className="button mt-2" onClick={editor.reload}>
                                {__('Try again', 'free-library')}
                            </button>
                        </div>
                    )
                )}
                {editor.status === 'loading' && (
                    <p role="status" className="py-4 text-center fl-text-muted">
                        {__('Loading items...', 'free-library')}
                    </p>
                )}
                {editor.items !== null &&
                    (editor.items.length === 0 ? (
                        <p className="py-6 text-center italic fl-text-muted">
                            {__('No child records have been added yet.', 'free-library')}
                        </p>
                    ) : (
                        <>
                            <p className="mb-3 text-xs fl-text-muted">
                                {editor.canOrder
                                    ? __(
                                          'Drag to set reading order. Book parts always use this order; archives use it when Manual order is selected.',
                                          'free-library',
                                      )
                                    : __('Reading order is read-only.', 'free-library')}
                            </p>
                            <DndContext
                                sensors={sensors}
                                collisionDetection={closestCenter}
                                onDragEnd={handleDragEnd}
                            >
                                <SortableContext
                                    items={editor.items.map((item) => item.id)}
                                    strategy={verticalListSortingStrategy}
                                >
                                    <div
                                        role="list"
                                        aria-label={__('Child records', 'free-library')}
                                    >
                                        {editor.items.map((item) => (
                                            <SortableRow
                                                key={item.id}
                                                item={item}
                                                disabled={!editor.canOrder}
                                            />
                                        ))}
                                    </div>
                                </SortableContext>
                            </DndContext>
                        </>
                    ))}
                {editor.busy && (
                    <p role="status" className="mt-2 text-xs fl-text-link">
                        {__('Saving new order...', 'free-library')}
                    </p>
                )}
                {editor.saved && (
                    <p role="status" className="mt-2 text-xs fl-text-success">
                        {__('Reading order saved.', 'free-library')}
                    </p>
                )}
            </div>
        </div>
    );
};

export default ChildItemManager;
