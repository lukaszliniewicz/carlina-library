import { act, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import CategorySelector from '../CategorySelector';
import { readCategoryRegistry } from '../../../utils/categoryRegistry';
import { categoryFixture } from '../../../utils/categoryTestFixture';
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
let root: Root;
let host: HTMLDivElement;
const registry = readCategoryRegistry([
    categoryFixture({ id: '1', name: 'History' }),
    categoryFixture({ id: '2', parent: '1', name: 'Archives', slug: 'archive' }),
    categoryFixture({ id: 3, parent: 99, name: 'Orphan', slug: 'orphan' }),
]);
function Harness() {
    const [selected, setSelected] = useState([2, 99]);
    return (
        <>
            <CategorySelector
                categories={registry}
                selectedCategories={selected}
                onChange={setSelected}
            />
            <output>{JSON.stringify(selected)}</output>
        </>
    );
}
beforeEach(() => {
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});
test('uses native IDs, expands without changing selection and preserves unavailable saved choices', () => {
    act(() => root.render(<Harness />));
    expect(host.textContent).toContain('Orphan');
    expect(host.textContent).not.toContain('Archives');
    const expand = host.querySelector<HTMLButtonElement>('button[aria-label="Expand History"]');
    if (!expand) throw new Error('Missing expand control');
    act(() => expand.click());
    const child = host.querySelector<HTMLInputElement>('input[id$="category-2"]');
    if (!child) throw new Error('Missing child checkbox');
    expect(child.checked).toBe(true);
    act(() => child.click());
    expect(host.querySelector('output')?.textContent).toBe('[99]');
    const parent = host.querySelector<HTMLInputElement>('input[id$="category-1"]');
    if (!parent) throw new Error('Missing parent checkbox');
    act(() => parent.click());
    expect(host.querySelector('output')?.textContent).toBe('[99,1]');
});
test('separate selectors have unique label targets and valid empty data is explicit', () => {
    act(() =>
        root.render(
            <>
                <Harness />
                <Harness />
                <CategorySelector
                    categories={readCategoryRegistry([])}
                    selectedCategories={[]}
                    onChange={() => {}}
                />
            </>,
        ),
    );
    const ids = [...host.querySelectorAll('input')].map((input) => input.id);
    expect(new Set(ids).size).toBe(ids.length);
    for (const label of host.querySelectorAll('label'))
        expect(host.querySelector(`[id="${label.htmlFor}"]`)).not.toBeNull();
    expect(host.textContent).toContain('No categories found.');
});
