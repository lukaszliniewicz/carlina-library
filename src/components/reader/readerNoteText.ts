/**
 * How a note is kept: plain text with a few signs, `**bold**`, `*italic*`, `- ` and `1. `.
 * Whatever shows, edits or searches a note reads the signs here, so that all of them agree.
 */

export interface ReaderNoteRun {
    text: string;
    bold: boolean;
    italic: boolean;
}

export interface ReaderNoteLine {
    kind: 'text' | 'bullet' | 'number';
    runs: ReaderNoteRun[];
    /** The number of a line in a numbered list, as it was written. */
    number?: number;
    /** The space before the sign of a list. */
    indent?: string;
}

/** Stands for a star that is only a star while the others are read. No text has this character. */
const LITERAL_STAR = '\uFDD0';

// "007." and a telephone number begin no list: they would not come back as they were.
const COUNT = '(?:0|[1-9]\\d{0,8})';
const BULLET = /^(\s*)[-+]\s+(.*)$/;
const NUMBER = new RegExp(`^(\\s*)(${COUNT})[.)]\\s+(.*)$`);

// A backslash keeps a line that only looks like one of a list what it is: `\- 5 degrees`, `1984\. A good year`.
const KEPT_BULLET = /^(\s*)\\(\\*[-+]\s)/;
const KEPT_NUMBER = new RegExp(`^(\\s*${COUNT})\\\\(\\\\*[.)]\\s)`);
const LIKE_BULLET = /^(\s*)(\\*[-+]\s)/;
const LIKE_NUMBER = new RegExp(`^(\\s*${COUNT})(\\\\*[.)]\\s)`);

const plainRun = (text: string): ReaderNoteRun => ({ text, bold: false, italic: false });

/** One star turns italic on or off, two do so with bold, three with both. Null where one stays open. */
const readPairs = (text: string): ReaderNoteRun[] | null => {
    const runs: ReaderNoteRun[] = [];
    let bold = false;
    let italic = false;
    for (const piece of text.split(/(\*+)/)) {
        if (!piece) continue;
        if (!piece.startsWith('*')) {
            runs.push({ text: piece, bold, italic });
            continue;
        }
        if (piece.length > 3) return null;
        if (piece.length !== 2) italic = !italic;
        if (piece.length !== 1) bold = !bold;
    }
    return bold || italic ? null : runs;
};

/** Parts that follow each other without a space, `**one****two**`. Null where that leaves a star over. */
const readNeighbours = (text: string): ReaderNoteRun[] | null => {
    const runs: ReaderNoteRun[] = [];
    for (const [, bold, italic, other] of text.matchAll(
        /\*\*([^*]+)\*\*|\*([^*]+)\*|([^*]+|\*)/g,
    )) {
        if (other === '*') return null;
        runs.push({
            text: bold ?? italic ?? other ?? '',
            bold: bold !== undefined,
            italic: italic !== undefined,
        });
    }
    return runs;
};

/** For a line where some star stays open: the same stars on both sides of a text are signs, others are text. */
const readWhatPairs = (text: string): ReaderNoteRun[] => {
    const runs: ReaderNoteRun[] = [];
    // Texts and the stars between them take turns.
    const pieces = text.split(/(\*+)/);
    for (let index = 0; index < pieces.length; index += 1) {
        const piece = pieces[index] ?? '';
        const inner = pieces[index + 1];
        if (index % 2 === 1 && piece.length <= 3 && inner && pieces[index + 2] === piece) {
            runs.push({ text: inner, bold: piece.length !== 1, italic: piece.length !== 2 });
            index += 2;
        } else runs.push(plainRun(piece));
    }
    return runs;
};

/** Neighbours that look the same are one, and empty ones are none. */
const joinRuns = (runs: ReaderNoteRun[]): ReaderNoteRun[] => {
    const joined: ReaderNoteRun[] = [];
    for (const run of runs) {
        if (!run.text) continue;
        const last = joined[joined.length - 1];
        if (last && last.bold === run.bold && last.italic === run.italic) last.text += run.text;
        else joined.push({ ...run });
    }
    return joined;
};

const readSigns = (text: string): ReaderNoteRun[] =>
    joinRuns(readPairs(text) ?? readNeighbours(text) ?? readWhatPairs(text));

const isSame = (some: ReaderNoteRun[], other: ReaderNoteRun[]): boolean =>
    some.length === other.length &&
    some.every(
        (run, index) =>
            run.text === other[index]?.text &&
            run.bold === other[index]?.bold &&
            run.italic === other[index]?.italic,
    );

/** How many backslashes a text ends with. */
const slashesAtEnd = (text: string): number => {
    let count = 0;
    while (text[text.length - 1 - count] === '\\') count += 1;
    return count;
};

