import { afterEach, beforeEach, expect, test } from '@jest/globals';
import { wordsInBox } from '../readerBoxWords';
import { readPdfMarkerPage } from '../readerPdfMarker';
import type { ReaderTextSelectionState } from '../readerSelection';

/** A run of letters, 10 wide each: its text, where it begins, how high it is, and what else is special about it. */
type Run = [text: string, left: number, top: number, more?: RunOptions];
interface RunOptions {
    height?: number;
    width?: number;
    turned?: number;
    dir?: string;
    /** As the search leaves it: with an element inside. */
    html?: string;
}

const originals = {
    rects: Object.getOwnPropertyDescriptor(Range.prototype, 'getClientRects'),
    box: Object.getOwnPropertyDescriptor(Element.prototype, 'getBoundingClientRect'),
};
const edgesOf = (element: Element) =>
    new DOMRect(
        ...((element.getAttribute('data-box') ?? '0,0,0,0').split(',').map(Number) as [number]),
    );
beforeEach(() => {
    Reflect.set(Element.prototype, 'getBoundingClientRect', function box(this: Element) {
        return edgesOf(this);
    });
    Reflect.set(Range.prototype, 'getClientRects', function rects(this: Range) {
        const span = this.startContainer.parentElement?.closest('[role="presentation"]');
        if (!span) return [];
        const before = document.createRange();
        before.setStart(span, 0);
        before.setEnd(this.startContainer, this.startOffset);
        const from = before.toString().length;
        const { left, top, width, height } = edgesOf(span);
        const letters = this.toString().length;
        return height > width
            ? [new DOMRect(left, top + from * 10, width, letters * 10)]
            : [new DOMRect(left + from * 10, top, letters * 10, height)];
    });
});
afterEach(() => {
    if (originals.rects) Object.defineProperty(Range.prototype, 'getClientRects', originals.rects);
    else Reflect.deleteProperty(Range.prototype, 'getClientRects');
    if (originals.box)
        Object.defineProperty(Element.prototype, 'getBoundingClientRect', originals.box);
    document.body.innerHTML = '';
});

const sheet = (runs: Run[], { number = 1, left = 0, isReady = true } = {}) => {
    const page = document.createElement('div');
    page.setAttribute('data-page-number', String(number));
    page.setAttribute('data-box', `${left},0,1000,1000`);
    const layer = document.createElement('div');
    layer.className = 'textLayer';
    for (const [
        text,
        at,
        top,
        { height = 20, width, turned = 0, dir = 'ltr', html } = {},
    ] of runs) {
        const span = document.createElement('span');
        span.setAttribute('role', 'presentation');
        span.dir = dir;
        if (turned) span.style.transform = `rotate(${turned}deg)`;
        if (html) span.innerHTML = html;
        else span.textContent = text;
        const long = width ?? text.length * 10;
        span.setAttribute(
            'data-box',
            (turned ? [left + at, top, height, long] : [left + at, top, long, height]).join(),
        );
        layer.append(span);
    }
    if (isReady)
        layer.append(Object.assign(document.createElement('div'), { className: 'endOfContent' }));
    page.append(layer);
    return page;
};

const read = (sheets: HTMLElement[], begins = { x: 0, y: 0 }) => {
    const view = document.createElement('div');
    view.append(...sheets);
    document.body.append(view);
    return readPdfMarkerPage(view, begins, (text, areas, on) => ({
        ...({} as ReaderTextSelectionState),
        selected_text: text,
        locator: { on: on.getAttribute('data-page-number'), areas },
    }));
};
const pageOf = (runs: Run[]) => {
    const page = read([sheet(runs)]);
    if (typeof page === 'string') throw new Error(page);
    return page;
};
const everything = (runs: Run[]) => {
    const page = pageOf(runs);
    return page.select(page.words.map((_, index) => index))?.selected_text;
};
/** The words, with a line between two sentences. */
const sentences = (runs: Run[]) => {
    const page = pageOf(runs);
    const said: string[] = [];
    page.words.forEach((word, index) => {
        const isNew = page.words[index - 1]?.sentence !== word.sentence;
        const text = page.select([index])?.selected_text ?? '';
        if (isNew) said.push(text);
        else said[said.length - 1] += ` ${text}`;
    });
    return said;
};

