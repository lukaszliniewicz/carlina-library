/* eslint-disable prettier/prettier -- tests/*.mjs keep the repository's four-space Prettier style */
/* global getComputedStyle, MouseEvent */
// Real-browser DjVu reader regression (tests only).
// Loopback only: real ReaderView bundle, real djvu-rs wasm worker, real fixture.
import assert from 'node:assert/strict';
import { writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from '@playwright/test';
import { directory, startDjvuServer } from './fixtures/djvu/browser-harness.mjs';

const log = (message) => process.stdout.write(`${message}\n`);
const server = await startDjvuServer();
const browser = await chromium.launch({ headless: true });
const failures = [];
const passes = [];
const errors = [];
const check = async (name, fn) => {
    try {
        const detail = await fn();
        passes.push({ name, detail: detail ?? null });
        log(`ok - ${name}`);
    } catch (error) {
        failures.push({ name, error: String(error?.message || error).slice(0, 2000) });
        log(`not ok - ${name}: ${String(error?.message || error).slice(0, 400)}`);
    }
};

try {
    const page = await browser.newPage({
        viewport: { width: 1280, height: 900 },
        reducedMotion: 'reduce',
    });
    page.setDefaultTimeout(20000);
    page.on('pageerror', (error) => errors.push(error.message));
    const consoleMessages = [];
    page.on('console', (message) => consoleMessages.push(message.text()));
    await page.goto(`${server.origin}/reader/1`);
    await page.waitForFunction(
        () => {
            const shadow = document.getElementById('root')?.shadowRoot;
            const canvas = shadow?.querySelector(
                '[data-reader-page-number="1"] canvas.react-pdf__Page__canvas',
            );
            return (
                Boolean(canvas) &&
                canvas.width > 100 &&
                getComputedStyle(canvas).visibility === 'visible' &&
                Boolean(shadow.querySelector('[data-reader-page-number="1"] .textLayer span'))
            );
        },
        null,
        { timeout: 30000 },
    );
    await page.waitForFunction(
        () =>
            window.__pdfShadowStylesReady !== undefined &&
            window.__pdfLayerStylesReady !== undefined,
        null,
        { timeout: 15000 },
    );

    const readCanvas = () =>
        page.evaluate(() => {
            const shadow = document.getElementById('root')?.shadowRoot;
            if (!shadow) {
                return null;
            }
            const pageElement = shadow.querySelector('[data-reader-page-number="1"]');
            const canvas = pageElement?.querySelector('canvas.react-pdf__Page__canvas');
            if (!canvas || canvas.width < 10 || canvas.height < 10) {
                return null;
            }
            const image = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height);
            let dark = 0;
            let light = 0;
            for (let index = 0; index < image.data.length; index += 4) {
                if (
                    image.data[index + 3] > 200 &&
                    image.data[index] < 80 &&
                    image.data[index + 1] < 80 &&
                    image.data[index + 2] < 80
                ) {
                    dark += 1;
                } else if (image.data[index + 3] > 200 && image.data[index] > 200) {
                    light += 1;
                }
            }
            return {
                width: canvas.width,
                height: canvas.height,
                dark,
                light,
                text: pageElement?.querySelector('.textLayer')?.textContent || '',
            };
        });

    await check('page 1 is drawn in the real reader (dark pixels on canvas)', async () => {
        const state = await readCanvas();
        assert.ok(state, 'page 1 canvas must exist');
        assert.ok(state.dark > 500, `page 1 must contain drawn dark pixels, saw ${state.dark}`);
        assert.ok(state.light > state.dark, 'the paper around the ink is light');
        assert.ok(state.width > 100 && state.height > 100, 'canvas has a real backing store');
        assert.ok(state.text.includes('Pelican'), 'hidden text layer is present');
        return { width: state.width, height: state.height, dark: state.dark };
    });

    // Where the word stands in the middle of its box, as a share of the page (tests/fixtures/djvu/make-fixtures.py).
    const wordPlace = (number, word) =>
        page.evaluate(
            ([wanted, text]) => {
                const shadow = document.getElementById('root').shadowRoot;
                const sheet = shadow.querySelector(`[data-reader-page-number="${wanted}"]`);
                const canvas = sheet.querySelector('canvas.react-pdf__Page__canvas');
                const span = [...sheet.querySelectorAll('.textLayer span')].find(
                    (element) => element.textContent.trim() === text,
                );
                const box = span.getBoundingClientRect();
                const whole = canvas.getBoundingClientRect();
                return {
                    x: (box.left + box.width / 2 - whole.left) / whole.width,
                    y: (box.top + box.height / 2 - whole.top) / whole.height,
                };
            },
            [number, word],
        );
    // The words are placed a moment after the page is drawn.
    const standsAt = async (number, word, x, y) => {
        let place;
        for (let attempt = 0; attempt < 50; attempt += 1) {
            place = await wordPlace(number, word);
            if (Math.abs(place.x - x) < 0.03 && Math.abs(place.y - y) < 0.03) return place;
            await page.waitForTimeout(100);
        }
        return assert.fail(`expected ${word} at ${x}, ${y}, found ${JSON.stringify(place)}`);
    };

    await check('the hidden words lie on the printed ones', async () => {
        await standsAt(1, 'Cobalt', 120 / 600, 322 / 800);
        return standsAt(1, 'Pelican', 123.5 / 600, 242 / 800);
    });

    await check(
        'selecting a word reads the selection and shows the selection toolbar',
        async () => {
            const selected = await page.evaluate(() => {
                const shadow = document.getElementById('root').shadowRoot;
                const span = Array.from(shadow.querySelectorAll('.textLayer span')).find(
                    (element) => element.textContent.trim() === 'Pelican',
                );
                if (!span) {
                    throw new Error('Pelican span missing');
                }
                const range = document.createRange();
                range.selectNodeContents(span);
                const view = span.ownerDocument.defaultView;
                const selection = shadow.getSelection
                    ? shadow.getSelection() || view.getSelection()
                    : view.getSelection();
                selection.removeAllRanges();
                selection.addRange(range);
                span.dispatchEvent(new MouseEvent('mouseup', { bubbles: true, composed: true }));
                return selection.toString();
            });
            assert.equal(selected.trim(), 'Pelican');
            await page
                .getByRole('toolbar', { name: 'Selected text actions' })
                .waitFor({ state: 'visible' });
            return { selected: selected.trim() };
        },
    );

    await check('the reader search finds a word on the DjVu page', async () => {
        await page.keyboard.press('Escape');
        await page
            .getByRole('button', { name: 'Search', exact: true })
            .filter({ visible: true })
            .first()
            .click();
        await page.getByRole('textbox', { name: 'Search book text' }).fill('Pelican');
        await page.getByRole('button', { name: 'Find', exact: true }).click();
        const results = page.getByRole('search');
        await results
            .getByRole('status')
            .filter({ hasText: '1 match' })
            .waitFor({ timeout: 30000 });
        assert.equal(await results.locator('li').count(), 1);
        await results.locator('li button').click();
        await page.waitForFunction(
            () =>
                Boolean(
                    document
                        .getElementById('root')
                        ?.shadowRoot?.querySelector('.fl-reader-search-hit-active'),
                ),
            null,
            { timeout: 15000 },
        );
        return { matches: 1 };
    });

    await check('turning to the rotated page shows a turned landscape page', async () => {
        await page.keyboard.press('Escape');
        const toolbar = page.getByRole('toolbar', { name: 'DjVu reader controls' });
        for (let turn = 0; turn < 2; turn += 1) {
            await toolbar.getByRole('button', { name: 'Next page', exact: true }).click();
        }
        await page.waitForFunction(
            () => {
                const shadow = document.getElementById('root')?.shadowRoot;
                const canvas = shadow?.querySelector(
                    '[data-reader-page-number="3"] canvas.react-pdf__Page__canvas',
                );
                return (
                    Boolean(canvas) &&
                    canvas.width > 100 &&
                    getComputedStyle(canvas).visibility === 'visible'
                );
            },
            null,
            { timeout: 30000 },
        );
        const state = await page.evaluate(() => {
            const shadow = document.getElementById('root').shadowRoot;
            const pageElement = shadow.querySelector('[data-reader-page-number="3"]');
            const canvas = pageElement?.querySelector('canvas.react-pdf__Page__canvas');
            if (!canvas) {
                return null;
            }
            const image = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height);
            let dark = 0;
            let light = 0;
            for (let index = 0; index < image.data.length; index += 4) {
                if (
                    image.data[index + 3] > 200 &&
                    image.data[index] < 80 &&
                    image.data[index + 1] < 80 &&
                    image.data[index + 2] < 80
                ) {
                    dark += 1;
                } else if (image.data[index + 3] > 200 && image.data[index] > 200) {
                    light += 1;
                }
            }
            const span = pageElement.querySelector('.textLayer span');
            return {
                width: canvas.width,
                height: canvas.height,
                dark,
                light,
                text: pageElement.querySelector('.textLayer')?.textContent || '',
                transform: span?.style.transform || '',
            };
        });
        assert.ok(state, 'rotated page canvas must exist');
        assert.ok(
            state.width > state.height,
            `rotated page must be landscape, got ${state.width}x${state.height}`,
        );
        assert.ok(state.dark > 500, `rotated page must draw, saw ${state.dark} dark pixels`);
        assert.ok(state.light > state.dark, 'the paper around the ink is light');
        assert.ok(state.text.includes('Rotated'), 'rotated page hidden text is present');
        assert.ok(
            /rotate\((?:-90|270)deg\)/.test(state.transform),
            `text must be turned to the left with its page, got ${state.transform}`,
        );
        await standsAt(3, 'Rotated', 242 / 800, 1 - 127.5 / 600);
        return state;
    });

    await check('a damaged DjVu file shows the reader error instead of waiting', async () => {
        const damagedPage = await browser.newPage({
            viewport: { width: 1280, height: 900 },
            reducedMotion: 'reduce',
        });
        damagedPage.setDefaultTimeout(20000);
        damagedPage.on('pageerror', (error) => errors.push(`damaged: ${error.message}`));
        await damagedPage.goto(`${server.origin}/reader/2`);
        await damagedPage.waitForFunction(
            () => {
                const text = document.getElementById('root')?.shadowRoot?.textContent || '';
                return (
                    text.includes('Could not load the book.') ||
                    text.includes('Unable to load this DjVu file.')
                );
            },
            null,
            { timeout: 30000 },
        );
        const message = await damagedPage.evaluate(
            () => document.getElementById('root')?.shadowRoot?.textContent || '',
        );
        assert.ok(
            message.includes('Could not load the book.') ||
                message.includes('Unable to load this DjVu file.'),
        );
        await damagedPage.close();
        return { message: "reader's ordinary error shown" };
    });

    await check('a page without wasm-unsafe-eval shows the error and logs why', async () => {
        const cspPage = await browser.newPage({
            viewport: { width: 1280, height: 900 },
            reducedMotion: 'reduce',
        });
        cspPage.setDefaultTimeout(20000);
        const cspMessages = [];
        cspPage.on('console', (message) => cspMessages.push(message.text()));
        cspPage.on('pageerror', (error) => errors.push(`csp: ${error.message}`));
        server.setStrictCsp(true);
        try {
            await cspPage.goto(`${server.origin}/reader/1?csp=strict`);
            await cspPage.waitForFunction(
                () => {
                    const text = document.getElementById('root')?.shadowRoot?.textContent || '';
                    return (
                        text.includes('Unable to load this DjVu file.') ||
                        text.includes('Could not load the book.')
                    );
                },
                null,
                { timeout: 30000 },
            );
            const clearMessage = cspMessages.find((message) =>
                message.includes("Add 'wasm-unsafe-eval' to the script-src directive."),
            );
            assert.ok(
                clearMessage,
                `console must explain the missing policy; saw ${JSON.stringify(cspMessages.filter((m) => m.includes('DjVu') || m.includes('WebAssembly')).slice(-5))}`,
            );
            return { console: clearMessage };
        } finally {
            server.setStrictCsp(false);
            await cspPage.close();
        }
    });

    await check('the colour fixture also draws with colour', async () => {
        const colourPage = await browser.newPage({
            viewport: { width: 1280, height: 900 },
            reducedMotion: 'reduce',
        });
        colourPage.setDefaultTimeout(20000);
        colourPage.on('pageerror', (error) => errors.push(`colour: ${error.message}`));
        await colourPage.goto(`${server.origin}/reader/3`);
        await colourPage.waitForFunction(
            () => {
                const shadow = document.getElementById('root')?.shadowRoot;
                const canvas = shadow?.querySelector('canvas.react-pdf__Page__canvas');
                if (!canvas || canvas.width <= 100) {
                    return false;
                }
                if (getComputedStyle(canvas).visibility !== 'visible') {
                    return false;
                }
                const image = canvas
                    .getContext('2d')
                    .getImageData(0, 0, canvas.width, canvas.height);
                let coloured = 0;
                for (let index = 0; index < image.data.length; index += 4) {
                    const r = image.data[index];
                    const g = image.data[index + 1];
                    const b = image.data[index + 2];
                    if (Math.max(r, g, b) - Math.min(r, g, b) > 40 && ++coloured > 1000) {
                        return true;
                    }
                }
                return false;
            },
            null,
            { timeout: 30000 },
        );
        const state = await colourPage.evaluate(() => {
            const shadow = document.getElementById('root').shadowRoot;
            const canvas = shadow.querySelector('canvas.react-pdf__Page__canvas');
            const image = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height);
            let coloured = 0;
            for (let index = 0; index < image.data.length; index += 4) {
                const [r, g, b] = [image.data[index], image.data[index + 1], image.data[index + 2]];
                if (Math.max(r, g, b) - Math.min(r, g, b) > 40) {
                    coloured += 1;
                }
            }
            return { width: canvas.width, height: canvas.height, coloured };
        });
        assert.ok(
            state.coloured > 1000,
            `colour page should contain coloured pixels (${JSON.stringify(state)})`,
        );
        await colourPage.close();
        return state;
    });

    await page.close();
    await writeFile(
        path.join(directory, 'report.json'),
        JSON.stringify({ passes, failures, errors, consoleMessages }, null, 2),
    );
    assert.deepEqual(errors, [], `page errors: ${errors.join('; ')}`);
    assert.deepEqual(failures, [], `failed checks: ${failures.map((f) => f.name).join('; ')}`);
    log(`ok - ${passes.length} DjVu reader browser checks passed`);
} finally {
    await browser.close();
    await server.close();
}
