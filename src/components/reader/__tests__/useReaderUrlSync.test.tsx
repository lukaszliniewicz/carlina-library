import { act, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { useReaderUrlSync, type ReaderDeepLinkActions } from '../useReaderUrlSync';
import type { ReaderAnnotation } from '../readerAnnotations';
import type { ReaderContentEntry } from '../readerNavigationTypes';
import { readerAnnotation } from '../__fixtures__/readerState';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let root: Root;
let host: HTMLDivElement;
let latestParams: URLSearchParams;
let latestOptions: { replace?: boolean } | undefined;

beforeEach(() => {
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

async function renderUrlSync({
    initial = '',
    bookmarks = [],
    selectionAnnotations = [],
    isReadingStateLoading = false,
    contents = [],
    deepLinkActions,
}: {
    initial?: string;
    bookmarks?: ReaderAnnotation[];
    selectionAnnotations?: ReaderAnnotation[];
    isReadingStateLoading?: boolean;
    contents?: ReaderContentEntry[];
    deepLinkActions: { current: ReaderDeepLinkActions };
}) {
    let current: ReturnType<typeof useReaderUrlSync>;
    let changeParams: (next: URLSearchParams) => void = () => undefined;
    const spies = {
        setFocusedAnnotationId: jest.fn(),
        setAnnotationFilter: jest.fn(),
        setAnnotationTagFilter: jest.fn(),
    };
    const Harness = () => {
        const [params, setParams] = useState(() => new URLSearchParams(initial));
        latestParams = params;
        changeParams = setParams;
        const setSearchParams = (
            next: URLSearchParams | ((current: URLSearchParams) => URLSearchParams),
            options?: { replace?: boolean },
        ) => {
            const resolved = typeof next === 'function' ? next(params) : next;
            latestOptions = options;
            if (resolved !== params) setParams(new URLSearchParams(resolved));
        };
        current = useReaderUrlSync({
            versionId: '8',
            searchParams: params,
            setSearchParams,
            setFocusedAnnotationId: spies.setFocusedAnnotationId,
            setAnnotationFilter: spies.setAnnotationFilter,
            setAnnotationTagFilter: spies.setAnnotationTagFilter,
            bookmarks,
            selectionAnnotations,
            isReadingStateLoading,
            contents,
            deepLinkActions,
        });
        return null;
    };
    await act(async () => root.render(<Harness />));
    return {
        current: current!,
        spies,
        // A URL that arrives from outside the reader: history, a pasted link.
        setParams: (value: string) => act(() => changeParams(new URLSearchParams(value))),
    };
}

test('updateFocusedAnnotationParam sets the annotation and clears other reader destinations', async () => {
    const deepLinkActions = { current: {} };
    const { current } = await renderUrlSync({
        initial: 'toc=toc_1&reader_page=2&resume=3&cfi=abc',
        deepLinkActions,
    });
    act(() => current.updateFocusedAnnotationParam(9));
    expect(latestParams.get('annotation')).toBe('9');
    expect(latestParams.get('toc')).toBeNull();
    expect(latestParams.get('reader_page')).toBeNull();
    expect(latestParams.get('resume')).toBeNull();
    expect(latestParams.get('cfi')).toBeNull();
    expect(latestOptions).toEqual({ replace: true });

    act(() => current.updateFocusedAnnotationParam(null));
    expect(latestParams.get('annotation')).toBeNull();
    expect(latestParams.get('annotation_id')).toBeNull();
    expect(latestParams.get('reader_page')).toBeNull();
});

test('updateFocusedTocParam sets the contents destination and clears other reader destinations', async () => {
    const deepLinkActions = { current: {} };
    const { current } = await renderUrlSync({
        initial: 'annotation=9&reader_page=2&cfi=abc',
        deepLinkActions,
    });
    act(() => current.updateFocusedTocParam('toc_2'));
    expect(latestParams.get('toc')).toBe('toc_2');
    expect(latestParams.get('annotation')).toBeNull();
    expect(latestParams.get('annotation_id')).toBeNull();
    expect(latestParams.get('reader_page')).toBeNull();
    expect(latestParams.get('resume')).toBeNull();
    expect(latestParams.get('cfi')).toBeNull();
    expect(latestOptions).toEqual({ replace: true });

    act(() => current.updateFocusedTocParam(null));
    expect(latestParams.get('toc')).toBeNull();
});

test('a handler that syncs the URL itself does not re-enter its deep link', async () => {
    const first = { ...readerAnnotation(5), locator: { format: 'pdf', page: 4 } };
    const second = { ...readerAnnotation(6), locator: { format: 'pdf', page: 6 } };
    const deepLinkActions = { current: { openAnnotation: jest.fn(), openContent: jest.fn() } };
    const app = await renderUrlSync({
        initial: 'annotation=5',
        bookmarks: [first, second],
        deepLinkActions,
    });
    // The address opens the saved item once.
    expect(deepLinkActions.current.openAnnotation).toHaveBeenCalledTimes(1);
    // Selecting another saved item moves the reader and then sets the URL.
    act(() => app.current.updateFocusedAnnotationParam(6));
    expect(deepLinkActions.current.openAnnotation).toHaveBeenCalledTimes(1);
    // A URL that arrives from elsewhere still opens its item.
    app.setParams('annotation=5');
    expect(deepLinkActions.current.openAnnotation).toHaveBeenCalledTimes(2);
    expect(deepLinkActions.current.openAnnotation).toHaveBeenLastCalledWith(first);
});

test('a contents handler that syncs the URL itself does not re-enter its deep link', async () => {
    const second: ReaderContentEntry = {
        id: 'pdf-outline-2',
        label: 'Two',
        locator: { format: 'pdf', page: 2 },
        children: [],
    };
    const third: ReaderContentEntry = {
        id: 'pdf-outline-3',
        label: 'Three',
        locator: { format: 'pdf', page: 3 },
        children: [],
    };
    const deepLinkActions = { current: { openAnnotation: jest.fn(), openContent: jest.fn() } };
    const app = await renderUrlSync({
        initial: 'toc=pdf-outline-2',
        contents: [second, third],
        deepLinkActions,
    });
    expect(deepLinkActions.current.openContent).toHaveBeenCalledTimes(1);
    act(() => app.current.updateFocusedTocParam('pdf-outline-3'));
    expect(deepLinkActions.current.openContent).toHaveBeenCalledTimes(1);
    app.setParams('toc=pdf-outline-2');
    expect(deepLinkActions.current.openContent).toHaveBeenCalledTimes(2);
    expect(deepLinkActions.current.openContent).toHaveBeenLastCalledWith(second);
});

test('a URL annotation deep link opens its saved annotation and clears filters', async () => {
    const annotation = { ...readerAnnotation(5), locator: { format: 'pdf', page: 4 } };
    const deepLinkActions = {
        current: { openAnnotation: jest.fn(), openContent: jest.fn() },
    };
    const { spies } = await renderUrlSync({
        initial: 'annotation=5',
        bookmarks: [annotation],
        deepLinkActions,
    });
    expect(spies.setFocusedAnnotationId).toHaveBeenCalledWith(5);
    expect(spies.setAnnotationFilter).toHaveBeenCalledWith('all');
    expect(spies.setAnnotationTagFilter).toHaveBeenCalledWith('');
    expect(deepLinkActions.current.openAnnotation).toHaveBeenCalledTimes(1);
    expect(deepLinkActions.current.openAnnotation).toHaveBeenCalledWith(annotation);
    expect(deepLinkActions.current.openContent).not.toHaveBeenCalled();
});

test('a URL toc deep link opens the matching contents entry', async () => {
    const entry: ReaderContentEntry = {
        id: 'pdf-outline-2',
        label: 'Chapter Two',
        locator: { format: 'pdf', page: 12 },
        children: [],
    };
    const contents: ReaderContentEntry[] = [
        { id: 'pdf-outline-1', label: 'Chapter One', locator: null, children: [entry] },
    ];
    const deepLinkActions = {
        current: { openAnnotation: jest.fn(), openContent: jest.fn() },
    };
    await renderUrlSync({ initial: 'toc=pdf-outline-2', contents, deepLinkActions });
    expect(deepLinkActions.current.openContent).toHaveBeenCalledTimes(1);
    expect(deepLinkActions.current.openContent).toHaveBeenCalledWith(entry);
    expect(deepLinkActions.current.openAnnotation).not.toHaveBeenCalled();
});