test('runs on one line are one line, with a space where there is a gap', () => {
    const page = pageOf([
        ['The l', 0, 0],
        ['amps', 50, 0],
        [' ', 90, 0],
        ['were', 100, 0],
        ['lit.', 145, 0],
    ]);
    expect(page.lines).toHaveLength(1);
    expect(page.select([0, 1, 2, 3])?.selected_text).toBe('The lamps were lit.');
    expect(page.words[1]).toMatchObject({ left: 40, right: 90 });
});

test('recognised words of unequal height stay on their line, also with wide gaps', () => {
    const page = pageOf([
        ['Nobody', 0, 0],
        ['ever', 80, 6, { height: 10 }],
        ['saw', 140, 6, { height: 10 }],
        ['an', 190, 6, { height: 10 }],
        ['oar.', 240, 6, { height: 10 }],
        ['The next', 300, 200, { height: 17 }],
    ]);
    expect(page.lines).toHaveLength(2);
    expect(page.lines[0]).toMatchObject({ left: 0, right: 280 });
});

test('a sentence goes on over the lines of a paragraph, and stops at its end', () => {
    expect(
        sentences([
            ['A heading here', 0, 0],
            ['Somebody counted the lamps along', 0, 24],
            ['the wall. Nobody had asked for', 0, 48],
            ['it', 0, 72],
            ['Another paragraph without a sign', 0, 96],
        ]),
    ).toEqual([
        'A heading here',
        'Somebody counted the lamps along the wall.',
        'Nobody had asked for it',
        'Another paragraph without a sign',
    ]);
});

test('letters of another size, more room and a point in a list begin something new', () => {
    const line = 'every one of these is as long';
    expect(
        sentences([
            [line, 0, 0],
            [line, 0, 24],
            [line, 0, 48],
            // Half a line more than between the others.
            [line, 0, 86],
            [line, 0, 110, { height: 26 }],
            [line, 0, 140],
            [`• ${line}`, 0, 164],
        ]),
    ).toEqual([[line, line, line].join(' '), line, line, line, `• ${line}`]);
});

test('a word that is divided at the end of a line becomes whole, and forty-one keeps its hyphen', () => {
    const runs: Run[] = [
        ['Forty-one lamps, and a grand-', 0, 0],
        ['mother who lit forty-', 0, 24],
        ['one of them.', 0, 48],
    ];
    expect(everything(runs)).toBe('Forty-one lamps, and a grandmother who lit forty-one of them.');
    const words = pageOf(runs).words.filter(({ rest }) => rest?.length);
    expect(words).toMatchObject([
        { line: 0, rest: [{ left: 0, right: 60, line: 1 }] },
        { line: 1, rest: [{ left: 0, right: 30, line: 2 }] },
    ]);
    // Some files begin a line with a space.
    const [word, next] = pageOf([
        ['grand-', 0, 0],
        [' mother lit', 0, 24],
    ]).words;
    expect(word).toMatchObject({ rest: [{ left: 10, right: 70, line: 1 }] });
    expect(next).toMatchObject({ left: 80, right: 110 });
});

test('a hyphen that stands for a part of a word is no divided word', () => {
    expect(
        everything([
            ['Haupt-', 0, 0],
            ['und Nebenlampen', 0, 24],
        ]),
    ).toBe('Haupt- und Nebenlampen');
    expect(
        everything([
            ['It was under-', 0, 0],
            ['oriented at first', 0, 24],
        ]),
    ).toBe('It was underoriented at first');
});

test('a scan is a scan at any size', () => {
    const heights = [14, 20, 15, 19, 14, 21, 16, 20, 13, 18];
    const linesAt = (scale: number) =>
        pageOf(
            heights.map((height, index): Run => [
                'word',
                index * 70 * scale,
                (21 - height) * scale,
                { height: height * scale, width: 40 * scale },
            ]),
        ).lines.length;
    expect([1, 0.5, 0.2, 0.1].map(linesAt)).toEqual([1, 1, 1, 1]);
});

test('the figure of a footnote leaves with the sentence before it, an exponent does not', () => {
    expect(
        sentences([
            ['It was lit.', 0, 0],
            ['12', 110, 0, { height: 12 }],
            [' There were 10', 130, 0],
            ['6', 270, 0, { height: 12 }],
            [' moths.', 280, 0],
        ]),
    ).toEqual(['It was lit.', 'There were 106 moths.']);
    const after = (text: string) =>
        everything([
            [text, 0, 0],
            ['2', text.length * 10, 0, { height: 12 }],
            [' lamps', text.length * 10 + 10, 0],
        ]);
    expect(after('all (x+y)')).toBe('all (x+y)2 lamps');
    expect(after('(It was lit.)')).toBe('(It was lit.) lamps');
    expect(after('“lit”')).toBe('“lit” lamps');
});

