// The Library's Translations screens in Manage, against the real production build and the
// synthetic review provider (src/components/manage/translations/reviewTestFixture.ts) served
// over HTTP: npm run build first, then this file. One review-only holder's whole path (open
// Manage, the queue, an item, save, hand in), then staff accept it; then the screens at four
// widths, light and dark. Screenshots go to output/translation-review-screens, or to
// TRANSLATION_REVIEW_SCREENSHOTS when it is set.
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import { chromium, expect } from '@playwright/test';
import {
    FIXTURE_PEOPLE,
    createReviewFixture,
} from '../src/components/manage/translations/reviewTestFixture.ts';

const require = createRequire(import.meta.url);
const webpack = require('webpack');
const root = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const buildDir = path.join(root, 'free-library/build');
const cacheDir = path.join(root, '.cache/translation-review-screens');
const output =
    process.env.TRANSLATION_REVIEW_SCREENSHOTS ||
    path.join(root, 'output/translation-review-screens');
await mkdir(cacheDir, { recursive: true, mode: 0o700 });
await mkdir(output, { recursive: true, mode: 0o700 });
for (const name of ['index.js', 'index.css']) {
    await readFile(path.join(buildDir, name)).catch(() => {
        throw new Error(`Missing ${name}: run npm run build first.`);
    });
}
await new Promise((resolve, reject) =>
    webpack(
        {
            mode: 'development',
            devtool: false,
            entry: path.join(root, 'tests/fixtures/library-bootstrap/wordpress.js'),
            output: { path: cacheDir, filename: 'wordpress.js' },
            resolve: { tsconfig: false },
        },
        (error, stats) =>
            error || stats.hasErrors()
                ? reject(error || new Error(stats.toString({ all: false, errors: true })))
                : resolve(),
    ),
);

const json = (value) => JSON.stringify(value).replace(/</g, '\\u003c');
const serverErrors = [];
const missingNonce = [];
let fixture = createReviewFixture();
let origin;

const readBody = (request) =>
    new Promise((resolve, reject) => {
        const chunks = [];
        request.on('data', (chunk) => chunks.push(chunk));
        request.on('end', () => {
            const text = Buffer.concat(chunks).toString('utf8');
            try {
                resolve(text ? JSON.parse(text) : undefined);
            } catch (error) {
                reject(error);
            }
        });
        request.on('error', reject);
    });

const server = createServer(async (request, response) => {
    try {
        const url = new URL(request.url, 'http://localhost');
        // Each browser context says who is signed in; the page and the API both read it.
        const userId = Number(request.headers['x-fixture-user'] || FIXTURE_PEOPLE.reviewer.id);
        const staff = userId === FIXTURE_PEOPLE.staff.id;
        if (url.pathname.startsWith('/api/')) {
            if (request.headers['x-wp-nonce'] !== 'fixture-only') missingNonce.push(url.pathname);
            const answer = fixture.handle({
                method: request.method,
                path: url.pathname.slice('/api/'.length) + url.search,
                body: request.method === 'POST' ? await readBody(request) : undefined,
                userId,
            });
            response.writeHead(answer.status, { 'Content-Type': 'application/json' });
            response.end(JSON.stringify(answer.data));
            return;
        }
        if (url.pathname === '/wordpress.js' || url.pathname.startsWith('/build/')) {
            const filename = path.basename(url.pathname);
            const types = { '.css': 'text/css', '.js': 'application/javascript' };
            response.setHeader(
                'Content-Type',
                types[path.extname(filename)] || 'application/octet-stream',
            );
            response.end(
                await readFile(
                    url.pathname === '/wordpress.js'
                        ? path.join(cacheDir, filename)
                        : path.join(buildDir, filename),
                ),
            );
            return;
        }
        const settings = {
            rest_url: origin + '/api/',
            rest_nonce: 'fixture-only',
            pdfjs_wasm_url: origin + '/build/pdfjs-wasm/',
            app_base_path: '/',
            library_page_url: origin + '/',
            is_logged_in: true,
            user_id: userId,
            is_editor_or_admin: staff,
            can_manage_settings: false,
            translation_review: {
                access: true,
                rest_base: 'free-library/v1/translation-review',
                user_id: userId,
                today: '2026-12-12',
                time_zone: 'Europe/Warsaw',
            },
            locale: 'en',
            login_url: origin + '/login',
            access_visibility: 'public',
            gdrive_only_uploads: '',
            gdrive_enabled: false,
            youtube_enabled: false,
            video_stream_provider: 'original_file',
            video_archive_provider: 'local',
            features: { localization: true, localization_ready: true },
        };
        response.setHeader('Content-Type', 'text/html');
        response.end(
            `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link id="free-library-react-css" rel="stylesheet" href="/build/index.css"><style>body{margin:0}@media(prefers-color-scheme:dark){body{background:#121212}}</style></head><body><div id="free-library-app-root"></div><script>window.freeLibrarySettings=${json(settings)};history.replaceState(null,'',${json(url.pathname + url.search)});</script><script src="/wordpress.js"></script><script src="/build/index.js"></script></body></html>`,
        );
    } catch (error) {
        serverErrors.push(error.message);
        response.writeHead(500);
        response.end(String(error));
    }
});
await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
origin = `http://127.0.0.1:${server.address().port}`;

