import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, expect, test } from '@jest/globals';
import { WorkspaceSidebar, type WorkspaceSidebarTab } from '../WorkspaceSidebar';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const tabs: WorkspaceSidebarTab[] = [{ id: 'saved', label: 'My Books', icon: 'book', count: 2 }];
let host: HTMLDivElement;
let root: Root;

beforeEach(() => {
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test('the workspace sidebar lays out by direction, not by side', () => {
    act(() =>
        root.render(
            <MemoryRouter>
                <WorkspaceSidebar
                    isCollapsed={false}
                    width={320}
                    activeTab="saved"
                    tabs={tabs}
                    catalogueDestination="/library/"
                    onToggleCollapse={() => {}}
                    onTabChange={() => {}}
                    onResizeStart={() => {}}
                    onWidthChange={() => {}}
                />
            </MemoryRouter>,
        ),
    );
    const markup = host.innerHTML;
    // A mirrored page moves the collapse button, the labels and the resize
    // handle with it; physical utilities would leave them on the wrong side.
    expect(markup).toContain('ms-auto');
    expect(markup).toContain('text-start');
    expect(markup).toContain('end-0');
    expect(markup).not.toContain('ml-auto');
    expect(markup).not.toContain('text-left');
    expect(markup).not.toMatch(/\bright-0\b/);
});

test('keyboard focus on the invisible resize control shows on its handle', () => {
    act(() =>
        root.render(
            <MemoryRouter>
                <WorkspaceSidebar
                    isCollapsed={false}
                    width={320}
                    activeTab="saved"
                    tabs={tabs}
                    catalogueDestination="/library/"
                    onToggleCollapse={() => {}}
                    onTabChange={() => {}}
                    onResizeStart={() => {}}
                    onWidthChange={() => {}}
                />
            </MemoryRouter>,
        ),
    );
    const range = host.querySelector('input[type="range"]');
    expect(range?.className).toContain('opacity-0');
    // The input itself stays transparent, so its wrapper draws the focus ring.
    const handle = range?.parentElement;
    expect(handle?.className).toContain('focus-within:ring-2');
    expect(handle?.className).toContain('focus-within:fl-ring-focus');
});
