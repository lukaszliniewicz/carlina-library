// Loopback-only acceptance of the marker: real layout, real touches, a chapter in a frame without scripts.
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from '@playwright/test';

const root = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const { build } = createRequire(
    process.env.READER_BROWSER_TOOLCHAIN || new URL('../package.json', import.meta.url),
)('esbuild');
const { outputFiles } = await build({
    stdin: {
        contents: `
            import { readEpubMarkerPage } from './src/components/reader/readerEpubMarker';
            import { createMarkerGlass } from './src/components/reader/readerMarkerGlass';
            import { readPdfMarkerPage } from './src/components/reader/readerPdfMarker';
            import { textContentFromZones } from './src/components/reader/djvu/djvuText';
            import { getDocument, TextLayer } from 'pdfjs-dist';
            import * as pdfjsWorker from 'pdfjs-dist/build/pdf.worker.mjs';
            Object.assign(window, {
                pdfjsWorker,
                getDocument,
                readEpubMarkerPage,
                createMarkerGlass,
                readPdfMarkerPage,
                textContentFromZones,
                TextLayer,
            });`,
        resolveDir: root,
    },
    bundle: true,
    format: 'iife',
    write: false,
    logLevel: 'silent',
    define: { 'import.meta.url': '"http://127.0.0.1/"' },
});
const textLayerCss = await readFile(
    path.join(root, 'node_modules/react-pdf/dist/Page/TextLayer.css'),
    'utf8',
);
// What the reader's own shadow tree says about the layers of a page.
const app = await readFile(path.join(root, 'src/index.tsx'), 'utf8');
const readerCss = [
    /resetStyle\.textContent = `([^`]+)`/.exec(app)[1],
    ...(await readFile(path.join(root, 'src/index.css'), 'utf8')).match(
        /^\.free-library-app-scope\s+\.react-pdf__Page[^{}]*\{[^}]*\}/gm,
    ),
].join('\n');

/** A page that is stored turned: PDF.js turns its picture, and the layer of its text as a whole. */
const turnedPdf = (turn) => {
    const lines = [
        'Every evening somebody counted',
        'the lamps. There were forty.',
        'Nobody asked.',
    ];
    // Turned back in the file, so that it reads upright. Each line begins 40 from the left, 60 and more below the top.
    const place = {
        90: (y) => `0 1 -1 0 ${y} 40`,
        180: (y) => `-1 0 0 -1 300 ${y}`,
        270: (y) => `0 -1 1 0 ${200 - y} 300`,
    }[turn];
    const text = lines
        .map((line, index) => `BT /F1 12 Tf ${place(60 + index * 16)} Tm (${line}) Tj ET`)
        .join('\n');
    const objects = [
        '<</Type/Catalog/Pages 2 0 R>>',
        '<</Type/Pages/Kids[3 0 R]/Count 1>>',
        `<</Type/Page/Parent 2 0 R/MediaBox[0 0 ${turn === 180 ? '340 200' : '200 340'}]/Rotate ${turn}/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>`,
        `<</Length ${text.length}>>\nstream\n${text}\nendstream`,
        '<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>',
    ];
    return `%PDF-1.4\n${objects.map((object, index) => `${index + 1} 0 obj${object}endobj\n`).join('')}trailer<</Root 1 0 R>>`;
};

const chapter = `<html lang="en"><head><style>
    body { margin: 0; padding: 10px; font: 16px/24px serif; }
    .cap { float: left; font-size: 48px; line-height: 44px; }
</style></head><body>
    <p id="first"><span class="cap">E</span>very evening somebody counted the lamps along the harbour wall. There were
    forty-one of them. The council paid for forty, because the last one stood on a rock that nobody could agree about.
    A lamp that nobody owns still ought to be lit.</p>
    <p id="verse">The lamp was out,<br>the water lay still,<br>and nobody spoke.</p>
    <table><tr><td id="cell">Lamps</td><td>forty-one</td></tr></table>
    <p id="ja" lang="ja"><ruby>漢<rt>かん</rt>字<rt>じ</rt></ruby>を読む人がいる。灯台は港の外にある。</p>
    <p>Mark only <b id="three">these three words</b> here, and tap <a id="link" href="#first">this</a>.</p>
