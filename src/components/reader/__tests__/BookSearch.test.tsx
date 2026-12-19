import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { BookSearch } from '../BookSearch';
import type { BookSearchResult, SearchBook } from '../bookSearchTypes';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
let host: HTMLDivElement, root: Root;
beforeEach(() => {
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(async () => {
    await act(async () => root.unmount());
    host.remove();
});
const click = async (button: HTMLButtonElement) => act(async () => button.click());
const input = async (value: string) =>
    act(async () => {
        const field = host.querySelector('input')!;
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            field,
            value,
        );
        field.dispatchEvent(new Event('input', { bubbles: true }));
    });
const submit = async () =>
    act(async () =>
        host
            .querySelector('form')!
            .dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })),
    );

test('keeps results open, highlights excerpts and moves between exact hits', async () => {
    const navigate = jest.fn(),
        highlights = jest.fn();
    const search: SearchBook = async (_query, _signal, update) =>
        update(
            [
                {
                    label: 'Chapter One',
                    excerpt: 'The freedom of thought',
                    locator: { format: 'epub', cfi: 'first' },
                },
                {
                    label: 'Chapter Two',
                    excerpt: 'More freedom',
                    locator: { format: 'epub', cfi: 'second' },
                },
            ],
            2,
            2,
        );
    await act(async () =>
        root.render(<BookSearch search={search} navigate={navigate} onHighlights={highlights} />),
    );
    await click(host.querySelector('[aria-label="Search book"]')!);
    await input('freedom');
    await submit();
    expect(host.querySelectorAll('mark')).toHaveLength(2);
    await click(host.querySelector('[aria-label="Previous match"]')!);
    expect(navigate).toHaveBeenLastCalledWith({ format: 'epub', cfi: 'second' });
    await click(host.querySelector('ol button')!);
    expect(navigate).toHaveBeenLastCalledWith({ format: 'epub', cfi: 'first' });
    expect(host.querySelector('section')).not.toBeNull();
    await click(host.querySelector('[aria-label="Next match"]')!);
    expect(navigate).toHaveBeenLastCalledWith({ format: 'epub', cfi: 'second' });
    expect(host.textContent).toContain('2 of 2');
    await click(host.querySelector('[aria-label="Close book search"]')!);
    expect(highlights).toHaveBeenLastCalledWith({ results: [], activeIndex: -1 });
    expect(host.ownerDocument.activeElement).toBe(host.querySelector('[aria-label="Search book"]'));
});

test('editing the query aborts and clears stale hits, including late scan callbacks', async () => {
    const highlights = jest.fn();
    let scanSignal: AbortSignal, report: Parameters<SearchBook>[2];
    const search: SearchBook = async (_query, signal, update) => {
        scanSignal = signal;
        report = update;
        update(
            [
                {
                    label: 'Old hit',
                    excerpt: 'old term',
                    locator: { format: 'pdf', page: 1, search_ranges: [] },
                },
            ],
            1,
            20,
        );
    };
    await act(async () =>
        root.render(<BookSearch search={search} navigate={jest.fn()} onHighlights={highlights} />),
    );
    await click(host.querySelector('[aria-label="Search book"]')!);
    await input('old');
    await submit();
    expect(host.textContent).toContain('Old hit');
    await input('new');
    expect(scanSignal!.aborted).toBe(true);
    await act(async () =>
        report!(
            [
                {
                    label: 'Late old hit',
                    excerpt: 'old',
                    locator: { format: 'pdf', page: 2, search_ranges: [] },
                },
            ],
            20,
            20,
        ),
    );
    expect(host.querySelectorAll('ol li')).toHaveLength(0);
    expect(highlights).toHaveBeenLastCalledWith({ results: [], activeIndex: -1 });
});

test.each([
    { count: 0, caption: '0 matches' },
    { count: 1, caption: '1 match' },
    { count: 2, caption: '2 matches' },
])('uses the translated plural form for $count matches', async ({ count, caption }) => {
    const results = Array.from({ length: count }, (_, index): BookSearchResult => ({
        label: 'Section',
        excerpt: 'word',
        locator: { format: 'epub', cfi: String(index) },
    }));
    const search: SearchBook = async (_query, _signal, update) => update(results, 2, 2);
    await act(async () =>
        root.render(<BookSearch search={search} navigate={jest.fn()} onHighlights={jest.fn()} />),
    );
    await click(host.querySelector('[aria-label="Search book"]')!);
    await input('word');
    await submit();
    // One count, beside Previous and Next; the status line has nothing to repeat.
    expect(host.querySelector('p[role="status"]')?.textContent).toBe(
        count ? '' : 'No matches found.',
    );
    expect(host.querySelector('span[role="status"]')?.textContent || null).toBe(
        count ? caption : null,
    );
});

const hit = (page: number): BookSearchResult => ({
    label: `Page ${page}`,
    excerpt: 'word',
    locator: { format: 'pdf', page, search_ranges: [] },
});
const openAndSearch = async (search: SearchBook, shell?: HTMLElement) => {
    await act(async () =>
        root.render(
            <BookSearch
                search={search}
                navigate={jest.fn()}
                onHighlights={jest.fn()}
                {...(shell ? { panelContainer: () => shell } : {})}
            />,
        ),
    );
    // The reader shell, which holds the page and the panel, sits beside the button.
    if (shell) host.append(shell);
    await click(host.querySelector('[aria-label="Search book"]')!);
    await input('word');
    await submit();
};
const statusLine = () => host.querySelector('p[role="status"]')?.textContent;
const scanNotice = 'Scanned pages need a text layer to be searchable.';

