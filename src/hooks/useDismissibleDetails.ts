import { useEffect } from '@wordpress/element';
import type { RefObject } from 'react';

/** Let a `<details>` used as a menu close on Escape, a press elsewhere, or when focus moves on. */
export function useDismissibleDetails(ref: RefObject<HTMLDetailsElement>) {
    useEffect(() => {
        const details = ref.current;
        if (!details) return undefined;
        const onKey = (event: KeyboardEvent) => {
            if (event.key !== 'Escape' || !details.open) return;
            details.open = false;
            details.querySelector('summary')?.focus();
            event.stopPropagation();
        };
        const onFocusOut = (event: FocusEvent) => {
            // No related target: the window lost focus, or the press landed on plain text.
            if (event.relatedTarget && !details.contains(event.relatedTarget as Node))
                details.open = false;
        };
        const onPress = (event: Event) => {
            if (!event.composedPath().includes(details)) details.open = false;
        };
        details.addEventListener('keydown', onKey);
        details.addEventListener('focusout', onFocusOut);
        document.addEventListener('pointerdown', onPress);
        return () => {
            details.removeEventListener('keydown', onKey);
            details.removeEventListener('focusout', onFocusOut);
            document.removeEventListener('pointerdown', onPress);
        };
    }, [ref]);
}
