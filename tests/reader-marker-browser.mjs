// Loopback-only acceptance of the marker: real layout, real touches, a chapter in a frame without scripts.
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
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
            Object.assign(window, { readEpubMarkerPage, createMarkerGlass });`,
        resolveDir: root,
    },
    bundle: true,
    format: 'iife',
    write: false,
    logLevel: 'silent',
});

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
        await touch('touchStart', startX, startY);
        for (let step = 1; step <= 6; step++)
            await touch(
                'touchMove',
                startX + ((endX - startX) * step) / 6,
                startY + ((endY - startY) * step) / 6,
            );
        await touch('touchEnd');
        return page.evaluate(() => window.marked.at(-1));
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
} finally {
    await browser.close();
}
