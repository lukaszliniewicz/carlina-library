import { useEffect, useRef } from '@wordpress/element';

interface ReaderZoomShortcuts {
    onZoomIn: () => void;
    onZoomOut: () => void;
    onReset: () => void;
    enabled?: boolean;
}

/**
 * Intercept browser zoom keys only for the mounted PDF reading surface.
 * Browser chrome, other focused page controls, editors, IME and AltGraph keep
 * their ordinary shortcuts. No keyboard lock or document-wide zoom trap.
 */
export const useReaderZoomShortcuts = (
    readerRef: { current: HTMLElement | null },
    { onZoomIn, onZoomOut, onReset, enabled = true }: ReaderZoomShortcuts,
) => {
    const callbacks = useRef({ onZoomIn, onZoomOut, onReset });
    callbacks.current = { onZoomIn, onZoomOut, onReset };

    useEffect(() => {
        const reader = readerRef.current;
        if (!enabled || !reader) return;
        const doc = reader.ownerDocument;
        const handleKeyDown = (event: KeyboardEvent) => {
            if (
                event.defaultPrevented ||
                event.isComposing ||
                event.altKey ||
                !(event.ctrlKey || event.metaKey)
            )
                return;

            const action =
                event.key === '+' || event.key === '=' || event.code === 'NumpadAdd'
                    ? 'onZoomIn'
                    : event.key === '-' || event.key === '_' || event.code === 'NumpadSubtract'
                      ? 'onZoomOut'
                      : event.key === '0' || event.code === 'Numpad0'
                        ? 'onReset'
                        : null;
            if (!action) return;
            const path =
                typeof event.composedPath === 'function' ? event.composedPath() : [event.target];
            const elements = path.filter((entry): entry is HTMLElement =>
                Boolean(entry && typeof (entry as HTMLElement).matches === 'function'),
            );
            if (
                elements.some(
                    (entry) =>
                        entry.isContentEditable ||
                        entry.matches(
                            'input, textarea, select, [contenteditable]:not([contenteditable="false"]), [role="textbox"], [role="dialog"]',
                        ),
                )
            )
                return;

            const insideReader =
                path.includes(reader) || elements.some((entry) => reader.contains(entry));
            // With no focused control, opening the PDF should still make its
            // zoom shortcuts work. A focused element outside it stays native.
            const unfocusedDocument =
                event.target === doc ||
                event.target === doc.body ||
                event.target === doc.documentElement;
            if (!insideReader && !unfocusedDocument) return;
            if (!reader.isConnected || reader.getAttribute('aria-hidden') === 'true') return;
            if (!event.cancelable) return;
            event.preventDefault();
            event.stopPropagation();
            callbacks.current[action]();
        };
        doc.addEventListener('keydown', handleKeyDown, { capture: true, passive: false });
        return () => doc.removeEventListener('keydown', handleKeyDown, true);
    }, [enabled, readerRef]);
};
