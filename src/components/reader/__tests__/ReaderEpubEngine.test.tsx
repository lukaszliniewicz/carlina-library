import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act, type ComponentProps } from 'react';
import { createRoot } from 'react-dom/client';
import EpubReader from '../ReaderEpubEngine';
import { readerAnnotation, readerProgress } from '../__fixtures__/readerState';

const mockPrepareFont = jest.fn<() => Promise<void>>();
const mockStyles = jest.fn();
const mockDetachNote = jest.fn();
const mockAttachNote = jest.fn(() => mockDetachNote);
let mockContent: unknown;
let mockUnload: unknown;
let mockBook: unknown;
let mockNoteChange: ((note: unknown) => void) | null = null;
jest.mock('../readerAssetUrls', () => ({
    readerWorkerUrl: 'http://reader.invalid/pdf.worker.mjs',
}));
jest.mock('../epubRuntime', () => ({
    createBook: () => mockBook,
    readEpubContents: () => [],
}));
jest.mock('../epubFonts', () => ({
    ...jest.requireActual<object>('../epubFonts'),
    prepareEpubFont: () => mockPrepareFont(),
}));
jest.mock('../epubAppearance', () => ({
    ...jest.requireActual<object>('../epubAppearance'),
    applyEpubReadingTheme: () => undefined,
    applyEpubStylesToContents: () => mockStyles(),
    installEpubLayout: () => () => undefined,
}));
jest.mock('../epubNotes', () => ({
    createEpubNoteController: (_book: unknown, onChange: (note: unknown) => void) => {
        mockNoteChange = onChange;
        return {
            attach: mockAttachNote,
            close: () => undefined,
            dispose: () => undefined,
        };
    },
}));
jest.mock('../../../contexts/AppearanceContext', () => ({ useAppearanceMode: () => 'light' }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const mounted: Array<() => void> = [];
const mediaDescriptor = Object.getOwnPropertyDescriptor(window, 'matchMedia');
const connectionDescriptor = Object.getOwnPropertyDescriptor(navigator, 'connection');
interface SectionFixture {
    index: number;
    document?: Document;
    next: () => SectionFixture | undefined;
    load: () => Promise<Element>;
    unload: () => void;
}
const deferred = <T,>() => {
    let resolve!: (value: T) => void;
    let reject!: (error: unknown) => void;
    const promise = new Promise<T>((yes, no) => {
        resolve = yes;
        reject = no;
    });
    return { promise, resolve, reject };
};
const invoke = (callback: unknown, argument: unknown): unknown => {
    if (typeof callback !== 'function') throw new Error('Actual EPUB callback is absent');
    return Reflect.apply(callback, undefined, [argument]);
};
const mount = async (
    initialCfi = '',
    opening: Promise<void> = Promise.resolve(),
    overrides: Partial<ComponentProps<typeof EpubReader>> = {},
) => {
    const events = new Map<string, Set<unknown>>();
    const spine = new Map<number, SectionFixture>();
    const spineItems: { index: number }[] = [];
    const rendition = {
        settings: { direction: 'ltr' },
        on: (name: string, callback: unknown) => {
            const handlers = events.get(name) || new Set<unknown>();
            handlers.add(callback);
            events.set(name, handlers);
        },
        off: (name: string, callback: unknown) => events.get(name)?.delete(callback),
        hooks: {
            unloaded: {
                register: (callback: unknown) => {
                    mockUnload = callback;
                },
            },
            content: {
                register: (callback: unknown) => {
                    mockContent = callback;
                },
            },
        },
        getContents: () => [],
        annotations: {
            highlight:
                jest.fn<(cfi: string, data: unknown, cb: unknown, className: string) => void>(),
            remove: jest.fn(),
        },
        resize: jest.fn(),
        display: jest.fn<(target?: string) => Promise<void>>().mockReturnValue(opening),
        destroy: jest.fn(),
        prev: jest.fn(),
        next: jest.fn(),
    };
    const book = {
        renderTo: () => rendition,
        opened: Promise.resolve(),
        ready: Promise.resolve(),
        loaded: { navigation: Promise.resolve({ toc: [] }) },
        spine: { get: (index: number) => spine.get(index), spineItems },
        locations: {
            length: jest.fn<() => number>().mockReturnValue(0),
            percentageFromCfi: jest.fn<() => number>().mockReturnValue(0.73),
        },
        load: jest.fn(),
        destroy: jest.fn(),
    };
    mockBook = book;
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    const interaction = jest.fn();
    const locationChange = jest.fn();
    const props: ComponentProps<typeof EpubReader> = {
        assetUrl: '/book.epub',
        initialProgress: null,
        jumpRequest: initialCfi ? { id: 1, locator: { cfi: initialCfi } } : null,
        annotations: [],
        activeAnnotationId: null,
        onLocationChange: locationChange,
        onContentsChange: jest.fn(),
        onTextSelection: jest.fn(),
        onSearchReady: jest.fn(),
        searchHighlights: { results: [], activeIndex: -1 },
        onNavigate: jest.fn(),
        onRememberPosition: jest.fn(),
        onAssetError: jest.fn(),
        onAnnotationSelect: jest.fn(),
        onReaderInteraction: interaction,
        // The bars float, so every key and note counts as a reason to show them.
        isFullscreen: true,
        ...overrides,
    };
    const unmount = () => {
        act(() => root.unmount());
        host.remove();
        mounted.splice(mounted.indexOf(unmount), 1);
    };
    mounted.push(unmount);
    await act(async () => {
        root.render(<EpubReader {...props} />);
    });
    const rerender = (next: Partial<ComponentProps<typeof EpubReader>>) =>
        act(async () => {
            root.render(<EpubReader {...props} {...next} />);
        });
    return { host, rendition, events, interaction, unmount, spine, book, locationChange, rerender };
};

beforeEach(() => {
    localStorage.clear();
    mockPrepareFont.mockReset().mockResolvedValue();
    mockStyles.mockClear();
    mockAttachNote.mockClear();
    mockDetachNote.mockClear();
    Object.defineProperty(window, 'matchMedia', {
        configurable: true,
        value: () => ({ matches: false }),
    });
});
afterEach(() => {
    for (const unmount of [...mounted]) unmount();
    if (mediaDescriptor) Object.defineProperty(window, 'matchMedia', mediaDescriptor);
    else Reflect.deleteProperty(window, 'matchMedia');
    if (connectionDescriptor) Object.defineProperty(navigator, 'connection', connectionDescriptor);
    else Reflect.deleteProperty(navigator, 'connection');
    jest.useRealTimers();
});

test('current chapter installs interaction hooks and unload removes the exact native handlers', async () => {
    const app = await mount();
    const doc = document.implementation.createHTMLDocument();
    await act(async () => {
        await invoke(mockContent, { document: doc });
    });
    expect(mockStyles).toHaveBeenCalledTimes(1);
    expect(mockAttachNote).toHaveBeenCalledTimes(1);
    doc.dispatchEvent(new KeyboardEvent('keydown', { key: 'Shift' }));
    expect(app.interaction).toHaveBeenCalledTimes(1);
    doc.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight' }));
    expect(app.rendition.next).toHaveBeenCalledTimes(1);
    // Escape inside the frame is forwarded to the reader's own handlers.
    const forwarded = jest.fn();
    window.addEventListener('keydown', forwarded);
    doc.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    window.removeEventListener('keydown', forwarded);
    // The reader stands in a shadow tree, which the event has to leave.
    expect(
        forwarded.mock.calls.some(
            ([event]) => event instanceof KeyboardEvent && event.key === 'Escape' && event.composed,
        ),
    ).toBe(true);
    act(() => {
        invoke(mockUnload, { contents: { document: doc } });
    });
    expect(mockDetachNote).toHaveBeenCalledTimes(1);
    doc.dispatchEvent(new KeyboardEvent('keydown', { key: 'Shift' }));
    doc.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight' }));
    // Shift and Escape counted as interaction; nothing after unload does.
    expect(app.interaction).toHaveBeenCalledTimes(2);
    expect(app.rendition.next).toHaveBeenCalledTimes(1);
});

test.each(['unload', 'unmount', 'replace'] as const)(
    'held font continuation retires with %s',
    async (retirement) => {
        const app = await mount();
        const pending = deferred<void>();
        mockPrepareFont.mockReturnValueOnce(pending.promise);
        const doc = document.implementation.createHTMLDocument();
        const contents = { document: doc };
        let old: unknown;
        act(() => {
            old = invoke(mockContent, contents);
        });
        if (retirement === 'unload')
            act(() => {
                invoke(mockUnload, { contents });
            });
        if (retirement === 'unmount') app.unmount();
        if (retirement === 'replace')
            await act(async () => {
                await invoke(mockContent, contents);
            });
        const styles = mockStyles.mock.calls.length,
            notes = mockAttachNote.mock.calls.length;
        await act(async () => {
            pending.resolve();
            await old;
        });
        expect(mockStyles).toHaveBeenCalledTimes(styles);
        expect(mockAttachNote).toHaveBeenCalledTimes(notes);
        if (retirement !== 'replace') {
            doc.dispatchEvent(new KeyboardEvent('keydown', { key: 'Shift' }));
        }
        expect(app.interaction).not.toHaveBeenCalled();
    },
);

test('teardown removes current chapter native hooks', async () => {
    const app = await mount();
    const doc = document.implementation.createHTMLDocument();
    await act(async () => {
        await invoke(mockContent, { document: doc });
    });
    app.unmount();
    doc.dispatchEvent(new KeyboardEvent('keydown', { key: 'Shift' }));
    doc.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight' }));
    expect(app.interaction).not.toHaveBeenCalled();
    expect(app.rendition.next).not.toHaveBeenCalled();
});

test('disposed failed opening cannot issue a fallback display', async () => {
    const pending = deferred<void>();
    const app = await mount('epubcfi(/6/2!/4/1:0)', pending.promise);
    const displays = app.rendition.display.mock.calls.length;
    app.unmount();
    await act(async () => {
        pending.reject(new Error('late opening failure'));
    });
    expect(app.rendition.display).toHaveBeenCalledTimes(displays);
});

const relocate = (
    app: Awaited<ReturnType<typeof mount>>,
    index: number,
    atEnd = false,
    atStart = index === 0,
) => {
    for (const callback of app.events.get('relocated') || [])
        invoke(callback, {
            start: {
                index,
                cfi: `epubcfi(/6/${(index + 1) * 2}!/4/1:0)`,
                displayed: { page: 1, total: 10 },
            },
            ...(atStart ? { atStart: true } : {}),
            ...(atEnd ? { atEnd: true } : {}),
        });
};
const prefetchSection = (index: number, next?: SectionFixture): SectionFixture => ({
    index,
    next: () => next,
    load: jest.fn<() => Promise<Element>>().mockResolvedValue(document.documentElement),
    unload: jest.fn(),
});

test('an unrelated contents callback change does not reopen the book', async () => {
    const app = await mount();
    expect(app.rendition.display).toHaveBeenCalledTimes(1);
    await app.rerender({ onContentsChange: jest.fn() });
    expect(app.rendition.destroy).not.toHaveBeenCalled();
    expect(app.book.destroy).not.toHaveBeenCalled();
    expect(app.rendition.display).toHaveBeenCalledTimes(1);
});

test('arrow keys follow the visible direction of a right-to-left book', async () => {
    const app = await mount();
    Reflect.set(app.rendition, 'settings', { direction: 'rtl' });
    act(() => {
        window.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight' }));
    });
    expect(app.rendition.prev).toHaveBeenCalledTimes(1);
    expect(app.rendition.next).not.toHaveBeenCalled();
    act(() => {
        window.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowLeft' }));
    });
    expect(app.rendition.next).toHaveBeenCalledTimes(1);
    // Inside the chapter frame as well.
    const doc = document.implementation.createHTMLDocument();
    await act(async () => {
        await invoke(mockContent, { document: doc });
    });
    doc.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight' }));
    expect(app.rendition.prev).toHaveBeenCalledTimes(2);
    doc.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowLeft' }));
    expect(app.rendition.next).toHaveBeenCalledTimes(2);
});

test('relocation uses the native spine count and preserves the final 100 percent', async () => {
    const app = await mount();
    app.book.spine.spineItems.push({ index: 0 }, { index: 1 }, { index: 2 }, { index: 3 });
    act(() => relocate(app, 1));
    expect(app.locationChange).toHaveBeenLastCalledWith(
        expect.objectContaining({
            progress_percent: 25,
            label: 'Page 1 of 10',
            locator: expect.objectContaining({ displayed: { page: 1, total: 10 } }),
            // One entry per spine document, so the place can be matched to the contents.
            spine: expect.arrayContaining([expect.any(String)]),
        }),
    );
    expect(
        (app.locationChange.mock.lastCall?.[0] as { spine: unknown[] } | undefined)?.spine,
    ).toHaveLength(4);
    act(() => relocate(app, 2));
    expect(app.locationChange).toHaveBeenLastCalledWith(
        expect.objectContaining({ progress_percent: 50 }),
    );
    act(() => relocate(app, 3, true));
    expect(app.locationChange).toHaveBeenLastCalledWith(
        expect.objectContaining({ progress_percent: 100 }),
    );
    expect(app.book.locations.percentageFromCfi).not.toHaveBeenCalled();
});

test('closing a note on a page turn does not reveal hidden reader controls', async () => {
    const app = await mount();
    const note = {
        label: '1',
        status: 'ready',
        target: null,
        opener: document.createElement('a'),
        truncated: false,
        content: [{ tag: 'p', children: ['A footnote.'] }],
    };
    act(() => mockNoteChange?.(note));
    expect(app.interaction).toHaveBeenCalledTimes(1);
    act(() => mockNoteChange?.(null));
    expect(app.interaction).toHaveBeenCalledTimes(1);
});

test('bars that stand in the layout stay away while somebody reads with keys and notes', async () => {
    const app = await mount('', undefined, { isFullscreen: false });
    const doc = document.implementation.createHTMLDocument();
    await act(async () => {
        await invoke(mockContent, { document: doc });
    });
    act(() =>
        mockNoteChange?.({
            label: '1',
            status: 'ready',
            target: null,
            opener: document.createElement('a'),
            truncated: false,
            content: [{ tag: 'p', children: ['A footnote.'] }],
        }),
    );
    for (const key of ['s', ' ', 'PageDown', 'ArrowRight'])
        doc.dispatchEvent(new KeyboardEvent('keydown', { key }));
    expect(app.interaction).not.toHaveBeenCalled();
    doc.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab' }));
    expect(app.interaction).toHaveBeenCalledTimes(1);
});

test('only relocations following a member move are marked user-initiated', async () => {
    const app = await mount();
    const relocateTo = (index: number, cfi: string, page: number) =>
        act(() => {
            for (const callback of app.events.get('relocated') || [])
                invoke(callback, {
                    start: {
                        index,
                        cfi,
                        displayed: { page, total: 10 },
                    },
                });
        });
    relocateTo(0, 'epubcfi(/6/2!/4/1:0)', 1);
    expect(app.locationChange.mock.lastCall?.[0]).not.toHaveProperty('user_initiated');
    const next = app.host.querySelector<HTMLButtonElement>('button[aria-label="Next page"]')!;
    act(() => next.click());
    relocateTo(1, 'epubcfi(/6/4!/4/1:0)', 2);
    expect(app.locationChange.mock.lastCall?.[0]).toMatchObject({ user_initiated: true });
    // A reflow relocation after the turn is an engine update, not another turn.
    relocateTo(1, 'epubcfi(/6/4!/4/1:4)', 2);
    expect(app.locationChange.mock.lastCall?.[0]).not.toHaveProperty('user_initiated');
});

test('the place bar arrows disable at the first and last page', async () => {
    const app = await mount();
    const arrow = (label: string) =>
        app.host.querySelector<HTMLButtonElement>(`button[aria-label="${label}"]`)!;
    act(() => relocate(app, 0));
    expect(arrow('Previous page').disabled).toBe(true);
    expect(arrow('Next page').disabled).toBe(false);
    act(() => {
        for (const callback of app.events.get('relocated') || [])
            invoke(callback, {
                start: {
                    index: 9,
                    cfi: 'epubcfi(/6/20!/4/1:0)',
                    displayed: { page: 10, total: 10 },
                },
                atEnd: true,
            });
    });
    expect(arrow('Previous page').disabled).toBe(false);
    expect(arrow('Next page').disabled).toBe(true);
});

test('the place bar arrows stay live across chapter boundaries', async () => {
    const app = await mount();
    const arrow = (label: string) =>
        app.host.querySelector<HTMLButtonElement>(`button[aria-label="${label}"]`)!;
    const relocateTo = (
        index: number,
        page: number,
        total: number,
        flags: { atStart?: boolean; atEnd?: boolean } = {},
    ) =>
        act(() => {
            for (const callback of app.events.get('relocated') || [])
                invoke(callback, {
                    start: {
                        index,
                        cfi: `epubcfi(/6/${(index + 1) * 2}!/4/1:0)`,
                        displayed: { page, total },
                    },
                    ...flags,
                });
        });

    // Last page of a non-final section: section-local page equals total.
    relocateTo(1, 10, 10);
    expect(arrow('Previous page').disabled).toBe(false);
    expect(arrow('Next page').disabled).toBe(false);

    // First page of a later section: section-local page is 1.
    relocateTo(2, 1, 10);
    expect(arrow('Previous page').disabled).toBe(false);
    expect(arrow('Next page').disabled).toBe(false);

    relocateTo(0, 1, 10, { atStart: true });
    expect(arrow('Previous page').disabled).toBe(true);
    expect(arrow('Next page').disabled).toBe(false);

    relocateTo(9, 10, 10, { atEnd: true });
    expect(arrow('Previous page').disabled).toBe(false);
    expect(arrow('Next page').disabled).toBe(true);
});

test('relocation reuses an existing generated percentage and tolerates an empty spine', async () => {
    const app = await mount();
    act(() => relocate(app, 0));
    expect(app.locationChange).toHaveBeenLastCalledWith(
        expect.objectContaining({ progress_percent: 0 }),
    );
    app.book.locations.length.mockReturnValue(3);
    act(() => relocate(app, 1));
    expect(app.locationChange).toHaveBeenLastCalledWith(
        expect.objectContaining({ progress_percent: 73 }),
    );
});

test('resize preserves the native receiver and string dimensions only while its manager is current', async () => {
    const descriptor = Object.getOwnPropertyDescriptor(globalThis, 'ResizeObserver');
    let resize: unknown;
    const disconnect = jest.fn();
    Object.defineProperty(globalThis, 'ResizeObserver', {
        configurable: true,
        value: class {
            constructor(callback: unknown) {
                resize = callback;
            }
            observe() {}
            disconnect = disconnect;
        },
    });
    try {
        const app = await mount();
        act(() => {
            invoke(resize, undefined);
        });
        expect(app.rendition.resize).not.toHaveBeenCalled();
        Reflect.set(app.rendition, 'manager', {});
        act(() => {
            invoke(resize, undefined);
        });
        expect(app.rendition.resize).toHaveBeenCalledWith('100%', '100%');
        expect(app.rendition.resize.mock.contexts).toEqual([app.rendition]);
        app.unmount();
        act(() => {
            invoke(resize, undefined);
        });
        expect(app.rendition.resize).toHaveBeenCalledTimes(1);
        expect(disconnect).toHaveBeenCalledTimes(1);
    } finally {
        if (descriptor) Object.defineProperty(globalThis, 'ResizeObserver', descriptor);
        else Reflect.deleteProperty(globalThis, 'ResizeObserver');
    }
});

test('held native section prefetch retires before preparing the new next section', async () => {
    const app = await mount();
    jest.useFakeTimers();
    const held = deferred<Element>();
    const oldNext = prefetchSection(1);
    oldNext.load = jest.fn(() => held.promise);
    const newNext = prefetchSection(3);
    app.spine.set(0, prefetchSection(0, oldNext));
    app.spine.set(1, oldNext);
    app.spine.set(2, prefetchSection(2, newNext));
    app.spine.set(3, newNext);
    act(() => relocate(app, 0));
    await act(async () => {
        await jest.advanceTimersByTimeAsync(350);
    });
    expect(oldNext.load).toHaveBeenCalledTimes(1);
    act(() => relocate(app, 2));
    expect(oldNext.unload).toHaveBeenCalled();
    await act(async () => {
        await jest.advanceTimersByTimeAsync(350);
    });
    expect(newNext.load).not.toHaveBeenCalled();
    await act(async () => {
        held.resolve(document.documentElement);
    });
    await act(async () => {
        await jest.advanceTimersByTimeAsync(350);
    });
    expect(newNext.load).toHaveBeenCalledTimes(1);
    expect(newNext.unload).not.toHaveBeenCalled();
});

test.each([{ saveData: true }, { effectiveType: '2g' }, { effectiveType: 'slow-2g' }])(
    'connection hint %p skips idle chapter loading',
    async (connection) => {
        Object.defineProperty(navigator, 'connection', { configurable: true, value: connection });
        const app = await mount();
        jest.useFakeTimers();
        const next = prefetchSection(1);
        app.spine.set(0, prefetchSection(0, next));
        app.spine.set(1, next);
        act(() => relocate(app, 0));
        await act(async () => {
            await jest.advanceTimersByTimeAsync(1000);
        });
        expect(next.load).not.toHaveBeenCalled();
    },
);

test('a resource href opens its selected initial chapter', async () => {
    const app = await mount('', Promise.resolve(), {
        initialProgress: {
            ...readerProgress(),
            id: 0,
            format: 'epub',
            locator: { format: 'epub', href: 'Text/chapter.xhtml#reading' },
        },
    });
    expect(app.rendition.display).toHaveBeenCalledWith('Text/chapter.xhtml#reading');
});

test('an unavailable resource href reports an error without opening the beginning', async () => {
    const opening = deferred<void>();
    const app = await mount('', opening.promise, {
        initialProgress: {
            ...readerProgress(),
            id: 0,
            format: 'epub',
            locator: { format: 'epub', href: 'Text/missing.xhtml#reading' },
        },
    });
    await act(async () => opening.reject(new Error('missing chapter')));
    expect(app.rendition.display).toHaveBeenCalledTimes(1);
    expect(app.host.textContent).toContain('The selected reading position could not be opened.');
});

test('a displayError event clears the opening overlay and shows the failure', async () => {
    const opening = deferred<void>();
    const app = await mount('', opening.promise);
    expect(app.host.textContent).toContain('Opening book…');
    await act(async () => {
        for (const handler of app.events.get('displayError') || [])
            invoke(handler, new Error('chapter failed'));
    });
    expect(app.host.textContent).not.toContain('Opening book…');
    expect(app.host.textContent).toContain('Unable to load this EPUB.');
});

const savedNote = (id: number, cfi: string) => ({
    ...readerAnnotation(id, 112),
    format: 'epub' as const,
    locator: { format: 'epub', cfi },
    selected_text: 'Saved passage',
    note: 'A note',
});
const highlightClasses = (app: Awaited<ReturnType<typeof mount>>) =>
    app.rendition.annotations.highlight.mock.calls.map(([cfi, , , className]) => [cfi, className]);

test('a saved note opened before the book renders lands on its place, is drawn and flashes once', async () => {
    const cfi = 'epubcfi(/6/4!/4/304,/1:0,/1:20)';
    const opening = deferred<void>();
    const app = await mount('', opening.promise, {
        jumpRequest: { id: 1, locator: { cfi }, annotationId: 51 },
        annotations: [savedNote(51, cfi), savedNote(52, 'epubcfi(/6/4!/4/2,/1:0,/1:5)')],
        activeAnnotationId: 51,
    });
    expect(app.rendition.display).toHaveBeenCalledWith(cfi);
    // The saved items arrived before the book rendered, so they are drawn once it has.
    expect(app.rendition.annotations.highlight).not.toHaveBeenCalled();
    jest.useFakeTimers();
    await act(async () => opening.resolve());
    expect(highlightClasses(app)).toContainEqual([cfi, 'free-library-epub-highlight-located']);
    expect(highlightClasses(app)).toContainEqual([
        'epubcfi(/6/4!/4/2,/1:0,/1:5)',
        'free-library-epub-highlight',
    ]);
    app.rendition.annotations.highlight.mockClear();
    await act(async () => {
        await jest.advanceTimersByTimeAsync(1600);
    });
    expect(highlightClasses(app)).toContainEqual([cfi, 'free-library-epub-highlight-active']);
    // The SDK adds the class with classList.add, which refuses a space and drops the mark.
    for (const [, className] of highlightClasses(app)) expect(className).not.toMatch(/\s/);
});

test('a later jump to a saved note keeps that place through reflows until the reader moves on', async () => {
    const app = await mount();
    app.book.spine.spineItems.push({ index: 0 }, { index: 1 });
    const cfi = 'epubcfi(/6/4!/4/304/1:0)';
    await app.rerender({ jumpRequest: { id: 2, locator: { cfi }, annotationId: 7 } });
    expect(app.rendition.display).toHaveBeenLastCalledWith(cfi);
    act(() => relocate(app, 1));
    expect(app.locationChange).toHaveBeenLastCalledWith(
        expect.objectContaining({ locator: expect.objectContaining({ cfi }) }),
    );
    act(() => {
        window.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight' }));
    });
    act(() => relocate(app, 1));
    expect(app.locationChange).toHaveBeenLastCalledWith(
        expect.objectContaining({
            locator: expect.objectContaining({ cfi: 'epubcfi(/6/4!/4/1:0)' }),
        }),
    );
});

test('a tap on a saved highlight opens it once, with the click', async () => {
    const select = jest.fn();
    const app = await mount('', undefined, {
        annotations: [savedNote(52, 'epubcfi(/6/4!/4/2,/1:0,/1:5)')],
        onAnnotationSelect: select,
    });
    const tapped = app.rendition.annotations.highlight.mock.calls.at(-1)?.[2] as (
        event: Event,
    ) => void;
    tapped(new Event('touchstart'));
    expect(select).not.toHaveBeenCalled();
    tapped(new MouseEvent('click'));
    expect(select).toHaveBeenCalledTimes(1);
});
