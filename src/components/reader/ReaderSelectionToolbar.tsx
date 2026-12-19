import { useEffect, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import { clampNumber } from './readerSizing';
import { READER_COMPACT_QUERY } from './readerDisplaySteps';
import type { ReaderTextSelectionState } from './readerSelection';
import { useReaderDismissal } from './useReaderDismissal';
import { ReaderNoteDismissContext, useReaderNoteDismissGuard } from './ReaderNoteDismiss';
import { ReaderNoteComposer } from './ReaderNote';
import Icon from '../Icon';

export default function ReaderSelectionToolbar({
    selection,
    shellRef,
    isVisible,
    isSaving,
    isAnnotating,
    annotationNote,
    canSave,
    copied,
    onCopy,
    onShare,
    onHighlight,
    onAnnotate,
    onAnnotationNoteChange,
    onSaveAnnotation,
    onCancelAnnotation,
    onClose,
}: {
    selection: ReaderTextSelectionState | null;
    shellRef: { current: HTMLDivElement | null };
    isVisible: boolean;
    isSaving: boolean;
    isAnnotating: boolean;
    annotationNote: string;
    canSave: boolean;
    copied: boolean;
    onCopy: () => void;
    onShare: () => void;
    onHighlight: () => void;
    onAnnotate: () => void;
    onAnnotationNoteChange: (value: string) => void;
    onSaveAnnotation: () => void;
    onCancelAnnotation: () => void;
    onClose: () => void;
}) {
    const toolbarRef = useRef<HTMLDivElement | null>(null);
    const [isDockedSelection, setIsDockedSelection] = useState(
        () => window.matchMedia(`${READER_COMPACT_QUERY}, (pointer: coarse)`).matches,
    );
    useEffect(() => {
        const media = window.matchMedia(`${READER_COMPACT_QUERY}, (pointer: coarse)`);
        const update = () => setIsDockedSelection(media.matches);
        media.addEventListener('change', update);
        return () => media.removeEventListener('change', update);
    }, []);
    const { register: registerDismiss, dismiss: dismissWithGuard } = useReaderNoteDismissGuard();
    const dismiss = (close = onClose) => {
        if (isSaving) return;
        dismissWithGuard(close);
    };
    useReaderDismissal(
        toolbarRef,
        () => {
            dismiss();
        },
        Boolean(selection && isVisible && !isSaving),
        { rootRef: shellRef },
    );
    useEffect(() => {
        const toolbar = toolbarRef.current;
        if (!toolbar || !isVisible || !isAnnotating || !isDockedSelection) return;
        const siblings = Array.from(toolbar.parentElement?.children || []).filter(
            (element): element is HTMLElement =>
                element instanceof HTMLElement &&
                element !== toolbar &&
                !element.hasAttribute('data-reader-keep-active'),
        );
        const states = siblings.map((element) => ({ element, inert: element.inert }));
        states.forEach(({ element }) => (element.inert = true));
        return () => states.forEach(({ element, inert }) => (element.inert = inert));
    }, [isVisible, isAnnotating, isDockedSelection]);
    useLayoutEffect(() => {
        const toolbar = toolbarRef.current;
        const shell = shellRef.current;
        if (!toolbar || !shell || !selection || !isVisible) return;
        const position = () => {
            const shellRect = shell.getBoundingClientRect();
            const viewport = window.visualViewport;
            if (isDockedSelection) {
                const left = Math.max(shellRect.left, viewport?.offsetLeft || 0);
                const right = Math.min(
                    shellRect.right,
                    (viewport?.offsetLeft || 0) + (viewport?.width || window.innerWidth),
                );
                const top = Math.max(shellRect.top, viewport?.offsetTop || 0);
                const bottom = Math.min(
                    shellRect.bottom,
                    (viewport?.offsetTop || 0) + (viewport?.height || window.innerHeight),
                );
                toolbar.style.width = `${Math.max(1, right - left)}px`;
                toolbar.style.height = isAnnotating ? `${Math.max(1, bottom - top)}px` : '';
                toolbar.style.maxWidth = toolbar.style.width;
                toolbar.style.maxHeight = `${Math.max(1, bottom - top)}px`;
                toolbar.style.left = `${left - shellRect.left}px`;
                // Browser selection chrome may occupy the bottom of Android's viewport.
                // Keep our actions under the reader header; notes retain the full viewport.
                const headerBottom =
                    shell.querySelector('header')?.getBoundingClientRect().bottom || top;
                toolbar.style.top = `${(isAnnotating ? top : Math.min(Math.max(top, headerBottom), Math.max(top, bottom - toolbar.getBoundingClientRect().height))) - shellRect.top}px`;
                return;
            }
            toolbar.style.width = '';
            toolbar.style.height = '';
            const left = Math.max(shellRect.left, viewport?.offsetLeft || 0) + 8;
            const right =
                Math.min(
                    shellRect.right,
                    (viewport?.offsetLeft || 0) + (viewport?.width || window.innerWidth),
                ) - 8;
            const headerBottom =
                shell.querySelector('header')?.getBoundingClientRect().bottom || shellRect.top;
            const top = Math.max(headerBottom, shellRect.top, viewport?.offsetTop || 0) + 8;
            const safeBottom =
                parseFloat(getComputedStyle(toolbar).getPropertyValue('--reader-safe-bottom')) || 0;
            const bottom =
                Math.min(
                    shellRect.bottom,
                    (viewport?.offsetTop || 0) + (viewport?.height || window.innerHeight),
                ) -
                8 -
                safeBottom;
            toolbar.style.maxWidth = `${Math.max(1, right - left)}px`;
            toolbar.style.maxHeight = `${Math.max(1, bottom - top)}px`;
            const rect = toolbar.getBoundingClientRect();
            const bounds = selection.bounds;
            const centred = bounds
                ? bounds.left + bounds.width / 2 - rect.width / 2
                : (left + right - rect.width) / 2;
            let y = bounds ? bounds.top - rect.height - 12 : top;
            if (y < top && bounds) y = bounds.bottom + 12;
            toolbar.style.left = `${clampNumber(centred, left, Math.max(left, right - rect.width)) - shellRect.left}px`;
            toolbar.style.top = `${clampNumber(y, top, Math.max(top, bottom - rect.height)) - shellRect.top}px`;
        };
        position();
        const observer =
            typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(position);
        observer?.observe(toolbar);
        observer?.observe(shell);
        const header = shell.querySelector('header');
        if (header) observer?.observe(header);
        window.addEventListener('resize', position);
        window.visualViewport?.addEventListener('resize', position);
        window.visualViewport?.addEventListener('scroll', position);
        return () => {
            observer?.disconnect();
            window.removeEventListener('resize', position);
            window.visualViewport?.removeEventListener('resize', position);
            window.visualViewport?.removeEventListener('scroll', position);
        };
    }, [selection, isVisible, isAnnotating, isDockedSelection, shellRef]);
    if (!selection || !isVisible) return null;

    return (
        <ReaderNoteDismissContext.Provider value={registerDismiss}>
            <div
                ref={toolbarRef}
                data-selection-layout={isDockedSelection ? 'docked' : 'floating'}
                className={`reader-selection-popover absolute z-50 overflow-y-auto ${isAnnotating ? 'reader-selection-editor w-[25rem] rounded-xl shadow-xl' : 'rounded-2xl shadow-xl'}`}
                role={isAnnotating ? 'dialog' : undefined}
                aria-modal={isAnnotating && isDockedSelection ? true : undefined}
                aria-label={
                    isAnnotating ? __('Note for selected passage', 'free-library') : undefined
                }
                onMouseDown={(event) => {
                    if (!isAnnotating) event.preventDefault();
                }}
                onMouseUp={(event) => event.stopPropagation()}
                onPointerUp={(event) => event.stopPropagation()}
                onClick={(event) => event.stopPropagation()}
                onKeyDown={(event) => {
                    event.stopPropagation();
                    if (event.key !== 'Tab' || !isAnnotating || !isDockedSelection) return;
                    const controls = Array.from(
                        event.currentTarget.querySelectorAll<HTMLElement>(
                            'button:not(:disabled), textarea',
                        ),
                    );
                    const first = controls[0];
                    const last = controls[controls.length - 1];
                    if (
                        (event.shiftKey && event.target === first) ||
                        (!event.shiftKey && event.target === last)
                    ) {
                        event.preventDefault();
                        (event.shiftKey ? last : first)?.focus();
                    }
                }}
            >
                {isAnnotating ? (
                    <div className="reader-selection-editor-content overflow-hidden rounded-lg border fl-border-border fl-bg-surface shadow-xl">
                        <h2 className="reader-selection-editor-title hidden border-b fl-border-border px-4 py-3 text-base font-semibold fl-text-text">
                            {__('Note for selected passage', 'free-library')}
                        </h2>
                        <p className="line-clamp-2 border-b fl-border-border fl-bg-sunken px-3 py-1.5 text-xs leading-4 fl-text-muted">
                            {selection.selected_text}
                        </p>
                        <ReaderNoteComposer
                            value={annotationNote}
                            onChange={onAnnotationNoteChange}
                            onSubmit={onSaveAnnotation}
                            onCancel={onCancelAnnotation}
                            isSaving={isSaving}
                            focusOnMount
                            compact
                            placeholder={__('Add context to this highlight…', 'free-library')}
                            ariaLabel={__('Annotation for selected text', 'free-library')}
                            submitLabel={__('Save annotated highlight', 'free-library')}
                            className="rounded-none border-0 shadow-none"
                        />
                    </div>
                ) : (
                    <div
                        className="reader-selection-actions flex items-center gap-0.5 rounded-2xl border fl-border-border fl-bg-surface p-1 sm:gap-1 sm:px-1.5"
                        role="toolbar"
                        aria-label={__('Selected text actions', 'free-library')}
                    >
                        <button
                            type="button"
                            onClick={onCopy}
                            className="inline-flex h-8 min-w-8 items-center justify-center gap-1.5 rounded-full px-2 text-sm font-medium leading-none fl-text-text hover:fl-bg-sunken sm:h-9 sm:px-3"
                        >
                            <Icon name={copied ? 'yes-alt' : 'clipboard'} className="h-4 w-4" />
                            <span className="reader-selection-label">
                                {copied ? __('Copied', 'free-library') : __('Copy', 'free-library')}
                            </span>
                        </button>
                        <button
                            type="button"
                            onClick={onShare}
                            aria-label={__('Share selected passage', 'free-library')}
                            title={__('Share selected passage', 'free-library')}
                            className="inline-flex h-8 min-w-8 items-center justify-center gap-1.5 rounded-full px-2 text-sm font-medium leading-none fl-text-link hover:fl-bg-selection sm:h-9 sm:px-3"
                        >
                            <Icon name="share" className="h-4 w-4" />
                            <span className="reader-selection-label">
                                {__('Share', 'free-library')}
                            </span>
                        </button>
                        <button
                            type="button"
                            onClick={onHighlight}
                            disabled={!canSave || isSaving}
                            className="inline-flex h-8 min-w-8 items-center justify-center gap-1.5 rounded-full px-2 text-sm font-medium leading-none fl-text-warning hover:fl-bg-warning-surface disabled:cursor-not-allowed disabled:opacity-50 sm:h-9 sm:px-3"
                        >
                            <Icon name="editor-textcolor" className="h-4 w-4" />
                            <span className="reader-selection-label">
                                {isSaving
                                    ? __('Saving...', 'free-library')
                                    : _x(
                                          'Highlight',
                                          'reader action: mark the selected passage',
                                          'free-library',
                                      )}
                            </span>
                        </button>
                        <button
                            type="button"
                            onClick={onAnnotate}
                            disabled={!canSave || isSaving}
                            className="inline-flex h-8 min-w-8 items-center justify-center gap-1.5 rounded-full px-2 text-sm font-medium leading-none fl-text-link hover:fl-bg-selection disabled:cursor-not-allowed disabled:opacity-50 sm:h-9 sm:px-3"
                            title={__('Annotate this selection', 'free-library')}
                        >
                            <Icon name="edit-page" className="h-4 w-4" />
                            <span className="reader-selection-label">
                                {__('Note', 'free-library')}
                            </span>
                        </button>
                        <button
                            type="button"
                            onClick={() => {
                                dismiss();
                            }}
                            className="inline-flex h-8 w-8 items-center justify-center rounded-full fl-text-muted hover:fl-bg-sunken hover:fl-text-text sm:h-9 sm:w-9"
                            title={__('Clear selection', 'free-library')}
                            aria-label={__('Clear selection', 'free-library')}
                        >
                            <Icon name="no-alt" className="h-4 w-4" />
                        </button>
                    </div>
                )}
            </div>
        </ReaderNoteDismissContext.Provider>
    );
}
