import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { useDisplayPolicy } from '../../display/useLibraryDisplay';
import { readReaderHideControls, saveReaderHideControls } from './readerPreferences';
import { resolveReaderControlsMode } from './readerControlsMode';
import { READER_COMPACT_QUERY } from './readerDisplaySteps';
import { useReaderOpenControls } from './useReaderOpenControls';
import {
    READER_BODY_CLASS,
    READER_HOST_CLASS,
    READER_HOST_ID,
    READER_SHELL_STYLE_ID,
} from './readerShell';
import type { ReaderLoadOwner } from './useReaderPayload';

const READER_CONTROLS_HIDE_DELAY_MS = 4200;

const ensureReaderShellStyles = () => {
    if (typeof document === 'undefined' || document.getElementById(READER_SHELL_STYLE_ID)) {
        return;
    }

    const style = document.createElement('style');
    style.id = READER_SHELL_STYLE_ID;
    style.textContent = `body.${READER_BODY_CLASS}{overflow:hidden !important;} body.${READER_BODY_CLASS} #iarf-universal-action-launcher,body.${READER_BODY_CLASS} #glt-translate-trigger,body.${READER_BODY_CLASS} .tool-container.iarf-translate-toolbar,body.${READER_BODY_CLASS} .iarf-network .fixed:has(.quick-message-widget-header){display:none !important;} body.${READER_BODY_CLASS} .header,body.${READER_BODY_CLASS} .header-placeholder-spacer{display:none !important;} body.${READER_BODY_CLASS} .site-content,body.${READER_BODY_CLASS} .entry-content,body.${READER_BODY_CLASS} .iarf-content,body.${READER_BODY_CLASS} .content-area{margin-top:0 !important;max-width:none !important;} body.${READER_BODY_CLASS} .site-content{padding:0 !important;} body.${READER_BODY_CLASS} .entry-content > *{margin-left:0 !important;margin-right:0 !important;max-width:none !important;} #free-library-app-root.${READER_HOST_CLASS}{background:#fff !important;box-sizing:border-box;margin:0 !important;max-width:none !important;overflow:hidden !important;} #free-library-app-root.${READER_HOST_CLASS}:fullscreen{bottom:0 !important;height:100dvh !important;left:0 !important;position:fixed !important;right:0 !important;top:0 !important;width:100vw !important;} body.${READER_BODY_CLASS} #free-library-app-root.${READER_HOST_CLASS}{bottom:0 !important;height:calc(100dvh - var(--wp-admin--admin-bar--height,0px)) !important;left:0 !important;position:fixed !important;right:0 !important;top:var(--wp-admin--admin-bar--height,0px) !important;width:100vw !important;z-index:9000 !important;} @media (min-width:1024px){ body.has-app-sidebar.${READER_BODY_CLASS} #free-library-app-root.${READER_HOST_CLASS}{left:var(--sidebar-width,84px) !important;width:calc(100vw - var(--sidebar-width,84px)) !important;}} `;
    style.textContent += `body.${READER_BODY_CLASS} #free-library-app-root.${READER_HOST_CLASS}:fullscreen,body.${READER_BODY_CLASS}.free-library-reader-expanded #free-library-app-root.${READER_HOST_CLASS}{left:0 !important;top:0 !important;width:100vw !important;height:100dvh !important;z-index:100100 !important;} body.free-library-reader-expanded #wpadminbar{display:none !important;}`;
    document.head.appendChild(style);
};

interface ReaderShellControlsOptions {
    payloadOwner: ReaderLoadOwner | null;
    /** Whether a page has been located and the book is on screen. */
    bookShown: boolean;
    /** Whether payload data is present and not still loading. */
    readingReady: boolean;
}

