import { useEffect, useRef } from '@wordpress/element';
import type { RefObject } from 'react';

interface UseReaderDismissalOptions {
    /**
     * Extra guarded elements (for example an opener button or a portal
     * anchor). Pointer activity whose composed path touches any guarded
     * element never dismisses.
     */
    extraRefs?: ReadonlyArray<RefObject<HTMLElement | null>>;
    /**
     * Reader shell element. When provided, Escape also dismisses while focus
     * is anywhere inside the reader (for example on the PDF canvas or in the
     * EPUB iframe), and same-origin iframes are discovered under this root.
     * Without it, iframe discovery falls back to the layer's owner document.
     * Parent wiring: pass the reader shell ref here.
     */
    rootRef?: RefObject<HTMLElement | null>;
    /**
     * Element (or ref) receiving focus after an Escape dismissal. Defaults to
     * no focus move so callers such as the footnote popover can restore their
     * own opener on unmount.
     */
    restoreFocusTo?: RefObject<HTMLElement | null> | HTMLElement | null;
}

const getEventPath = (event: Event): EventTarget[] => {
    if (typeof event.composedPath === 'function') {
        try {
            return event.composedPath();
        } catch {
            // A throwing composedPath must not break dismissal.
        }
    }
    return event.target ? [event.target] : [];
};

// Realm-safe Node check: instanceof fails for nodes from an iframe document.
const isDomNode = (target: EventTarget | null | undefined): target is Node =>
    !!target && typeof (target as Node).nodeType === 'number';

const pathHits = (path: EventTarget[], elements: Array<HTMLElement | null>): boolean => {
    for (const element of elements) {
        if (!element) continue;
        if (path.includes(element)) return true;
        // Fallback for events without a usable composed path: containment.
        const target = path[0];
        if (isDomNode(target)) {
            try {
                if (element.contains(target)) return true;
            } catch {
                // Cross-document containment checks must not throw.
            }
        }
    }
    return false;
};

const activeElementOf = (doc: Document | null | undefined): Element | null => {
    if (!doc) return null;
    try {
        let active: Element | null = doc.activeElement;
        // document.activeElement only reports the shadow host, so descend
        // into open shadow roots to find the real focused element.
        for (let depth = 0; depth < 4 && active; depth++) {
            const nested = (active as Element & { shadowRoot?: ShadowRoot | null }).shadowRoot;
            if (!nested?.activeElement) break;
            active = nested.activeElement;
        }
        return active;
    } catch {
        // Reading activeElement across boundaries must not throw.
        return null;
    }
};

const isEscapeDismissable = (event: KeyboardEvent): boolean =>
    event.key === 'Escape' && !event.defaultPrevented && !event.isComposing;

// Realm-safe frame lookup: frameElement access throws cross-origin.
const frameElementOf = (doc: Document | null | undefined): Element | null => {
    try {
        return doc?.defaultView?.frameElement ?? null;
    } catch {
        return null;
    }
};

/**
 * An event inside a same-origin iframe has a composed path confined to that
 * iframe document, so it never includes the outer layer or reader root.
 * Walk the frame-element chain up to the owner document instead; any frame
 * landing inside the guarded scope counts as inside.
 */
const frameChainHits = (
    event: Event,
    fallbackDoc: Document | null | undefined,
    scoped: Array<HTMLElement | null>,
    ownerDocument: Document,
): boolean => {
    const target = isDomNode(event.target) ? event.target : null;
    // The target itself may be an iframe document when events are dispatched
    // at document level; a Document has no ownerDocument of its own.
    const targetDoc =
        target && target.nodeType === 9 ? (target as unknown as Document) : target?.ownerDocument;
    let doc: Document | null | undefined = targetDoc ?? fallbackDoc ?? ownerDocument;
    const seen = new Set<Document>();
    while (doc && !seen.has(doc)) {
        seen.add(doc);
        if (doc === ownerDocument) return false;
        const frame = frameElementOf(doc);
        if (!frame) return false;
        if (pathHits([frame], scoped)) return true;
        doc = frame.ownerDocument;
    }
    return false;
};

/** Collect iframes under a root; per-frame access stays safely isolated. */
const eachIframe = (
    scanRoot: Element | Document,
    visit: (frame: HTMLIFrameElement) => void,
): void => {
    let frames: NodeListOf<HTMLIFrameElement>;
    try {
        frames = scanRoot.querySelectorAll('iframe');
    } catch {
        return;
    }
    frames.forEach((frame) => {
        try {
            visit(frame);
        } catch {
            // One bad frame must not block the rest.
        }
    });
};

