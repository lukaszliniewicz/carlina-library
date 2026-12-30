/** The page of a chapter as the marker sees it: every paragraph that touches it, word by word. */
import type { Contents } from 'epubjs';
import { type BoxLine, type BoxPiece, type BoxWord, unitsOfText } from './readerBoxWords';
import type { MarkerPage } from './readerMarkerGlass';
import { type ReaderTextSelectionState, wordsToText } from './readerSelection';

/** The readings above Japanese words are no part of the text, and the others hold none. */
const SKIPPED = new Set(
    'script style template rt rp svg math audio video object iframe img'.split(' '),
);

interface Word extends BoxWord {
    text: string;
    joinsPrevious: boolean;
    contents: Contents;
    start: readonly [Text, number];
    end: readonly [Text, number];
}

interface Run {
    text: string;
    pieces: { node: Text; from: number }[];
    parent: Element;
}

/** The cells of a row follow each other like words. */
const isInline = (display: string) => /^(inline|contents|ruby|table-cell)/.test(display);
/** A large first letter that floats beside its lines is part of the first word all the same. */
const MAY_BE_INITIAL = /^(span|b|i|em|strong|big|small|a)$/;

/** The paragraphs of a chapter that touch the page, also where a book has text between its blocks. */
const runsOnPage = (body: Element, view: Window, touches: (rect: DOMRect) => boolean): Run[] => {
    const runs: Run[] = [];
    let run: Run | null = null;
    const end = () => {
        if (run?.text.trim()) runs.push(run);
        run = null;
    };
    const visit = (parent: Element, isShown = true) => {
        parent.childNodes.forEach((child) => {
            if (child.nodeType === 3) {
                if (!isShown) return;
                run ??= { text: '', pieces: [], parent };
                run.pieces.push({ node: child as Text, from: run.text.length });
                run.text += (child as Text).data;
                return;
            }
            if (child.nodeType !== 1) return;
            const element = child as Element;
            if (element.localName === 'br') {
                if (run) run.text += ' ';
                return;
            }
            if (SKIPPED.has(element.localName)) return;
            const { display, cssFloat, visibility } = view.getComputedStyle(element);
            if (display === 'none') return;
            const isVisible = visibility !== 'hidden' && visibility !== 'collapse';
            const isInitial =
                /^(left|right)$/.test(cssFloat) && MAY_BE_INITIAL.test(element.localName);
            if (isInline(display) || isInitial) {
                if (run && display === 'table-cell') run.text += ' ';
                visit(element, isVisible);
                return;
            }
            end();
            const rect = element.getBoundingClientRect();
            // An empty box may still have floating children.
            if (touches(rect) || !rect.width || !rect.height) visit(element, isVisible);
            end();
        });
    };
    visit(body);
    end();
    return runs;
};

const languageOf = (element: Element): string => {
    const holder = element.closest('[lang], [xml\\:lang]');
    return holder?.getAttribute('lang') || holder?.getAttribute('xml:lang') || '';
};

const OFF_PAGE: BoxPiece = { left: 0, right: 0, line: -1 };