/** The reading shell's viewport, fullscreen and auto-hiding controls. */
export function useReaderShellControls({
    payloadOwner,
    bookShown,
    readingReady,
}: ReaderShellControlsOptions) {
    const displayPolicy = useDisplayPolicy();
    const [isFullscreen, setIsFullscreen] = useState(false);
    const [isViewportExpanded, setIsViewportExpanded] = useState(false);
    const [isCompactViewport, setIsCompactViewport] = useState(
        () => typeof window !== 'undefined' && window.matchMedia(READER_COMPACT_QUERY).matches,
    );
    const [isMobileImmersive, setIsMobileImmersive] = useState(readReaderHideControls);
    const [readerControlsVisible, setReaderControlsVisible] = useState(true);
    const [showCentreHint, setShowCentreHint] = useState(false);
    const centreHintSeenRef = useRef(false);
    const readerShellRef = useRef<HTMLDivElement | null>(null);
    const controlsHideTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    const isReaderFullscreen = isFullscreen || isViewportExpanded;
    const readerOverlay = isReaderFullscreen || (isCompactViewport && isMobileImmersive);
    const readerControlsMode = resolveReaderControlsMode(
        readerOverlay,
        displayPolicy.autoHideReaderControls,
    );
    const isOverlayControls = readerControlsMode === 'overlay';
    const isManualControls = readerControlsMode === 'manual';

    useEffect(() => {
        ensureReaderShellStyles();
        const readerHost = document.getElementById(READER_HOST_ID);
        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        document.body.classList.add(READER_BODY_CLASS);
        readerHost?.classList.add(READER_HOST_CLASS);

        return () => {
            document.body.style.overflow = previousOverflow;
            document.body.classList.remove(READER_BODY_CLASS);
            readerHost?.classList.remove(READER_HOST_CLASS);
        };
    }, []);

    useEffect(() => {
        if (typeof window === 'undefined') return;
        const mediaQuery = window.matchMedia(READER_COMPACT_QUERY);
        const updateCompactViewport = () => setIsCompactViewport(mediaQuery.matches);
        updateCompactViewport();
        mediaQuery.addEventListener?.('change', updateCompactViewport);
        return () => mediaQuery.removeEventListener?.('change', updateCompactViewport);
    }, []);

    const hasActiveReaderControls = useCallback(() => {
        const shell = readerShellRef.current;
        const root = shell?.getRootNode() as Document | ShadowRoot | undefined;
        const focused = root?.activeElement;
        return Boolean(
            shell?.querySelector(
                '[role="toolbar"] details[open], header details[open], [role="search"], [data-reader-workspace-drawer], [data-reader-overlay-panel], .reader-selection-popover, [data-reader-marker-strip]:focus-within',
            ) ||
            (focused?.matches('input[type="color"]') && shell?.contains(focused)),
        );
    }, []);

    const revealReaderControls = useCallback(
        (hideAfterMs: number) => {
            setReaderControlsVisible(true);

            if (controlsHideTimerRef.current) {
                clearTimeout(controlsHideTimerRef.current);
            }

            if (isOverlayControls) {
                const hideWhenIdle = () => {
                    // A native color dialog can remain open without DOM events.
                    // Do not remove its control (or an open mobile settings menu).
                    if (hasActiveReaderControls()) {
                        controlsHideTimerRef.current = setTimeout(
                            hideWhenIdle,
                            READER_CONTROLS_HIDE_DELAY_MS,
                        );
                        return;
                    }
                    setReaderControlsVisible(false);
                };
                controlsHideTimerRef.current = setTimeout(hideWhenIdle, hideAfterMs);
            }
        },
        [isOverlayControls, hasActiveReaderControls],
    );
    const showReaderControls = useCallback(
        () => revealReaderControls(READER_CONTROLS_HIDE_DELAY_MS),
        [revealReaderControls],
    );
    // A book that has just opened shows its controls first, every time, so a
    // reader on a phone sees where they are before they hide.
    useReaderOpenControls(payloadOwner, bookShown, revealReaderControls);

    useEffect(() => {
        if (displayPolicy.autoHideReaderControls) return;
        if (controlsHideTimerRef.current) clearTimeout(controlsHideTimerRef.current);
        setReaderControlsVisible(true);
        setShowCentreHint(false);
    }, [displayPolicy.autoHideReaderControls]);

    const getFullscreenTarget = useCallback(() => {
        const shell = readerShellRef.current;
        if (!shell) return null;
        const rootNode = shell.getRootNode();
        if (
            typeof ShadowRoot !== 'undefined' &&
            rootNode instanceof ShadowRoot &&
            rootNode.host instanceof HTMLElement
        ) {
            return rootNode.host;
        }
        return shell;
    }, []);

    useEffect(() => {
        if (typeof document === 'undefined') return;

        const handleFullscreenChange = () => {
            const fullscreenTarget = getFullscreenTarget();
            const nextIsFullscreen = Boolean(
                fullscreenTarget && document.fullscreenElement === fullscreenTarget,
            );
            setIsFullscreen(nextIsFullscreen);
            setReaderControlsVisible(true);
        };

        document.addEventListener('fullscreenchange', handleFullscreenChange);
        return () => {
            document.removeEventListener('fullscreenchange', handleFullscreenChange);
            if (controlsHideTimerRef.current) {
                clearTimeout(controlsHideTimerRef.current);
            }
        };
    }, [getFullscreenTarget]);

    useEffect(() => {
        if (readerOverlay) {
            showReaderControls();
        } else {
            setReaderControlsVisible(true);
            if (controlsHideTimerRef.current) {
                clearTimeout(controlsHideTimerRef.current);
            }
        }
    }, [readerOverlay, showReaderControls]);

    useEffect(() => {
        document.body.classList.toggle('free-library-reader-expanded', isViewportExpanded);
        const onEscape = (event: KeyboardEvent) => {
            if (event.key !== 'Escape' || event.defaultPrevented) return;
            event.preventDefault();
            setIsViewportExpanded(false);
        };
        if (isViewportExpanded) document.addEventListener('keydown', onEscape);
        return () => {
            document.body.classList.remove('free-library-reader-expanded');
            document.removeEventListener('keydown', onEscape);
        };
    }, [isViewportExpanded]);

    const handleToggleFullscreen = useCallback(() => {
        if (document.fullscreenElement) {
            document.exitFullscreen?.().catch(() => undefined);
            return;
        }
        if (isViewportExpanded) {
            setIsViewportExpanded(false);
            return;
        }
        const target = getFullscreenTarget();
        if (target?.requestFullscreen && document.fullscreenEnabled) {
            target.requestFullscreen().catch(() => setIsViewportExpanded(true));
        } else {
            // Installed PWAs and browsers without element fullscreen still get
            // the whole app viewport, including the space occupied by host chrome.
            setIsViewportExpanded(true);
        }
        setReaderControlsVisible(true);
    }, [getFullscreenTarget, isViewportExpanded]);

    const toggleReaderControls = useCallback(() => {
        if (!readerOverlay || hasActiveReaderControls()) return;
        setShowCentreHint(false);
        if (readerControlsVisible) {
            if (controlsHideTimerRef.current) clearTimeout(controlsHideTimerRef.current);
            setReaderControlsVisible(false);
        } else {
            showReaderControls();
        }
    }, [readerOverlay, readerControlsVisible, hasActiveReaderControls, showReaderControls]);

    useEffect(() => {
        // Shown with the opening controls, once the page is there to tap.
        if (!readerOverlay || !readingReady || !bookShown || centreHintSeenRef.current) return;
        centreHintSeenRef.current = true;
        try {
            if (window.localStorage.getItem('free-library-reader-centre-hint-v1')) return;
            window.localStorage.setItem('free-library-reader-centre-hint-v1', 'seen');
        } catch {
            // The hint and navigation also work when browser storage is unavailable.
        }
        setShowCentreHint(true);
    }, [readerOverlay, readingReady, bookShown]);

    useEffect(() => {
        if (!showCentreHint) return;
        const timer = setTimeout(() => setShowCentreHint(false), READER_CONTROLS_HIDE_DELAY_MS);
        return () => clearTimeout(timer);
    }, [showCentreHint]);

    const setHideControls = useCallback((hide: boolean) => {
        setIsMobileImmersive(hide);
        saveReaderHideControls(hide);
        setReaderControlsVisible(true);
    }, []);

    return {
        readerShellRef,
        isCompactViewport,
        isMobileImmersive,
        readerControlsVisible,
        showCentreHint,
        setShowCentreHint,
        isReaderFullscreen,
        readerOverlay,
        isOverlayControls,
        isManualControls,
        showReaderControls,
        toggleReaderControls,
        handleToggleFullscreen,
        setHideControls,
    };
}
