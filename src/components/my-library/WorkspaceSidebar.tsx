import { useEffect, useState } from '@wordpress/element';
import Modal from '../Modal';
import { __ } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import type { CSSProperties, MouseEventHandler } from 'react';
import Icon from '../Icon';
import {
    clampLibrarySidebarWidth,
    LIBRARY_SIDEBAR_MIN_WIDTH,
    LIBRARY_SIDEBAR_MAX_WIDTH,
} from './workspacePreferences';
import type { MyLibraryTab } from './workspaceModel';

export interface WorkspaceSidebarTab {
    id: MyLibraryTab;
    label: string;
    icon: string;
    count?: number;
}

interface WorkspaceSidebarProps {
    isCollapsed: boolean;
    width: number;
    activeTab: MyLibraryTab;
    tabs: readonly WorkspaceSidebarTab[];
    catalogueDestination: string;
    onToggleCollapse: () => void;
    onTabChange: (tab: MyLibraryTab) => void;
    onResizeStart: MouseEventHandler<HTMLInputElement>;
    onWidthChange: (width: number) => void;
}

function WorkspaceNavigation({
    isCollapsed,
    activeTab,
    tabs,
    catalogueDestination,
    onToggleCollapse,
    drawer = false,
    onTabChange,
}: WorkspaceSidebarProps & { drawer?: boolean }) {
    return (
        <div className="fl-workspace-sidebar min-w-0">
            <div className="border-b fl-border-border p-2">
                {!drawer && (
                    <div className="flex h-9 items-center justify-between">
                        <span
                            className={`${isCollapsed ? 'lg:hidden' : ''} px-2 text-xs font-bold uppercase tracking-wide fl-text-muted`}
                        >
                            {__('Library', 'free-library')}
                        </span>
                        <button
                            type="button"
                            onClick={onToggleCollapse}
                            className="ms-auto inline-flex h-9 w-9 items-center justify-center rounded border border-transparent fl-text-muted hover:fl-bg-sunken hover:fl-text-text"
                            title={
                                isCollapsed
                                    ? __('Expand sidebar', 'free-library')
                                    : __('Collapse sidebar', 'free-library')
                            }
                        >
                            <Icon
                                name={isCollapsed ? 'arrow-right-alt2' : 'arrow-left-alt2'}
                                className="text-base"
                            />
                        </button>
                    </div>
                )}
                <Link
                    to={catalogueDestination}
                    className={`mt-1 flex h-10 items-center rounded px-2 text-sm font-bold fl-text-link transition-colors hover:fl-bg-sunken ${
                        isCollapsed ? 'gap-3 lg:justify-center lg:gap-0' : 'gap-3'
                    }`}
                    title={__('Back to catalogue', 'free-library')}
                >
                    <Icon
                        name="arrow-left-alt"
                        className="flex-shrink-0 text-base rtl:-scale-x-100"
                    />
                    <span
                        className={`${isCollapsed ? 'lg:hidden' : ''} min-w-0 flex-1 truncate text-start`}
                    >
                        {__('Back to catalogue', 'free-library')}
                    </span>
                </Link>
            </div>
            <nav className="p-2" aria-label={__('Library sections', 'free-library')}>
                {tabs.map((tab) => (
                    <button
                        key={tab.id}
                        type="button"
                        aria-current={activeTab === tab.id ? 'page' : undefined}
                        onClick={() => onTabChange(tab.id)}
                        className={`mb-1 flex h-10 w-full items-center rounded px-2 text-sm font-medium transition-colors ${
                            activeTab === tab.id
                                ? 'fl-bg-selection fl-text-link'
                                : 'fl-text-muted hover:fl-bg-sunken hover:fl-text-text'
                        } ${isCollapsed ? 'gap-3 lg:justify-center lg:gap-0' : 'gap-3'}`}
                        title={tab.label}
                    >
                        <Icon name={tab.icon} className="flex-shrink-0 text-base" />
                        <span
                            className={`${isCollapsed ? 'lg:hidden' : ''} min-w-0 flex-1 truncate text-start`}
                        >
                            {tab.label}
                        </span>
                        {typeof tab.count === 'number' && (
                            <span
                                className={`${isCollapsed ? 'lg:hidden' : ''} rounded fl-bg-sunken px-1.5 py-0.5 text-[10px] font-bold fl-text-muted`}
                            >
                                {tab.count}
                            </span>
                        )}
                    </button>
                ))}
            </nav>
        </div>
    );
}