</body></html>`;

const browser = await chromium.launch({ headless: true });
try {
    const page = await browser.newPage({
        viewport: { width: 390, height: 700 },
        hasTouch: true,
        isMobile: true,
    });
    await page.setContent(
        '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0}#stage,#glass,iframe{position:absolute;inset:0;width:100%;height:100%;border:0}#glass{touch-action:pinch-zoom}</style><div id="stage"><iframe sandbox="allow-same-origin"></iframe><div id="glass"></div></div>',
    );
    await page.addScriptTag({ content: outputFiles[0].text });
    await page.evaluate(async (html) => {
        const frame = document.querySelector('iframe');
        await new Promise((resolve) => {
            frame.onload = resolve;
            frame.srcdoc = html;
        });
        window.marked = [];
        window.taps = 0;
        const glass = document.getElementById('glass');
        window.createMarkerGlass(glass, {
            read: () =>
                window.readEpubMarkerPage(
                    [{ document: frame.contentDocument }],
                    glass.getBoundingClientRect(),
                    (_, range, text) => ({ text, range: range.toString() }),
                ),
            mark: async (words, on) => window.marked.push(on.select(words)),
            miss: (why) => window.marked.push(why),
            tap: () => window.taps++,
        });
    }, chapter);
    const cdp = await page.context().newCDPSession(page);
    const touch = (type, x, y) =>
        cdp.send('Input.dispatchTouchEvent', {
            type,
            touchPoints: type === 'touchEnd' ? [] : [{ x, y }],
        });
    const boxOf = (id) =>
        page.evaluate((name) => {
            const { left, top, right, bottom } = document
                .querySelector('iframe')
                .contentDocument.getElementById(name)
                .getBoundingClientRect();
            return { left, top, right, bottom };
        }, id);
    const drag = async (startX, startY, endX, endY) => {
        const before = await page.evaluate(() => window.marked.length);
        await touch('touchStart', startX, startY);
        for (let step = 1; step <= 6; step++)
            await touch(
                'touchMove',
                startX + ((endX - startX) * step) / 6,
                startY + ((endY - startY) * step) / 6,
            );
        await touch('touchEnd');
        const answers = await page.evaluate((from) => window.marked.slice(from), before);
        assert.equal(answers.length, 1, 'one box, one answer');
        return answers[0];
    };

    const first = await boxOf('first');
    // From the middle of the second line to the middle of the last: rough on both sides.
    const passage = await drag(
        first.left + 120,
        first.top + 30,
        first.left + 220,
        first.bottom - 8,
    );
    assert.match(passage.text, /^There were forty-one of them\. The council .* ought to be lit\.$/);
    // The kept text and the range in the chapter are the same words.
    assert.equal(passage.range.replace(/\s+/g, ' '), passage.text);

    const three = await boxOf('three');
    const words = await drag(three.left + 3, three.top + 9, three.right - 3, three.top + 13);
    assert.equal(words.text, 'these three words');

    const verse = await boxOf('verse');
    const lines = await drag(verse.left + 5, verse.top + 5, verse.left + 90, verse.bottom - 5);
    assert.equal(lines.text, 'The lamp was out, the water lay still, and nobody spoke.');

    const cell = await boxOf('cell');
    assert.equal(
        (await drag(cell.left + 3, cell.top + 5, cell.left + 110, cell.bottom - 5)).text,
        'Lamps forty-one',
    );

    // The small reading above the word is neither kept nor in the way.
    const ja = await boxOf('ja');
    assert.equal(
        (await drag(ja.left + 2, ja.bottom - 14, ja.right - 4, ja.bottom - 8)).text,
        '漢字を読む人がいる。灯台は港の外にある。',
    );

    assert.equal(await drag(20, 660, 200, 690), 'beside');
    // At once after a fast drag: a browser that took the drag for scrolling would keep this tap to itself.
    const link = await boxOf('link');
    const before = await page.evaluate(() => window.marked.length);
    await touch('touchStart', link.left + 8, link.top + 10);
    await touch('touchEnd');
    await page.waitForFunction(() => window.taps === 1);
    assert.equal(await page.evaluate(() => window.marked.length), before);
    console.log('ok - the marker: passages, words, verse, tables, readings, empty places and taps');

    // The invisible text of PDF.js over two sheets that scroll, the second one from the boxes of a DjVu scan.
    await page.setContent(
        `<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><style>${textLayerCss}
        body{margin:0}#view{position:absolute;inset:0;overflow:auto}#pages{position:relative}
        [data-page-number]{position:relative;width:390px;height:600px;--total-scale-factor:1}
        #glass{position:absolute;inset:0;z-index:20;overflow:hidden;touch-action:pinch-zoom;user-select:none}
        </style><div id="view"><div id="pages"></div></div>`,
    );
    await page.addScriptTag({ content: outputFiles[0].text });
    await page.evaluate(async () => {
        const run = (str, x, y, size = 10, width = str.length * size * 0.45) => ({
            str,
            dir: 'ltr',
            transform: [size, 0, 0, size, x, 600 - y],
            width,
            height: size,
            fontName: 'f',
            hasEOL: false,
        });
        const typeset = {
            lang: null,
            styles: { f: { fontFamily: 'serif', ascent: 0.8, descent: -0.2, vertical: false } },
            items: [
                run('12 The Harbour Quarterly', 30, 40),
                run('Every evening somebody coun-', 30, 80, 10, 150),
                run('ted all the lamps. There were', 30, 92, 10, 150),
                run('forty of them.', 30, 104, 10, 70),
                run('3', 100, 101, 6, 3),
                run('Nobody knew why that was so', 210, 80, 10, 150),
                run('and nobody had ever asked.', 210, 92, 10, 150),
                {
                    ...run('deposited in the harbour', 14, 500),
                    transform: [0, 10, -10, 0, 14, 100],
                },
            ],
        };
        // Each box is as high as its letters look, and the line is a little askew.
        let x = 30;
        const zones = 'No one ever saw an oar. She lit the lamp.'.split(' ').map((t, index) => {
            const isLow = /^(one|ever|saw|an|oar\.)$/.test(t);
            const zone = {
                t,
                x,
                y: 90 + index * 0.5 + (isLow ? 4 : 0),
                w: t.length * 5,
                h: isLow ? 6 : 10,
            };
            x += t.length * 5 + 9;
            return zone;
        });
        const scan = window.textContentFromZones({ dpi: 72, height: 600, zones }, 0);
        const pages = document.getElementById('pages');
        for (const [index, textContentSource] of [typeset, scan].entries()) {
            const sheet = document.createElement('div');
            sheet.dataset.pageNumber = String(index + 1);
            const layer = document.createElement('div');
            layer.className = 'textLayer';
            sheet.append(layer);
            pages.append(sheet);
            await new window.TextLayer({
                container: layer,
                textContentSource,
                viewport: {
                    scale: 1,
                    rotation: 0,
                    rawDims: { pageWidth: 390, pageHeight: 600, pageX: 0, pageY: 0 },
                },
            }).render();
            const end = document.createElement('div');
            end.className = 'endOfContent';
            layer.append(end);
        }
        const glass = document.createElement('div');
        glass.id = 'glass';
        pages.append(glass);
        window.marked = [];
        window.createMarkerGlass(glass, {
            read: (begins) =>
                window.readPdfMarkerPage(
                    document.getElementById('view'),
                    begins,
                    (text, areas, sheet) => ({ text, areas, page: sheet.dataset.pageNumber }),
                ),
            mark: async (words, on) => window.marked.push(on.select(words)),
            miss: (why) => window.marked.push(why),
            tap: () => {},
        });
    });
    const left = await drag(60, 74, 150, 100);
    assert.equal(
        left.text,
        'Every evening somebody counted all the lamps. There were forty of them.',
    );
    assert.equal(left.page, '1');
    // One area a line, on the letters: the painted highlight is made of these.
    assert.equal(left.areas.length, 3);
    assert.ok(Math.abs(left.areas[0].left - 30) < 2 && Math.abs(left.areas[0].right - 180) < 2);
    assert.ok(left.areas[0].top < 74 && left.areas[0].bottom > 80 && left.areas[0].bottom < 86);
    // Beyond the gap, but not over the other column.
    assert.equal((await drag(60, 74, 240, 100)).text, left.text);
    assert.equal(
        (await drag(230, 74, 340, 90)).text,
        'Nobody knew why that was so and nobody had ever asked.',
    );
    const scrolled = () => page.evaluate(() => document.getElementById('view').scrollTop);
    const two = (type, y) =>
        cdp.send('Input.dispatchTouchEvent', {
            type,
            touchPoints:
                type === 'touchEnd'
                    ? []
                    : [
                          { x: 150, y, id: 0 },
                          { x: 220, y, id: 1 },
                      ],
        });
    const marks = await page.evaluate(() => window.marked.length);
    await two('touchStart', 600);
    for (let step = 1; step <= 12; step++) await two('touchMove', 600 - step * 25);
    await two('touchEnd');
    await page.waitForFunction(() => document.getElementById('view').scrollTop > 100);
    assert.equal(await page.evaluate(() => window.marked.length), marks);
    await page.mouse.move(200, 300);
    await page.mouse.wheel(0, 2000);
    await page.waitForFunction(() => document.getElementById('view').scrollTop >= 500);
    const at = 600 - (await scrolled()) + 95;
    const scan = await drag(45, at, 140, at + 4);
    assert.equal(scan.page, '2');
    assert.match(scan.text, /^one ever saw/);
    assert.equal(
        (await drag(28, at, 380, at + 4)).text,
        'No one ever saw an oar. She lit the lamp.',
    );
    console.log(
        'ok - the marker on PDF and DjVu text: columns, divided words, scans and scrolling',
    );

    for (const turn of [90, 180, 270]) {
        await page.setContent(
            '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0}</style><div id="host" class="free-library-reader-host"></div>',
        );
        await page.addScriptTag({ content: outputFiles[0].text });
        const sizes = await page.evaluate(
            async ({ css, data, turn }) => {
                const shadow = document.getElementById('host').attachShadow({ mode: 'open' });
                // As react-pdf builds it. Its own styles do not reach into the reader's tree, and so they are missing here.
                shadow.innerHTML = `<style>${css}</style><div id="row" class="free-library-app-scope" style="position:relative;font:16px/24px serif">
                <div class="react-pdf__Page" data-page-number="1" style="--scale-round-x:1px;--scale-round-y:1px;--total-scale-factor:1">
                    <canvas class="react-pdf__Page__canvas" width="340" height="200"></canvas>
                    <div class="react-pdf__Page__textContent textLayer"></div>
                    <div class="react-pdf__Page__annotations annotationLayer" data-main-rotation="${turn}">
                        <section class="norotate" style="left:25%;top:25%;width:30px;height:10px"></section>
                    </div>
                </div>
                <div id="glass" style="position:absolute;inset:0;z-index:20;touch-action:pinch-zoom"></div>
            </div>`;
                const pdf = await window.getDocument({ data: new TextEncoder().encode(data) })
                    .promise;
                const sheet = await pdf.getPage(1);
                const layer = shadow.querySelector('.textLayer');
                await new window.TextLayer({
                    container: layer,
                    textContentSource: await sheet.getTextContent(),
                    viewport: sheet.getViewport({ scale: 1 }),
                }).render();
                layer.append(
                    Object.assign(document.createElement('div'), { className: 'endOfContent' }),
                );
                const row = shadow.getElementById('row');
                window.marked = [];
                window.createMarkerGlass(shadow.getElementById('glass'), {
                    read: (begins) =>
                        window.readPdfMarkerPage(row, begins, (text, areas) => ({ text, areas })),
                    mark: async (words, on) => window.marked.push(on.select(words)),
                    miss: (why) => window.marked.push(why),
                    tap: () => {},
                });
                return [row, shadow.querySelector('.react-pdf__Page')].map(
                    (element) => element.getBoundingClientRect().height,
                );
            },
            { css: readerCss, data: turnedPdf(turn), turn },
        );
        // A note that must not be turned with its page is still as wide as it was.
        const note = await page.evaluate(() => {
            const { width, height } = document
                .getElementById('host')
                .shadowRoot.querySelector('.norotate')
                .getBoundingClientRect();
            return [width, height].map(Math.round);
        });
        assert.deepEqual(note, [30, 10]);
        // Highlights are painted as shares of the row, and measured as shares of the page.
        assert.deepEqual(sizes, [200, 200]);
        const turned = await drag(50, 56, 120, 60);
        assert.equal(turned.text, 'Every evening');
        // The baseline of that line is 60 below the edge.
        assert.ok(turned.areas[0].top > 44 && turned.areas[0].bottom < 66);
        assert.equal(
            (await drag(60, 52, 160, 78)).text,
            'Every evening somebody counted the lamps. There were forty.',
        );
    }
    console.log('ok - the marker on pages that are stored turned, in the styles of the reader');
} finally {
    await browser.close();
}
