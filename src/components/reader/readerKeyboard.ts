export const isReaderKeyboardEventEditable = (event: KeyboardEvent) =>
    (typeof event.composedPath === 'function' ? event.composedPath() : [event.target]).some(
        (target) => {
            const element = target as Element & { isContentEditable?: boolean };
            if (!element || typeof element.matches !== 'function') return false;
            return Boolean(
                element.isContentEditable ||
                element.matches(
                    'input, textarea, select, [contenteditable="true"], [role="textbox"], [role="dialog"]',
                ),
            );
        },
    );

export const isReaderKeyboardEventControl = (event: KeyboardEvent) =>
    (typeof event.composedPath === 'function' ? event.composedPath() : [event.target]).some(
        (target) => {
            const element = target as Element;
            return Boolean(
                element &&
                typeof element.matches === 'function' &&
                element.matches(
                    'button, a, summary, [role="menuitem"], [role="option"], [role="slider"]',
                ),
            );
        },
    );

export const READER_ACTION_SHORTCUT_EVENT = 'free-library-reader-action-shortcut';
