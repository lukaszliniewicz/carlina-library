import { useEffect, useState, type RefObject } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Icon from '../Icon';
import type { ReaderAnnotation } from './readerAnnotations';
import { ReaderNoteComposer, ReaderNoteContent } from './ReaderNote';
import { getReaderNotePlainText } from './readerNoteText';
import { ReaderNoteDismissContext, useReaderNoteDismissGuard } from './ReaderNoteDismiss';
import { ReaderPopover } from './ReaderPopover';
import { useCompactReaderScreen } from './readerDisplaySteps';
import { useReaderAnnotationDraft, type ReaderDraftIsCurrent } from './useReaderAnnotationDraft';

interface ReaderAnnotationPopoverProps {
    annotation: ReaderAnnotation;
    anchor: HTMLElement | null;
    stageRef?: RefObject<HTMLElement | null>;
    isSaving: boolean;
    /** Opened to write its note at once. */
    startsEditing?: boolean;
    onClose: () => void;
    /** Whoever puts another highlight here asks this first. */
    guard?: ReturnType<typeof useReaderNoteDismissGuard>;
    /** Whether somebody has the note open to write in it. The page must not close this under their hands. */
    onWriting: (writing: boolean) => void;
    onSaveNote: (
        id: number,
        note: string,
        isDraftCurrent: ReaderDraftIsCurrent,
    ) => Promise<boolean>;
    onShowInMyNotes: (annotation: ReaderAnnotation) => void;
    /** Asks nothing: whoever deletes offers to undo it. */
    onDelete: (annotationId: number) => void;
}

/**
 * A tapped saved highlight: its passage and note in the shared shell, with the
 * note editor opening in place and a way back to the card in My notes.
 */
const ReaderAnnotationPopoverContent = ({
    annotation,
    anchor,
    stageRef,
    isSaving,
    startsEditing = false,
    onClose,
    guard,
    onWriting,
    onSaveNote,
    onShowInMyNotes,
    onDelete,
}: ReaderAnnotationPopoverProps) => {
    const [editing, setEditing] = useState(startsEditing);
    const [draft, setDraft] = useState(annotation.note || '');
    const { changed, capture } = useReaderAnnotationDraft();
    const ownGuard = useReaderNoteDismissGuard();
    const { register: registerDismiss, dismiss: dismissWithGuard } = guard ?? ownGuard;
    useEffect(() => {
        onWriting(editing);
        return () => onWriting(false);
    }, [editing, onWriting]);
    const isSheet = useCompactReaderScreen();
    const hasNote = getReaderNotePlainText(annotation.note).length > 0;
    const title = hasNote ? __('Note', 'free-library') : __('Highlight', 'free-library');
    const requestClose = () => {
        dismissWithGuard(onClose);
    };

    // Whoever came only to write goes back to the page.
    const endEditing = () => (startsEditing ? onClose() : setEditing(false));
    const save = () => {
        const isDraftCurrent = capture();
        // The write path already shows its retry toast and rethrows; the
        // popover has nothing left to do with the failure.
        void onSaveNote(annotation.id, draft, isDraftCurrent)
            .then((saved) => {
                if (saved && isDraftCurrent()) endEditing();
            })
            .catch(() => undefined);
    };

    const actionClass =
        'inline-flex min-h-11 items-center rounded-lg border fl-border-control-border px-3 py-1.5 text-sm font-semibold fl-text-text hover:fl-bg-selection';

    return (
        <ReaderNoteDismissContext.Provider value={registerDismiss}>
            <ReaderPopover
                title={title}
                onClose={requestClose}
                anchor={anchor}
                // A tapped highlight is drawn anew as the chosen one, and the marker knows only what it saved.
                findAnchor={() =>
                    stageRef?.current?.querySelector<HTMLElement>(
                        `[data-annotation-id="${annotation.id}"]`,
                    ) ?? null
                }
                isWriting={editing}
                {...(stageRef ? { stageRef } : {})}
            >
                {annotation.selected_text && (
                    <blockquote className="m-0 mb-3 shrink-0 border-l-2 pl-3 fl-border-border">
                        <p
                            className={`m-0 ${editing && isSheet ? 'line-clamp-2' : 'line-clamp-3'} text-sm italic leading-relaxed fl-text-muted`}
                        >
                            {annotation.selected_text}
                        </p>
                    </blockquote>
                )}
                {editing ? (
                    // Lower than this, on a phone held sideways, the page scrolls instead.
                    <div className={isSheet ? 'flex min-h-44 flex-1 flex-col' : ''}>
                        <ReaderNoteComposer
                            value={draft}
                            savedValue={annotation.note || ''}
                            onChange={(value) => {
                                changed();
                                setDraft(value);
                            }}
                            onSubmit={save}
                            onCancel={endEditing}
                            isSaving={isSaving}
                            allowEmpty
                            focusOnMount
                            fill={isSheet}
                            placeholder={__('Write a note', 'free-library')}
                            ariaLabel={__('Note', 'free-library')}
                            submitLabel={__('Save note', 'free-library')}
                        />
                    </div>
                ) : (
                    <>
                        {hasNote && (
                            <ReaderNoteContent
                                value={annotation.note || ''}
                                className="mb-3 text-sm"
                            />
                        )}
                        <div className="flex items-start gap-2">
                            <div className="flex flex-1 flex-wrap gap-2">
                                <button
                                    type="button"
                                    className={actionClass}
                                    onClick={() => {
                                        setDraft(annotation.note || '');
                                        setEditing(true);
                                    }}
                                >
                                    {__('Edit note', 'free-library')}
                                </button>
                                <button
                                    type="button"
                                    className={actionClass}
                                    onClick={() => onShowInMyNotes(annotation)}
                                >
                                    {__('Show in My notes', 'free-library')}
                                </button>
                            </div>
                            <button
                                type="button"
                                className={`${actionClass} w-11 shrink-0 justify-center`}
                                title={__('Delete', 'free-library')}
                                aria-label={__('Delete', 'free-library')}
                                onClick={() => {
                                    onClose();
                                    onDelete(annotation.id);
                                }}
                            >
                                <Icon name="trash" className="size-4" />
                            </button>
                        </div>
                    </>
                )}
            </ReaderPopover>
        </ReaderNoteDismissContext.Provider>
    );
};

/** A different highlight starts a fresh editor and draft, never keeping the previous one. */
export const ReaderAnnotationPopover = (props: ReaderAnnotationPopoverProps) => (
    <ReaderAnnotationPopoverContent key={props.annotation.id} {...props} />
);
