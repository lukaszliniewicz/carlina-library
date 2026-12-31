import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act, StrictMode, type ComponentProps, type ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import PdfReader from '../ReaderPdfEngine';
import { ReaderDisplayContext } from '../ReaderDisplayPanel';
import type { ReaderMarker } from '../ReaderMarkerSheet';
import type { ReaderContentEntry } from '../readerNavigationTypes';
import { readerAnnotation, readerProgress } from '../__fixtures__/readerState';

// The real engine owns effects and callbacks; only the PDF canvas host is synthetic.
let mockDocumentProps: {
    onLoadSuccess?: unknown;
    onLoadError?: (error: Error) => void;
    onSourceError?: (error: Error) => void;
    onLoadProgress?: (progress: { loaded: number; total: number }) => void;
    options?: Record<string, unknown>;
    file?: unknown;
    children?: ReactNode;
};
interface MockPageProps {
    onRenderError?: () => void;
    onRenderSuccess?: () => void;
}
let mockPageProps: MockPageProps = {};
jest.mock('../pdfRuntime', () => ({
    Document: (props: typeof mockDocumentProps) => {
        mockDocumentProps = props;
        return <div>{props.children}</div>;
    },
    PdfDataRangeTransport: class {
        length: number;
        constructor(mockLength: number) {
            this.length = mockLength;
        }
    },
}));
jest.mock('../ReaderPdfPage', () => ({
    __esModule: true,
    default: (props: MockPageProps) => {
        mockPageProps = props;
        return null;
    },
}));
jest.mock('../readerAssetUrls', () => ({
    readerWorkerUrl: 'http://reader.invalid/pdf.worker.mjs',
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const mounted: Array<() => void> = [];
const matchMediaDescriptor = Object.getOwnPropertyDescriptor(window, 'matchMedia');
const deferred = <T,>() => {
    let resolve!: (value: T) => void;
    let reject!: (error: unknown) => void;
    const promise = new Promise<T>((yes, no) => {
        resolve = yes;
        reject = no;
    });
    return { promise, resolve, reject };
};
const pdf = (outline: Promise<unknown>) => ({
    numPages: 5,
    getOutline: jest.fn(() => outline),
    getDestination: jest.fn(async () => [{ num: 8, gen: 0 }]),
    getPageIndex: jest.fn(async () => 1),
});

const mount = async (strict = false) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    // The engine renders its Display settings into this slot, as the Display panel provides.
    const slot = document.createElement('div');
    host.appendChild(slot);
    const root = createRoot(host.appendChild(document.createElement('div')));
    const displayValue = {
        slot,
        compact: false,
        registerReset: () => undefined,
        registerPager: () => undefined,
    };
    const contents = jest.fn<(entries: ReaderContentEntry[]) => void>();
    const search = jest.fn();
    const assetError = jest.fn();
    const location = jest.fn();
    let props: ComponentProps<typeof PdfReader> = {
        assetUrl: '/first.pdf',
        initialProgress: null,
        jumpRequest: null,
        annotations: [],
        activeAnnotationId: null,
        onLocationChange: location,
        onContentsChange: contents,
        onTextSelection: jest.fn(),
        onSearchReady: search,
        searchHighlights: { results: [], activeIndex: -1 },
        onNavigate: jest.fn(),
        onAssetError: assetError,
        onAnnotationSelect: jest.fn(),
    };
    const render = async (next: Partial<typeof props> = {}) => {
        props = { ...props, ...next };
        await act(async () => {
            const view = (
                <ReaderDisplayContext.Provider value={displayValue}>
                    <PdfReader {...props} />
                </ReaderDisplayContext.Provider>
            );
            root.render(strict ? <StrictMode>{view}</StrictMode> : view);
        });
    };
    const unmount = () => {
        act(() => root.unmount());
        host.remove();
        mounted.splice(mounted.indexOf(unmount), 1);
    };
    mounted.push(unmount);
    await render();
    return { contents, search, render, unmount, host, slot, location, assetError };
};
const load = async (document: unknown, callback = mockDocumentProps.onLoadSuccess) => {
    if (typeof callback !== 'function') throw new Error('Missing actual document load callback');
    await act(async () => {
        Reflect.apply(callback, undefined, [document]);
    });
};

const boxDescriptors = {
    clientWidth: Object.getOwnPropertyDescriptor(HTMLElement.prototype, 'clientWidth'),
    clientHeight: Object.getOwnPropertyDescriptor(HTMLElement.prototype, 'clientHeight'),
};
// jsdom lays nothing out; give the reading area the size of a real screen.
const readingArea = (width: number, height: number) => {
    Object.defineProperty(HTMLElement.prototype, 'clientWidth', {
        configurable: true,
        get: () => width,
    });
    Object.defineProperty(HTMLElement.prototype, 'clientHeight', {
        configurable: true,
        get: () => height,
    });
};
// A button inside a named group of the Display panel, such as Fit > Page.
const choice = (slot: HTMLElement, group: string, name: string) =>
    Array.from(
        slot.querySelector(`[role="group"][aria-label="${group}"]`)?.querySelectorAll('button') ??
            [],
    ).find((candidate) => candidate.textContent === name);
const button = (host: HTMLElement, name: string) =>
    Array.from(host.querySelectorAll('button')).find(
        (candidate) =>
            candidate.textContent === name || candidate.getAttribute('aria-label') === name,
    );

beforeEach(() => {
    localStorage.removeItem('free-library-pdf-view');
    localStorage.removeItem('free-library-pdf-fit-v1');
    Object.defineProperty(window, 'matchMedia', {
        configurable: true,
        value: () => ({ matches: false }),
    });
});
afterEach(() => {
    for (const unmount of [...mounted]) unmount();
    if (matchMediaDescriptor) Object.defineProperty(window, 'matchMedia', matchMediaDescriptor);
    else Reflect.deleteProperty(window, 'matchMedia');
    for (const [name, descriptor] of Object.entries(boxDescriptors)) {
        if (descriptor) Object.defineProperty(HTMLElement.prototype, name, descriptor);
    }
    Reflect.deleteProperty(navigator, 'connection');
});

test.each([false, true])(
    'current actual engine publishes its admitted outline (StrictMode:%s)',
    async (strict) => {
        const app = await mount(strict);
        const pending = deferred<unknown>();
        const document = pdf(pending.promise);
        await load(document);
        expect(document.getOutline).toHaveBeenCalledTimes(1);
        expect(app.search).toHaveBeenCalledTimes(1);
        await act(async () => {
            pending.resolve([{ title: 'Start', dest: [0] }]);
        });
        expect(app.contents).toHaveBeenLastCalledWith([
            {
                id: 'pdf-outline-0',
                label: 'Start',
                locator: { format: 'pdf', page: 1, page_count: 5 },
                children: [],
            },
        ]);
    },
);

test.each(['document', 'asset', 'unmount'] as const)(
    'retired %s outline starts no later lookup and cannot replace contents',
    async (retirement) => {
        const app = await mount();
        const pending = deferred<unknown>();
        const old = pdf(pending.promise);
        await load(old);
        if (retirement === 'asset') await app.render({ assetUrl: '/second.pdf' });
        if (retirement === 'unmount') app.unmount();
        else await load(pdf(Promise.resolve([{ title: 'Current', dest: [1] }])));
        const before = app.contents.mock.calls.slice();
        await act(async () => {
            pending.resolve([{ title: 'Old', dest: 'held' }]);
        });
        expect(old.getDestination).not.toHaveBeenCalled();
        expect(old.getPageIndex).not.toHaveBeenCalled();
        expect(app.contents.mock.calls).toEqual(before);
        expect(app.contents.mock.lastCall?.[0][0]?.label).toBe(
            retirement === 'unmount' ? undefined : 'Current',
        );
    },
);

test('old asset load callback cannot initialize search or an outline after replacement', async () => {
    const app = await mount();
    const oldLoad = mockDocumentProps.onLoadSuccess;
    await app.render({ assetUrl: '/second.pdf' });
    const old = pdf(Promise.resolve([]));
    await load(old, oldLoad);
    expect(old.getOutline).not.toHaveBeenCalled();
    expect(app.search).not.toHaveBeenCalled();
});

test('a replaced contents callback does not reset the open document', async () => {
    const app = await mount();
    const pending = deferred<unknown>();
    const document = pdf(pending.promise);
    await load(document);
    expect(document.getOutline).toHaveBeenCalledTimes(1);
    const nextContents = jest.fn<(entries: ReaderContentEntry[]) => void>();
    await app.render({ onContentsChange: nextContents });
    expect(nextContents).not.toHaveBeenCalledWith([]);
    expect(document.getOutline).toHaveBeenCalledTimes(1);
    await act(async () => pending.resolve([{ title: 'Start', dest: [0] }]));
    expect(nextContents).toHaveBeenLastCalledWith([expect.objectContaining({ label: 'Start' })]);
});

test('a replaced contents callback owns the new result', async () => {
    const app = await mount();
    const pending = deferred<unknown>();
    const document = pdf(pending.promise);
    await load(document);
    const nextContents = jest.fn<(entries: ReaderContentEntry[]) => void>();
    await app.render({ onContentsChange: nextContents });
    const oldCalls = app.contents.mock.calls.slice();
    await act(async () => {
        pending.resolve([{ dest: [0] }]);
    });
    expect(app.contents.mock.calls).toEqual(oldCalls);
    expect(nextContents.mock.lastCall?.[0][0]?.locator).toEqual({
        format: 'pdf',
        page: 1,
        page_count: 5,
    });
});

test('current outline failure clears contents; retired failure leaves newer contents', async () => {
    const app = await mount();
    const first = deferred<unknown>();
    await load(pdf(first.promise));
    await act(async () => {
        first.reject(new Error('current failure'));
    });
    expect(app.contents).toHaveBeenLastCalledWith([]);
    const old = deferred<unknown>();
    await load(pdf(old.promise));
    await load(pdf(Promise.resolve([{ title: 'Current', dest: [1] }])));
    const before = app.contents.mock.calls.slice();
    await act(async () => {
        old.reject(new Error('retired failure'));
    });
    expect(app.contents.mock.calls).toEqual(before);
});

test('an out-of-range resource start reports a problem without recording another page', async () => {
    const app = await mount();
    await app.render({
        initialProgress: {
            ...readerProgress(),
            id: 0,
            format: 'pdf',
            locator: { format: 'pdf', page: 9 },
        },
    });
    await load(pdf(Promise.resolve([])));
    expect(app.host.textContent).toContain('The selected reading position is outside this PDF.');
    expect(app.location).not.toHaveBeenCalled();
    // The book still opens at its last page, with its controls and a notice.
    expect(button(app.host, 'Previous page')).toBeDefined();
    await act(async () => button(app.host, 'Dismiss')?.click());
    expect(app.host.textContent).not.toContain(
        'The selected reading position is outside this PDF.',
    );
    expect(app.location).not.toHaveBeenCalled();
    // A page the member turns is recorded from then on.
    await act(async () => button(app.host, 'Previous page')?.click());
    expect(
        (app.location.mock.lastCall?.[0] as { locator: { page: number } } | undefined)?.locator
            .page,
    ).toBe(4);
});

test('native selection changes publish a settled PDF passage without a pointer release and retire pending work', async () => {
    jest.useFakeTimers();
    const app = await mount();
    const onTextSelection = jest.fn();
    await app.render({ onTextSelection });
    const viewport = app.host.querySelector('[aria-label="PDF document"]')!;
    const page = document.createElement('div');
    page.setAttribute('data-page-number', '1');
    page.textContent = 'A native selection';
    viewport.appendChild(page);
    const rect = new DOMRect(40, 100, 200, 20);
    page.getBoundingClientRect = () => new DOMRect(0, 0, 600, 800);
    const range = document.createRange();
    range.selectNodeContents(page);
    Object.defineProperties(range, {
        getClientRects: { value: () => [rect] },
        getBoundingClientRect: { value: () => rect },
    });
    const selection = page.ownerDocument.defaultView!.getSelection()!;
    try {
        selection.removeAllRanges();
        selection.addRange(range);
        act(() => document.dispatchEvent(new Event('selectionchange')));
        expect(onTextSelection).not.toHaveBeenCalled();
        act(() => jest.advanceTimersByTime(150));
        expect(onTextSelection).toHaveBeenLastCalledWith(
            expect.objectContaining({
                format: 'pdf',
                selected_text: 'A native selection',
                locator: expect.objectContaining({ page: 1 }),
            }),
        );
        const calls = onTextSelection.mock.calls.length;
        act(() => document.dispatchEvent(new Event('selectionchange')));
        app.unmount();
        act(() => jest.advanceTimersByTime(150));
        expect(onTextSelection).toHaveBeenCalledTimes(calls);
    } finally {
        selection.removeAllRanges();
        jest.useRealTimers();
    }
});

const drawBox = (glass: Element | null, from: [number, number], to: [number, number]) => {
    const point = (name: string, [clientX, clientY]: [number, number]) => {
        const event = new MouseEvent(name, { bubbles: true, clientX, clientY });
        Object.assign(event, { pointerId: 1, pointerType: 'touch' });
        act(() => void glass?.dispatchEvent(event));
    };
    point('pointerdown', from);
    point('pointermove', to);
    point('pointerup', to);
};

test('while the marker is on, a sheet of glass lies over the pages and makes room for no pager', async () => {
    const save = jest.fn<ReaderMarker['save']>(() => Promise.resolve());
    const miss = jest.fn();
    const app = await mount();
    await load(pdf(Promise.resolve([])));
    const glass = () => app.host.querySelector<HTMLElement>('[data-reader-marker-glass]');
    const pager = () => app.host.querySelector('[data-reader-touch-pager]');
    await app.render({ isFullscreen: true, chromeHidden: true });
    expect(glass()).toBeNull();
    expect(pager()).not.toBeNull();
    await app.render({ marker: { save, miss } });
    expect(pager()).toBeNull();
    // Among the pages, so that a wheel over it scrolls them.
    expect(app.host.querySelector('[aria-label="PDF document"]')?.contains(glass())).toBe(true);
    drawBox(glass(), [10, 10], [80, 60]);
    // No sheet has its text yet.
    expect(miss).toHaveBeenLastCalledWith('loading', null);

    const layer = document.createElement('div');
    layer.setAttribute('data-page-number', '1');
    layer.innerHTML =
        '<div class="textLayer"><span role="presentation" dir="ltr">Two lamps</span><div class="endOfContent"></div></div>';
    glass()?.before(layer);
    layer.getBoundingClientRect = () => new DOMRect(0, 0, 200, 100);
    const span = layer.querySelector('span')!;
    span.getBoundingClientRect = () => new DOMRect(20, 20, 90, 10);
    const measured = Object.getOwnPropertyDescriptor(Range.prototype, 'getClientRects');
    Reflect.set(Range.prototype, 'getClientRects', function rects(this: Range) {
        return [new DOMRect(20 + this.startOffset * 10, 20, this.toString().length * 10, 10)];
    });
    try {
        drawBox(glass(), [22, 21], [108, 29]);
    } finally {
        if (measured) Object.defineProperty(Range.prototype, 'getClientRects', measured);
        else Reflect.deleteProperty(Range.prototype, 'getClientRects');
    }
    expect(save).toHaveBeenLastCalledWith(
        expect.objectContaining({
            format: 'pdf',
            selected_text: 'Two lamps',
            label: 'Page 1',
            locator: expect.objectContaining({
                page: 1,
                page_count: 5,
                highlight_rects: [{ page: 1, x: 0.1, y: 0.2, width: 0.45, height: 0.1 }],
            }),
        }),
    );
    await app.render({ marker: null });
    expect(glass()).toBeNull();
});

const visiblePages = (location: ReturnType<typeof jest.fn>) =>
    (location.mock.lastCall?.[0] as { locator: { visible_pages: number[] } } | undefined)?.locator
        .visible_pages;

test.each<[string, number, number, string | null, string]>([
    ['a wide view opens at Fit page', 1080, 740, null, 'Page'],
    ['a narrow portrait view opens at Fit width', 374, 700, null, 'Width'],
    ["a reader's stored choice wins on a narrow view", 374, 700, 'height', 'Height'],
])('%s', async (_name, width, height, stored, pressed) => {
    readingArea(width, height);
    if (stored) localStorage.setItem('free-library-pdf-fit-v1', JSON.stringify({ paged: stored }));
    const app = await mount();
    const fits = ['Height', 'Page', 'Width'].filter(
        (name) => choice(app.slot, 'Fit', name)?.getAttribute('aria-pressed') === 'true',
    );
    expect(fits).toEqual([pressed]);
});

test('only a fit the reader picks is stored', async () => {
    readingArea(1080, 740);
    const app = await mount();
    await load(pdf(Promise.resolve([])));
    expect(localStorage.getItem('free-library-pdf-fit-v1')).toBeNull();
    await act(async () => choice(app.slot, 'Fit', 'Height')?.click());
    expect(JSON.parse(localStorage.getItem('free-library-pdf-fit-v1') || '{}')).toEqual({
        paged: 'height',
    });
    expect(choice(app.slot, 'Fit', 'Height')?.getAttribute('aria-pressed')).toBe('true');
});

test('a fitting spread pairs pages as a book, also after a jump', async () => {
    readingArea(1080, 740);
    localStorage.setItem('free-library-pdf-view', 'spread');
    const app = await mount();
    await load(pdf(Promise.resolve([])));
    expect(visiblePages(app.location)).toEqual([1]);
    expect(choice(app.slot, 'Pages', 'Two pages')?.getAttribute('aria-pressed')).toBe('true');
    await app.render({ jumpRequest: { id: 1, locator: { format: 'pdf', page: 3 } } });
    expect(visiblePages(app.location)).toEqual([2, 3]);
    await act(async () => button(app.host, 'Next page')?.click());
    expect(visiblePages(app.location)).toEqual([4, 5]);
    await act(async () => button(app.host, 'Previous page')?.click());
    expect(visiblePages(app.location)).toEqual([2, 3]);
});

test('a box on a page without text names that page, also where two lie side by side', async () => {
    readingArea(1080, 740);
    localStorage.setItem('free-library-pdf-view', 'spread');
    const miss = jest.fn<ReaderMarker['miss']>();
    const app = await mount();
    await load(pdf(Promise.resolve([])));
    await app.render({ marker: { save: () => null, miss } });
    const glass = app.host.querySelector('[data-reader-marker-glass]');
    for (const number of [1, 3]) {
        const scan = document.createElement('div');
        scan.setAttribute('data-page-number', String(number));
        scan.innerHTML = '<div class="textLayer"><div class="endOfContent"></div></div>';
        scan.getBoundingClientRect = () => new DOMRect(number * 100, 0, 90, 100);
        glass?.before(scan);
    }
    drawBox(glass, [310, 10], [380, 60]);
    expect(miss).toHaveBeenLastCalledWith(
        'no-text',
        expect.objectContaining({
            label: 'Page 3',
            key: 'pdf:3',
            locator: expect.objectContaining({ page: 3, visible_pages: [3] }),
        }),
    );
    // Page 1 lies alone here, and is the place that the reader names anyway.
    drawBox(glass, [110, 10], [180, 60]);
    expect(miss).toHaveBeenLastCalledWith('no-text', null);
});

test('a spread that would not fit shows one page and is not offered', async () => {
    readingArea(374, 700);
    localStorage.setItem('free-library-pdf-view', 'spread');
    const app = await mount();
    await load(pdf(Promise.resolve([])));
    await app.render({ jumpRequest: { id: 1, locator: { format: 'pdf', page: 3 } } });
    expect(visiblePages(app.location)).toEqual([3]);
    // Two pages are not offered: the choice is disabled and says why.
    const spread = choice(app.slot, 'Pages', 'Two pages');
    expect(spread?.disabled).toBe(true);
    expect(spread?.title).toBe('Two pages need a wider window.');
    expect(choice(app.slot, 'Pages', 'One page')?.getAttribute('aria-pressed')).toBe('true');
    // The page choices come before the appearance options.
    const text = app.slot.textContent || '';
    expect(text.indexOf('One page')).toBeLessThan(text.indexOf('Fit'));
    expect(text.indexOf('Fit')).toBeLessThan(text.indexOf('High contrast'));
});

test('a file over the size limit reloads by range only, before it opens', async () => {
    await mount();
    expect(mockDocumentProps.options).not.toHaveProperty('disableAutoFetch');
    await act(async () => mockDocumentProps.onLoadProgress?.({ loaded: 65536, total: 5e6 }));
    expect(mockDocumentProps.options).not.toHaveProperty('disableAutoFetch');
    await act(async () =>
        mockDocumentProps.onLoadProgress?.({ loaded: 65536, total: 60 * 1024 * 1024 }),
    );
    expect(mockDocumentProps.options).toMatchObject({
        disableAutoFetch: true,
        disableStream: true,
    });
    expect(mockDocumentProps.options).toHaveProperty('wasmUrl');
});

test('a page turn is marked user-initiated while opening and printed-label updates are not', async () => {
    readingArea(1080, 740);
    const app = await mount();
    const labels = deferred<string[]>();
    const document = { ...pdf(Promise.resolve([])), getPageLabels: jest.fn(() => labels.promise) };
    await load(document);
    expect(app.location.mock.lastCall?.[0]).not.toHaveProperty('user_initiated');
    await act(async () => {
        labels.resolve(['cover', '1', '2', '3', '4']);
    });
    const labelled = app.location.mock.lastCall?.[0] as {
        key: string;
        locator: { page_label?: string };
    };
    expect(labelled.key).toBe('pdf:1');
    expect(labelled.locator.page_label).toBe('cover');
    expect(labelled).not.toHaveProperty('user_initiated');
    await act(async () => button(app.host, 'Next page')?.click());
    const turned = app.location.mock.lastCall?.[0] as {
        locator: { page: number };
        user_initiated?: boolean;
    };
    expect(turned.locator.page).toBe(2);
    expect(turned.user_initiated).toBe(true);
});

test('an opened document is never reloaded for its size', async () => {
    await mount();
    await load(pdf(Promise.resolve([])));
    await act(async () =>
        mockDocumentProps.onLoadProgress?.({ loaded: 65536, total: 60 * 1024 * 1024 }),
    );
    expect(mockDocumentProps.options).not.toHaveProperty('disableAutoFetch');
});

test('Save-Data loads by range only from the start', async () => {
    Object.defineProperty(navigator, 'connection', {
        configurable: true,
        value: { saveData: true },
    });
    await mount();
    expect(mockDocumentProps.options).toMatchObject({
        disableAutoFetch: true,
        disableStream: true,
    });
});

test('a payload size over the limit opens through the renewing range loader from the start', async () => {
    const total = 60 * 1024 * 1024;
    const fetchDescriptor = Object.getOwnPropertyDescriptor(globalThis, 'fetch');
    const fetchMock = jest.fn(
        async () =>
            ({
                status: 206,
                body: null,
                headers: new Headers({ 'Content-Range': `bytes 0-524287/${total}` }),
                arrayBuffer: async () => new ArrayBuffer(524288),
            }) as unknown as Response,
    );
    Object.defineProperty(globalThis, 'fetch', { configurable: true, value: fetchMock });
    try {
        const app = await mount();
        await app.render({
            assetUrl: '/large.pdf',
            assetSource: {
                versionId: 8,
                contentKey: null,
                fileSize: total,
                storable: true,
                renewAssetUrl: async () => '/large.pdf?renewed',
            },
        });
        await act(async () => new Promise((resolve) => setTimeout(resolve, 0)));
        expect(mockDocumentProps.options).toMatchObject({
            disableAutoFetch: true,
            disableStream: true,
            rangeChunkSize: 524288,
        });
        expect(mockDocumentProps.file).toEqual({
            range: expect.objectContaining({ length: total }),
        });
        expect(fetchMock).toHaveBeenCalledTimes(1);
    } finally {
        if (fetchDescriptor) Object.defineProperty(globalThis, 'fetch', fetchDescriptor);
        else Reflect.deleteProperty(globalThis, 'fetch');
    }
});

test('a saved highlight is painted with the appearance token, not a fixed yellow', async () => {
    const app = await mount();
    await load(pdf(Promise.resolve([])));
    await app.render({
        annotations: [
            {
                ...readerAnnotation(1),
                format: 'pdf',
                annotation_type: 'highlight',
                locator: {
                    format: 'pdf',
                    page: 1,
                    highlight_rects: [{ page: 1, x: 0.1, y: 0.2, width: 0.3, height: 0.04 }],
                },
            },
        ],
    });
    const highlight = app.host.querySelector('[data-reader-saved-highlight]');
    expect(highlight).not.toBeNull();
    expect(highlight?.getAttribute('style')).toContain(
        'background-color: color-mix(in srgb, var(--iarf-appearance-warning',
    );
    expect(highlight?.className).not.toMatch(/bg-(?:yellow|amber)-/);
});

test('a multi-line highlight is one named tab stop, not one per rectangle', async () => {
    const app = await mount();
    await load(pdf(Promise.resolve([])));
    await app.render({
        annotations: [
            {
                ...readerAnnotation(1),
                format: 'pdf',
                annotation_type: 'highlight',
                selected_text: 'A marked passage',
                locator: {
                    format: 'pdf',
                    page: 1,
                    highlight_rects: [
                        { page: 1, x: 0.1, y: 0.2, width: 0.3, height: 0.04 },
                        { page: 1, x: 0.1, y: 0.25, width: 0.3, height: 0.04 },
                        { page: 1, x: 0.1, y: 0.3, width: 0.3, height: 0.04 },
                    ],
                },
            },
        ],
    });
    const rects = Array.from(app.host.querySelectorAll('[data-reader-saved-highlight]'));
    expect(rects).toHaveLength(3);
    expect(rects[0]?.getAttribute('tabindex')).toBeNull();
    expect(rects[0]?.getAttribute('aria-label')).toBe('A marked passage');
    for (const other of rects.slice(1)) {
        expect(other.getAttribute('tabindex')).toBe('-1');
        expect(other.getAttribute('aria-hidden')).toBe('true');
    }
    expect(app.host.textContent).not.toContain('Open saved highlight');
});

test('one selection gesture publishes once and an unchanged selection is not republished', async () => {
    jest.useFakeTimers();
    try {
        const app = await mount();
        const onTextSelection = jest.fn();
        await app.render({ onTextSelection });
        const viewport = app.host.querySelector('[aria-label="PDF document"]')!;
        const page = document.createElement('div');
        page.setAttribute('data-page-number', '1');
        page.textContent = 'A native selection';
        viewport.appendChild(page);
        const rect = new DOMRect(40, 100, 200, 20);
        page.getBoundingClientRect = () => new DOMRect(0, 0, 600, 800);
        const range = document.createRange();
        range.selectNodeContents(page);
        Object.defineProperties(range, {
            getClientRects: { value: () => [rect] },
            getBoundingClientRect: { value: () => rect },
        });
        const selection = page.ownerDocument.defaultView!.getSelection()!;
        selection.removeAllRanges();
        selection.addRange(range);
        act(() => {
            viewport.dispatchEvent(new MouseEvent('mouseup', { bubbles: true }));
            viewport.dispatchEvent(new Event('pointerup', { bubbles: true }));
            document.dispatchEvent(new Event('selectionchange'));
        });
        act(() => jest.advanceTimersByTime(150));
        expect(onTextSelection).toHaveBeenCalledTimes(1);
        act(() => document.dispatchEvent(new Event('selectionchange')));
        act(() => jest.advanceTimersByTime(150));
        expect(onTextSelection).toHaveBeenCalledTimes(1);
        selection.removeAllRanges();
    } finally {
        jest.useRealTimers();
    }
});

test('a page render error stays on its page, without an asset failure or a full reload', async () => {
    const app = await mount();
    await load(pdf(Promise.resolve([])));
    await act(async () => mockPageProps.onRenderError?.());
    expect(app.assetError).not.toHaveBeenCalled();
    expect(app.host.textContent).toContain('Unable to render this PDF page.');
    const retry = button(app.host, 'Try again');
    expect(retry).toBeDefined();
    await act(async () => retry?.click());
    expect(app.host.textContent).not.toContain('Unable to render this PDF page.');
});

test('Escape leaves the page field without going to the typed page', async () => {
    readingArea(1080, 740);
    const app = await mount();
    await load(pdf(Promise.resolve([])));
    const field = app.host.querySelector<HTMLInputElement>('input[inputmode="numeric"]');
    if (!field) throw new Error('Missing page field');
    act(() => field.focus());
    act(() => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(field, '4');
        field.dispatchEvent(new Event('input', { bubbles: true }));
    });
    act(() => field.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true })));
    const last = app.location.mock.lastCall?.[0] as { locator: { page: number } } | undefined;
    expect(last?.locator.page).toBe(1);
    expect(field.value).toBe('1');
});

