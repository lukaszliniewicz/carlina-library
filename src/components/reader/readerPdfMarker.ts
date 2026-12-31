/**
 * A sheet of a PDF or DjVu file as the marker sees it. Its words come from the invisible text over the picture of the page:
 * runs of letters, each at its place, in the order of the file and with nothing said about lines or paragraphs.
 */
import {
    type BoxLine,
    type BoxPiece,
    type BoxWord,
    isWrittenWithoutSpaces,
    unitsOfText,
} from './readerBoxWords';
import { type MarkerPage, stripsOf } from './readerMarkerGlass';
import { type ReaderTextSelectionState, wordsToText } from './readerSelection';

interface Edges {
    left: number;
    right: number;
    top: number;
    bottom: number;
}

/** What the file writes in one go: a line, a word, or a part of one. */
interface Run extends Edges {
    span: Element;
    text: string;
    isAfterSpace: boolean;
}

interface Line extends BoxLine {
    runs: Run[];
    /** The height of its letters. */
    size: number;
    /** From here to there in the direction of reading. */
    begin: number;
    end: number;
}

interface Word extends BoxWord {
    text: string;
    joinsPrevious: boolean;
}

/**
 * What is measured in heights of the letters. In a file that was typeset all letters of one size are equally high. Where
 * words were recognised on a scan, each is as high as it looks: “an oar” is half as high as “the lamp”.
 */
interface Type {
    size: number;
    /** A wider gap is the space between two columns, or between the cells of a table. */
    widestSpace: number;
    /** Lines that differ more are different texts, such as a heading or a footnote. */
    sameSize: number;
}
const TYPESET = { widestSpace: 1.5, sameSize: 1.15 };
const RECOGNISED = { widestSpace: 2.1, sameSize: 1.45 };
/** From here on there is a space between two runs, also where the file has none. */
const NARROWEST_SPACE = 0.2;
/** Lines that are further apart are no paragraph. Typescripts have twice the usual distance. */
const WIDEST_LEADING = 1.8;
/** So much more than between most lines of the sheet sets off a heading, a running head or a footnote. */
const EXTRA_LEADING = 0.5;

const overlap = (from: number, to: number, otherFrom: number, otherTo: number) =>
    Math.min(to, otherTo) - Math.max(from, otherFrom);
const heightOf = ({ top, bottom }: Edges) => bottom - top;
const widthOf = ({ left, right }: Edges) => right - left;
const isBeside = (some: Edges, other: Edges) =>
    overlap(some.top, some.bottom, other.top, other.bottom) >=
    Math.min(heightOf(some), heightOf(other)) / 2;
const isUnder = (some: Edges, other: Edges) =>
    overlap(some.left, some.right, other.left, other.right) >=
    Math.min(widthOf(some), widthOf(other)) / 2;

const isRightToLeft = ({ span }: Run) => span.getAttribute('dir') === 'rtl';

/** How a run is turned on the screen, in quarters of a circle. */
const quarterOf = (span: HTMLElement, layer: Element): number => {
    const own = Number(/rotate\((-?[\d.]+)deg\)/.exec(span.style.transform)?.[1] ?? 0);
    const page = Number(layer.getAttribute('data-main-rotation') ?? 0);
    return (Math.round((own + page) / 90) + 8) % 4;
};

/** The runs of a sheet that are read in the same direction as most of it. A stamp along the margin is none of them. */
const readRuns = (layer: Element): { runs: Run[]; isVertical: boolean; quarter: number } => {
    const letters = [0, 0, 0, 0];
    let isAfterSpace = false;
    const found = [...layer.querySelectorAll<HTMLElement>('span[role="presentation"]')].flatMap(
        (span) => {
            const text = span.textContent ?? '';
            if (!text.trim()) {
                isAfterSpace = true;
                return [];
            }
            const quarter = quarterOf(span, layer);
            letters[quarter] = (letters[quarter] ?? 0) + text.length;
            const run = { span, text, quarter, isAfterSpace };
            isAfterSpace = false;
            return [run];
        },
    );
    const most = letters.indexOf(Math.max(...letters));
    const isVertical = most % 2 === 1;
    return {
        isVertical,
        quarter: most,
        runs: found.flatMap(({ quarter, ...run }) => {
            if (quarter !== most) return [];
            const { left, right, top, bottom } = run.span.getBoundingClientRect();
            if (right <= left || bottom <= top) return [];
            return isVertical
                ? { ...run, left: top, right: bottom, top: left, bottom: right }
                : { ...run, left, right, top, bottom };
        }),
    };
};