/** The element focused inside the app's shadow root, as tag and text. */
const focused = (page) =>
    page.evaluate(() => {
        const active = document.getElementById('free-library-app-root')?.shadowRoot?.activeElement;
        return active ? `${active.tagName.toLowerCase()}:${active.textContent?.trim()}` : null;
    });

/** Waits for the page's animations (Manage fades its panel in) to finish. */
const still = (page) =>
    page.evaluate(async () => {
        const shadow = document.getElementById('free-library-app-root')?.shadowRoot;
        const running = [...document.getAnimations(), ...(shadow?.getAnimations() ?? [])];
        await Promise.all(running.map((animation) => animation.finished.catch(() => null)));
    });

const rootPadding = (page) =>
    page.evaluate(() => getComputedStyle(document.documentElement).scrollPaddingBlockEnd);

let browser;
const results = { path: {}, screenshots: [], errors: [] };
try {
    browser = await chromium.launch({ headless: true });
    const open = async (user, { width = 1280, height = 900, scheme = 'light' } = {}) => {
        const context = await browser.newContext({
            viewport: { width, height },
            colorScheme: scheme,
            extraHTTPHeaders: { 'x-fixture-user': String(user.id) },
        });
        const page = await context.newPage();
        page.on('pageerror', (error) => results.errors.push(error.message));
        page.on('console', (message) => {
            if (message.type() === 'error') results.errors.push(message.text());
        });
        return { context, page };
    };
    const goto = async (page, search) => {
        await page.goto(`${origin}/manage?tab=translations${search}`);
        await page.locator('#free-library-app-root.mounted').waitFor();
    };

    // --- A review-only holder's whole path ---------------------------------------------
    const reviewer = await open(FIXTURE_PEOPLE.reviewer);
    let page = reviewer.page;
    await goto(page, '');
    await expect(page.getByRole('heading', { level: 1, name: 'Translations' })).toBeVisible();
    await expect(page.getByText('Library Management')).toHaveCount(0);
    await expect(page.locator('nav[aria-label="Manage"]')).toHaveCount(0);
    await expect(
        page.getByRole('heading', { level: 2, name: 'Everything in Polish' }),
    ).toBeVisible();
    await expect(page.getByText('You are a reviewer for Polish.')).toBeVisible();
    await expect(page.getByRole('link', { name: 'People' })).toHaveCount(0);

    await page.getByRole('link', { name: 'Library items' }).click();
    await expect(page.getByRole('heading', { level: 2, name: 'Library items' })).toBeVisible();
    assert.match(page.url(), /kind=item/);
    assert.equal(await focused(page), 'h2:Library items', 'the queue heading takes focus');

    await page.getByRole('link', { name: 'Sprawozdanie roczne 2025' }).click();
    const title = page.getByRole('heading', { level: 2, name: 'Sprawozdanie roczne 2025' });
    await expect(title).toBeVisible();
    assert.equal(await focused(page), 'h2:Sprawozdanie roczne 2025');
    await expect(page.locator('h3.iarf-review-passage__label')).toHaveText([
        'Title',
        'Description',
    ]);
    assert.equal(await rootPadding(page), '96px', 'the root keeps room for the action bar');
    const actions = page.locator('.iarf-review-actions__buttons');
    await expect(actions.getByRole('button')).toHaveText(['Looks right', 'Skip']);

    // The Library's field colours stay out of the shared editor: no border at rest.
    const titleField = page.locator(
        '.iarf-review-passage__target iarf-passage-editor textarea.iarf-review-field',
    );
    assert.equal(
        await titleField.evaluate((field) => getComputedStyle(field).borderTopColor),
        'rgba(0, 0, 0, 0)',
    );

    // Correct the description's last word inside its markup, then the title.
    const gap = page
        .locator('.iarf-review-passage__target .iarf-review-gap')
        .filter({ hasText: 'projektem' });
    await gap.click();
    // The caret at the end of this gap (End would go to the passage's last gap, after </p>).
    await gap.evaluate((element) => {
        const range = document.createRange();
        range.selectNodeContents(element);
        range.collapse(false);
        const selection = window.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
    });
    for (let count = 0; count < 3; count++) await page.keyboard.press('Backspace');
    await page.keyboard.type('ami.');
    await expect(actions.getByRole('button')).toHaveText([
        'Hand in corrections',
        'Save for later',
        'Skip',
    ]);
    await expect(page.locator('.iarf-review-status')).toHaveText('Unsaved changes');
    await page.getByRole('button', { name: 'Save for later' }).click();
    await expect(page.locator('.iarf-review-status')).toHaveText('Saved.');
    const saved = fixture.log.filter((call) => call.method === 'POST').at(-1);
    assert.deepEqual(saved.body.passages, [
        {
            key: 'description',
            fingerprint: '6465736372697074',
            text: '<p>Rok w <a href="https://example.org/report">jednym sprawozdaniu</a>, ze <em>wszystkimi</em> projektami.</p>',
        },
    ]);
    assert.equal(saved.body.intent, 'save');

    await page.getByRole('button', { name: 'Hand in corrections' }).click();
    await expect(
        page.getByRole('heading', { level: 2, name: 'Listy o wolności sumienia' }),
    ).toBeVisible();
    await expect(page.locator('.iarf-review-status')).toHaveText(
        'Handed in. An editor will read your corrections.',
    );
    assert.match(page.url(), /ref=item\.15/);
    assert.match(page.url(), /filter=to_review/);
    results.path.reviewer = fixture.log
        .filter((call) => call.method === 'POST')
        .map((call) => call.body.intent);
    await reviewer.context.close();

    // --- Staff accept what was handed in -----------------------------------------------
    const staff = await open(FIXTURE_PEOPLE.staff);
    page = staff.page;
    await goto(page, '&language=pl');
    await expect(page.getByRole('heading', { level: 1, name: 'Library Management' })).toBeVisible();
    await expect(page.locator('nav[aria-label="Manage"]')).toBeVisible();
    await page.locator('.iarf-review-filter').filter({ hasText: 'Handed in' }).click();
    await page.getByRole('link', { name: 'Sprawozdanie roczne 2025' }).click();
    await expect(page.getByText('Handed in by Ewa Kowalska')).toBeVisible();
    await expect(page.locator('.iarf-review-actions__buttons').getByRole('button')).toHaveText([
        'Accept and publish',
        'Send back',
    ]);
    // What was handed in is marked against the live text.
    await expect(page.locator('.fl-review-compare .iarf-review-ins')).toContainText('projektami');
    await still(page);
    await page.screenshot({ path: path.join(output, 'handed-in-1280-light.png') });
    results.screenshots.push('handed-in-1280-light.png');
    await page.getByRole('button', { name: 'Accept and publish' }).click();
    await expect(page.locator('.iarf-review-status')).toContainText('Accepted and published.');
    const accepted = fixture.items.find((item) => item.id === 12);
    assert.equal(accepted.reviewedBy?.id, FIXTURE_PEOPLE.staff.id);
    assert.match(accepted.passages[1].live, /projektami/);
    assert.equal(accepted.handedIn, null);
    results.path.staff = fixture.log
        .filter((call) => call.method === 'POST')
        .map((call) => call.body.intent);
    assert.deepEqual(results.path.staff, ['save', 'submit', 'accept']);
    await staff.context.close();

    // --- The screens at four widths, light and dark ------------------------------------
    for (const scheme of ['light', 'dark'])
        for (const width of [390, 768, 1280, 1440]) {
            fixture = createReviewFixture({ suggestions: true });
            // Whole pages, except the item, whose sticky action bar would sit over its middle
            // in a whole-page capture: the item is shown at its top and at its end instead.
            const shot = async (target, name, fullPage = true) => {
                const file = `${name}-${width}-${scheme}.png`;
                await still(target);
                await target.screenshot({ path: path.join(output, file), fullPage });
                results.screenshots.push(file);
            };
            const one = await open(FIXTURE_PEOPLE.staff, { width, height: 900, scheme });
            await goto(one.page, '&language=pl');
            await expect(one.page.getByRole('heading', { level: 2 })).toBeVisible();
            await shot(one.page, 'start');
            await goto(one.page, '&language=pl&kind=item&filter=all');
            await expect(one.page.locator('.iarf-review-row').first()).toBeVisible();
            await one.page.locator('.iarf-review-row__select').first().check();
            await shot(one.page, 'queue');
            await goto(one.page, '&language=pl&ref=item.12&kind=item&filter=all');
            await expect(one.page.locator('.iarf-review-suggestion')).toBeVisible();
            await one.page
                .locator('.iarf-review-passage__target textarea.iarf-review-field')
                .fill('Sprawozdanie roczne za rok 2025');
            if (width === 390)
                assert.equal(await rootPadding(one.page), '192px', 'more room below 600 px');
            await shot(one.page, 'item', false);
            await one.page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
            await shot(one.page, 'item-end', false);
            if (width === 1280 || width === 390) {
                await goto(one.page, '&language=pl&view=people');
                await expect(one.page.getByText('Jan Nowak')).toBeVisible();
                await shot(one.page, 'people');
                await goto(one.page, '&language=pl&ref=item.14&view=history');
                await expect(one.page.getByText('Show this version')).toBeVisible();
                await shot(one.page, 'versions');
            }
            await one.context.close();
        }

    assert.deepEqual(missingNonce, [], 'every request carries the REST nonce');
    assert.deepEqual(serverErrors, []);
    assert.deepEqual(results.errors, []);
    await writeFile(path.join(output, 'results.json'), JSON.stringify(results, null, 2) + '\n');
    console.log(
        JSON.stringify({
            result: 'translation review screens passed',
            path: results.path,
            screenshots: results.screenshots.length,
            output,
        }),
    );
} finally {
    await browser?.close();
    server.close();
}
