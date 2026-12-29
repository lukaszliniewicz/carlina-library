import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import AuthorFilter from '../AuthorFilter';
import type { AuthorFacet } from '../../../services/catalogueFacets';

const people: AuthorFacet[] = ['Ada', 'Ben', 'Cleo', 'Dora', 'Emil', 'Finn', 'Gita'].map(
    (name, place) => ({ value: String(place + 1), name, count: 20 - place }),
);
const mockRead = jest.fn<(query: string, enabled: boolean) => unknown>();
jest.mock('../../../hooks/useCatalogueRead', () => ({
    useCatalogueRead: (_resource: string, query: string, _parse: unknown, enabled: boolean) =>
        mockRead(query, enabled),
}));
const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const onChange = jest.fn<(chosen: string) => void>();
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;
const show = (authors: readonly AuthorFacet[] | null, chosen = '') =>
    act(() =>
        root.render(
            <AuthorFilter
                authors={authors}
                question="type=book&bibliographic_author_ids%5B%5D=7"
                chosen={chosen}
                onChange={onChange}
            />,
        ),
    );
const names = () =>
    [...host.querySelectorAll('.fl-author-filter-name')].map(({ textContent }) => textContent);
const box = (name: string) => {
    const row = [...host.querySelectorAll('li')].find(({ textContent }) =>
        textContent?.includes(name),
    );
    const found = row?.querySelector('input');
    if (!found) throw new Error(`Missing person: ${name}`);
    return found;
};
const type = (words: string) => {
    const field = host.querySelector<HTMLInputElement>('input[type="search"]');
    if (!field) throw new Error('Missing field');
    act(() => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(
            field,
            words,
        );
        field.dispatchEvent(new Event('input', { bubbles: true }));
    });
    act(() => void jest.advanceTimersByTime(400));
};

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    jest.useFakeTimers();
    mockRead.mockReturnValue({ status: 'idle', model: null });
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    jest.clearAllMocks();
    jest.useRealTimers();
});

it('shows five people with their numbers, those chosen, and the rest when asked', () => {
    show(people, '7');
    expect(names()).toEqual(['Ada', 'Ben', 'Cleo', 'Dora', 'Emil', 'Gita']);
    expect(host.querySelector('li')?.textContent).toContain('20 works');
    expect(box('Gita').checked).toBe(true);
    const more = host.querySelector('button');
    expect([more?.textContent, more?.getAttribute('aria-expanded')]).toEqual([
        'Show more',
        'false',
    ]);
    act(() => more?.click());
    expect(names()).toHaveLength(7);
    expect(more?.textContent).toBe('Show fewer');
});

it('adds people to those chosen and takes them away', () => {
    show(people, '7');
    act(() => box('Ben').click());
    expect(onChange).toHaveBeenLastCalledWith('7,2');
    act(() => box('Gita').click());
    expect(onChange).toHaveBeenLastCalledWith('');
});

it('keeps the last people in sight while the filters are read, and goes when there are none', () => {
    show(people);
    show(null);
    expect(names()).toHaveLength(5);
    show([]);
    expect(host.textContent).toBe('');
});

it('finds others among the results and says when there is nobody', () => {
    show(people);
    expect(mockRead).toHaveBeenLastCalledWith(expect.any(String), false);
    mockRead.mockReturnValue({
        status: 'ready',
        model: { author: [{ value: '40', name: 'Zoë', count: 1 }] },
    });
    type('  zo ');
    const [query, enabled] = mockRead.mock.lastCall ?? ['', false];
    expect(enabled).toBe(true);
    expect(Object.fromEntries(new URLSearchParams(query))).toEqual({
        type: 'book',
        'bibliographic_author_ids[]': '7',
        author_search: 'zo',
    });
    expect(names()).toEqual(['Zoë']);
    expect(host.querySelector('button')).toBeNull();
    act(() => box('Zoë').click());
    expect(onChange).toHaveBeenLastCalledWith('40');
    mockRead.mockReturnValue({ status: 'ready', model: { author: [] } });
    type('nobody');
    expect(host.textContent).toContain('Nobody of that name among the results.');
    mockRead.mockReturnValue({ status: 'error', model: null });
    type('someone');
    expect(host.textContent).toContain('Could not load results.');
    type('');
    expect(names()).toHaveLength(5);
});
