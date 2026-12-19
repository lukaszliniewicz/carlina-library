/**
 * The bottom scroll padding of anatomy 3.5, on the document's root. review.css sets it
 * with `:root:has(.iarf-review-actions)`, which cannot see into the app's shadow root,
 * so while a bar is on the page the Library sets the same padding itself (anatomy 7.2):
 * 6rem, or 12rem below 600 px, each plus the host's sticky bottom. `narrowOnly` is the
 * bar for ticked rows, which is fixed to the bottom only below 600 px.
 */
import { useEffect } from '@wordpress/element';

const MARK = 'data-free-library-review-padding';

export function useRootScrollPadding(active: boolean, narrowOnly = false): void {
    useEffect(() => {
        if (!active) return undefined;
        const style = document.createElement('style');
        style.setAttribute(MARK, narrowOnly ? 'narrow' : 'all');
        const narrow =
            '@media (width < 600px) { :root { scroll-padding-block-end: calc(12rem + var(--iarf-review-sticky-bottom, 0px)); } }';
        style.textContent = narrowOnly
            ? narrow
            : `:root { scroll-padding-block-end: calc(6rem + var(--iarf-review-sticky-bottom, 0px)); } ${narrow}`;
        document.head.appendChild(style);
        return () => style.remove();
    }, [active, narrowOnly]);
}
