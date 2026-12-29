import { useId, useLayoutEffect, useRef } from '@wordpress/element';
import type { ReactNode, RefObject } from 'react';
import { __ } from '@wordpress/i18n';
import Icon from '../Icon';
import { inertOutside, trapFocusWithin } from '../../utils/focusTrap';
import { useReaderDismissal } from './useReaderDismissal';

/**
 * The reader's Display and More panels: a popover under the header on wider screens, a
 * bottom sheet on phones. Escape, a press outside (including in the book's own frame) and the
 * close control all close it, and focus goes back to the control that opened it.
 */
export const ReaderOverlayPanel = ({
    open,
    sheet,
    title,
    hideTitle = false,
    onClose,
    triggerRef,
    children,
    footer,
    width = 'md',
    actionKey,
}: {
    open: boolean;
    sheet: boolean;
    title: string;
    /** A menu names itself to assistive technology only; a settings panel shows its title. */
    hideTitle?: boolean;
    onClose: () => void;
    triggerRef: RefObject<HTMLElement | null>;
    children: ReactNode;
    footer?: ReactNode;
    width?: 'sm' | 'md';
    /** The key that opened the panel, and closes it. */
    actionKey?: string;
}) => {
    const titleId = useId();
    const panelRef = useRef<HTMLDivElement | null>(null);

    // Phone sheets are modal: trap Tab inside and inert the rest of the
    // reader. Registered first so inert lifts before focus is restored.
    useLayoutEffect(() => {
        if (!open || !sheet) return undefined;
        const panel = panelRef.current;
        if (!panel) return undefined;
        const detachTrap = trapFocusWithin(panel);
        const boundary = panel.closest<HTMLElement>('[data-free-library-reader-shell]');
        const restoreInert = inertOutside(panel, boundary);
        return () => {
            detachTrap();
            restoreInert();
        };
    }, [open, sheet]);

    useLayoutEffect(() => {
        if (!open) return undefined;
        const panel = panelRef.current;
        panel?.focus({ preventScroll: true });
        const trigger = triggerRef.current;
        return () => {
            // Only take focus back when it is still inside the panel or nowhere.
            const root = trigger?.getRootNode() as Document | ShadowRoot | undefined;
            const active = root?.activeElement;
            if (!active || active === document.body || panel?.contains(active))
                trigger?.focus({ preventScroll: true });
        };
    }, [open, triggerRef]);

    // The reader shell lets the dismissal hook find the EPUB and PDF frames, whose presses
    // never reach this document.
    const shellRef = useRef<HTMLElement | null>(null);
    useLayoutEffect(() => {
        shellRef.current = open
            ? (panelRef.current?.closest<HTMLElement>('[data-free-library-reader-shell]') ?? null)
            : null;
    }, [open]);
    useReaderDismissal(panelRef, onClose, open, { extraRefs: [triggerRef], rootRef: shellRef });

    if (!open) return null;

    const heading = (
        <div
            className={`flex items-center justify-between gap-3 ${sheet ? 'px-5 pb-2 pt-1' : 'px-5 pb-1 pt-4'}`}
        >
            <h2
                id={titleId}
                className={`m-0 text-lg font-semibold leading-tight fl-text-text ${hideTitle && !sheet ? 'sr-only' : ''}`}
            >
                {title}
            </h2>
            {sheet ? (
                <button
                    type="button"
                    onClick={onClose}
                    className="inline-flex min-h-11 items-center rounded-lg px-3 text-base font-semibold fl-text-link hover:fl-bg-sunken"
                >
                    {__('Done', 'free-library')}
                </button>
            ) : (
                <button
                    type="button"
                    onClick={onClose}
                    className="inline-flex h-9 w-9 items-center justify-center rounded-lg fl-text-muted hover:fl-bg-sunken hover:fl-text-text pointer-coarse:h-11 pointer-coarse:w-11"
                    aria-label={__('Close', 'free-library')}
                    title={__('Close', 'free-library')}
                >
                    <Icon name="no-alt" className="h-4 w-4" />
                </button>
            )}
        </div>
    );

    return (
        <>
            {sheet && (
                <div
                    aria-hidden="true"
                    data-reader-sheet-scrim=""
                    className="absolute inset-0 z-[60] bg-black/35"
                />
            )}
            <div
                ref={panelRef}
                role="dialog"
                aria-modal={sheet || undefined}
                aria-labelledby={titleId}
                tabIndex={-1}
                data-reader-overlay-panel=""
                data-reader-key={actionKey}
                data-reader-overlay-sheet={sheet ? '' : undefined}
                className={
                    sheet
                        ? 'absolute inset-x-0 bottom-0 z-[61] flex max-h-[85%] flex-col rounded-t-2xl border-t fl-border-border fl-bg-surface pb-[env(safe-area-inset-bottom)] shadow-2xl outline-none'
                        : `absolute right-3 top-[3.875rem] z-[61] flex max-h-[calc(100%-4.5rem)] flex-col rounded-xl border fl-border-border fl-bg-surface shadow-2xl outline-none ${width === 'sm' ? 'w-[min(20rem,calc(100%-1.5rem))]' : 'w-[min(23.5rem,calc(100%-1.5rem))]'}`
                }
            >
                {sheet && (
                    <span
                        aria-hidden="true"
                        className="mx-auto mb-1 mt-2 block h-1 w-10 shrink-0 rounded-full fl-bg-sunken"
                    />
                )}
                {heading}
                <div className="fl-reader-scroll min-h-0 flex-1 overflow-y-auto">{children}</div>
                {footer && (
                    <div className="flex shrink-0 items-center justify-between gap-3 border-t fl-border-border px-5 py-3">
                        {footer}
                    </div>
                )}
            </div>
        </>
    );
};
