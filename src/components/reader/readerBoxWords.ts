/**
 * Which words a roughly drawn box means. Text and numbers in, places of words out: nothing here knows of a page or a book.
 *
 * On one line it is the words. Over several lines it is every sentence of which at least half is inside: sentences seldom
 * begin where a line does, so a box always touches a little of its neighbours.
 */

export interface TextUnit {
    /** Where the word begins and ends in its text, with the signs that belong to it. */
    start: number;
    end: number;
    /** Counted from 0 in this text. */
    sentence: number;
}

export interface BoxPiece {
    left: number;
    right: number;
    /** Its line on the page. -1: it belongs to a paragraph on this page, and is on another. */
    line: number;
}

export interface BoxWord extends BoxPiece {
    sentence: number;
    /** Its chapter, where two of them share a page. */
    chapter?: number;
    /** The rest of a word that is divided at the end of a line. */
    rest?: readonly BoxPiece[];
}

export interface BoxLine {
    left: number;
    right: number;
    top: number;
    bottom: number;
    /** From the left to the right edge of the lines around it, where a page may have others beside them. */
    full?: { left: number; right: number };
}

/** A page as the box sees it. Words are in reading order, and sentences are counted through the whole page. */
export interface BoxPage {
    lines: readonly BoxLine[];
    words: readonly BoxWord[];
    /** A highlight here runs from one place to another in the same chapter, with everything between them. */
    isOneRange?: boolean;
}

export interface DrawnBox {
    startX: number;
    startY: number;
    endX: number;
    endY: number;
}

/** So much of a line’s height has to be inside. Less, and a wobble on one line is two lines; more, and a box drawn from the first word to the last loses a line. */
const LINE_SHARE = 0.25;
/** So much of a column's width, where another one was meant first. A stroke that runs over the edge covers less. */
const COLUMN_SHARE = 0.5;
/** So much of a word's width has to be inside. */
const WORD_SHARE = 0.25;
/** So much of a sentence that stands on one line makes it the whole sentence. */
const NEARLY_ALL = 0.75;
/** A sentence is filled up by this many lines at most. */
const MOST_LINES_ADDED = 3;

/** Languages written without spaces between words. */
const UNSPACED =
    // The long sound of Japanese belongs to two scripts, and so to none.
    /[ーｰ\p{Script=Han}\p{Script=Hiragana}\p{Script=Katakana}\p{Script=Thai}\p{Script=Lao}\p{Script=Khmer}\p{Script=Myanmar}]/u;

export const isWrittenWithoutSpaces = (text: string): boolean => UNSPACED.test(text);

const segmenters = new Map<string, Intl.Segmenter | null>();
const segmenter = (granularity: 'word' | 'sentence', language: string): Intl.Segmenter | null => {
    const key = `${granularity} ${language}`;
    let known = segmenters.get(key);
    if (known === undefined) {
        try {
            known = new Intl.Segmenter(language || undefined, { granularity });
        } catch {
            // An old browser, or a language tag that a book made up.
            known = language ? segmenter(granularity, '') : null;
        }
        segmenters.set(key, known);
    }
    return known;
};

/** The words of a paragraph, each with the signs around it, and the sentence it stands in. */
export const unitsOfText = (text: string, language = ''): TextUnit[] => {
    // A line break in a book's file is a space, and must not end a sentence.
    const flat = text.replace(/\s/g, ' ');
    const ends = [...(segmenter('sentence', language)?.segment(flat) ?? [])].map(
        ({ index, segment }) => index + segment.length,
    );
    const units: TextUnit[] = [];
    let sentence = 0;
    const add = (start: number, end: number) => {
        while (sentence < ends.length - 1 && start >= (ends[sentence] ?? 0)) sentence++;
        units.push({ start, end, sentence });
    };
    for (const run of flat.matchAll(/\S+/g)) {
        const from = run.index;
        // Anywhere in it: such a text may well begin with a Latin abbreviation.
        const words = isWrittenWithoutSpaces(run[0])
            ? segmenter('word', language)?.segment(run[0])
            : undefined;
        if (!words) {
            add(from, from + run[0].length);
            continue;
        }
        // Signs before the first word belong to it, all others to the word before them.
        let start = 0;
        let hasWord = false;
        for (const { index, segment, isWordLike } of words) {
            const opens = !isWordLike && /^[\p{Ps}\p{Pi}]/u.test(segment);
            if (hasWord && (isWordLike || opens)) {
                add(from + start, from + index);
                start = index;
                hasWord = false;
            }
            if (isWordLike) hasWord = true;
        }
        add(from + start, from + run[0].length);
    }
    return units;
};

const overlap = (from: number, to: number, otherFrom: number, otherTo: number) =>
    Math.min(to, otherTo) - Math.max(from, otherFrom);

const distance = (value: number, from: number, to: number) =>
    value < from ? from - value : Math.max(0, value - to);