interface TrackedDocuments {
    detach: () => void;
}

/**
 * Attach capture-phase listeners to the owner document and every reachable
 * same-origin iframe document. Capture runs before in-content handlers, so a
 * control that stops propagation cannot swallow an outside pointer or Escape.
 * Pointer and keyboard events inside a same-origin iframe never reach the
 * outer document, hence the per-document listeners; cross-origin frames throw
 * on access and are silently skipped.
 */
const trackDocuments = (
    ownerDocument: Document,
    scanRoot: Element | Document,
    onPointerDown: (event: Event) => void,
    onKeyDown: (event: KeyboardEvent) => void,
): TrackedDocuments => {
    const attached = new Set<Document>();
    const frameDocs = new Map<HTMLIFrameElement, Document>();
    const frameLoadHandlers = new Map<HTMLIFrameElement, () => void>();
    let disposed = false;

    const attachDocument = (doc: Document) => {
        if (disposed || attached.has(doc)) return;
        attached.add(doc);
        doc.addEventListener('pointerdown', onPointerDown, true);
        doc.addEventListener('keydown', onKeyDown, true);
    };
    const detachDocument = (doc: Document) => {
        if (!attached.has(doc)) return;
        attached.delete(doc);
        try {
            doc.removeEventListener('pointerdown', onPointerDown, true);
            doc.removeEventListener('keydown', onKeyDown, true);
        } catch {
            // Detach must not throw during unmount.
        }
    };
    const detachFrame = (frame: HTMLIFrameElement) => {
        const onLoad = frameLoadHandlers.get(frame);
        if (onLoad) {
            frameLoadHandlers.delete(frame);
            try {
                frame.removeEventListener('load', onLoad);
            } catch {
                // Detach must not throw during unmount.
            }
        }
        const doc = frameDocs.get(frame);
        if (doc) {
            frameDocs.delete(frame);
            detachDocument(doc);
        }
    };
    const trackedFrames = (): Set<HTMLIFrameElement> =>
        new Set<HTMLIFrameElement>([...frameDocs.keys(), ...frameLoadHandlers.keys()]);
    const pruneFrames = () => {
        // Load handlers exist for frames without a readable document too.
        trackedFrames().forEach((frame) => {
            let connected = false;
            try {
                connected = frame.isConnected;
            } catch {
                connected = false;
            }
            if (!connected) detachFrame(frame);
        });
    };
    const attachFrame = (frame: HTMLIFrameElement) => {
        if (disposed) return;
        let inner: Document | null = null;
        try {
            inner = frame.contentDocument;
        } catch {
            return;
        }
        // EPUB navigations replace the iframe document; swap to the new
        // document instead of accumulating dead ones.
        const previous = frameDocs.get(frame);
        if (previous && previous !== inner) detachDocument(previous);
        if (inner) {
            frameDocs.set(frame, inner);
            attachDocument(inner);
        } else if (previous) {
            frameDocs.delete(frame);
        }
        if (!frameLoadHandlers.has(frame)) {
            const onLoad = () => {
                if (disposed) return;
                attachFrame(frame);
                pruneFrames();
            };
            frameLoadHandlers.set(frame, onLoad);
            try {
                frame.addEventListener('load', onLoad);
            } catch {
                frameLoadHandlers.delete(frame);
            }
        }
    };
    const attachFrames = () => eachIframe(scanRoot, attachFrame);

    attachDocument(ownerDocument);
    attachFrames();

    let observer: MutationObserver | null = null;
    if (typeof MutationObserver !== 'undefined') {
        // Scoped to the reader scan root only, and only while enabled. Late
        // EPUB iframe insertions re-trigger attachment without polling.
        let scheduled = false;
        observer = new MutationObserver(() => {
            if (scheduled || disposed) return;
            scheduled = true;
            queueMicrotask(() => {
                scheduled = false;
                if (disposed) return;
                attachFrames();
                pruneFrames();
            });
        });
        try {
            const target =
                scanRoot.nodeType === 9
                    ? (scanRoot as Document).documentElement
                    : (scanRoot as Element);
            if (target) observer.observe(target, { childList: true, subtree: true });
        } catch {
            try {
                observer.disconnect();
            } catch {
                // Observer teardown must not throw.
            }
            observer = null;
        }
    }
    return {
        detach: () => {
            disposed = true;
            try {
                observer?.disconnect();
            } catch {
                // Detach must not throw during unmount.
            }
            observer = null;
            trackedFrames().forEach(detachFrame);
            Array.from(attached).forEach(detachDocument);
        },
    };
};