/** The gap between two runs on a line, whichever comes first. Less than nothing where they overlap. */
const gapBetween = (some: Edges, other: Edges) =>
    Math.max(other.left - some.right, some.left - other.right);

const goesOn = (last: Run, next: Run, type: Type): boolean => {
    const size = Math.max(heightOf(last), heightOf(next), type.size);
    const gap = gapBetween(last, next);
    return isBeside(last, next) && gap > -size / 2 && gap < size * type.widestSpace;
};

/** The size of most letters on a line. A raised figure or a large first letter is no measure for it. */
const usualSize = (runs: readonly Run[]): number => {
    const sizes = runs
        .map((run) => ({ size: heightOf(run), letters: run.text.length }))
        .sort((some, other) => some.size - other.size);
    let half = sizes.reduce((sum, { letters }) => sum + letters, 0) / 2;
    return sizes.find(({ letters }) => (half -= letters) <= 0)?.size ?? 0;
};

const typeOf = (runs: readonly Run[]): Type => {
    const usual = usualSize(runs);
    const sizes = new Map<number, number>();
    let all = 0;
    for (const run of runs) {
        // By the letters and not by the screen, or a scan looks typeset where it is shown small.
        const size = Math.round((heightOf(run) / usual) * 20);
        sizes.set(size, (sizes.get(size) ?? 0) + run.text.length);
        all += run.text.length;
    }
    const isTypeset = Math.max(...sizes.values()) * 2 >= all;
    return { size: usual, ...(isTypeset ? TYPESET : RECOGNISED) };
};

const toLine = (runs: Run[], isReversed: boolean): Line => {
    const size = usualSize(runs);
    const even = runs.filter((run) => heightOf(run) > size * 0.75 && heightOf(run) < size * 1.5);
    const left = Math.min(...runs.map((run) => run.left));
    const right = Math.max(...runs.map((run) => run.right));
    const isBackwards = isReversed || runs.every(isRightToLeft);
    return {
        runs,
        size,
        left,
        right,
        top: Math.min(...even.map((run) => run.top)),
        bottom: Math.max(...even.map((run) => run.bottom)),
        begin: isBackwards ? -right : left,
        end: isBackwards ? -left : right,
    };
};

const readLines = (runs: readonly Run[], type: Type, isReversed: boolean): Line[] => {
    const lines: Run[][] = [];
    for (const run of runs) {
        const line = lines.at(-1);
        const last = line?.at(-1);
        if (line && last && goesOn(last, run, type)) line.push(run);
        else lines.push([run]);
    }
    return lines.map((line) => toLine(line, isReversed));
};

/** How far one line stands from the next, up or down: a page may lie on its side. Nothing, if that is no next line. */
const leadingOf = (last: Line, next: Line, sameSize: number): number | null => {
    const size = Math.max(last.size, next.size);
    const apart = -overlap(last.top, last.bottom, next.top, next.bottom);
    return size <= Math.min(last.size, next.size) * sameSize &&
        isUnder(last, next) &&
        !isBeside(last, next) &&
        apart < size * WIDEST_LEADING
        ? apart
        : null;
};

/** A word that goes on in the next line. In “Haupt- und Nebensätze” the hyphen stands for something else. */
const isDivided = (text: string, next: string): boolean =>
    /\p{L}[-\u00ad\u2010]\s*$/u.test(text) &&
    /^\s*(?!(?:und|oder|bzw|sowie|and|or|és|vagy)(?!\p{L}))\p{Ll}/u.test(next);

/** The first word of the next line would still have found its place on this one: somebody meant the line to end here. */
const endsEarly = (line: Line, next: Line, previous: Line | undefined): boolean => {
    const [run] = next.runs;
    const text = run?.text.trim();
    if (!run || !text) return false;
    if (/^[•◦▪‣·]/u.test(text)) return true;
    if (isDivided(line.runs.at(-1)?.text ?? '', text)) return false;
    const word = (widthOf(run) * text.search(/\s|$/)) / text.length;
    const room = Math.max(next.end, previous?.end ?? -Infinity) - line.end;
    return room > word * 1.1 + line.size / 2;
};