export function WorkspaceSidebar(props: WorkspaceSidebarProps) {
    const [isDrawerOpen, setIsDrawerOpen] = useState(false);
    useEffect(() => {
        const media = window.matchMedia('(min-width: 1024px)');
        const closeOnDesktop = () => {
            if (media.matches) setIsDrawerOpen(false);
        };
        media.addEventListener('change', closeOnDesktop);
        return () => media.removeEventListener('change', closeOnDesktop);
    }, []);
    const { isCollapsed, width, onResizeStart, onWidthChange } = props;
    const sidebarStyle: CSSProperties & { '--free-library-workspace-sidebar-width': string } = {
        '--free-library-workspace-sidebar-width': width + 'px',
    };
    const drawerProps = {
        ...props,
        isCollapsed: false,
        onTabChange: (tab: MyLibraryTab) => {
            props.onTabChange(tab);
            setIsDrawerOpen(false);
        },
    };
    return (
        <>
            <div className="flex flex-shrink-0 flex-wrap items-center justify-between gap-x-4 gap-y-2 lg:hidden">
                <button
                    type="button"
                    onClick={() => setIsDrawerOpen(true)}
                    aria-haspopup="dialog"
                    aria-expanded={isDrawerOpen}
                    className="inline-flex min-h-11 max-w-full items-center gap-2 rounded-lg border fl-border-border fl-bg-surface px-3 text-sm font-semibold fl-text-link"
                >
                    <Icon name="menu-alt" className="text-lg" />
                    {__('My Library', 'free-library')}
                    <Icon name="arrow-down-alt2" className="text-sm" />
                </button>
                <Link
                    to={props.catalogueDestination}
                    className="inline-flex min-h-11 items-center gap-2 text-sm font-bold fl-text-link hover:underline"
                >
                    <Icon name="arrow-left-alt" className="text-base rtl:-scale-x-100" />
                    {__('Back to catalogue', 'free-library')}
                </Link>
            </div>
            <aside
                aria-label={__('Library workspace', 'free-library')}
                className={`relative hidden min-h-0 flex-shrink-0 flex-col overflow-hidden rounded-lg border fl-border-border fl-bg-surface shadow-sm lg:flex ${isCollapsed ? 'lg:w-16' : 'lg:w-[var(--free-library-workspace-sidebar-width)]'}`}
                style={isCollapsed ? undefined : sidebarStyle}
            >
                <div className="min-h-0 flex-1 overflow-x-hidden overflow-y-auto">
                    <WorkspaceNavigation {...props} />
                </div>
                {!isCollapsed && (
                    <div className="absolute inset-y-0 end-0 z-20 hidden w-2 cursor-col-resize rounded-sm focus-within:ring-2 focus-within:fl-ring-focus lg:block">
                        <input
                            type="range"
                            min={LIBRARY_SIDEBAR_MIN_WIDTH}
                            max={LIBRARY_SIDEBAR_MAX_WIDTH}
                            value={width}
                            aria-label={__('Resize library sidebar', 'free-library')}
                            onMouseDown={onResizeStart}
                            onChange={(event) =>
                                onWidthChange(clampLibrarySidebarWidth(Number(event.target.value)))
                            }
                            className="absolute inset-0 m-0 h-full w-full cursor-col-resize opacity-0"
                        />
                        <div className="pointer-events-none mx-auto h-full w-px bg-transparent transition-colors" />
                    </div>
                )}
            </aside>
            <Modal
                title={__('My Library', 'free-library')}
                isOpen={isDrawerOpen}
                onClose={() => setIsDrawerOpen(false)}
                className="fl-workspace-drawer"
                stickyHeader
                trapFocus
            >
                <WorkspaceNavigation {...drawerProps} drawer />
            </Modal>
        </>
    );
}