test('Japanese lines are joined without a space', () => {
    expect(
        everything([
            ['灯台は港の', 0, 0],
            ['外にある。', 0, 24],
        ]),
    ).toBe('灯台は港の外にある。');
    // Whatever stands between the letters at the break.
    expect(
        everything([
            ['港の壁に沿って、', 0, 0],
            ['「灯台」は全部で10', 0, 24],
            ['個あった。次のランナー', 0, 48],
            ['が来た。', 0, 72],
        ]),
    ).toBe('港の壁に沿って、「灯台」は全部で10個あった。次のランナーが来た。');
    expect(
        everything([
            ['They call it 港', 0, 0],
            ['in the harbour', 0, 24],
        ]),
    ).toBe('They call it 港 in the harbour');
});

test('a match of the search inside a word changes nothing', () => {
    const page = pageOf([['Two harbours here', 0, 0, { html: 'Two <mark>harbour</mark>s here' }]]);
    expect(page.words).toHaveLength(3);
    expect(page.words[1]).toMatchObject({ left: 40, right: 120 });
});

test('a stamp along the margin is no part of the text, and a page that lies on its side is read on its side', () => {
    expect(
        everything([
            ['deposited', 0, 200, { turned: -90 }],
            ['Only this is the text.', 100, 0],
        ]),
    ).toBe('Only this is the text.');
    const page = pageOf([
        ['Down the page', 300, 0, { turned: 90 }],
        ['it goes.', 276, 0, { turned: 90 }],
    ]);
    expect(page.isVertical).toBe(true);
    expect(page.lines[0]).toMatchObject({ left: 0, right: 130, top: 300, bottom: 320 });
    const chosen = page.select([0, 1, 2, 3, 4]);
    expect(chosen?.selected_text).toBe('Down the page it goes.');
    expect(chosen?.locator).toEqual({
        on: '1',
        areas: [
            { left: 300, top: 0, right: 320, bottom: 130 },
            { left: 276, top: 0, right: 296, bottom: 80 },
        ],
    });
});

test('a box belongs to the sheet on which it begins', () => {
    const sheets = () => [
        sheet([['On the left.', 0, 0]], { number: 4 }),
        sheet([['On the right.', 0, 0]], { number: 5, left: 1000 }),
    ];
    const on = (x: number) => {
        const page = read(sheets(), { x, y: 10 });
        document.body.innerHTML = '';
        return typeof page === 'string' ? page : page.select([0])?.locator;
    };
    expect(on(20)).toMatchObject({ on: '4' });
    expect(on(1020)).toMatchObject({ on: '5' });
    // Beside both.
    expect(on(2300)).toMatchObject({ on: '5' });
});

test('a sheet whose text is on its way is another matter than a picture', () => {
    expect(read([sheet([], { isReady: false })])).toBe('loading');
    expect(read([])).toBe('loading');
    expect(read([sheet([[' ', 0, 0]])])).toBe('no-text');
});

test('two columns and a table, from the page to the words under a box', () => {
    const page = pageOf([
        ['The heading goes over both of them here', 0, 0],
        ['On the left somebody', 0, 40],
        ['counted all of them.', 0, 64],
        ['Yes.', 0, 88],
        ['On the right nobody', 240, 40],
        ['knew of any of them.', 240, 64],
        ['Monday', 0, 160],
        ['forty', 120, 160],
        ['lit', 240, 160],
    ]);
    const said = (startX: number, startY: number, endX: number, endY: number) =>
        page.select(wordsInBox(page, { startX, startY, endX, endY }))?.selected_text;
    expect(said(5, 42, 190, 82)).toBe('On the left somebody counted all of them.');
    // Over the edge, as a thumb does it.
    expect(said(5, 42, 300, 82)).toBe('On the left somebody counted all of them.');
    expect(said(5, 42, 430, 82)).toBe(
        'On the left somebody counted all of them. On the right nobody knew of any of them.',
    );
    // From the heading down: the column under the box, and beside the page the nearest one.
    expect(said(250, 5, 430, 82)).toBe(
        'The heading goes over both of them here On the right nobody knew of any of them.',
    );
    expect(said(5, 164, 270, 174)).toBe('Monday forty lit');
    expect(said(5, 164, 60, 174)).toBe('Monday');
});