test('the page field goes to a typed page, clamped to the document, on Enter or blur', async () => {
    readingArea(1080, 740);
    const app = await mount();
    await load(pdf(Promise.resolve([])));
    const field = app.host.querySelector<HTMLInputElement>('input[inputmode="numeric"]');
    if (!field) throw new Error('Missing page field');
    const form = field.closest('form');
    if (!form) throw new Error('Missing page field form');
    const type = (value: string) =>
        act(() => {
            Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
                field,
                value,
            );
            field.dispatchEvent(new Event('input', { bubbles: true }));
        });
    const enter = () =>
        act(() => form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })));
    const lastPage = () =>
        (app.location.mock.lastCall?.[0] as { locator: { page: number } } | undefined)?.locator
            .page;

    type('3');
    enter();
    expect(lastPage()).toBe(3);

    // Out-of-range values are clamped, not rejected.
    type('99');
    enter();
    expect(lastPage()).toBe(5);

    // Leaving the field commits too.
    type('2');
    act(() => field.dispatchEvent(new FocusEvent('focusout', { bubbles: true })));
    expect(lastPage()).toBe(2);
});

test('a highlight spanning pages keeps one focus stop on each page', async () => {
    readingArea(1080, 740);
    const app = await mount();
    await load(pdf(Promise.resolve([])));
    await app.render({
        annotations: [
            {
                ...readerAnnotation(1),
                format: 'pdf',
                annotation_type: 'highlight',
                selected_text: 'A marked passage',
                locator: {
                    format: 'pdf',
                    page: 1,
                    highlight_rects: [
                        { page: 1, x: 0.1, y: 0.2, width: 0.3, height: 0.04 },
                        { page: 2, x: 0.1, y: 0.2, width: 0.3, height: 0.04 },
                        { page: 2, x: 0.1, y: 0.25, width: 0.3, height: 0.04 },
                    ],
                },
            },
        ],
    });
    await app.render({ jumpRequest: { id: 1, locator: { format: 'pdf', page: 2 } } });
    const pageTwo = app.host.querySelector('[data-reader-page-number="2"]');
    const rects = Array.from(pageTwo?.querySelectorAll('[data-reader-saved-highlight]') ?? []);
    expect(rects).toHaveLength(2);
    expect(rects[0]?.getAttribute('tabindex')).toBeNull();
    expect(rects[0]?.getAttribute('aria-label')).toBe('A marked passage');
    expect(rects[1]?.getAttribute('tabindex')).toBe('-1');
    expect(rects[1]?.getAttribute('aria-hidden')).toBe('true');
});

