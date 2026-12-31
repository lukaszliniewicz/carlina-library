import { useId, useLayoutEffect, useRef, useState } from '@wordpress/element';
import type { ReactNode, RefObject } from 'react';
import { __ } from '@wordpress/i18n';
import Icon from '../Icon';
import { inertOutside, trapFocusWithin } from '../../utils/focusTrap';
import { useCompactReaderScreen } from './readerDisplaySteps';
import { useReaderDismissal } from './useReaderDismissal';

interface ReaderPopoverProps {
    title: string;
    onClose: () => void;
    children: ReactNode;
    /** Element the popover points at; also receives focus back on close. */
    anchor?: HTMLElement | null;
    /** Where to point when that element has been drawn anew, or never was known. */
    findAnchor?: () => HTMLElement | null;
    /** Somebody writes in it: on a phone it takes all the room that the keyboard leaves. */
    isWriting?: boolean;
    /** Element the popover is clamped inside (the reader stage). */
    stageRef?: RefObject<HTMLElement | null>;
}

interface PopoverPosition {
    left: number;
    top: number;
    width: number;
    maxHeight: number;
    arrowLeft: number | null;
    placement: 'above' | 'below';
}

/** The anchor's viewport rect, following it into the reader document when it lives in an iframe. */
const viewportRectOf = (element: HTMLElement) => {
    const rect = element.getBoundingClientRect();
    let { left, top } = rect;
    try {
        const frame = element.ownerDocument?.defaultView?.frameElement;
        if (frame instanceof Element) {
            const frameRect = frame.getBoundingClientRect();
            left += frameRect.left;
            top += frameRect.top;
        }
    } catch {
        // Cross-origin frames report their own rect only.
    }
    return { left, top, width: rect.width, height: rect.height };
};

/** The part of a place on the page that is in sight, above a phone's keyboard. */
const visiblePart = ({ top, bottom }: { top: number; bottom: number }) => {
    const view = window.visualViewport;
    if (!view) return { top, bottom };
    const from = Math.max(top, view.offsetTop);
    return { top: from, bottom: Math.max(from, Math.min(bottom, view.offsetTop + view.height)) };
};

const clamp = (value: number, min: number, max: number) =>
    Math.min(Math.max(value, min), Math.max(min, max));

/**
 * The one annotation surface: a modal bottom sheet on phones, an anchored
 * popover on wider screens. Focus lands on the container; on close it returns
 * to the anchor, or to the reader stage when there is no anchor.
 */
