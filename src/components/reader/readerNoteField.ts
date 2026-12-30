/** What the note's form and the field in it know of each other, whichever field it is. */
import { useEffect } from '@wordpress/element';
import type { ForwardRefExoticComponent, RefAttributes } from 'react';

export type ReaderNoteFormat = 'bold' | 'italic' | 'bullet-list' | 'numbered-list';

export interface ReaderNoteFieldHandle {
    focus: () => void;
    toggle: (format: ReaderNoteFormat) => void;
    /** Put what was said where the cursor is, or behind the marked text, which stays. */
    speak: (spoken: string) => void;
}

export interface ReaderNoteFieldProps {
    value: string;
    onChange: (value: string) => void;
    onSubmit: () => void;
    onEscape: () => void;
    /** What the text at the cursor looks like, for the buttons. */
    onFormats?: (formats: ReaderNoteFormat[]) => void;
    focusOnMount: boolean;
    placeholder: string;
    ariaLabel: string;
    className: string;
}

export type ReaderNoteField = ForwardRefExoticComponent<
    ReaderNoteFieldProps & RefAttributes<ReaderNoteFieldHandle>
>;

let field: ReaderNoteField | undefined;
let coming: Promise<ReaderNoteField> | undefined;

/** The field that shows bold words bold, if it is here already. */
export const readerNoteFieldNow = (): ReaderNoteField | undefined => field;

/** Get that field. */
export const loadReaderNoteField = (): Promise<ReaderNoteField> => {
    coming ??= import('./ReaderNoteRichField').then(
        (module) => {
            field = module.default;
            return field;
        },
        (error: unknown) => {
            coming = undefined;
            throw error;
        },
    );
    return coming;
};

/**
 * Get it while somebody still reads. A phone opens its keyboard only in answer to a touch, so the
 * field has to be there when the note is opened.
 */
export const useReaderNoteFieldEarly = (mayWrite: boolean) => {
    useEffect(() => {
        if (!mayWrite || field) return undefined;
        // The book itself comes first. A field that cannot be had now is asked for again with the note.
        const timer = window.setTimeout(() => {
            loadReaderNoteField().catch(() => undefined);
        }, 1500);
        return () => window.clearTimeout(timer);
    }, [mayWrite]);
};