/** Lines that follow each other, and in them the paragraphs. */
const readParagraphs = (lines: Line[], { sameSize }: Type): Line[][] => {
    const leadings = lines.map((line, index) => {
        const last = lines[index - 1];
        return last ? leadingOf(last, line, sameSize) : null;
    });
    const sorted = leadings
        .filter((leading) => leading !== null)
        .sort((some, other) => some - other);
    const usual = sorted[Math.floor(sorted.length / 2)] ?? 0;
    const columns: Line[][] = [];
    lines.forEach((line, index) => {
        const column = columns.at(-1);
        const leading = leadings[index] ?? null;
        if (column && leading !== null && leading < usual + line.size * EXTRA_LEADING)
            column.push(line);
        else columns.push([line]);
    });
    return columns.flatMap((column) => {
        const full = {
            left: Math.min(...column.map(({ left }) => left)),
            right: Math.max(...column.map(({ right }) => right)),
        };
        const paragraphs: Line[][] = [];
        column.forEach((line, index) => {
            line.full = full;
            const last = column[index - 1];
            const paragraph = paragraphs.at(-1);
            if (paragraph && last && !endsEarly(last, line, column[index - 2]))
                paragraph.push(line);
            else paragraphs.push([line]);
        });
        return paragraphs;
    });
};

/** The figure of a footnote after the end of a sentence. A quotation reads better without it, but 10² has to stay. */
const isNoteMark = (run: Run, before: string, line: Line): boolean =>
    // Recognised text does not say that a figure is raised, only that it is very small. After a bracket it may be a power.
    (heightOf(run) < line.size * 0.6 ||
        (heightOf(run) < line.size * 0.85 && line.bottom - run.bottom > line.size / 3)) &&
    /^\s*[\d*†‡§,\s]{1,6}$/u.test(run.text) &&
    /(?:\p{Po}\p{Pe}|[\p{Po}\p{Pi}\p{Pf}])\s*$/u.test(before);

/** Two lines in a script without spaces. A comma, a bracket or a number between them is written in many scripts. */
const isUnspacedBreak = (before: string, after: string): boolean =>
    isWrittenWithoutSpaces(/\p{L}(?=\P{L}*$)/u.exec(before.slice(-12))?.[0] ?? '') &&
    isWrittenWithoutSpaces(/\p{L}/u.exec(after.slice(0, 12))?.[0] ?? '');

interface Paragraph {
    text: string;
    /** Letters of a node, from `begin` on, and where they stand in the text. */
    pieces: { node: Text; begin: number; from: number; length: number; line: Line }[];
}

/** One text out of the runs of a paragraph. Every letter keeps its place, so that a word finds its way back to the page. */
const joinParagraph = (
    lines: readonly Line[],
    isUpright: boolean,
    /** All that stands on the sheet, in small letters, to see how a word is written elsewhere. */
    sheetText: string,
): Paragraph => {
    const pieces: Paragraph['pieces'] = [];
    let text = '';
    for (const line of lines) {
        let last: Run | undefined;
        for (const run of line.runs) {
            const isMark = isUpright && isNoteMark(run, text, line);
            let isWordGoingOn = false;
            if (last) {
                if (
                    isMark ||
                    run.isAfterSpace ||
                    gapBetween(last, run) > line.size * NARROWEST_SPACE
                )
                    text += ' ';
            } else if (isDivided(text, run.text)) {
                isWordGoingOn = true;
                const whole = text.trimEnd();
                const end = pieces.at(-1);
                if (end) end.length -= text.length - whole.length;
                const word = `${/\S+$/.exec(whole)?.[0] ?? ''}${/^\s*(\p{L}+)/u.exec(run.text)?.[1] ?? ''}`;
                // “Forty-one” keeps its hyphen when it has one elsewhere. A soft hyphen leaves with the finished text.
                text = sheetText.includes(word.toLowerCase())
                    ? whole
                    : `${whole.slice(0, -1)}\u00ad`;
            } else if (!isUnspacedBreak(text, run.text)) text += ' ';
            last = run;
            if (isMark) continue;
            // A match of the search stands in an element of its own.
            const walker = run.span.ownerDocument.createTreeWalker(run.span, 4 /* SHOW_TEXT */);
            while (walker.nextNode()) {
                const node = walker.currentNode as Text;
                const letters = isWordGoingOn ? node.data.trimStart() : node.data;
                const begin = node.data.length - letters.length;
                pieces.push({ node, begin, from: text.length, length: letters.length, line });
                text += letters;
                if (letters) isWordGoingOn = false;
            }
        }
    }
    return { text, pieces };
};