const focusIfConnected = (target: HTMLElement | null | undefined): void => {
    if (!target || !target.isConnected) return;
    try {
        target.focus({ preventScroll: true });
    } catch {
        // Focus restoration is best-effort.
    }
};

/**
 * Dismiss a reader layer (selection toolbar, helper menu, footnote popover)
 * on outside pointerdown and on Escape.
 *
 * - Inside detection uses `event.composedPath()`, so clicks retargeted by the
 *   host open ShadowRoot still resolve to the real layer/input/button node.
 *   Events from same-origin iframes resolve through the frame-element chain.
 * - Listeners run in the capture phase, so in-content stopPropagation cannot
 *   swallow dismissal. Pointer handling never prevents default, stops
 *   propagation, or touches selection: activity inside the layer (links,
 *   buttons, inputs, text selection) is ignored, everything else dismisses.
 * - Escape dismisses only while focus (or the event target) is inside the
 *   layer, or inside `rootRef` when provided, and never during IME
 *   composition. A handled Escape calls `preventDefault()` and
 *   `stopPropagation()` so it is the single dismissal path: sibling handlers
 *   such as an annotation composer's onCancel must not run too and discard a
 *   draft after the parent's confirmation. Dirty-note guarding itself lives in
 *   the parent's `onDismiss` (the reader note dismiss guard:
 *   `ReaderNoteDismissContext` / `useReaderNoteDismissGuard()`), never in this hook.
 * - Same-origin iframe documents (PDF canvas host, EPUB rendition iframe)
 *   receive their own listeners; cross-origin frames are skipped safely.
 *   Removed or navigated frame documents detach instead of accumulating.
 * - No listeners or MutationObserver exist while `enabled` is false, and all
 *   listeners detach on unmount.
 */
export const useReaderDismissal = (
    ref: RefObject<HTMLElement | null>,
    onDismiss: (by: 'press' | 'escape') => void,
    enabled = true,
    options?: UseReaderDismissalOptions,
): void => {
    const latestDismiss = useRef(onDismiss);
    latestDismiss.current = onDismiss;
    const latestOptions = useRef(options);
    latestOptions.current = options;

    useEffect(() => {
        if (!enabled) return undefined;
        if (typeof document === 'undefined') return undefined;
        const ownerDocument = ref.current?.ownerDocument ?? document;
        const scanRoot: Element | Document =
            latestOptions.current?.rootRef?.current ?? ownerDocument;

        const guarded = (): Array<HTMLElement | null> => [
            ref.current,
            ...(latestOptions.current?.extraRefs ?? []).map((extra) => extra.current),
        ];
        const scoped = (): Array<HTMLElement | null> => {
            const root = latestOptions.current?.rootRef?.current ?? null;
            return root ? [ref.current, root] : [ref.current];
        };

        const eventDocOf = (event: Event): Document =>
            (isDomNode(event.target) ? event.target.ownerDocument : null) ?? ownerDocument;

        const isPointerInside = (event: Event, elements: Array<HTMLElement | null>): boolean => {
            // Pointer dismissal is path-only on purpose: focus resting inside
            // the layer (for example on the footnote close button) must not
            // veto an outside click on the PDF canvas or EPUB iframe.
            const path = getEventPath(event);
            if (pathHits(path, elements)) return true;
            return frameChainHits(event, eventDocOf(event), elements, ownerDocument);
        };

        const isInside = (event: Event, elements: Array<HTMLElement | null>): boolean => {
            if (isPointerInside(event, elements)) return true;
            const doc = eventDocOf(event);
            const active = activeElementOf(doc);
            return active ? pathHits([active], elements) : false;
        };

        const onPointerDown = (event: Event) => {
            // Preserve propagation and defaults: observe only.
            if (isPointerInside(event, guarded())) return;
            latestDismiss.current('press');
        };

        const onKeyDown = (event: KeyboardEvent) => {
            if (!isEscapeDismissable(event)) return;
            if (!isInside(event, scoped())) return;
            event.preventDefault();
            event.stopPropagation();
            latestDismiss.current('escape');
            const restore = latestOptions.current?.restoreFocusTo;
            if (restore !== undefined && restore !== null) {
                focusIfConnected(
                    'current' in (restore as RefObject<HTMLElement | null>)
                        ? (restore as RefObject<HTMLElement | null>).current
                        : (restore as HTMLElement | null),
                );
            }
        };

        const tracked = trackDocuments(ownerDocument, scanRoot, onPointerDown, onKeyDown);
        return () => tracked.detach();
    }, [enabled, ref]);
};

