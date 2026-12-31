import { describe, expect, test } from '@jest/globals';
import { type BoxPage, type DrawnBox, unitsOfText, wordsInBox } from '../readerBoxWords';

const LETTER = 10;
const LINE = 20;

/** Lines of text in a typewriter's letters: 10 wide, 20 high, 4 of it empty. */
const page = (rows: string[], { left = 0, isOneRange = false } = {}) => {
    const units = unitsOfText(rows.join(' '), 'en');
    let from = 0;
    const starts = rows.map((row) => {
        const start = from;
        from += row.length + 1;
        return start;
    });
    const made: BoxPage = {
        isOneRange,
        lines: rows.map((row, line) => ({
            left,
            right: left + row.length * LETTER,
            top: line * LINE,
            bottom: line * LINE + 16,
        })),
        words: units.map(({ start, end, sentence }) => {
            const line = starts.findLastIndex((at) => at <= start);
            const at = left + (start - (starts[line] ?? 0)) * LETTER;
            return { left: at, right: at + (end - start) * LETTER, line, sentence };
        }),
    };
    const said = (box: DrawnBox) => {
        const text = rows.join(' ');
        return wordsInBox(made, box)
            .map((index) => text.slice(units[index]?.start, units[index]?.end))
            .join(' ');
    };
    return { made, said };
};
const box = (startX: number, startY: number, endX: number, endY: number) => ({
    startX,
    startY,
    endX,
    endY,
});

const story = [
    'The lamp was out. She read the',
    'page under the fifth lamp. It was',
    'about drains. Nobody had asked for',
    'it. The rest was a recipe.',
];

describe('words and sentences', () => {
    test('a sign belongs to its word, and a line break ends no sentence', () => {
        const text = 'One lamp,\nlit. “Two,” she said.';
        expect(
            unitsOfText(text, 'en').map(({ start, end, sentence }) => [
                text.slice(start, end),
                sentence,
            ]),
        ).toEqual([
            ['One', 0],
            ['lamp,', 0],
            ['lit.', 0],
            ['“Two,”', 1],
            ['she', 1],
            ['said.', 1],
        ]);
    });
    test('a language without spaces still has words', () => {
        const text = '灯台は港の外にある。誰も数えない。';
        const units = unitsOfText(text, 'ja');
        expect(units.length).toBeGreaterThan(4);
        expect(units.map(({ start, end }) => text.slice(start, end)).join('')).toBe(text);
        expect(units.at(-1)?.sentence).toBe(1);
    });
    test('also when it begins with a Latin abbreviation', () => {
        for (const text of [
            'PDF形式の文書を読む。次の文もある。',
            '「IARF」は団体です。',
            'WHO认为这很重要。',
        ])
            expect(unitsOfText(text, 'ja').length).toBeGreaterThan(3);
    });
    test('a language tag that nobody knows does no harm', () => {
        expect(unitsOfText('Two words', 'x_not-a-language')).toHaveLength(2);
    });
});