test('shows progress while searching and drops it once the search is complete', async () => {
    let finish = () => undefined as void;
    let report: Parameters<SearchBook>[2] = () => undefined;
    const search: SearchBook = (_query, _signal, update) => {
        report = update;
        update([hit(1)], 1, 3);
        return new Promise<void>((resolve) => {
            finish = resolve;
        });
    };
    await openAndSearch(search);
    expect(statusLine()).toBe('1 of 3 searched');
    expect(host.querySelector('span[role="status"]')?.textContent).toBe('1 match');
    await act(async () => {
        report([hit(1), hit(3)], 3, 3);
        finish();
    });
    expect(statusLine()).toBe('');
    expect(host.textContent).not.toContain('searched');
    expect(host.textContent?.match(/2 matches/g)).toHaveLength(1);
});

test.each([
    { book: 'a scanned PDF', textless: 3 as number | undefined, notice: true },
    { book: 'a PDF with text on every page', textless: 0, notice: false },
    { book: 'a typeset PDF with one blank page in forty', textless: 1, notice: false },
    { book: 'an EPUB', textless: undefined, notice: false },
])('the scan notice shows for $book: $notice', async ({ textless, notice }) => {
    const total = textless === 1 ? 40 : 3;
    const search: SearchBook = async (_query, _signal, update) =>
        textless === undefined ? update([], total, total) : update([], total, total, textless);
    await openAndSearch(search);
    expect(host.textContent?.includes(scanNotice)).toBe(notice);
});

test('Show results keeps the list open while the active match is under both panel places', async () => {
    const shell = document.createElement('div');
    shell.innerHTML = '<mark class="fl-reader-search-hit-active">word</mark>';
    Object.defineProperty(window, 'matchMedia', {
        configurable: true,
        value: (query: string) => ({
            matches: query.includes('max-width'),
            media: query,
            addEventListener: jest.fn(),
            removeEventListener: jest.fn(),
        }),
    });
    const rects = jest
        .spyOn(Element.prototype, 'getBoundingClientRect')
        .mockImplementation(function (this: Element) {
            if (this.matches('section[role="search"]'))
                return this.getAttribute('data-search-panel-placement') === 'default'
                    ? new DOMRect(8, 300, 374, 500)
                    : new DOMRect(8, 56, 374, 500);
            if (this.matches('.fl-reader-search-hit-active')) return new DOMRect(40, 400, 60, 20);
            return new DOMRect(0, 0, 0, 0);
        });
    try {
        await openAndSearch(async (_query, _signal, update) => update([hit(2)], 2, 2), shell);
        const panel = () => shell.querySelector('section[role="search"]');
        await click(shell.querySelector<HTMLButtonElement>('ol button')!);
        // Selecting on a phone folds the list away.
        expect(panel()?.querySelector('ol')?.hasAttribute('hidden')).toBe(true);
        const show = [...(panel()?.querySelectorAll('button') || [])].find(
            (button) => button.textContent === 'Show results',
        );
        expect(show).toBeDefined();
        await click(show!);
        expect(panel()?.querySelector('ol')?.hasAttribute('hidden')).toBe(false);
        expect(panel()?.textContent).toContain('Hide results');
    } finally {
        rects.mockRestore();
        Reflect.deleteProperty(window, 'matchMedia');
    }
});

test('the results panel moves aside when the current match is under it', async () => {
    const shell = document.createElement('div');
    shell.innerHTML = '<mark class="fl-reader-search-hit-active">word</mark>';
    const matchMedia = jest.fn((query: string) => ({ matches: query.includes('min-width') }));
    Object.defineProperty(window, 'matchMedia', { configurable: true, value: matchMedia });
    // A wide window: the panel's default place is the top right.
    const rects = jest
        .spyOn(Element.prototype, 'getBoundingClientRect')
        .mockImplementation(function (this: Element) {
            if (this.matches('section[role="search"]'))
                return this.getAttribute('data-search-panel-placement') === 'default'
                    ? new DOMRect(632, 56, 384, 400)
                    : new DOMRect(8, 56, 384, 400);
            if (this.matches('.fl-reader-search-hit-active')) return new DOMRect(800, 200, 60, 18);
            return new DOMRect(0, 0, 0, 0);
        });
    try {
        await openAndSearch(async (_query, _signal, update) => update([hit(2)], 3, 3), shell);
        const panel = () => shell.querySelector('section[role="search"]');
        expect(panel()?.getAttribute('data-search-panel-placement')).toBe('default');
        await click(shell.querySelector<HTMLButtonElement>('ol button')!);
        expect(panel()?.getAttribute('data-search-panel-placement')).toBe('alternate');
        expect(panel()?.className).toContain('sm:left-2');
    } finally {
        rects.mockRestore();
        Reflect.deleteProperty(window, 'matchMedia');
    }
});