const away = (value: number, from: number, to: number) => Math.max(from - value, 0, value - to);

/** The sheet at this place, or the nearest one. A box belongs to the sheet on which it was begun. */
export const sheetAt = (view: Element, x: number, y: number): HTMLElement | undefined => {
    let nearest: HTMLElement | undefined;
    let least = Infinity;
    for (const sheet of view.querySelectorAll<HTMLElement>('[data-page-number]')) {
        const { left, right, top, bottom } = sheet.getBoundingClientRect();
        const far = Math.hypot(away(x, left, right), away(y, top, bottom));
        // A sheet that is kept ready behind the others has no size.
        if (right > left && bottom > top && far < least) {
            least = far;
            nearest = sheet;
        }
    }
    return nearest;
};

export const readPdfMarkerPage = (
    /** Holds the sheets. */
    view: Element,
    /** Where the box begins, in the window's own numbers. */
    begins: { x: number; y: number },
    toSelection: (
        text: string,
        areas: Edges[],
        sheet: HTMLElement,
    ) => ReaderTextSelectionState | null,
): MarkerPage | 'loading' | 'no-text' => {
    const sheet = sheetAt(view, begins.x, begins.y);
    const layer = sheet?.querySelector('.textLayer');
    // The text comes after the picture, and this is its last piece.
    if (!sheet || !layer?.querySelector('.endOfContent')) return 'loading';

    const { runs, isVertical, quarter } = readRuns(layer);
    const type = typeOf(runs);
    const lines = readLines(runs, type, quarter > 1);
    if (!lines.length) return 'no-text';
    const numbers = new Map(lines.map((line, index) => [line, index]));
    const range = layer.ownerDocument.createRange();
    const words: Word[] = [];
    const sheetText = runs.map(({ text }) => text.toLowerCase()).join('\n');
    let sentences = 0;
    for (const paragraph of readParagraphs(lines, type)) {
        const { text, pieces } = joinParagraph(paragraph, quarter === 0, sheetText);
        let previousEnd = -1;
        let last = 0;
        for (const unit of unitsOfText(text)) {
            /** One piece on each line, also where the file changes its type in the middle of a word. */
            const parts = new Map<Line, { left: number; right: number }>();
            for (const { node, begin, from, length, line } of pieces) {
                const start = Math.max(0, unit.start - from);
                const end = Math.min(length, unit.end - from);
                if (start >= end) continue;
                range.setStart(node, begin + start);
                range.setEnd(node, begin + end);
                for (const rect of range.getClientRects()) {
                    const [left, right] = isVertical
                        ? [rect.top, rect.bottom]
                        : [rect.left, rect.right];
                    if (right <= left) continue;
                    const part = parts.get(line);
                    parts.set(line, {
                        left: Math.min(left, part?.left ?? left),
                        right: Math.max(right, part?.right ?? right),
                    });
                }
            }
            const [first, ...rest] = [...parts].map(([line, part]): BoxPiece => ({
                ...part,
                line: numbers.get(line) ?? -1,
            }));
            if (!first) continue;
            words.push({
                ...first,
                rest,
                sentence: sentences + unit.sentence,
                text: text.slice(unit.start, unit.end).replace(/\s+/g, ' '),
                joinsPrevious: unit.start === previousEnd,
            });
            previousEnd = unit.end;
            last = unit.sentence;
        }
        sentences += last + 1;
    }

    const page: MarkerPage = {
        lines,
        words,
        isVertical,
        select: (chosen) => {
            const meant = chosen.flatMap((index) => words[index] ?? []);
            if (!meant.length) return null;
            return toSelection(wordsToText(meant), stripsOf(chosen, page), sheet);
        },
    };
    return page;
};
