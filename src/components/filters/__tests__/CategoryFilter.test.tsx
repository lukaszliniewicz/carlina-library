import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import CategoryFilter from '../CategoryFilter';
import { libraryReadRequest } from '../../../utils/libraryReadRequest';
import { categoryFixture } from '../../../utils/categoryTestFixture';

jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => globalThis.window.freeLibrarySettings,
}));
jest.mock('../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../../utils/libraryReadRequest')>(
        '../../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../ActionPopover', () => ({
    __esModule: true,
    default: ({ children }: { children: ReactNode }) => <section role="dialog">{children}</section>,
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const readMock = jest.mocked(libraryReadRequest);
let root: Root;
let host: HTMLDivElement;
const changed = jest.fn<(value: string) => void>();
const data = [
    categoryFixture({ id: '1', slug: 'parent', name: 'Parent' }),
    categoryFixture({ id: '2', parent: '1', slug: 'child', name: 'Child' }),
    categoryFixture({ id: '3', slug: 'other-parent', name: 'Other parent' }),
    categoryFixture({ id: '4', parent: '3', slug: 'other-child', name: 'Other child' }),
];
const render = (selected = 'missing') =>
    act(async () =>
        root.render(
            <CategoryFilter
                available={[
                    { value: 'child', count: 1 },
                    { value: 'extra', count: 1 },
                ]}
                selectedSlugs={selected}
                onChange={changed}
            />,
        ),
    );
const button = (text: string) => {
    const node = Array.from(host.querySelectorAll<HTMLButtonElement>('button')).find(
        (candidate) => candidate.textContent?.trim() === text,
    );
    if (!node) throw new Error(`Missing category filter control: ${text}`);
    return node;
};
const check = (label: string) => {
    const node = Array.from(host.querySelectorAll('label')).find(
        (candidate) => candidate.textContent === label,
    );
    const input = node?.querySelector<HTMLInputElement>('input');
    if (!input) throw new Error(`Missing category choice: ${label}`);
    return input;
};
const open = () =>
    act(async () => host.querySelector<HTMLButtonElement>('button[aria-haspopup]')?.click());
beforeEach(() => {
    readMock.mockReset().mockResolvedValue(data);
    changed.mockReset();
    Object.assign(window, {
        freeLibrarySettings: {
            is_logged_in: true,
            user_id: 17,
            rest_nonce: 'category-fixture',
            rest_url: 'https://library.example/wp-json/free-library/v1/',
        },
    });
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test('loads lazily with captured credentials, keeps ancestors and virtual selected/faceted roots', async () => {
    await render();
    expect(readMock).not.toHaveBeenCalled();
    await open();
    expect(readMock).toHaveBeenCalledWith(
        expect.objectContaining({
            path: 'taxonomies/content_category/terms',
            restUrl: window.freeLibrarySettings?.rest_url,
            headers: { 'X-WP-Nonce': 'category-fixture' },
            signal: expect.any(AbortSignal),
        }),
    );
    expect(check('Parent').disabled).toBe(true);
    expect(check('missing').checked).toBe(true);
    expect(check('extra').checked).toBe(false);
    await act(async () =>
        host.querySelector<HTMLButtonElement>('button[aria-label="Parent"]')?.click(),
    );
    await act(async () => check('Child').click());
    expect(changed).toHaveBeenLastCalledWith('missing,child');
});

test('keeps failure distinct from empty, preserves choices and explicitly retries malformed cyclic data', async () => {
    readMock.mockResolvedValueOnce([categoryFixture({ parent: 1 })]);
    await render();
    await open();
    expect(host.querySelector('[role="alert"]')?.textContent).toContain(
        'Could not load category names',
    );
    expect(host.textContent).not.toContain('No categories available');
    await act(async () => check('extra').click());
    expect(changed).toHaveBeenCalledWith('missing,extra');
    await act(async () => button('Try again').click());
    expect(host.querySelector('[role="alert"]')).toBeNull();
    expect(check('Parent').disabled).toBe(true);
    expect(readMock).toHaveBeenCalledTimes(2);
});

test('closing aborts its request; a late earlier completion cannot replace a reopened read', async () => {
    let finish: ((value: unknown) => void) | undefined;
    readMock.mockReturnValueOnce(
        new Promise((resolve) => {
            finish = resolve;
        }),
    );
    await render();
    await open();
    const signal = readMock.mock.calls[0]?.[0].signal;
    await open();
    expect(signal?.aborted).toBe(true);
    await open();
    await act(async () => finish?.([categoryFixture({ name: 'Retired name' })]));
    expect(host.textContent).not.toContain('Retired name');
    expect(check('Parent').disabled).toBe(true);
});

test('an observed credential change stays fenced even if the old nonce returns', async () => {
    await render();
    await open();
    if (!window.freeLibrarySettings) throw new Error('Missing settings');
    window.freeLibrarySettings.rest_nonce = 'new-session';
    await render();
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('Your sign-in changed');
    window.freeLibrarySettings.rest_nonce = 'category-fixture';
    await render();
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('Your sign-in changed');
    expect(readMock).toHaveBeenCalledTimes(1);
});

test('unmount aborts and rejects late completion without changing filters', async () => {
    let finish: ((value: unknown) => void) | undefined;
    readMock.mockReturnValueOnce(
        new Promise((resolve) => {
            finish = resolve;
        }),
    );
    await render();
    await open();
    const signal = readMock.mock.calls[0]?.[0].signal;
    act(() => root.unmount());
    root = createRoot(host);
    await act(async () => finish?.(data));
    expect(signal?.aborted).toBe(true);
    expect(changed).not.toHaveBeenCalled();
});

test('a selected child from outside the control is visible under its opened ancestors', async () => {
    await render('child');
    await open();
    // The parent starts collapsed; the outside selection opens it so the
    // checked box can be found and unticked without expanding by hand.
    expect(check('Child').checked).toBe(true);
});

test('a collapsed branch stays collapsed when another category is ticked', async () => {
    await render('child');
    await open();
    const expander = (label: string) =>
        host.querySelector<HTMLButtonElement>(`button[aria-label="${label}"]`);
    expect(expander('Parent')?.getAttribute('aria-expanded')).toBe('true');
    await act(async () => expander('Parent')?.click());
    expect(expander('Parent')?.getAttribute('aria-expanded')).toBe('false');
    // Ticking a category elsewhere re-renders the control with a wider selection.
    await render('child,other-child');
    expect(expander('Parent')?.getAttribute('aria-expanded')).toBe('false');
    expect(expander('Other parent')?.getAttribute('aria-expanded')).toBe('true');
});
