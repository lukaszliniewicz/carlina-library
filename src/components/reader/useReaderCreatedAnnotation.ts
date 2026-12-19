import { useLayoutEffect, useMemo, useRef } from '@wordpress/element';
import type { ReaderAnnotation } from './readerAnnotations';

export interface ReaderCreatedAnnotationKeeper {
    /** The annotation created by this still-open editor, if its first save stayed open. */
    recall: (editor: object) => ReaderAnnotation | null;
    /** Remember an annotation the server accepted for this open editor. */
    remember: (editor: object, annotation: ReaderAnnotation) => void;
}

/**
 * Remembers an annotation created by an editor that stayed open after its save
 * (the accepted callback raced a draft change), so a second save from that same
 * open editor updates it instead of creating a duplicate. The memory belongs to
 * that one open editor and is dropped when it closes or another editor opens,
 * so a later note at the same place starts a fresh annotation.
 */
export function useReaderCreatedAnnotation(editor: object | null): ReaderCreatedAnnotationKeeper {
    const activeEditor = useRef<object | null>(editor);
    activeEditor.current = editor;
    const created = useRef<{ editor: object; annotation: ReaderAnnotation } | null>(null);
    const previousEditor = useRef<object | null>(editor);

    useLayoutEffect(() => {
        const previous = previousEditor.current;
        previousEditor.current = editor;
        if (editor === null || (previous !== null && previous !== editor)) created.current = null;
    }, [editor]);

    return useMemo(
        () => ({
            recall: (key: object) =>
                activeEditor.current === key && created.current?.editor === key
                    ? created.current.annotation
                    : null,
            remember: (key: object, annotation: ReaderAnnotation) => {
                if (activeEditor.current !== key) return;
                created.current = { editor: key, annotation };
            },
        }),
        [],
    );
}
