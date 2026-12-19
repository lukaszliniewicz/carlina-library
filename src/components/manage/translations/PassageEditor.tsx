/**
 * The shared passage editor (<iarf-passage-editor>, anatomy section 4) as a React
 * component, as the theme's editor.js wraps it. Everything is set once, when it mounts:
 * setting `source` or `value` rebuilds the editor, so a screen that needs new text mounts
 * a new one (a new `key`). Importing the vendored module defines the element in the page's
 * registry; it renders into its own light DOM inside the app's shadow root, where
 * review.css applies.
 */
import { createElement, useEffect, useLayoutEffect, useRef } from '@wordpress/element';
import { plainText } from '../../../../free-library/includes/review-v1/ui/passage-editor.js';
import { editorStrings } from './reviewWords';
import type { ReviewPassage } from './reviewTypes';

export { plainText };

/** The element's own interface, as the screens use it (anatomy 4.1). */
export interface PassageEditorElement extends HTMLElement {
    source: string;
    value: string;
    compare: string | null;
    strings: ReturnType<typeof editorStrings>;
    readonly dirty: boolean;
    readonly mismatch: boolean;
    readonly incomplete: boolean;
    markClean: () => void;
    reset: () => void;
}

function setAttribute(element: HTMLElement, name: string, value: string | number | boolean | null) {
    if (value === null || value === false) element.removeAttribute(name);
    else element.setAttribute(name, value === true ? '' : String(value));
}

interface Props {
    passage: Pick<ReviewPassage, 'format' | 'label' | 'line_breaks' | 'source'>;
    /** The text to show, and the clean baseline. */
    value: string;
    lang: string;
    dir: string;
    readOnly?: boolean;
    /** With readOnly: the text to mark changes against. */
    compare?: string | null;
    /** Ids that describe the field. */
    describedBy?: string;
    placeholder?: string;
    onInput?: (element: PassageEditorElement) => void;
    /** Called with the element when it mounts, null when it goes. */
    register?: (element: PassageEditorElement | null) => void;
}

export function PassageEditor({
    passage,
    value,
    lang,
    dir,
    readOnly = false,
    compare = null,
    describedBy = '',
    placeholder = '',
    onInput,
    register,
}: Props) {
    const ref = useRef<PassageEditorElement | null>(null);
    useLayoutEffect(() => {
        const element = ref.current;
        if (!element) return undefined;
        setAttribute(element, 'format', passage.format);
        setAttribute(element, 'lang', lang);
        setAttribute(element, 'dir', dir);
        setAttribute(element, 'label', passage.label);
        setAttribute(element, 'line-breaks', passage.line_breaks);
        setAttribute(element, 'placeholder', placeholder || null);
        setAttribute(element, 'readonly', readOnly);
        element.strings = editorStrings(passage.line_breaks);
        element.source = passage.source;
        if (compare !== null) element.compare = compare;
        element.value = value;
        register?.(element);
        const changed = () => onInput?.(element);
        element.addEventListener('input', changed);
        return () => {
            element.removeEventListener('input', changed);
            register?.(null);
        };
        // Set once: a new key remounts it.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useLayoutEffect(() => {
        if (ref.current) setAttribute(ref.current, 'readonly', readOnly);
    }, [readOnly]);

    useEffect(() => {
        if (ref.current) setAttribute(ref.current, 'aria-describedby', describedBy || null);
    }, [describedBy]);

    return createElement('iarf-passage-editor', { ref });
}
