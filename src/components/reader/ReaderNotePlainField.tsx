/** The field of a note where the one that shows bold words bold cannot be had: the plain text, signs and all. */
import { forwardRef, useEffect, useImperativeHandle, useRef } from 'react';
import { spokenPiece } from '../../speech/insertSpoken';
import type { ReaderNoteFieldHandle, ReaderNoteFieldProps } from './readerNoteField';

const ReaderNotePlainField = forwardRef<ReaderNoteFieldHandle, ReaderNoteFieldProps>(
    function PlainField(
        { value, onChange, onSubmit, onEscape, focusOnMount, placeholder, ariaLabel, className },
        ref,
    ) {
        const fieldRef = useRef<HTMLTextAreaElement>(null);

        useEffect(() => {
            const field = fieldRef.current;
            if (!focusOnMount || !field) return;
            field.focus();
            field.setSelectionRange(field.value.length, field.value.length);
        }, [focusOnMount]);

        useImperativeHandle(ref, () => ({
            focus: () => fieldRef.current?.focus(),
            toggle: () => undefined,
            speak: (spoken) => {
                const field = fieldRef.current;
                if (!field) return;
                const at = field.selectionEnd;
                const before = value.slice(0, at);
                const after = value.slice(at);
                // The stars of bold and italic words are here, and are no part of the words. A star between spaces is.
                const wordsBefore = before.replace(/\*+$/, '');
                const wordsAfter = after.replace(/^\*+/, '');
                const areSigns =
                    /\S$/.test(wordsBefore) ||
                    /^\S/.test(wordsAfter) ||
                    (wordsBefore !== before && wordsAfter !== after);
                const piece = areSigns
                    ? spokenPiece(wordsBefore, wordsAfter, spoken)
                    : spokenPiece(before, after, spoken);
                onChange(`${before}${piece.text}${after}`);
                window.requestAnimationFrame(() =>
                    field.setSelectionRange(at + piece.cursor, at + piece.cursor),
                );
            },
        }));

        return (
            <textarea
                ref={fieldRef}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                onKeyDown={(event) => {
                    if (event.nativeEvent.isComposing) return;
                    if (event.key === 'Escape') {
                        event.preventDefault();
                        onEscape();
                    } else if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                        event.preventDefault();
                        onSubmit();
                    }
                }}
                className={`resize-none border-0 shadow-none focus:border-0 focus:ring-0 ${className}`}
                placeholder={placeholder}
                aria-label={ariaLabel}
                aria-keyshortcuts="Control+Enter Meta+Enter"
            />
        );
    },
);

export default ReaderNotePlainField;
