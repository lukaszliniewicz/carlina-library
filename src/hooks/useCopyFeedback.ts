import { useCallback, useLayoutEffect, useMemo, useRef, useState } from '@wordpress/element';

/** Clipboard work cannot be cancelled; only its current owner may show feedback. */
export function useCopyFeedback(
    owner: { isCurrent: () => boolean } | null,
    scope: unknown,
    onResult?: (copied: boolean) => void,
) {
    const lifetime = useMemo(() => ({ owner, scope }), [owner, scope]);
    const active = useRef<{
        lifetime: typeof lifetime | null;
        operation: object | null;
        timer: ReturnType<typeof setTimeout> | null;
    }>({ lifetime: null, operation: null, timer: null });
    const [feedback, setFeedback] = useState<{
        lifetime: typeof lifetime;
        key: string;
        pending: boolean;
    } | null>(null);
    useLayoutEffect(() => {
        const current = active.current;
        current.lifetime = lifetime;
        setFeedback(null);
        return () => {
            if (current.lifetime !== lifetime) return;
            current.lifetime = null;
            current.operation = null;
            if (current.timer !== null) clearTimeout(current.timer);
            current.timer = null;
        };
    }, [lifetime]);

    const copy = useCallback(
        async (text: string, key: string) => {
            const current = active.current;
            const operation = {};
            const isCurrent = () =>
                current.lifetime === lifetime &&
                current.operation === operation &&
                owner?.isCurrent() === true;
            const observe = (copied: boolean) => {
                try {
                    onResult?.(copied);
                } catch {
                    /* Passive observer failure cannot change the native write outcome. */
                }
            };
            try {
                if (!text || !owner?.isCurrent() || current.lifetime !== lifetime) return false;

                current.operation = operation;
                if (current.timer !== null) clearTimeout(current.timer);
                current.timer = null;
                setFeedback({ lifetime, key, pending: true });
                const clipboard =
                    typeof navigator === 'undefined' ? undefined : navigator.clipboard;
                if (typeof clipboard?.writeText !== 'function')
                    throw new Error('Clipboard unavailable.');
                await clipboard.writeText(text);
                if (!isCurrent()) return false;
                setFeedback({ lifetime, key, pending: false });
                current.timer = setTimeout(() => {
                    if (current.operation !== operation) return;
                    current.timer = null;
                    setFeedback(null);
                }, 2000);
                observe(true);
                return true;
            } catch {
                try {
                    if (isCurrent()) {
                        setFeedback(null);
                        observe(false);
                    }
                } catch {
                    /* Unavailable ownership cannot report completion. */
                }
                return false;
            }
        },
        [lifetime, owner, onResult],
    );

    return {
        copy,
        copiedKey:
            feedback?.lifetime === lifetime && !feedback.pending && owner?.isCurrent()
                ? feedback.key
                : null,
        pending: feedback?.lifetime === lifetime && feedback.pending && owner?.isCurrent() === true,
    };
}
