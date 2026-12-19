import { __ } from '@wordpress/i18n';
import { useAppearanceOwner } from '../contexts/AppearanceContext';
import { bindLibraryAppearanceBoundary } from '../utils/libraryAppearanceBoundary';
import { bindDisplayBoundary } from '../display/displayRuntime';
import { useEffect, useRef, useState } from '@wordpress/element';
import { createPortal } from 'react-dom';
import { inertOutside, trapFocusWithin } from '../utils/focusTrap';
import { getDeepActiveElement } from '../utils/shadowDom';

interface ModalProps {
    title: string;
    isOpen: boolean;
    onClose: () => void;
    children: React.ReactNode;
    className?: string;
    trapFocus?: boolean;
    stickyHeader?: boolean;
    appearance?: 'v1';
    /**
     * Where focus goes when the modal closes. Set it when the control that
     * opened the modal is unmounted in the same commit (a menu item), so the
     * modal cannot observe it as the active element.
     */
    returnFocus?: React.RefObject<HTMLElement | null> | HTMLElement | null;
}

const Modal = ({
    title,
    isOpen,
    onClose,
    children,
    className = '',
    trapFocus = true,
    stickyHeader = false,
    appearance = 'v1',
    returnFocus = null,
}: ModalProps) => {
    const { owner, localeContext } = useAppearanceOwner();
    const [modalContainer, setModalContainer] = useState<HTMLElement | null>(null);
    const closeButtonRef = useRef<HTMLButtonElement | null>(null);
    const openerRef = useRef<HTMLElement | null>(null);
    const dialogRef = useRef<HTMLDivElement>(null);
    // Read at open time only: a changing opener must not remount the dialog.
    const returnFocusRef = useRef(returnFocus);
    returnFocusRef.current = returnFocus;

    useEffect(() => {
        const dialog = dialogRef.current;
        if (!modalContainer || !trapFocus || !dialog) return undefined;
        return trapFocusWithin(dialog);
    }, [modalContainer, trapFocus]);

    useEffect(() => {
        if (!isOpen) return undefined;
        const handleKeyDown = (event: KeyboardEvent) => {
            // A nested dialog (a confirm opened from this modal) that handled Escape keeps this modal open.
            if (event.key !== 'Escape' || event.defaultPrevented) return;
            if (
                document.body.classList.contains('free-library-media-frame-open') ||
                event
                    .composedPath()
                    .some(
                        (node) => node instanceof Element && node.classList.contains('media-modal'),
                    )
            )
                return;
            onClose();
        };
        document.addEventListener('keydown', handleKeyDown);
        return () => document.removeEventListener('keydown', handleKeyDown);
    }, [isOpen, onClose]);

    useEffect(() => {
        if (isOpen) {
            // Create a host element on the body to ensure it sits on top of WP themes
            const host = document.createElement('div');
            const requested = returnFocusRef.current;
            openerRef.current =
                (requested && 'current' in requested ? requested.current : requested) ??
                getDeepActiveElement(host.ownerDocument);
            host.style.position = 'fixed';
            host.style.inset = '0';
            host.style.zIndex = '999999';
            host.style.pointerEvents = 'none'; // Clicks pass through the host wrapper
            let restoreInert: () => void = () => undefined;
            const positionHost = () => {
                const fullscreen = document.fullscreenElement;
                const portalParent = fullscreen?.shadowRoot || fullscreen || document.body;
                if (host.parentNode === portalParent) return;
                restoreInert();
                portalParent.appendChild(host);
                restoreInert = trapFocus ? inertOutside(host, null) : () => undefined;
            };
            const unbindAppearance = bindLibraryAppearanceBoundary(
                host,
                appearance === 'v1' ? owner : null,
                localeContext,
            );
            const unbindDisplay = bindDisplayBoundary(host);
            positionHost();
            document.addEventListener('fullscreenchange', positionHost);

            const shadow = host.attachShadow({ mode: 'open' });

            // Clone stylesheets into the modal's isolated shadow DOM
            const appCss = document.getElementById('free-library-react-css') as HTMLLinkElement;
            if (appCss) shadow.appendChild(appCss.cloneNode());

            const root = document.createElement('div');
            root.className =
                appearance === 'v1'
                    ? 'free-library-app-scope fl-appearance'
                    : 'free-library-app-scope';
            root.style.pointerEvents = 'auto'; // Re-enable clicks for actual modal content
            const unbindRootDisplay = bindDisplayBoundary(root);
            shadow.appendChild(root);

            setModalContainer(root);
            const previousOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';

            return () => {
                document.removeEventListener('fullscreenchange', positionHost);
                restoreInert();
                unbindAppearance();
                unbindDisplay();
                unbindRootDisplay();
                host.remove();
                document.body.style.overflow = previousOverflow;
                setModalContainer(null);
                if (openerRef.current?.isConnected) openerRef.current.focus();
            };
        }

        return undefined;
    }, [isOpen, owner, localeContext, appearance, trapFocus]);

    useEffect(() => {
        if (!modalContainer) return undefined;
        const frame = window.requestAnimationFrame(() => closeButtonRef.current?.focus());
        return () => window.cancelAnimationFrame(frame);
    }, [modalContainer]);

    if (!isOpen || !modalContainer) return null;

    const header = (
        <>
            <button
                ref={closeButtonRef}
                type="button"
                aria-label={__('Close modal', 'free-library')}
                className="free-library-modal-close"
                onClick={onClose}
            >
                &times;
            </button>
            <h4>{title}</h4>
        </>
    );

    // Use createPortal to render the modal at the end of the body
    return createPortal(
        <div
            className={`free-library-modal ${className}`}
            style={{ display: 'flex', position: 'absolute', inset: 0 }}
        >
            <button
                type="button"
                data-modal-backdrop=""
                aria-label={__('Close modal', 'free-library')}
                tabIndex={-1}
                className="absolute inset-0 h-full w-full cursor-default border-0 bg-transparent p-0"
                onClick={onClose}
            />
            {/* Wrapper to re-apply the scoped styles that exist inside the main app */}
            <div className="free-library-app-scope relative z-10 w-full flex justify-center pointer-events-none">
                <div
                    ref={dialogRef}
                    className="free-library-modal-content pointer-events-auto"
                    role="dialog"
                    aria-modal={trapFocus ? 'true' : undefined}
                    aria-label={title}
                >
                    {stickyHeader && <div className="free-library-modal-header">{header}</div>}
                    <div className="free-library-modal-scroll">
                        {!stickyHeader && header}
                        {children}
                    </div>
                </div>
            </div>
        </div>,
        modalContainer,
    );
};

export default Modal;
