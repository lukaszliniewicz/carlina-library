import { useEffect } from '@wordpress/element';
import { useLocation } from 'react-router-dom';
import { useDisplayPolicy } from '../display/useLibraryDisplay';

const getAnchorElement = (id: string) => {
    const documentElement = document.getElementById(id);
    if (documentElement) return documentElement;

    const appRoot = document.getElementById('free-library-app-root');
    return appRoot?.shadowRoot?.getElementById(id) || null;
};

/** Keys that scroll the page, so a retry must not pull the reader back. */
const scrollKeys = new Set([
    'ArrowUp',
    'ArrowDown',
    'ArrowLeft',
    'ArrowRight',
    'PageUp',
    'PageDown',
    'Home',
    'End',
    ' ',
]);

export const useScrollToAnchor = () => {
    const { hash, key } = useLocation();
    const { instantNavigation } = useDisplayPolicy();

    // location.key: a repeat navigation to the same hash is still a new request.
    useEffect(() => {
        if (!hash) return undefined;

        let cancelled = false;
        const scrollToElement = () => {
            if (cancelled) return;
            const id = hash.replace('#', '');
            const element = getAnchorElement(id);
            if (!element) return;
            // The anchored sections carry scroll-margin-top, so the browser
            // resolves the header offset from the same CSS variables the
            // layout uses (admin bar plus sticky header) instead of a guess.
            element.scrollIntoView({
                behavior: instantNavigation ? 'auto' : 'smooth',
                block: 'start',
            });
        };

        // Attempt 1: Immediate
        scrollToElement();

        // Attempt 2: After short delay (allow for React rendering/layout shift)
        const timeoutId = setTimeout(scrollToElement, 300);

        // Attempt 3: After longer delay (images/iframes)
        const timeoutId2 = setTimeout(scrollToElement, 1000);

        const cancel = () => {
            cancelled = true;
            clearTimeout(timeoutId);
            clearTimeout(timeoutId2);
        };
        const onKeyDown = (event: KeyboardEvent) => {
            if (scrollKeys.has(event.key)) cancel();
        };
        window.addEventListener('wheel', cancel, { passive: true });
        window.addEventListener('touchstart', cancel, { passive: true });
        window.addEventListener('keydown', onKeyDown);

        return () => {
            cancel();
            window.removeEventListener('wheel', cancel);
            window.removeEventListener('touchstart', cancel);
            window.removeEventListener('keydown', onKeyDown);
        };
    }, [hash, key, instantNavigation]);
};