export const readEpubMarkerPage = (
    chapters: readonly Contents[],
    /** The visible page, in the window's own numbers. */
    page: DOMRect,
    toSelection: (
        contents: Contents,
        range: Range,
        text: string,
    ) => ReaderTextSelectionState | null,
): MarkerPage | 'no-text' => {
    const lines: BoxLine[] = [];
    const words: Word[] = [];
    let isVertical = false;
    let sentences = 0;

    for (const contents of chapters) {
        const doc = contents.document;
        const view = doc?.defaultView;
        const frame = view?.frameElement?.getBoundingClientRect();
        if (!view || !frame || !doc.body) continue;
        isVertical = view.getComputedStyle(doc.body).writingMode.startsWith('vertical');
        const touches = (rect: DOMRect) =>
            rect.right + frame.left > page.left &&
            rect.left + frame.left < page.right &&
            rect.bottom + frame.top > page.top &&
            rect.top + frame.top < page.bottom;
        const range = doc.createRange();

        for (const { text, pieces, parent } of runsOnPage(doc.body, view, touches)) {
            const [opening] = pieces;
            const closing = pieces.at(-1);
            if (!opening || !closing) continue;
            range.setStart(opening.node, 0);
            range.setEnd(closing.node, closing.node.data.length);
            if (![...range.getClientRects()].some(touches)) continue;

            const pointAt = (offset: number, isEnd: boolean): readonly [Text, number] => {
                let found = opening;
                for (const piece of pieces) {
                    if (isEnd ? piece.from >= offset : piece.from > offset) break;
                    found = piece;
                }
                return [found.node, Math.min(offset - found.from, found.node.data.length)];
            };
            const units = unitsOfText(text, languageOf(parent)).map((unit) => {
                const start = pointAt(unit.start, false);
                const end = pointAt(unit.end, true);
                // Piece by piece: a range over the whole word would bring along a reading that stands inside it.
                const rects = pieces.flatMap(({ node, from }) => {
                    const begins = Math.max(0, unit.start - from);
                    const ends = Math.min(node.data.length, unit.end - from);
                    if (begins >= ends) return [];
                    range.setStart(node, begins);
                    range.setEnd(node, ends);
                    return [...range.getClientRects()].filter(
                        ({ width, height }) => width > 0 && height > 0,
                    );
                });
                return { unit, start, end, rects };
            });
            const sizes = units
                .flatMap(({ rects }) =>
                    rects.map((rect) => (isVertical ? rect.width : rect.height)),
                )
                .sort((some, other) => some - other);
            const usual = sizes[Math.floor(sizes.length / 2)] ?? 0;

            let current: BoxLine | null = null;
            /** How far down a large first letter reaches, until the text beside it has shown where its line is. */
            let initialEnds: number | null = null;
            /** Its line, made anew where the text goes on below. */
            const pieceOf = (rect: DOMRect): BoxPiece => {
                if (!touches(rect)) return OFF_PAGE;
                const x = [rect.left + frame.left, rect.right + frame.left] as const;
                const y = [rect.top + frame.top, rect.bottom + frame.top] as const;
                const [[left, right], [top, bottom]] = isVertical ? [y, x] : [x, y];
                const middle = (top + bottom) / 2;
                // A large first letter stands beside several lines, and is no measure for any of them.
                const isLarge = bottom - top > usual * 1.7;
                if (current && initialEnds !== null && !isLarge) {
                    if (middle < initialEnds) Object.assign(current, { top, bottom });
                    initialEnds = null;
                }
                if (!current && isLarge) initialEnds = bottom;
                if (!current || (!isLarge && (middle < current.top || middle > current.bottom))) {
                    current = {
                        left,
                        right,
                        top,
                        bottom: isLarge ? top + usual : bottom,
                    };
                    lines.push(current);
                } else {
                    current.left = Math.min(current.left, left);
                    current.right = Math.max(current.right, right);
                }
                return { left, right, line: lines.length - 1 };
            };
            let previousEnd = -1;
            let last = 0;
            for (const { unit, start, end, rects } of units) {
                const [first = OFF_PAGE, ...rest] = rects.map(pieceOf);
                words.push({
                    ...first,
                    rest,
                    sentence: sentences + unit.sentence,
                    text: text.slice(unit.start, unit.end).replace(/\s+/g, ' '),
                    joinsPrevious: unit.start === previousEnd,
                    contents,
                    start,
                    end,
                });
                previousEnd = unit.end;
                last = unit.sentence;
            }
            sentences += last + 1;
        }
    }
    if (!lines.length) return 'no-text';

    return {
        lines,
        words,
        isVertical,
        isOneRange: true,
        select: (chosen) => {
            const first = words[chosen[0] ?? -1];
            if (!first) return null;
            // Two chapters may share a spread, and a place lies in one of them.
            const meant = chosen.flatMap((index) => {
                const word = words[index];
                return word?.contents === first.contents ? [word] : [];
            });
            const last = meant.at(-1) ?? first;
            const range = first.start[0].ownerDocument.createRange();
            range.setStart(...first.start);
            range.setEnd(...last.end);
            return toSelection(first.contents, range, wordsToText(meant));
        },
    };
};
