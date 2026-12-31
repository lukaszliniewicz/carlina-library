import { getLocatorKey } from './locatorUtils';

export interface ReaderSelectionBounds {
    top: number;
    left: number;
    width: number;
    height: number;
    bottom: number;
}

export interface ReaderTextSelectionState {
    format: 'pdf' | 'epub';
    selected_text: string;
    locator: unknown;
    progress_percent: number;
    label: string;
    key: string;
    bounds?: ReaderSelectionBounds | undefined;
    clearSelection?: () => void;
}

const clearSelectionTarget = (target: unknown) => {
    try {
        if (!target || typeof target !== 'object' || !('getSelection' in target)) return;
        if (typeof target.getSelection !== 'function') return;
        const selection: unknown = target.getSelection();
        if (
            selection &&
            typeof selection === 'object' &&
            'removeAllRanges' in selection &&
            typeof selection.removeAllRanges === 'function'
        )
            selection.removeAllRanges();
    } catch {
        // Some embedded reading contexts expose partial selection APIs.
    }
};

export const clearReaderTextSelection = (context?: Node | Window | null) => {
    if (typeof window !== 'undefined') {
        clearSelectionTarget(window);
    }
    if (typeof document !== 'undefined') {
        clearSelectionTarget(document);
    }

    if (!context || !('getRootNode' in context) || typeof context.getRootNode !== 'function') {
        clearSelectionTarget(context);
        return;
    }

    const rootNode = context.getRootNode();
    clearSelectionTarget(rootNode);
    if ('ownerDocument' in context) clearSelectionTarget(context.ownerDocument?.defaultView);
};

export const getSelectionBoundsFromRect = (
    rect?: DOMRect | null,
): ReaderSelectionBounds | undefined => {
    if (!rect || rect.width <= 0 || rect.height <= 0) return undefined;

    return {
        top: rect.top,
        left: rect.left,
        width: rect.width,
        height: rect.height,
        bottom: rect.bottom,
    };
};

export const getSelectionBoundsFromValues = (
    top: number,
    left: number,
    width: number,
    height: number,
): ReaderSelectionBounds | undefined => {
    if (!Number.isFinite(top) || !Number.isFinite(left) || width <= 0 || height <= 0)
        return undefined;

    return {
        top,
        left,
        width,
        height,
        bottom: top + height,
    };
};

/** A selection made from words, without anything being selected in the page. */
export const wordsToText = (
    words: ReadonlyArray<{ text: string; joinsPrevious: boolean }>,
): string =>
    words
        .map(({ text, joinsPrevious }, index) => (index && !joinsPrevious ? ` ${text}` : text))
        .join('')
        .replace(/\u00ad/g, '');

export const getSelectionKey = (selectedText: string, locator: unknown) =>
    `${getLocatorKey(locator)}:${selectedText.trim().slice(0, 80)}`;