/** The line at which the finger came down, or the nearest one. */
const nearestLine = (lines: readonly BoxLine[], x: number, y: number): number => {
    let nearest = -1;
    let least = Infinity;
    lines.forEach((line, index) => {
        // Upwards and downwards counts more: the margin beside a line belongs to that line.
        const away = distance(y, line.top, line.bottom) * 4 + distance(x, line.left, line.right);
        if (away < least) {
            least = away;
            nearest = index;
        }
    });
    return nearest;
};

/** A word, or both halves of a divided one. */
const piecesOf = (word: BoxWord): BoxPiece[] => [word, ...(word.rest ?? [])];

const meantWords = ({ lines, words }: BoxPage, box: DrawnBox): number[] => {
    const left = Math.min(box.startX, box.endX);
    const right = Math.max(box.startX, box.endX);
    const top = Math.min(box.startY, box.endY);
    const bottom = Math.max(box.startY, box.endY);

    const first = nearestLine(lines, box.startX, box.startY);
    const start = lines[first];
    if (!start) return [];
    const reached = lines.filter(
        (line) =>
            overlap(line.top, line.bottom, top, bottom) >= (line.bottom - line.top) * LINE_SHARE,
    );
    const isBeside = (line: BoxLine, other: BoxLine) =>
        overlap(line.top, line.bottom, other.top, other.bottom) >=
        Math.min(line.bottom - line.top, other.bottom - other.top) / 2;
    // Only the column in which the finger came down, and others that the box covers as well.
    const isInColumn = (line: BoxLine) =>
        overlap(line.left, line.right, start.left, start.right) >=
        Math.min(line.right - line.left, start.right - start.left) / 2;
    const covered = ({ full }: BoxLine) =>
        full ? overlap(full.left, full.right, left, right) / (full.right - full.left) : 0;
    const isMeant = (line: BoxLine) =>
        covered(line) >= COLUMN_SHARE ||
        // Below a heading that spans several columns, the one that lies more under the box.
        (isInColumn(line) &&
            !reached.some(
                (other) =>
                    isBeside(line, other) && isInColumn(other) && covered(other) > covered(line),
            ));
    let meantLines = reached.filter(isMeant);
    // Drawn along a line, a box is thinner than the line.
    if (!meantLines.length && overlap(start.top, start.bottom, top, bottom) >= 0)
        meantLines = [start];
    if (!meantLines.length) return [];
    const hit = new Set(meantLines.map((line) => lines.indexOf(line)));
    // Several lines are one row only where the page says what stands side by side, as the cells of a table do.
    const inCommon =
        Math.min(...meantLines.map((line) => line.bottom)) -
        Math.max(...meantLines.map((line) => line.top));
    const lowest = Math.min(...meantLines.map((line) => line.bottom - line.top));
    const isOneRow = hit.size === 1 || (Boolean(start.full) && inCommon >= lowest / 2);

    const caught = words.flatMap((word, index) => {
        const isCaught = piecesOf(word).some((piece) => {
            if (!hit.has(piece.line)) return false;
            // Over several lines the sides do not count: nobody has to begin at the very edge.
            if (!isOneRow) return true;
            const inside = overlap(piece.left, piece.right, left, right);
            const share = Math.min(piece.right - piece.left, right - left) * WORD_SHARE;
            return inside > 0 && inside >= share;
        });
        return isCaught ? [index] : [];
    });
    if (!caught.length) return [];

    const all = new Map<number, number[]>();
    words.forEach(({ sentence }, index) => {
        const known = all.get(sentence);
        if (known) known.push(index);
        else all.set(sentence, [index]);
    });
    const inside = new Map<number, number[]>();
    for (const index of caught) {
        const sentence = words[index]?.sentence ?? 0;
        const known = inside.get(sentence);
        if (known) known.push(index);
        else inside.set(sentence, [index]);
    }

    if (isOneRow) {
        return [...inside].flatMap(([sentence, part]) => {
            const whole = all.get(sentence) ?? part;
            const standsHere = whole.every((index) => {
                const word = words[index];
                return word && piecesOf(word).every(({ line }) => hit.has(line));
            });
            return standsHere && part.length >= whole.length * NEARLY_ALL ? whole : part;
        });
    }

    const perLine = caught.length / hit.size;
    const meant = [...inside].flatMap(([sentence, part]) => {
        const whole = all.get(sentence) ?? part;
        if (part.length * 2 >= whole.length)
            return whole.length - part.length <= perLine * MOST_LINES_ADDED ? whole : part;
        // A piece of a very long sentence is meant when it is more than what a neighbour leaves on a line.
        return part.length > perLine ? part : [];
    });
    return meant.length ? meant : caught;
};

/**
 * The words that a box means, by their place in `page.words`, in reading order. Empty when it lies above, below or, along one
 * line, beside the text. Drawn beside several lines it means these, like a stroke in the margin.
 */
export const wordsInBox = (page: BoxPage, box: DrawnBox): number[] => {
    const meant = meantWords(page, box);
    const [first] = meant;
    const last = meant.at(-1);
    if (!page.isOneRange || first === undefined || last === undefined) return meant;
    return Array.from({ length: last - first + 1 }, (_, nth) => first + nth).filter(
        (index) => page.words[index]?.chapter === page.words[first]?.chapter,
    );
};
