import { memo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import Icon from '../Icon';
import SavedReadingActions from './SavedReadingActions';
import {
    ReaderNoteComposer,
    ReaderNoteContent,
    getReaderNotePlainText,
} from '../reader/ReaderNote';
import { itemPath as itemPagePath } from '../../utils/itemPath';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import {
    getReadingAnnotationDisplayTypeLabel,
    getReadingAnnotationLocationLabel,
} from './readingLabels';
import {
    formatReadingAnnotationDate,
    getReadingAnnotationReaderPath,
    getReadingAnnotationTags,
} from './readingModel';
import type { ReadingAnnotation } from './workspaceRecords';

interface SavedReadingCardProps {
    annotation: ReadingAnnotation;
    selected: boolean;
    bulkSelected: boolean;
    selecting: boolean;
    editing: { note: boolean; citation: boolean; tags: boolean };
    values: { note: string; citation: string; tags: string };
    copied: boolean;
    savingAnnotationId: number | null;
    deletePending: boolean;
    bulkWorking: boolean;
    routeBaseUrl?: string | undefined;
    onSelectToggle: () => void;
    onBulkToggle: () => void;
    onTagClick: (tag: string) => void;
    onCopyCitation: (text: string) => void;
    onBeginCitation: () => void;
    onCitationChange: (value: string) => void;
    onCancelCitation: () => void;
    onSaveCitation: () => void;
    onBeginNote: () => void;
    onNoteChange: (value: string) => void;
    onCancelNote: () => void;
    onSaveNote: () => void;
    onBeginTags: () => void;
    onTagsChange: (value: string) => void;
    onCancelTags: () => void;
    onSaveTags: () => void;
    onCopy: () => void;
    onDelete: () => void;
}

function SavedReadingCard({
    annotation,
    selected,
    bulkSelected,
    selecting,
    editing,
    values,
    copied,
    savingAnnotationId,
    deletePending,
    bulkWorking,
    routeBaseUrl,
    onSelectToggle,
    onBulkToggle,
    onTagClick,
    onCopyCitation,
    onBeginCitation,
    onCitationChange,
    onCancelCitation,
    onSaveCitation,
    onBeginNote,
    onNoteChange,
    onCancelNote,
    onSaveNote,
    onBeginTags,
    onTagsChange,
    onCancelTags,
    onSaveTags,
    onCopy,
    onDelete,
}: SavedReadingCardProps) {
    const title = annotation.item?.title || __('Untitled resource', 'free-library');
    const preview =
        annotation.selected_text ||
        annotation.citation_text ||
        getReaderNotePlainText(annotation.note ?? undefined) ||
        '';
    const note = (annotation.note || '').trim();
    const citation = (annotation.citation_text || '').trim();
    const tags = getReadingAnnotationTags(annotation);
    const isEditingNote = editing.note;
    const isEditingCitation = editing.citation;
    const isEditingTags = editing.tags;
    const noteIsPrimaryPreview = Boolean(
        annotation.note && !annotation.citation_text && !annotation.selected_text,
    );
    const readerPath = getReadingAnnotationReaderPath(annotation);
    const itemPath = itemPagePath(annotation.item?.slug);
    const isExpanded = selected || isEditingNote || isEditingCitation || isEditingTags;
    const copiedLabel = copied ? __('Copied', 'free-library') : __('Copy', 'free-library');
    const saving = savingAnnotationId === annotation.id;
    const busy = savingAnnotationId !== null || deletePending || bulkWorking;

    return (
        <div
            data-annotation-id={annotation.id}
            className={`fl-saved-note-card min-w-0 break-words rounded-lg border p-4 shadow-sm transition-colors ${
                bulkSelected
                    ? 'fl-border-control-border fl-bg-success-surface ring-1 fl-ring-focus'
                    : 'fl-border-border fl-bg-surface hover:fl-border-control-border'
            }`}
        >
            <div className="flex flex-col gap-4">
                <div className="min-w-0 flex-1">
                    <div className="mb-2 flex flex-wrap items-center gap-2">
                        <span className="inline-flex rounded border fl-border-border fl-bg-selection px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider fl-text-link">
                            {getReadingAnnotationDisplayTypeLabel(annotation)}
                        </span>
                        <span className="text-xs font-medium fl-text-muted">
                            {getReadingAnnotationLocationLabel(annotation)}
                        </span>
                        <span className="text-xs fl-text-muted">
                            {formatReadingAnnotationDate(
                                annotation.updated_at || annotation.created_at,
                            )}
                        </span>
                    </div>
                    <div className="flex items-start">
                        {selecting && (
                            <label
                                htmlFor={`saved-reading-select-${annotation.id}`}
                                className="-ms-2 flex h-11 w-11 flex-none cursor-pointer items-start justify-center pt-[3px]"
                            >
                                <input
                                    id={`saved-reading-select-${annotation.id}`}
                                    type="checkbox"
                                    checked={bulkSelected}
                                    onChange={onBulkToggle}
                                    aria-label={sprintf(
                                        /* translators: %s: item title. */
                                        __('Select %s', 'free-library'),
                                        title,
                                    )}
                                    className="h-[18px] w-[18px] rounded fl-border-control-border fl-text-link focus:fl-ring-focus"
                                />
                            </label>
                        )}
                        <button
                            type="button"
                            onClick={onSelectToggle}
                            className="line-clamp-2 block min-w-0 flex-1 text-left text-base font-bold leading-snug fl-text-text hover:fl-text-link-hover focus:fl-text-link focus:outline-none"
                        >
                            {title}
                        </button>
                    </div>
                    {preview &&
                    (!isEditingNote || !noteIsPrimaryPreview) &&
                    !(
                        isExpanded &&
                        (noteIsPrimaryPreview || (!annotation.selected_text && citation))
                    ) ? (
                        <blockquote
                            className={`mt-2 whitespace-pre-wrap break-words border-l-2 fl-border-control-border pl-3 text-sm leading-relaxed fl-text-muted ${isExpanded ? '' : 'line-clamp-3'}`}
                        >
                            {preview}
                        </blockquote>
                    ) : (
                        !preview &&
                        !isEditingNote && (
                            <p className="mt-2 text-sm fl-text-muted">
                                {__('Saved reader location', 'free-library')}
                            </p>
                        )
                    )}
                    {annotation.note && !noteIsPrimaryPreview && !isEditingNote && !isExpanded && (
                        <ReaderNoteContent
                            value={annotation.note}
                            className="mt-2 rounded border fl-border-border fl-bg-sunken p-2 text-sm leading-relaxed fl-text-muted"
                        />
                    )}
                    {tags.length > 0 && (
                        <div className="mt-2 flex flex-wrap gap-1.5">
                            {tags.slice(0, 6).map((tag) => (
                                <button
                                    key={tag.toLowerCase()}
                                    type="button"
                                    onClick={() => onTagClick(tag)}
                                    className="rounded border fl-border-border fl-bg-success-surface px-2 py-0.5 text-[11px] font-semibold fl-text-success hover:fl-border-control-border hover:fl-bg-success-surface"
                                >
                                    #{tag}
                                </button>
                            ))}
                            {tags.length > 6 && (
                                <span className="rounded border fl-border-border fl-bg-sunken px-2 py-0.5 text-[11px] font-semibold fl-text-muted">
                                    +{tags.length - 6}
                                </span>
                            )}
                        </div>
                    )}
                </div>
                {isExpanded && (
                    <div className="rounded-lg border fl-border-border fl-bg-surface p-4 shadow-sm">
                        <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(18rem,24rem)]">
                            <div className="space-y-4">
                                <section className="border-t fl-border-border pt-4">
                                    <div className="mb-2 flex items-center justify-between gap-3">
                                        <h4 className="text-xs font-bold uppercase tracking-wide fl-text-muted">
                                            {__('Citation', 'free-library')}
                                        </h4>
                                        <div className="flex flex-wrap items-center justify-end gap-2">
                                            {!isEditingCitation && citation && (
                                                <button
                                                    type="button"
                                                    onClick={() => onCopyCitation(citation)}
                                                    className={secondaryButtonClass}
                                                >
                                                    <Icon
                                                        name="clipboard"
                                                        className="mr-1 align-middle"
                                                    />
                                                    {copiedLabel}
                                                </button>
                                            )}
                                            {!isEditingCitation && (
                                                <button
                                                    type="button"
                                                    onClick={onBeginCitation}
                                                    className={secondaryButtonClass}
                                                >
                                                    <Icon
                                                        name="edit"
                                                        className="mr-1 align-middle"
                                                    />
                                                    {citation
                                                        ? __('Edit', 'free-library')
                                                        : __('Add', 'free-library')}
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                    {isEditingCitation ? (
                                        <div className="rounded border fl-border-border fl-bg-selection p-3">
                                            <textarea
                                                aria-label={__('Citation', 'free-library')}
                                                value={values.citation}
                                                onChange={(event) =>
                                                    onCitationChange(event.target.value)
                                                }
                                                className="min-h-28 w-full resize-y rounded border fl-border-border fl-bg-surface p-2 text-sm fl-text-text shadow-sm focus:fl-border-focus focus:outline-none focus:ring-1 focus:fl-ring-focus"
                                                placeholder={__(
                                                    'Add citation text (optional)',
                                                    'free-library',
                                                )}
                                            />
                                            <div className="mt-2 flex flex-wrap items-center justify-end gap-2">
                                                <button
                                                    type="button"
                                                    onClick={onCancelCitation}
                                                    className={secondaryButtonClass}
                                                >
                                                    {__('Cancel', 'free-library')}
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={onSaveCitation}
                                                    disabled={busy}
                                                    className={primaryButtonClass}
                                                >
                                                    {saving
                                                        ? __('Saving...', 'free-library')
                                                        : __('Save citation', 'free-library')}
                                                </button>
                                            </div>
                                        </div>
                                    ) : citation ? (
                                        <p className="whitespace-pre-wrap rounded border fl-border-border fl-bg-sunken p-3 text-sm leading-relaxed fl-text-text">
                                            {citation}
                                        </p>
                                    ) : (
                                        <p className="rounded border border-dashed fl-border-border fl-bg-sunken p-3 text-sm fl-text-muted">
                                            {__('No citation saved for this item.', 'free-library')}
                                        </p>
                                    )}
                                </section>
                            </div>

                            <div className="space-y-4">
                                <section>
                                    <div className="mb-2 flex items-center justify-between gap-3">
                                        <h4 className="text-xs font-bold uppercase tracking-wide fl-text-muted">
                                            {__('Note', 'free-library')}
                                        </h4>
                                        {!isEditingNote && (
                                            <button
                                                type="button"
                                                onClick={onBeginNote}
                                                className={secondaryButtonClass}
                                            >
                                                <Icon name="edit" className="mr-1 align-middle" />
                                                {note
                                                    ? __('Edit', 'free-library')
                                                    : __('Add', 'free-library')}
                                            </button>
                                        )}
                                    </div>
                                    {isEditingNote ? (
                                        <div className="rounded border fl-border-border fl-bg-selection p-3">
                                            <ReaderNoteComposer
                                                value={values.note}
                                                savedValue={annotation.note || ''}
                                                onChange={onNoteChange}
                                                onSubmit={onSaveNote}
                                                onCancel={onCancelNote}
                                                isSaving={saving}
                                                isSubmitDisabled={busy}
                                                focusOnMount
                                                allowEmpty
                                                placeholder={__(
                                                    'Add a note (optional)',
                                                    'free-library',
                                                )}
                                                ariaLabel={__('Saved reading note', 'free-library')}
                                                submitLabel={__('Save note', 'free-library')}
                                            />
                                        </div>
                                    ) : note ? (
                                        <ReaderNoteContent
                                            value={note}
                                            className="rounded border fl-border-border fl-bg-sunken p-3 text-sm leading-relaxed fl-text-text"
                                        />
                                    ) : (
                                        <p className="rounded border border-dashed fl-border-border fl-bg-sunken p-3 text-sm fl-text-muted">
                                            {__('No note saved for this item.', 'free-library')}
                                        </p>
                                    )}
                                </section>

                                <section className="border-t fl-border-border pt-4">
                                    <div className="mb-2 flex items-center justify-between gap-3">
                                        <h4 className="text-xs font-bold uppercase tracking-wide fl-text-muted">
                                            {__('Tags', 'free-library')}
                                        </h4>
                                        {!isEditingTags && (
                                            <button
                                                type="button"
                                                onClick={onBeginTags}
                                                className={secondaryButtonClass}
                                            >
                                                <Icon name="tag" className="mr-1 align-middle" />
                                                {tags.length > 0
                                                    ? __('Edit', 'free-library')
                                                    : __('Add', 'free-library')}
                                            </button>
                                        )}
                                    </div>
                                    {isEditingTags ? (
                                        <div className="rounded border fl-border-border fl-bg-success-surface p-3">
                                            <input
                                                type="text"
                                                aria-label={__('Tags', 'free-library')}
                                                value={values.tags}
                                                onChange={(event) =>
                                                    onTagsChange(event.target.value)
                                                }
                                                className="h-10 w-full rounded border fl-border-border fl-bg-surface px-3 text-sm fl-text-text shadow-sm focus:fl-border-focus focus:outline-none focus:ring-1 focus:fl-ring-focus"
                                                placeholder={__(
                                                    'Add tags separated by commas',
                                                    'free-library',
                                                )}
                                            />
                                            <div className="mt-2 flex flex-wrap items-center justify-end gap-2">
                                                <button
                                                    type="button"
                                                    onClick={onCancelTags}
                                                    className={secondaryButtonClass}
                                                >
                                                    {__('Cancel', 'free-library')}
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={onSaveTags}
                                                    disabled={busy}
                                                    className={primaryButtonClass}
                                                >
                                                    {saving
                                                        ? __('Saving...', 'free-library')
                                                        : __('Save tags', 'free-library')}
                                                </button>
                                            </div>
                                        </div>
                                    ) : tags.length > 0 ? (
                                        <div className="flex flex-wrap gap-1.5 rounded border fl-border-border fl-bg-sunken p-3">
                                            {tags.map((tag) => (
                                                <button
                                                    key={tag.toLowerCase()}
                                                    type="button"
                                                    onClick={() => onTagClick(tag)}
                                                    className="rounded border fl-border-border fl-bg-surface px-2 py-1 text-xs font-semibold fl-text-success hover:fl-border-control-border hover:fl-bg-success-surface"
                                                >
                                                    #{tag}
                                                </button>
                                            ))}
                                        </div>
                                    ) : (
                                        <p className="rounded border border-dashed fl-border-border fl-bg-sunken p-3 text-sm fl-text-muted">
                                            {__('No tags saved for this item.', 'free-library')}
                                        </p>
                                    )}
                                </section>
                            </div>
                        </div>
                    </div>
                )}
                <SavedReadingActions
                    expanded={isExpanded}
                    copied={copied}
                    hasNote={Boolean(annotation.note)}
                    deleting={deletePending}
                    title={title}
                    readerPath={readerPath}
                    itemPath={itemPath}
                    routeBaseUrl={routeBaseUrl}
                    onToggle={onSelectToggle}
                    onCopy={onCopy}
                    onEditNote={onBeginNote}
                    onDelete={onDelete}
                />
            </div>
        </div>
    );
}

function sameSavedReadingCardProps(
    previous: SavedReadingCardProps,
    next: SavedReadingCardProps,
): boolean {
    if (
        previous.annotation !== next.annotation ||
        previous.selected !== next.selected ||
        previous.bulkSelected !== next.bulkSelected ||
        previous.selecting !== next.selecting ||
        previous.copied !== next.copied ||
        previous.deletePending !== next.deletePending ||
        previous.bulkWorking !== next.bulkWorking ||
        previous.routeBaseUrl !== next.routeBaseUrl ||
        previous.editing.note !== next.editing.note ||
        previous.editing.citation !== next.editing.citation ||
        previous.editing.tags !== next.editing.tags ||
        Boolean(previous.savingAnnotationId) !== Boolean(next.savingAnnotationId) ||
        (previous.savingAnnotationId === previous.annotation.id) !==
            (next.savingAnnotationId === next.annotation.id)
    )
        return false;
    if (previous.editing.note && previous.values.note !== next.values.note) return false;
    if (previous.editing.citation && previous.values.citation !== next.values.citation)
        return false;
    if (previous.editing.tags && previous.values.tags !== next.values.tags) return false;
    return true;
}

export default memo(SavedReadingCard, sameSavedReadingCardProps);
