import { useLayoutEffect, useRef, useState } from '@wordpress/element';
import { createPortal } from 'react-dom';
import type { RefObject, ReactNode } from 'react';
import { useAppearanceOwner } from '../contexts/AppearanceContext';
import { bindLibraryAppearanceBoundary } from '../utils/libraryAppearanceBoundary';
import { rootOf } from '../utils/shadowDom';

interface ActionPopoverProps {
    id: string;
    label: string;
    anchor: RefObject<HTMLButtonElement>;
    onClose: () => void;
    children: ReactNode;
    width?: number;
    align?: 'start' | 'end';
}

/** Keep compact actions outside card/carousel clipping, within the app's styles. */
export default function ActionPopover({
    id,
    label,
    anchor,
    onClose,
    children,
    width = 208,
    align = 'end',
}: ActionPopoverProps) {
    const panel = useRef<HTMLDivElement>(null);
    const [position, setPosition] = useState({ left: 0, top: 0, ready: false });
    const root = anchor.current ? rootOf(anchor.current) : null;
    const target =
        anchor.current?.closest('[role="dialog"][aria-modal="true"]') ||
        (root instanceof ShadowRoot
            ? root.querySelector('.free-library-app-scope')
            : document.body);
    const { owner, localeContext } = useAppearanceOwner();

    useLayoutEffect(() => {
        const menu = panel.current;
        if (!menu || !position.ready) return undefined;
        return bindLibraryAppearanceBoundary(menu, owner, localeContext);
    }, [owner, localeContext, position.ready]);

    useLayoutEffect(() => {
        const button = anchor.current;
        const menu = panel.current;
        if (!button || !menu) return undefined;
        let anchorPosition = button.getBoundingClientRect();
        const updatePosition = () => {
            const rect = button.getBoundingClientRect();
            anchorPosition = rect;
            const height = menu.getBoundingClientRect().height;
            setPosition({
                left: Math.max(
                    8,
                    Math.min(
                        align === 'start' ? rect.left : rect.right - menu.offsetWidth,
                        window.innerWidth - menu.offsetWidth - 8,
                    ),
                ),
                top: Math.max(8, Math.min(rect.bottom + 6, window.innerHeight - height - 8)),
                ready: true,
            });
        };
        updatePosition();
        const resizeObserver = new ResizeObserver(updatePosition);
        resizeObserver.observe(menu);
        const outside = (event: Event) => {
            const path = event.composedPath();
            if (!path.includes(menu) && !path.includes(button)) onClose();
        };
        const keydown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                onClose();
                button.focus();
            }
        };
        const scroll = (event: Event) => {
            if (event.composedPath().includes(menu)) return;
            // Focusing/clicking an off-screen trigger can queue a scroll event before
            // this panel mounts. Its initial position already includes that scroll.
            const rect = button.getBoundingClientRect();
            if (rect.top !== anchorPosition.top || rect.left !== anchorPosition.left) onClose();
        };
        document.addEventListener('mousedown', outside);
        document.addEventListener('focusin', outside);
        document.addEventListener('keydown', keydown, true);
        document.addEventListener('scroll', scroll, true);
        window.addEventListener('resize', onClose);
        return () => {
            resizeObserver.disconnect();
            document.removeEventListener('mousedown', outside);
            document.removeEventListener('focusin', outside);
            document.removeEventListener('keydown', keydown, true);
            document.removeEventListener('scroll', scroll, true);
            window.removeEventListener('resize', onClose);
        };
    }, [anchor, onClose, align, width]);

    useLayoutEffect(() => {
        const menu = panel.current;
        // A panel of text alone has the focus itself, or the next Tab would close it unread.
        if (position.ready && menu)
            (menu.querySelector<HTMLElement>('a[href], button:not(:disabled)') ?? menu).focus({
                preventScroll: true,
            });
    }, [position.ready]);

    return target
        ? createPortal(
              <div className="free-library-app-scope">
                  <div
                      id={id}
                      ref={panel}
                      role="dialog"
                      aria-label={label}
                      tabIndex={-1}
                      className="fl-action-popover outline-none fl-bg-surface border fl-border-border rounded-lg shadow-xl py-1.5 text-sm font-medium fl-text-text"
                      style={{
                          position: 'fixed',
                          zIndex: 10000,
                          width,
                          maxWidth: 'calc(100vw - 16px)',
                          maxHeight: 'calc(100dvh - 16px)',
                          overflowY: 'auto',
                          left: position.left,
                          top: position.top,
                          visibility: position.ready ? 'visible' : 'hidden',
                      }}
                  >
                      {children}
                  </div>
              </div>,
              target,
          )
        : null;
}