describe('what a box means', () => {
    test('on one line it is the words it touches', () => {
        expect(page(story).said(box(55, 26, 145, 32))).toBe('under the');
    });
    test('a stroke thinner than a line is enough, and the way of drawing does not matter', () => {
        expect(page(story).said(box(145, 30, 55, 29))).toBe('under the');
    });
    test('nearly all of a sentence on one line is the sentence', () => {
        expect(page(story).said(box(45, 4, 160, 12))).toBe('The lamp was out.');
    });
    test('over several lines it is the sentences that are at least half inside', () => {
        expect(page(story).said(box(40, 24, 200, 54))).toBe(
            'She read the page under the fifth lamp. It was about drains. Nobody had asked for it.',
        );
    });
    test('of a divided word either half is enough', () => {
        const divided: BoxPage = {
            lines: [
                { left: 0, right: 200, top: 0, bottom: 16 },
                { left: 0, right: 200, top: 20, bottom: 36 },
            ],
            words: [
                { left: 0, right: 90, line: 0, sentence: 0 },
                {
                    left: 100,
                    right: 200,
                    line: 0,
                    sentence: 0,
                    rest: [{ left: 0, right: 60, line: 1 }],
                },
                { left: 70, right: 200, line: 1, sentence: 0 },
            ],
        };
        expect(wordsInBox(divided, box(5, 24, 50, 30))).toEqual([1]);
        expect(wordsInBox(divided, box(110, 4, 190, 10))).toEqual([1]);
    });
    test('beside the text there is nothing', () => {
        expect(page(story).said(box(10, 300, 200, 400))).toBe('');
        expect(wordsInBox({ lines: [], words: [] }, box(0, 0, 10, 10))).toEqual([]);
    });
    test('a stroke in the margin beside several lines means these lines', () => {
        const { said } = page(story);
        expect(said(box(420, 24, 430, 54))).toBe(said(box(40, 24, 200, 54)));
        expect(said(box(420, 24, 430, 34))).toBe('');
    });
    test('of two columns it is the one in which it began', () => {
        const here = page(story).made;
        const there = page(story, { left: 500 }).made;
        const both: BoxPage = {
            lines: [...here.lines, ...there.lines],
            words: [
                ...here.words,
                ...there.words.map((word) => ({
                    ...word,
                    line: word.line + here.lines.length,
                    sentence: word.sentence + 10,
                })),
            ],
        };
        const chosen = wordsInBox(both, box(520, 24, 60, 54));
        expect(chosen.length).toBeGreaterThan(0);
        expect(chosen.every((index) => index >= here.words.length)).toBe(true);
    });
    test('where a highlight is one range, whatever stands in between is part of it', () => {
        const rows = ['One. A very long tail that', 'goes on and on. Two is here.'];
        const [first, last] = [0, unitsOfText(rows.join(' '), 'en').length - 1];
        const chosen = wordsInBox(page(rows, { isOneRange: true }).made, box(0, 2, 270, 34));
        expect(chosen).toEqual(Array.from({ length: last - first + 1 }, (_, nth) => nth));
    });
    test('the rest of a sentence on another page is not filled up without end', () => {
        const { made } = page(['a b c d', 'e f g h']);
        const far = Array.from({ length: 40 }, () => ({
            left: 0,
            right: 0,
            line: -1,
            sentence: 0,
        }));
        expect(wordsInBox({ ...made, words: [...made.words, ...far] }, box(0, 0, 70, 36))).toEqual(
            made.words.map((_, index) => index),
        );
    });
});

describe('lines that stand beside each other', () => {
    /** A large first letter, two lines beside it, and one below. */
    const besideInitial = (full?: { left: number; right: number }): BoxPage => ({
        lines: [
            { left: 0, right: 40, top: 0, bottom: 40 },
            { left: 50, right: 350, top: 0, bottom: 18 },
            { left: 50, right: 350, top: 20, bottom: 38 },
            { left: 0, right: 350, top: 40, bottom: 58 },
        ].map((line) => ({ ...line, ...(full && { full }) })),
        words: [
            { left: 0, right: 40, line: 0, sentence: 0 },
            ...[1, 2, 3].flatMap((line) =>
                [50, 150, 250].map((left) => ({ left, right: left + 90, line, sentence: 0 })),
            ),
        ],
    });
    test('two lines beside a large first letter are two lines', () => {
        const drawn = box(300, 45, 260, 5);
        // Upwards from the last line: the sides do not count.
        expect(wordsInBox(besideInitial(), drawn)).toHaveLength(10);
        expect(
            wordsInBox(besideInitial({ left: 0, right: 350 }), box(20, 5, 300, 35)),
        ).toHaveLength(10);
    });
    test('the cells of a row are one line, and the sides count', () => {
        const cells = [0, 100, 200].map((left) => ({ left, right: left + 80, top: 0, bottom: 18 }));
        const table: BoxPage = {
            lines: cells.map((cell) => ({ ...cell, full: cell })),
            words: cells.map(({ left, right }, line) => ({ left, right, line, sentence: line })),
        };
        expect(wordsInBox(table, box(5, 4, 170, 14))).toEqual([0, 1]);
    });
});
