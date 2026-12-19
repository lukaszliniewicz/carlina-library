import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { closeDisplay, openDisplay } from './reader-display-browser-checks.mjs';

export async function checkEpubFonts(page, requests, directory) {
    const originalCfi = await page.evaluate(() => window.__snapshot().cfi);
    const manifest = JSON.parse(
        await readFile(new URL('../src/assets/reader-fonts/manifest.json', import.meta.url)),
    );
    assert.equal(requests.length, 0, 'Default reader downloads no fonts');
    const dialog = await openDisplay(page);
    const select = dialog.getByRole('combobox', { name: 'Font', exact: true });
    assert.equal(await select.locator('option').count(), 6);
    assert.equal(requests.length, 0, 'Opening font menu downloads no fonts');
    const box = await select.boundingBox();
    assert.ok(box.x >= 0 && box.x + box.width <= page.viewportSize().width);
    const inspect = () =>
        page.evaluate(() => {
            const doc = document.querySelector('iframe').contentDocument;
            const font = doc.documentElement.dataset.flReaderFont || 'system';
            return {
                font,
                family: doc.defaultView.getComputedStyle(doc.querySelector('p')).fontFamily,
                loaded: [...doc.fonts].every((face) => face.status === 'loaded'),
                faces: [...doc.fonts].length,
                snapshot: window.__snapshot(),
            };
        });
    const settle = async (font) => {
        await page.waitForFunction(
            (font) =>
                document.querySelector('iframe')?.contentDocument?.documentElement.dataset
                    .flReaderFont === (font === 'system' ? undefined : font),
            font,
        );
        await page.waitForTimeout(180);
    };
    // A delayed choice must leave the current text in place, and a newer choice wins.
    let release;
    const gate = new Promise((resolve) => {
        release = resolve;
    });
    await page.route('**/reader-fonts/literata-*.woff2', async (route) => {
        await gate;
        await route.continue();
    });
    await select.selectOption('literata');
    await page.waitForTimeout(80);
    assert.equal((await inspect()).font, 'system');
    await select.selectOption('system');
    release();
    await page.waitForTimeout(250);
    await page.unroute('**/reader-fonts/literata-*.woff2');
    assert.equal(
        (await inspect()).font,
        'system',
        'Stale selection cannot override the latest choice',
    );
    // A failed download keeps the previous font and can be retried.
    await page.route('**/reader-fonts/lexend-*.woff2', (route) =>
        route.fulfill({ status: 503, body: '' }),
    );
    await select.selectOption('lexend');
    await page.getByRole('alert').filter({ hasText: 'This font could not be loaded.' }).waitFor();
    assert.equal((await inspect()).font, 'system');
    await page.unroute('**/reader-fonts/lexend-*.woff2');
    const report = [];
    const anchor = (await inspect()).snapshot.visible[0];
    for (const [font, entry] of Object.entries(manifest.families)) {
        const before = requests.length;
        const start = Date.now();
        await select.selectOption(font);
        await settle(font);
        const result = await inspect();
        assert.ok(
            result.family.includes(`FreeLibrary-${font}`),
            `${font} reaches publisher paragraphs`,
        );
        assert.ok(result.loaded);
        assert.ok(result.snapshot.visible.includes(anchor), `${font} retains the reading passage`);
        assert.ok(
            requests
                .slice(before)
                .every((url) => entry.faces.some((face) => url.endsWith(face.file))),
            'Only the selected family is fetched',
        );
        report.push({
            font,
            bytes: entry.faces.reduce((sum, face) => sum + face.bytes, 0),
            requests: requests.length - before,
            localSettleMs: Date.now() - start,
        });
    }
    const count = requests.length;
    await select.selectOption('literata');
    await settle('literata');
    assert.equal(requests.length, count, 'Repeat choice reuses font bytes');
    await page.screenshot({ path: `${directory}/font-menu.png` });
    await closeDisplay(page);
    await page.evaluate(() => window.__readerTest.navigate('ch2.xhtml'));
    await settle('literata');
    assert.equal(requests.length, count, 'New chapter reuses font bytes');
    assert.equal((await inspect()).faces, manifest.families.literata.faces.length);
    await page.evaluate(() => window.__readerTest.navigate('ch1.xhtml'));
    await settle('literata');
    await openDisplay(page);
    await select.selectOption('system');
    await settle('system');
    await closeDisplay(page);
    await page.evaluate((cfi) => window.__readerTest.navigate(cfi), originalCfi);
    await page.waitForTimeout(200);
    console.log(
        'Reader fonts: six choices, deferred downloads, failure/retry, stale choice, passage retention, chapter/cache checks passed.',
    );
    return report;
}