test('a no-op page turn does not stall scroll tracking', async () => {
    readingArea(1080, 740);
    localStorage.setItem('free-library-pdf-view', 'scroll');
    Object.defineProperty(globalThis, 'IntersectionObserver', {
        configurable: true,
        value: class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    });
    try {
        const app = await mount();
        await load(pdf(Promise.resolve([])));
        const viewport = app.host.querySelector<HTMLElement>('[aria-label="PDF document"]')!;
        viewport.getBoundingClientRect = () => new DOMRect(0, 0, 1080, 740);
        const pages = Array.from(
            viewport.querySelectorAll<HTMLElement>('[data-reader-page-number]'),
        );
        expect(pages.length).toBeGreaterThan(1);
        // Walk to the last page, then press again: nothing changes.
        for (let turn = 1; turn < 5; turn++)
            act(() => window.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight' })));
        expect(
            (app.location.mock.lastCall?.[0] as { locator: { page: number } } | undefined)?.locator
                .page,
        ).toBe(5);
        // One more press at the last page changes nothing.
        act(() => window.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight' })));
        // Scrolling now puts the second page at the reading line.
        pages.forEach((page, index) => {
            page.getBoundingClientRect = () => new DOMRect(0, (index - 1) * 700, 1080, 700);
        });
        act(() => viewport.dispatchEvent(new Event('scroll')));
        await act(async () => new Promise((resolve) => setTimeout(resolve, 40)));
        const last = app.location.mock.lastCall?.[0] as { locator: { page: number } } | undefined;
        expect(last?.locator.page).toBe(2);
    } finally {
        Reflect.deleteProperty(globalThis, 'IntersectionObserver');
    }
});

test('the loading cover spans the whole reading surface until the document opens', async () => {
    const app = await mount();
    const cover = () => app.host.querySelector('[role="status"]');
    // The cover is the surface's own child, not react-pdf's shrink-wrapped loading slot.
    expect(cover()?.textContent).toBe('Loading PDF…');
    expect(cover()?.closest('.absolute.inset-0.z-10')?.parentElement?.className).toContain(
        'flex-1',
    );
    await act(async () => mockDocumentProps.onLoadProgress?.({ loaded: 40, total: 100 }));
    expect(cover()?.textContent).toBe('Loading PDF… 40%');
    await load(pdf(Promise.resolve([])));
    expect(cover()).toBeNull();
});

test.each(['onLoadError', 'onSourceError'] as const)(
    'a document that fails (%s) lifts the cover and reports the failure',
    async (callback) => {
        const app = await mount();
        await act(async () => mockDocumentProps[callback]?.(new Error('synthetic')));
        expect(app.host.querySelector('[role="status"]')).toBeNull();
        expect(app.assetError).toHaveBeenCalledTimes(1);
    },
);
