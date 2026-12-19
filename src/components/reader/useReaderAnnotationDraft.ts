import { useCallback, useLayoutEffect, useRef } from '@wordpress/element';

export type ReaderDraftIsCurrent = () => boolean;

/** A save may close only the draft that was submitted, in the mounted editor. */
export function useReaderAnnotationDraft() {
    const lifetime = useRef({ mounted: false, revision: 0 });
    useLayoutEffect(() => {
        const current = lifetime.current;
        current.mounted = true;
        return () => {
            current.mounted = false;
            current.revision++;
        };
    }, []);
    const changed = useCallback(() => {
        lifetime.current.revision++;
    }, []);
    const capture = useCallback((): ReaderDraftIsCurrent => {
        const current = lifetime.current;
        const submitted = current.revision;
        return () => current.mounted && current.revision === submitted;
    }, []);
    return { changed, capture };
}
