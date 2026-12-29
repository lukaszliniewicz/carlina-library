import ReaderContents from './ReaderContents';
import { useEffect, useId, useLayoutEffect, useRef } from '@wordpress/element';
import { inertOutside, trapFocusWithin } from '../../utils/focusTrap';
import type { MouseEvent as ReactMouseEvent, ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import type { ReaderContentEntry } from './readerNavigationTypes';
import { READER_SIDEBAR_MIN_WIDTH, READER_SIDEBAR_MAX_WIDTH } from './readerSidebarSizing';
import { readerContentEntryFor } from './readerPlace';
import { ReaderNoteDismissContext, useReaderNoteDismissGuard } from './ReaderNoteDismiss';
import { ReaderNotesPanel, type ReaderNotesPanelProps } from './ReaderNotesPanel';
import { readerActionKey } from './readerKeyboard';
import { machineNote, readMadeByMachine } from '../../editions/edition';

export type ReaderSidebarTab = 'contents' | 'annotations';

export interface ReaderSidebarProps extends ReaderNotesPanelProps {
    activeTab: ReaderSidebarTab;
    sidebarWidth: number;
    onTabChange: (tab: ReaderSidebarTab) => void;
    onContentSelect: (entry: ReaderContentEntry) => void;
    onContentShare: (entry: ReaderContentEntry) => void;
    onResizeStart: (event: ReactMouseEvent<HTMLDivElement>) => void;
    onResizeChange: (width: number) => void;
}

const TABS: readonly ReaderSidebarTab[] = ['contents', 'annotations'];

/** Contents and My notes as two tabs; the header's toggle (S) opens and closes the panel. */
const SidebarPanels = ({
    compact,
    trailing,
    ...props
}: ReaderSidebarProps & { compact: boolean; trailing?: ReactNode }) => {
    const baseId = useId();
    const tabRefs = useRef(new Map<ReaderSidebarTab, HTMLButtonElement>());
    const {
        activeTab,
        contents,
        onTabChange,
        onContentSelect,
        onContentShare,
        currentLocation,
        payload,
    } = props;
    const machine = readMadeByMachine(payload.version.edition);
    const noteCount = props.bookmarks.length + props.selectionAnnotations.length;
    const currentEntry = currentLocation
        ? readerContentEntryFor(
              payload.format,
              currentLocation.locator,
              contents,
              currentLocation.spine,
          )
        : undefined;
    const label = (tab: ReaderSidebarTab) =>
        tab === 'contents' ? __('Contents', 'free-library') : __('My notes', 'free-library');
    const select = (tab: ReaderSidebarTab) => {
        onTabChange(tab);
        tabRefs.current.get(tab)?.focus();
    };

    return (
        <>
            <div className="flex h-12 shrink-0 items-stretch gap-2 border-b fl-border-border pl-2 pr-1.5">
                <div
                    role="tablist"
                    aria-label={__('Contents and notes', 'free-library')}
                    className="flex min-w-0 flex-1 items-stretch gap-1"
                >
                    {TABS.map((tab) => {
                        const selected = activeTab === tab;
                        return (
                            <button
                                key={tab}
                                ref={(element) => {
                                    if (element) tabRefs.current.set(tab, element);
                                    else tabRefs.current.delete(tab);
                                }}
                                type="button"
                                role="tab"
                                id={`${baseId}-${tab}`}
                                aria-selected={selected}
                                aria-controls={`${baseId}-panel`}
                                tabIndex={selected ? 0 : -1}
                                onClick={() => onTabChange(tab)}
                                onKeyDown={(event) => {
                                    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight')
                                        return;
                                    event.preventDefault();
                                    const index = TABS.indexOf(activeTab);
                                    const next =
                                        TABS[
                                            (index + (event.key === 'ArrowRight' ? 1 : -1) + 2) % 2
                                        ];
                                    if (next) select(next);
                                }}
                                className={`relative inline-flex items-center gap-1.5 px-2.5 text-sm font-semibold ${
                                    selected ? 'fl-text-text' : 'fl-text-muted hover:fl-text-text'
                                } ${compact ? 'text-base' : ''}`}
                            >
                                {label(tab)}
                                {tab === 'annotations' && noteCount > 0 && (
                                    <span className="text-xs font-medium tabular-nums fl-text-muted">
                                        {noteCount}
                                    </span>
                                )}
                                <span
                                    aria-hidden="true"
                                    className={`absolute inset-x-1.5 bottom-0 h-0.5 rounded-full ${
                                        selected ? 'fl-bg-action' : 'bg-transparent'
                                    }`}
                                />
                            </button>
                        );
                    })}
                </div>
                {trailing}
            </div>
            <div
                role="tabpanel"
                id={`${baseId}-panel`}
                aria-labelledby={`${baseId}-${activeTab}`}
                className="fl-reader-scroll min-h-0 flex-1 overflow-y-auto"
            >
                {activeTab === 'contents' ? (
                    <div className="p-3">
                        {machine && (
                            <p className="m-0 mb-3 border-b pb-3 text-sm fl-border-border fl-text-muted">
                                {payload.version.readiness_status === 'waiting' && (
                                    <strong className="block fl-text-text">
                                        {__('Readers do not see this file yet', 'free-library')}
                                    </strong>
                                )}
                                {machineNote(machine)}
                            </p>
                        )}
                        {contents.length > 0 ? (
                            <ReaderContents
                                entries={contents}
                                onSelect={onContentSelect}
                                onShare={onContentShare}
                                {...(currentEntry ? { currentId: currentEntry.id } : {})}
                            />
                        ) : (
                            <p className="m-0 text-sm fl-text-muted">
                                {__('No outline is available for this item.', 'free-library')}
                            </p>
                        )}
                    </div>
                ) : (
                    <ReaderNotesPanel {...props} compact={compact} />
                )}
            </div>
        </>
    );
};

export const ReaderWorkspaceSidebar = ({
    isOpen,
    ...props
}: ReaderSidebarProps & { isOpen: boolean }) => {
    if (!isOpen) return null;
    const { sidebarWidth, onResizeStart, onResizeChange } = props;
    return (
        <aside
            className="relative z-20 flex h-full flex-shrink-0 flex-col border-r fl-border-border fl-bg-surface"
            style={{ width: sidebarWidth }}
            aria-label={__('Contents and notes', 'free-library')}
        >
            <SidebarPanels {...props} compact={false} />
            {/* ARIA separators become adjustable controls when focusable and value-bound. */}
            {/* eslint-disable-next-line jsx-a11y/no-noninteractive-element-interactions */}
            <div
                role="separator"
                aria-label={__('Resize reader sidebar', 'free-library')}
                aria-orientation="vertical"
                aria-valuemin={READER_SIDEBAR_MIN_WIDTH}
                aria-valuemax={READER_SIDEBAR_MAX_WIDTH}
                aria-valuenow={sidebarWidth}
                tabIndex={0}
                onMouseDown={onResizeStart}
                onKeyDown={(event) => {
                    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
                    event.preventDefault();
                    onResizeChange(sidebarWidth + (event.key === 'ArrowRight' ? 16 : -16));
                }}
                className="group absolute inset-y-0 right-[-4px] z-30 w-2 cursor-col-resize outline-none"
            >
                <div className="pointer-events-none mx-auto h-full w-px fl-bg-sunken transition-colors group-hover:w-0.5 group-hover:bg-[var(--iarf-appearance-action,#246fbd)] group-focus-within:w-0.5 group-focus-within:bg-[var(--iarf-appearance-action,#246fbd)]" />
            </div>
        </aside>
    );
};

/**
 * The same tabs over the book, with Done to go back to the page: the whole reading area on
 * phones ('sheet'), a panel at the side in full screen on wider screens ('side').
 */
export const MobileReaderSidebar = ({
    isOpen,
    onClose,
    layout = 'sheet',
    ...props
}: ReaderSidebarProps & { isOpen: boolean; onClose: () => void; layout?: 'sheet' | 'side' }) => {
    const drawerRef = useRef<HTMLDivElement | null>(null);
    const { register: registerDismiss, dismiss: dismissWithGuard } = useReaderNoteDismissGuard();
    const requestClose = () => {
        dismissWithGuard(onClose);
    };
    // The drawer is modal on phones: trap Tab inside and inert the rest of the
    // reader while it is open.
    useLayoutEffect(() => {
        if (!isOpen) return undefined;
        const drawer = drawerRef.current;
        if (!drawer) return undefined;
        const detachTrap = trapFocusWithin(drawer);
        const boundary = drawer.closest<HTMLElement>('[data-free-library-reader-shell]');
        const restoreInert = inertOutside(drawer, boundary);
        return () => {
            detachTrap();
            restoreInert();
        };
    }, [isOpen]);
    useEffect(() => {
        const drawer = drawerRef.current;
        if (!isOpen || !drawer) return;
        // A composer that opened with the drawer has already taken focus: leave it there.
        const root = drawer.getRootNode() as Document | ShadowRoot;
        if (root.activeElement && drawer.contains(root.activeElement)) return;
        drawer.focus({ preventScroll: true });
    }, [isOpen]);
    if (!isOpen) return null;
    // React's handler runs after those of the fields inside, so an editor that handles
    // Escape itself (and prevents its default) keeps the drawer open. A modal dialog closing
    // on Escape is the expected keyboard interaction.
    return (
        <ReaderNoteDismissContext.Provider value={registerDismiss}>
            {/* eslint-disable-next-line jsx-a11y/no-noninteractive-element-interactions */}
            <div
                ref={drawerRef}
                data-reader-key={props.activeTab === 'contents' ? 'cs' : 'ms'}
                data-reader-workspace-drawer=""
                data-reader-workspace-layout={layout}
                role="dialog"
                aria-modal="true"
                aria-label={__('Contents and notes', 'free-library')}
                tabIndex={-1}
                onKeyDown={(event) => {
                    if (event.defaultPrevented) return;
                    if (event.key !== 'Escape' && !readerActionKey(event.nativeEvent)) return;
                    event.preventDefault();
                    requestClose();
                }}
                className={`absolute z-50 flex flex-col fl-bg-surface outline-none ${
                    layout === 'side'
                        ? 'inset-y-0 left-0 w-[min(24rem,100%)] border-r fl-border-border shadow-xl'
                        : 'inset-0'
                }`}
            >
                <SidebarPanels
                    {...props}
                    compact={layout === 'sheet'}
                    trailing={
                        <button
                            type="button"
                            onClick={requestClose}
                            className="my-0.5 inline-flex min-h-11 shrink-0 items-center self-center rounded-lg px-3 text-base font-semibold fl-text-link hover:fl-bg-sunken"
                        >
                            {__('Done', 'free-library')}
                        </button>
                    }
                />
            </div>
        </ReaderNoteDismissContext.Provider>
    );
};
