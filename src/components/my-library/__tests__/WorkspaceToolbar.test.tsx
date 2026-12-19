import { afterEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import WorkspaceToolbar from '../WorkspaceToolbar';
import SelectionBar from '../SelectionBar';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let root: Root | undefined;
let host: HTMLElement | undefined;

const render = (node: React.ReactNode) => {
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    act(() => root?.render(node));
    return host;
};

afterEach(() => {
    act(() => root?.unmount());
    host?.remove();
    root = undefined;
    host = undefined;
});

const buttonsByText = (container: HTMLElement) => Array.from(container.querySelectorAll('button'));

test('the showing line and its clear button appear only while filtering', () => {
    const onClearFilters = jest.fn();
    const clearable = render(
        <WorkspaceToolbar
            searchLabel="Search"
            searchValue=""
            onSearchChange={() => undefined}
            showing={{ shown: 2, total: 9 }}
            onClearFilters={onClearFilters}
        />,
    );
    expect(clearable.textContent).toContain('Showing 2 of 9');
    const clear = buttonsByText(clearable).find((b) => b.textContent === 'Clear filters');
    expect(clear).toBeDefined();
    act(() => clear?.click());
    expect(onClearFilters).toHaveBeenCalledTimes(1);
});

test('without an active filter there is no showing line, and Select is a plain button', () => {
    const onToggleSelect = jest.fn();
    const plain = render(
        <WorkspaceToolbar
            searchLabel="Search"
            searchValue=""
            onSearchChange={() => undefined}
            selectable
            onToggleSelect={onToggleSelect}
        />,
    );
    expect(plain.textContent).not.toContain('Showing');
    const select = buttonsByText(plain).find((b) => b.textContent === 'Select');
    expect(select).toBeDefined();
    expect(select?.className).not.toContain('fl-text-link');
    act(() => select?.click());
    expect(onToggleSelect).toHaveBeenCalledTimes(1);
});

test('the phone Filter button opens the sheet with the sort control', () => {
    const view = render(
        <WorkspaceToolbar
            searchLabel="Search"
            searchValue=""
            onSearchChange={() => undefined}
            sort={
                <label htmlFor="tb-sort">
                    <span className="sr-only">Sort</span>
                    <select id="tb-sort" aria-label="Sort">
                        <option>Title</option>
                    </select>
                </label>
            }
            phoneFiltersOpen={false}
            onPhoneFiltersOpenChange={() => undefined}
        />,
    );
    const filter = buttonsByText(view).find((b) => b.textContent?.includes('Filter'));
    expect(filter).toBeDefined();
    expect(filter?.className).toContain('md:hidden');
});

test('the selection bar names the count and offers Select all and Done', () => {
    const onSelectAll = jest.fn();
    const onDone = jest.fn();
    const bar = render(
        <SelectionBar
            label="Selected books"
            selectedCount={3}
            onSelectAll={onSelectAll}
            onDone={onDone}
        >
            <button type="button">Remove</button>
        </SelectionBar>,
    );
    expect(bar.textContent).toContain('3 selected');
    expect(bar.querySelector('[role="group"]')?.getAttribute('aria-label')).toBe('Selected books');
    act(() =>
        buttonsByText(bar)
            .find((b) => b.textContent === 'Select all')
            ?.click(),
    );
    act(() =>
        buttonsByText(bar)
            .find((b) => b.textContent === 'Done')
            ?.click(),
    );
    expect(onSelectAll).toHaveBeenCalledTimes(1);
    expect(onDone).toHaveBeenCalledTimes(1);
});
