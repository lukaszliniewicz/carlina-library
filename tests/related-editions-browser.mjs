// Source reader UI plus actual EPUB/HTTP; built item-page acceptance stays in library-bootstrap-browser.
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium, expect } from '@playwright/test';
import { openMore } from './reader-display-browser-checks.mjs';

const root = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const output = path.join(root, 'output/related-editions');
await mkdir(output, { recursive: true, mode: 0o700 });
const fixture = spawn(process.execPath, ['tests/fixtures/reader-editions/serve.mjs'], {
    cwd: root,
    env: {
        ...process.env,
        READER_FIXTURE_PORT: '0',
        READER_EPUB_PATH: '',
        READER_BROWSER_TOOLCHAIN:
            process.env.READER_BROWSER_TOOLCHAIN || path.join(root, 'package.json'),
    },
    stdio: ['ignore', 'pipe', 'pipe'],
});
let browser;
let stderr = '';
fixture.stderr.on('data', (data) => {
    stderr = (stderr + data).slice(-4096);
});
const ended = new Promise((resolve) => {
    fixture.once('exit', resolve);
    fixture.once('error', resolve);
});
try {
    const origin = await new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error('Reader fixture did not start.')), 30000);
        fixture.once('error', (error) => {
            clearTimeout(timer);
            reject(error);
        });
        fixture.once('exit', () => {
            clearTimeout(timer);
            reject(new Error(`Reader fixture exited: ${stderr}`));
        });
        fixture.stdout.on('data', (data) => {
            const match = String(data).match(
                /Reader fixture: (http:\/\/127\.0\.0\.1:\d+)\/reader\/1/,
            );
            if (match) {
                clearTimeout(timer);
                resolve(match[1]);
            }
        });
    });
    browser = await chromium.launch({ headless: true });
    const page = await browser.newPage({
        viewport: { width: 390, height: 844 },
        reducedMotion: 'reduce',
    });
    const errors = [];
    const reads = [];
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('request', (request) => {
        if (request.url().endsWith('/document-resource'))
            reads.push(new URL(request.url()).pathname);
    });
    await page.goto(origin + '/reader/1');
    await page.waitForFunction(() =>
        document
            .querySelector('#free-library-app-root')
            ?.shadowRoot?.querySelector('iframe')
            ?.contentDocument?.body?.textContent?.includes('The journey'),
    );
    // More holds "Also in" links named by endonym and the "Languages and editions" row.
    const more = page.getByRole('button', { name: 'More', exact: true }).filter({ visible: true });
    for (const width of [390, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        await page.locator('[data-free-library-reader-shell]').press('Shift');
        const menu = await openMore(page);
        const alsoIn = menu.getByRole('link', { name: 'Deutsch', exact: true });
        await expect(alsoIn).toHaveAttribute('href', '/item/source-edition');
        await expect(alsoIn).toHaveAttribute('lang', 'de');
        await menu.getByRole('button', { name: 'Languages and editions', exact: true }).click();
        const dialog = page.getByRole('dialog', { name: 'Languages and editions', exact: true });
        await expect(dialog).toBeVisible();
        await expect(
            dialog.getByRole('link').filter({ hasText: 'Original edition:' }),
        ).toHaveAttribute('href', '/item/source-edition');
        await expect(
            dialog.getByRole('link', { name: 'Back to this catalogue record', exact: true }),
        ).toHaveAttribute('href', '/item/fixture');
        const bounds = await dialog.boundingBox();
        assert.ok(bounds && bounds.width <= width && bounds.x >= 0);
        await dialog.screenshot({ path: path.join(output, `reader-${width}.png`) });
        await page.keyboard.press('Escape');
        await expect(dialog).toHaveCount(0);
        await expect(more).toBeFocused();
    }
    // The More menu reads the related editions once, when the reader opens; opening it again or
    // crossing between the phone and desktop layouts does not read them again.
    assert.deepEqual(reads, ['/api/items/1/document-resource']);
    assert.deepEqual(errors, []);
    await writeFile(
        path.join(output, 'results.json'),
        JSON.stringify(
            { reads, errors, widths: [390, 1440], sourceReaderUI: true, installed: false },
            null,
            2,
        ) + '\n',
    );
    console.log(
        JSON.stringify({
            result: 'related edition reader checks passed',
            reads: reads.length,
            errors,
        }),
    );
} finally {
    await browser?.close();
    if (fixture.exitCode === null && fixture.signalCode === null) fixture.kill('SIGTERM');
    await ended;
}