const writeSigns = (runs: ReaderNoteRun[], inner: (text: string) => string): string => {
    let written = '';
    let bold = false;
    let italic = false;
    for (const run of [...runs, plainRun('')]) {
        const sign = '*'.repeat((run.italic === italic ? 0 : 1) + (run.bold === bold ? 0 : 2));
        // A backslash at the end of the text would take the sign for a star of the text.
        if (sign) written += '\\'.repeat(slashesAtEnd(written));
        written += sign + inner(run.text);
        bold = run.bold;
        italic = run.italic;
    }
    return written;
};

/** Of the backslashes before a star two stand for one, and one that is left keeps the star a star. */
const readKeptStars = (written: string): ReaderNoteRun[] =>
    readSigns(
        written.replace(/\\+\*?/g, (found) => {
            if (!found.endsWith('*')) return found;
            const slashes = found.length - 1;
            return '\\'.repeat(Math.floor(slashes / 2)) + (slashes % 2 ? LITERAL_STAR : '*');
        }),
    ).map((run) => ({ ...run, text: run.text.replaceAll(LITERAL_STAR, '*') }));

const asItIs = (text: string): string => text;

const withKeptStars = (text: string): string =>
    text.replace(/\\+\*?|\*/g, (found) =>
        found.endsWith('*') ? `${'\\'.repeat(2 * found.length - 1)}*` : found,
    );

const readRuns = (written: string): ReaderNoteRun[] => {
    if (!written.includes('\\*')) return readSigns(written);
    const kept = joinRuns(readKeptStars(written));
    const plain = writeSigns(kept, asItIs);
    if (plain === written) return kept;
    // Only backslashes that were put here for this purpose count. `C:\books\*.*` is older than they are.
    const needsThem = plain.length >= written.length || !isSame(readRuns(plain), kept);
    return needsThem && writeSigns(kept, withKeptStars) === written ? kept : readSigns(written);
};

const writeRuns = (given: ReaderNoteRun[]): string => {
    const runs = joinRuns(given);
    const plain = writeSigns(runs, asItIs);
    // Only stars that would be read as signs get a backslash: a note stays as readable as it can be.
    return isSame(readRuns(plain), runs) ? plain : writeSigns(runs, withKeptStars);
};

const readLine = (line: string): ReaderNoteLine => {
    const bullet = BULLET.exec(line);
    if (bullet) return { kind: 'bullet', indent: bullet[1] ?? '', runs: readRuns(bullet[2] ?? '') };
    const number = NUMBER.exec(line);
    if (number)
        return {
            kind: 'number',
            indent: number[1] ?? '',
            number: Number(number[2]),
            runs: readRuns(number[3] ?? ''),
        };
    return {
        kind: 'text',
        runs: readRuns(line.replace(KEPT_BULLET, '$1$2').replace(KEPT_NUMBER, '$1$2')),
    };
};

export const readReaderNote = (value?: string | null): ReaderNoteLine[] =>
    (value ?? '').replace(/\r\n?/g, '\n').split('\n').map(readLine);

/** Whether this line goes on with the list of the one before it. */
export const isSameReaderNoteList = (
    before: ReaderNoteLine | undefined,
    line: ReaderNoteLine,
): boolean =>
    before?.kind === line.kind &&
    line.kind !== 'text' &&
    (line.kind === 'bullet' || line.number === (before.number ?? 0) + 1);

export const writeReaderNote = (lines: ReaderNoteLine[]): string => {
    let end = lines.length;
    while (end > 0 && !lines[end - 1]?.runs.some((run) => run.text.trim())) end -= 1;
    return lines
        .slice(0, end)
        .map((line) => {
            const text = writeRuns(line.runs);
            if (line.kind === 'text')
                return text.replace(LIKE_BULLET, '$1\\$2').replace(LIKE_NUMBER, '$1\\$2');
            // Space after the sign of a list belongs to the sign.
            const sign = line.kind === 'bullet' ? '-' : `${line.number ?? 1}.`;
            return `${line.indent ?? ''}${sign} ${text.trimStart()}`;
        })
        .join('\n')
        .trimEnd();
};

/** Whether two texts are the same note, however their signs are written. */
export const isSameReaderNote = (some: string, other: string): boolean =>
    some === other ||
    writeReaderNote(readReaderNote(some)) === writeReaderNote(readReaderNote(other));

/** The words alone, with every space that is there, for the clipboard. */
export const readerNoteLinesToPlainText = (lines: ReaderNoteLine[]): string =>
    lines
        .map(({ kind, runs, number }) => {
            const words = runs.map((run) => run.text).join('');
            if (kind === 'bullet') return `• ${words}`;
            return kind === 'number' ? `${number ?? 1}. ${words}` : words;
        })
        .join('\n');

/** The words alone, for lists and searches. */
export const getReaderNotePlainText = (value?: string | null): string =>
    readerNoteLinesToPlainText(readReaderNote(value)).trim();

/** How far a line of a list stands in, in characters. */
export const readerNoteIndent = (indent?: string): number =>
    Math.min(12, (indent ?? '').replaceAll('\t', '    ').length);