/**
 * Dismiss every open native `<details>` under a reader shell root on outside
 * pointerdown and on Escape. Parent components keep their existing sibling
 * behaviour (opening one menu closes the others via `onToggle`); this hook
 * only closes menus, never opens them, and never tracks per-menu state.
 * Parent wiring: `useReaderDetailsDismissal(shellRef, enabled)` with
 * `enabled` true while the shell's menus are interactive.
 *
 * Path-aware like {@link useReaderDismissal}: Shadow DOM retargeting resolves
 * through `composedPath()`, same-origin EPUB iframe activity resolves through
 * the frame-element chain, and capture-phase handling makes dismissal the
 * single path (handled Escape stops propagation). No listeners or observer
 * exist while `enabled` is false.
 */
export const useReaderDetailsDismissal = (
    rootRef: RefObject<HTMLElement | null>,
    enabled = true,
): void => {
    useEffect(() => {
        if (!enabled) return undefined;
        if (typeof document === 'undefined') return undefined;
        const ownerDocument = rootRef.current?.ownerDocument ?? document;
        const scanRoot: Element | Document = rootRef.current ?? ownerDocument;

        const openDetails = (): HTMLDetailsElement[] => {
            const root = rootRef.current;
            if (!root) return [];
            try {
                // Disclosures (the contents' subsections) are not menus: they stay as the reader left them.
                return Array.from(
                    root.querySelectorAll('details[open]:not([data-reader-disclosure])'),
                );
            } catch {
                return [];
            }
        };

        const isInsideRoot = (event: Event): boolean => {
            const root = rootRef.current;
            if (!root) return false;
            const path = getEventPath(event);
            if (pathHits(path, [root])) return true;
            const doc =
                (isDomNode(event.target) ? event.target.ownerDocument : null) ?? ownerDocument;
            const active = activeElementOf(doc);
            if (active && pathHits([active], [root])) return true;
            return frameChainHits(event, doc, [root], ownerDocument);
        };

        const closeAll = (open: HTMLDetailsElement[]): void => {
            open.forEach((details) => {
                try {
                    details.open = false;
                } catch {
                    // Closing one menu must not block the rest.
                }
            });
        };

        const onPointerDown = (event: Event) => {
            const open = openDetails();
            if (!open.length) return;
            // Preserve propagation and defaults: observe only.
            const path = getEventPath(event);
            if (pathHits(path, open)) return;
            const doc =
                (isDomNode(event.target) ? event.target.ownerDocument : null) ?? ownerDocument;
            if (frameChainHits(event, doc, open, ownerDocument)) return;
            closeAll(open);
        };

        const onKeyDown = (event: KeyboardEvent) => {
            if (!isEscapeDismissable(event)) return;
            const open = openDetails();
            if (!open.length) return;
            if (!isInsideRoot(event)) return;
            event.preventDefault();
            event.stopPropagation();
            const doc =
                (isDomNode(event.target) ? event.target.ownerDocument : null) ?? ownerDocument;
            const active = activeElementOf(doc);
            // Realm-safe closest: instanceof fails for iframe-document nodes.
            const asClosest = active as unknown as {
                closest?: (selectors: string) => Element | null;
            } | null;
            let restore: HTMLElement | null = null;
            try {
                const holder =
                    asClosest && typeof asClosest.closest === 'function'
                        ? asClosest.closest('details')
                        : null;
                if (holder && open.includes(holder as HTMLDetailsElement)) {
                    restore = holder.querySelector('summary');
                }
            } catch {
                // Focus restoration is best-effort.
            }
            closeAll(open);
            focusIfConnected(restore);
        };

        const tracked = trackDocuments(ownerDocument, scanRoot, onPointerDown, onKeyDown);
        return () => tracked.detach();
    }, [enabled, rootRef]);
};