export const ReaderPopover = ({
    title,
    onClose,
    children,
    anchor,
    findAnchor,
    isWriting = false,
    stageRef,
}: ReaderPopoverProps) => {
    const latestFindAnchor = useRef(findAnchor);
    latestFindAnchor.current = findAnchor;
    const sheet = useCompactReaderScreen();
    const titleId = useId();
    const panelRef = useRef<HTMLDivElement | null>(null);
    const wrapRef = useRef<HTMLDivElement | null>(null);
    const anchorRef = useRef<HTMLElement | null>(null);
    anchorRef.current = anchor ?? null;
    const [position, setPosition] = useState<PopoverPosition | null>(null);
    const [layoutRevision, setLayoutRevision] = useState(0);

    const shellRef = useRef<HTMLElement | null>(null);
    useLayoutEffect(() => {
        shellRef.current =
            panelRef.current?.closest<HTMLElement>('[data-free-library-reader-shell]') ?? null;
    }, []);

    useReaderDismissal(panelRef, onClose, true, {
        extraRefs: [anchorRef],
        rootRef: shellRef,
    });

    // Sheets are modal: trap Tab and inert the rest of the reader. Registered
    // before the focus effect so inert lifts before focus is restored.
    useLayoutEffect(() => {
        if (!sheet) return undefined;
        const panel = panelRef.current;
        const wrap = wrapRef.current;
        if (!panel) return undefined;
        const detachTrap = trapFocusWithin(panel);
        const boundary = wrap?.closest<HTMLElement>('[data-free-library-reader-shell]') ?? null;
        const restoreInert = wrap ? inertOutside(wrap, boundary) : () => undefined;
        return () => {
            detachTrap();
            restoreInert();
        };
    }, [sheet]);

    const panelVisible = sheet || position !== null;
    // Focus the container, never a control, so a tap shows no focus box.
    useLayoutEffect(() => {
        if (!panelVisible) return undefined;
        panelRef.current?.focus({ preventScroll: true });
        const panel = panelRef.current;
        const anchorElement = anchor ?? null;
        const stage = stageRef?.current ?? null;
        return () => {
            const root = panel?.ownerDocument;
            const active = root?.activeElement;
            const inside = active && panel ? panel.contains(active) : false;
            if (!inside && active && active !== root?.body) return;
            const target =
                anchorElement?.isConnected && typeof anchorElement.focus === 'function'
                    ? anchorElement
                    : stage;
            try {
                target?.focus({ preventScroll: true });
            } catch {
                // Focus restoration is best-effort.
            }
        };
        // Focus once when the panel becomes visible or changes layout; a
        // changing anchor keeps the first anchor.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [panelVisible, sheet]);

    // Content growth (opening the note editor) and viewport changes (an
    // on-screen keyboard or rotation) re-measure the popover instead of
    // closing it. Page turns remain the consuming engine's signal.
    useLayoutEffect(() => {
        if (sheet || typeof window === 'undefined') return undefined;
        const panel = panelRef.current;
        if (!panel) return undefined;
        const remeasure = () => setLayoutRevision((revision) => revision + 1);
        const observer =
            typeof ResizeObserver !== 'undefined' ? new ResizeObserver(remeasure) : null;
        observer?.observe(panel);
        window.addEventListener('resize', remeasure);
        window.visualViewport?.addEventListener('resize', remeasure);
        window.visualViewport?.addEventListener('scroll', remeasure);
        return () => {
            observer?.disconnect();
            window.removeEventListener('resize', remeasure);
            window.visualViewport?.removeEventListener('resize', remeasure);
            window.visualViewport?.removeEventListener('scroll', remeasure);
        };
    }, [sheet]);

    // Most phones lay the keyboard over the page and tell only the visual viewport.
    useLayoutEffect(() => {
        const panel = panelRef.current;
        const wrap = wrapRef.current;
        if (!sheet || !isWriting || !panel || !wrap) return undefined;
        const fit = () => {
            const { top, bottom } = visiblePart(wrap.getBoundingClientRect());
            panel.style.bottom = `${wrap.getBoundingClientRect().bottom - bottom}px`;
            panel.style.height = `${Math.max(1, bottom - top)}px`;
        };
        fit();
        const observer = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(fit);
        observer?.observe(wrap);
        window.visualViewport?.addEventListener('resize', fit);
        window.visualViewport?.addEventListener('scroll', fit);
        return () => {
            observer?.disconnect();
            window.visualViewport?.removeEventListener('resize', fit);
            window.visualViewport?.removeEventListener('scroll', fit);
            panel.style.bottom = '';
            panel.style.height = '';
        };
    }, [sheet, isWriting]);

    // Position the popover from the anchor's rect, clamped inside the visible part of the stage.
    useLayoutEffect(() => {
        if (sheet) return;
        const panel = panelRef.current;
        if (!panel) return;
        const parent = panel.offsetParent ?? panel.parentElement;
        if (!parent || !(parent instanceof HTMLElement)) return;
        const parentRect = parent.getBoundingClientRect();
        const stageRect = stageRef?.current?.getBoundingClientRect() ?? parentRect;
        const visible = visiblePart(stageRect);
        const bounds = {
            left: stageRect.left - parentRect.left,
            top: visible.top - parentRect.top,
            width: stageRect.width,
            height: visible.bottom - visible.top,
        };
        const width = Math.min(352, Math.max(0, bounds.width - 16));
        const maxHeight = Math.max(0, bounds.height - 16);
        panel.style.width = `${width}px`;
        panel.style.maxHeight = `${maxHeight}px`;
        const popWidth = panel.offsetWidth || width;
        const popHeight = panel.offsetHeight;
        const margin = 8;
        const gap = 10;
        const target = anchor?.isConnected ? anchor : latestFindAnchor.current?.();
        if (!target) {
            setPosition({
                left:
                    bounds.left +
                    clamp((bounds.width - popWidth) / 2, margin, bounds.width - popWidth - margin),
                top: bounds.top + margin,
                width,
                maxHeight,
                arrowLeft: null,
                placement: 'below',
            });
            return;
        }
        const anchorRect = viewportRectOf(target);
        const anchorLeft = anchorRect.left - parentRect.left;
        const anchorTop = anchorRect.top - parentRect.top;
        const anchorCenterX = anchorLeft + anchorRect.width / 2;
        setPosition((previous) => {
            const belowTop = anchorTop + anchorRect.height + gap;
            const aboveTop = anchorTop - popHeight - gap;
            const fitsBelow = belowTop + popHeight <= bounds.top + bounds.height - margin;
            const fitsAbove = aboveTop >= bounds.top + margin;
            let placement: 'above' | 'below' = 'below';
            if (!fitsBelow && fitsAbove) placement = 'above';
            else if (!fitsBelow && !fitsAbove)
                placement =
                    bounds.height + bounds.top - margin - belowTop >
                    aboveTop - (bounds.top + margin)
                        ? 'below'
                        : 'above';
            const rawTop = placement === 'below' ? belowTop : aboveTop;
            const top =
                bounds.top +
                clamp(
                    rawTop - bounds.top,
                    margin,
                    Math.max(margin, bounds.height - popHeight - margin),
                );
            const left =
                bounds.left +
                clamp(
                    anchorCenterX - popWidth / 2 - bounds.left,
                    margin,
                    Math.max(margin, bounds.width - popWidth - margin),
                );
            const next: PopoverPosition = {
                left,
                top,
                width,
                maxHeight,
                arrowLeft: clamp(anchorCenterX - left, 16, Math.max(16, popWidth - 16)),
                placement,
            };
            if (
                previous &&
                previous.left === next.left &&
                previous.top === next.top &&
                previous.width === next.width &&
                previous.maxHeight === next.maxHeight &&
                previous.arrowLeft === next.arrowLeft &&
                previous.placement === next.placement
            )
                return previous;
            return next;
        });
    }, [anchor, sheet, stageRef, layoutRevision]);

    const closeButton = (
        <button
            type="button"
            onClick={onClose}
            aria-label={__('Close', 'free-library')}
            title={__('Close', 'free-library')}
            className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg fl-text-muted hover:fl-bg-sunken hover:fl-text-text pointer-coarse:h-11 pointer-coarse:w-11"
        >
            <Icon name="no-alt" className="h-4 w-4" />
        </button>
    );

    const heading = (
        <div
            className={`flex items-center justify-between gap-3 ${
                sheet ? 'px-5 pb-2 pt-1' : 'border-b fl-border-border px-4 py-3'
            }`}
        >
            <h2 id={titleId} className="m-0 text-base font-semibold fl-text-text">
                {title}
            </h2>
            {closeButton}
        </div>
    );

    const body = (
        <div
            className={`fl-reader-scroll min-h-0 flex-1 overflow-y-auto px-4 py-3 ${sheet && isWriting ? 'flex flex-col' : ''}`}
        >
            {children}
        </div>
    );

    if (sheet) {
        return (
            <div ref={wrapRef} className="absolute inset-0 z-[70]">
                <button
                    type="button"
                    data-reader-note-backdrop=""
                    aria-label={__('Dismiss', 'free-library')}
                    onClick={onClose}
                    className="absolute inset-0 h-full w-full border-0 bg-black/35"
                />
                <div
                    ref={panelRef}
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby={titleId}
                    tabIndex={-1}
                    data-reader-overlay-sheet=""
                    data-reader-popover=""
                    className={`absolute inset-x-0 bottom-0 flex flex-col fl-border-border fl-bg-surface pb-[env(safe-area-inset-bottom)] shadow-2xl outline-none ${isWriting ? 'pt-[max(0.25rem,env(safe-area-inset-top))]' : 'max-h-[85%] rounded-t-2xl border-t'}`}
                >
                    {!isWriting && (
                        <span
                            aria-hidden="true"
                            className="mx-auto mb-1 mt-2 block h-1 w-10 shrink-0 rounded-full fl-bg-sunken"
                        />
                    )}
                    {heading}
                    {body}
                </div>
            </div>
        );
    }

    return (
        <div
            ref={panelRef}
            role="dialog"
            aria-labelledby={titleId}
            tabIndex={-1}
            data-reader-popover=""
            className="absolute z-[70] flex flex-col overflow-visible rounded-xl border fl-border-control-border fl-bg-surface fl-text-text shadow-xl outline-none"
            style={
                position
                    ? {
                          left: position.left,
                          top: position.top,
                          width: position.width,
                          maxHeight: position.maxHeight,
                      }
                    : {
                          left: 0,
                          top: 0,
                          visibility: 'hidden',
                          width: 'min(22rem, calc(100vw - 2rem))',
                      }
            }
        >
            {position?.arrowLeft !== null && position !== null && (
                <span
                    aria-hidden="true"
                    className={`absolute h-3.5 w-3.5 rotate-45 fl-bg-surface ${
                        position.placement === 'below'
                            ? 'border-l border-t fl-border-control-border'
                            : 'border-b border-r fl-border-control-border'
                    }`}
                    style={{
                        left: position.arrowLeft - 7,
                        ...(position.placement === 'below' ? { top: -8 } : { bottom: -8 }),
                    }}
                />
            )}
            {heading}
            {body}
        </div>
    );
};
