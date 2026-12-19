/**
 * Shared modal helpers: Tab cycling inside a container, and making the rest of
 * the reader inert while a modal sheet is open.
 */

import { getDeepActiveElement } from './shadowDom';

export { getDeepActiveElement };

const FOCUSABLE_SELECTOR =
    'button:not(:disabled), a[href], input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [tabindex="0"]';

/**
 * Keep Tab focus inside `container` while it is attached. Returns a detach
 * function. Extracted from Modal's trapFocus so the reader sheets share it.
 */
export function trapFocusWithin(container: HTMLElement): () => void {
    const handleTab = (event: KeyboardEvent) => {
        if (event.key !== 'Tab') return;
        const controls = Array.from(
            container.querySelectorAll<HTMLElement>(FOCUSABLE_SELECTOR),
        ).filter(
            (control) =>
                control.tabIndex >= 0 &&
                !(control instanceof HTMLInputElement && control.type === 'hidden') &&
                !control.closest('[hidden], [inert]'),
        );
        const first = controls[0];
        const last = controls[controls.length - 1];
        const active = getDeepActiveElement(container.ownerDocument ?? document);
        // The dialog container itself is focused on open, and focus may sit on a
        // control that is not in the tab order: both re-enter at the right end.
        const index = active ? controls.indexOf(active) : -1;
        if (event.shiftKey ? index <= 0 : index === -1 || index === controls.length - 1) {
            event.preventDefault();
            (event.shiftKey ? last : first)?.focus();
        }
    };
    container.addEventListener('keydown', handleTab);
    return () => container.removeEventListener('keydown', handleTab);
}

/**
 * Make every sibling subtree along the path from `container` up to `boundary`
 * inert, so only the container's own branch of the tree stays interactive.
 * Returns a restore function that puts back each element's previous state.
 */
export function inertOutside(container: HTMLElement, boundary: HTMLElement | null): () => void {
    const changed: Array<{ element: HTMLElement; wasInert: boolean }> = [];
    const apply = (element: HTMLElement) => {
        if (changed.some((entry) => entry.element === element)) return;
        const wasInert = element.hasAttribute('inert');
        changed.push({ element, wasInert });
        element.setAttribute('inert', '');
        try {
            (element as HTMLElement & { inert: boolean }).inert = true;
        } catch {
            // The attribute alone carries the behaviour where the property is absent.
        }
    };
    const stopAt = boundary ?? container.ownerDocument?.body ?? null;
    let node: HTMLElement | null = container;
    while (node && node.parentElement && node !== stopAt) {
        const parent: HTMLElement = node.parentElement;
        Array.from(parent.children).forEach((child) => {
            // Feedback such as a reader toast stays usable while a sheet is open.
            if (
                child !== node &&
                child instanceof HTMLElement &&
                !child.hasAttribute('data-reader-keep-active')
            )
                apply(child);
        });
        node = parent;
    }
    return () => {
        changed.reverse().forEach(({ element, wasInert }) => {
            if (wasInert) {
                element.setAttribute('inert', '');
            } else {
                element.removeAttribute('inert');
                try {
                    (element as HTMLElement & { inert: boolean }).inert = false;
                } catch {
                    // Nothing to restore where the property is absent.
                }
            }
        });
    };
}
