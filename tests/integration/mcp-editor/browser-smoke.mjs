import assert from 'node:assert/strict';
import { createHash, X509Certificate } from 'node:crypto';
import { access, readFile, realpath } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { dirname, isAbsolute, join, resolve } from 'node:path';
import process from 'node:process';

const [mode, packagePath, catalogueArgument, outputDirectory, label, prefix, certificatePath] =
    process.argv.slice(2);
const title = 'M07 browser catalogue item';
let stage = 'preflight';
let catalogueMs = 0;
let catalogueStatus = 0;
let browser;
let page;

try {
    assert.ok(['preflight', 'verify'].includes(mode));
    assert.ok(isAbsolute(packagePath));
    const packageJson = JSON.parse(await readFile(packagePath, 'utf8'));
    const lock = JSON.parse(
        await readFile(join(dirname(packagePath), 'package-lock.json'), 'utf8'),
    );
    assert.equal(packageJson.name, 'free-library');
    const require = createRequire(packagePath);
    assert.equal(
        require('@playwright/test/package.json').version,
        lock.packages['node_modules/@playwright/test'].version,
    );
    const { chromium, expect } = require('@playwright/test');
    await access(chromium.executablePath());
    const launchOptions = { headless: true };
    if (mode === 'verify') {
        assert.ok(isAbsolute(certificatePath));
        assert.equal(await realpath(certificatePath), resolve(certificatePath));
        const certificate = new X509Certificate(await readFile(certificatePath));
        assert.equal(certificate.ca, false);
        assert.equal(certificate.checkHost('localhost'), 'localhost');
        assert.ok(Date.now() >= Date.parse(certificate.validFrom));
        assert.ok(Date.now() < Date.parse(certificate.validTo));
        const pin = createHash('sha256')
            .update(certificate.publicKey.export({ type: 'spki', format: 'der' }))
            .digest('base64');
        // Trust only this disposable certificate in the ephemeral browser.
        // Context-wide HTTPS bypass does not cover service-worker script loads.
        launchOptions.args = [`--ignore-certificate-errors-spki-list=${pin}`];
    }
    browser = await chromium.launch(launchOptions);
    if (mode === 'preflight') {
        console.log(`PASS mcp_editor.browser.preflight chromium=${browser.version()}`);
    } else {
        assert.ok(['neutral', 'integrated'].includes(label));
        const catalogue = new URL(catalogueArgument);
        assert.equal(catalogue.protocol, 'https:');
        assert.equal(catalogue.hostname, 'localhost');
        assert.match(catalogue.port, /^\d+$/);
        assert.equal(
            catalogue.username + catalogue.password + catalogue.search + catalogue.hash,
            '',
        );
        assert.ok(['', '/cms'].includes(prefix));
        const mount = catalogue.pathname.slice(prefix.length);
        assert.ok(catalogue.pathname.startsWith(`${prefix}/`));
        assert.match(mount, /^\/[a-z][a-z0-9-]*\/$/);
        assert.ok(isAbsolute(outputDirectory));
        assert.equal(await realpath(outputDirectory), resolve(outputDirectory));
        for (const [viewport, width] of [
            ['desktop', 1100],
            ['phone', 390],
        ]) {
            catalogueMs = 0;
            catalogueStatus = 0;
            const context = await browser.newContext({
                viewport: { width, height: 844 },
                ignoreHTTPSErrors: false,
            });
            try {
                await context.addInitScript(
                    ({ expectedPath, expectedTitle }) => {
                        if (location.pathname !== expectedPath) return;
                        const observe = () => {
                            const host = document.getElementById('free-library-app-root');
                            const root = host?.shadowRoot ?? host;
                            const links = root?.querySelectorAll('.fl-item-card h3 a') ?? [];
                            if (
                                Array.from(links).some(
                                    (link) => link.textContent?.trim() === expectedTitle,
                                )
                            ) {
                                window.__m07CatalogueReadyMs = performance.now();
                            } else if (performance.now() < 15_000) {
                                requestAnimationFrame(observe);
                            }
                        };
                        requestAnimationFrame(observe);
                    },
                    { expectedPath: catalogue.pathname, expectedTitle: title },
                );
                let externalRequests = 0;
                let errors = 0;
                context.on('request', (request) => {
                    const url = new URL(request.url());
                    if (
                        url.origin !== catalogue.origin &&
                        !['data:', 'blob:', 'about:'].includes(url.protocol)
                    ) {
                        externalRequests += 1;
                    }
                });
                await context.route('**/*', async (route) => {
                    const url = new URL(route.request().url());
                    if (
                        url.origin === catalogue.origin ||
                        ['data:', 'blob:', 'about:'].includes(url.protocol)
                    ) {
                        await route.continue();
                    } else {
                        await route.abort('blockedbyclient');
                    }
                });
                page = await context.newPage();
                page.on('pageerror', () => {
                    errors += 1;
                });
                page.on('console', (message) => {
                    if (message.type() === 'error') errors += 1;
                });
                stage = 'catalogue_navigation';
                const started = performance.now();
                const response = await page.goto(catalogue.href, { waitUntil: 'domcontentloaded' });
                catalogueStatus = response?.status() ?? 0;
                assert.equal(response?.status(), 200);
                const app = page.locator('.free-library-react-app');
                const link = app.locator('.fl-item-card h3 a').filter({ hasText: title });
                stage = 'catalogue_marker';
                await expect(link).toHaveText(title, { timeout: 15_000 });
                const assertionMs = performance.now() - started;
                stage = 'catalogue_observation';
                await page.waitForFunction(
                    () => Number.isFinite(window.__m07CatalogueReadyMs),
                    null,
                    {
                        timeout: 15_000,
                    },
                );
                const timing = await page.evaluate(() => {
                    const navigation = performance.getEntriesByType('navigation')[0];
                    const resources = performance.getEntriesByType('resource').slice(0, 256);
                    const end = (types) =>
                        Math.max(
                            0,
                            ...resources
                                .filter((resource) => types.includes(resource.initiatorType))
                                .map((resource) => resource.responseEnd),
                        );
                    return {
                        ready: window.__m07CatalogueReadyMs,
                        ttfb: navigation?.responseStart ?? 0,
                        scripts: end(['script']),
                        requests: end(['fetch', 'xmlhttprequest']),
                    };
                });
                const elapsed = timing.ready;
                assert.ok(Number.isFinite(elapsed) && elapsed > 0);
                catalogueMs = elapsed;
                console.log(
                    `PASS mcp_editor.browser.timing viewport=${viewport},catalogue_ms=${elapsed.toFixed(3)},assertion_ms=${assertionMs.toFixed(3)},ttfb_ms=${timing.ttfb.toFixed(3)},script_end_ms=${timing.scripts.toFixed(3)},request_end_ms=${timing.requests.toFixed(3)}`,
                );
                stage = 'catalogue_budget';
                assert.ok(elapsed <= 5000, 'catalogue exceeded its fixed ready budget');
                stage = 'bootstrap';
                const bootstrap = await page.evaluate(() => ({
                    rest: window.freeLibrarySettings?.rest_url,
                    route: window.freeLibraryInitialState?.route,
                }));
                assert.equal(bootstrap.route, 'catalogue');
                const rest = new URL(bootstrap.rest);
                assert.equal(rest.origin, catalogue.origin);
                assert.equal(rest.pathname, `${prefix}/wp-json/free-library/v1/`);
                const href = new URL(await link.getAttribute('href'), catalogue);
                assert.equal(href.origin, catalogue.origin);
                assert.ok(href.pathname.startsWith(`${catalogue.pathname}item/`));
                stage = 'detail';
                await link.click();
                await expect(
                    app.getByRole('heading', { name: title, level: 1, exact: true }),
                ).toBeVisible();
                assert.equal(new URL(page.url()).pathname, href.pathname);
                stage = 'reload';
                assert.equal((await page.reload({ waitUntil: 'domcontentloaded' }))?.status(), 200);
                await expect(
                    app.getByRole('heading', { name: title, level: 1, exact: true }),
                ).toBeVisible();
                stage = 'resources';
                assert.equal(externalRequests, 0);
                assert.equal(errors, 0);
                await page.screenshot({ path: join(outputDirectory, `${label}-${viewport}.png`) });
                console.log(
                    `PASS mcp_editor.browser.${label} viewport=${viewport},catalogue_ms=${elapsed.toFixed(3)},canonical_reload=1,external_requests=0,errors=0`,
                );
            } finally {
                page = null;
                await context.close();
            }
        }
    }
} catch {
    // No URLs, responses, page text, cookies or raw exception messages in receipts.
    console.error(
        `FAIL mcp_editor.browser stage=${stage},http=${catalogueStatus},catalogue_ms=${catalogueMs.toFixed(3)}`,
    );
    process.exitCode = 1;
} finally {
    if (browser) await browser.close();
}
