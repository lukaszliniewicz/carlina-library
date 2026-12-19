// The vendored review stylesheet and passage editor inside the Library's shadow
// root, against the real production build: npm run build first, then this file.
// The stylesheet reaches the shadow tree because src/index.css imports it and
// the app clones its stylesheets in (see mountWithShadow in src/index.tsx).
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import { chromium, expect } from '@playwright/test';

const require = createRequire(import.meta.url);
const webpack = require('webpack');
const root = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const buildDir = path.join(root, 'free-library/build');
const cacheDir = path.join(root, '.cache/translation-review-shadow');
const output = path.join(root, 'output/translation-review-shadow');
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
const apiReads = [];
let origin;
const server = createServer(async (request, response) => {
    try {
        const url = new URL(request.url, 'http://localhost');
        if (url.pathname === '/passage-editor.js') {
            response.setHeader('Content-Type', 'application/javascript');
            response.end(
                await readFile(
                    path.join(root, 'free-library/includes/review-v1/ui/passage-editor.js'),
                ),
            );
            return;
        }
        if (url.pathname.startsWith('/api/')) {
            apiReads.push(url.pathname);
            response.setHeader('Content-Type', 'application/json');
            response.end('{}');
            return;
        }
        if (url.pathname === '/wordpress.js' || url.pathname.startsWith('/build/')) {
            const filename = path.basename(url.pathname);
            const types = {
                '.css': 'text/css',
                '.js': 'application/javascript',
                '.wasm': 'application/wasm',
                '.json': 'application/json',
            };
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
            user_id: 9,
            is_editor_or_admin: false,
            can_manage_settings: false,
            translation_review: {
                access: true,
                rest_base: 'free-library/v1/translation-review',
                user_id: 9,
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
            `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link id="free-library-react-css" rel="stylesheet" href="/build/index.css"></head><body><div id="free-library-app-root"></div><script>window.freeLibrarySettings=${json(settings)};history.replaceState(null,'',${json(url.pathname + url.search)});</script><script src="/wordpress.js"></script><script src="/build/index.js"></script></body></html>`,
        );
    } catch (error) {
        serverErrors.push(error.message);
        response.writeHead(500);
        response.end(String(error));
    }
});
await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
origin = `http://127.0.0.1:${server.address().port}`;
let browser;
try {
    browser = await chromium.launch({ headless: true });
    const page = await browser.newPage({ viewport: { width: 1000, height: 900 } });
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto(origin + '/manage?tab=translations');
    await page.locator('#free-library-app-root.mounted').waitFor();
    // A review holder who is not an editor reaches Manage, named Translations, with only that
    // tab, whose one-tab strip is left out.
    await expect(
        page.getByRole('heading', { level: 1, name: 'Translations', exact: true }),
    ).toBeVisible();
    const tabs = page.locator('nav[aria-label="Tabs"] button');
    assert.equal(await tabs.count(), 1, 'only the Translations tab is offered');
    assert.equal((await tabs.first().textContent()).trim(), 'Translations');
    await expect(page.locator('nav[aria-label="Tabs"]')).toBeHidden();
    // The screens asked for the summary; this fixture's empty answer is not one, so they say
    // the page could not be loaded instead of drawing half a screen.
    assert.deepEqual(apiReads, ['/api/translation-review/summary']);
    await expect(page.getByText('This page could not be loaded.')).toBeVisible();

    // Define the vendored element and mount it inside the app's shadow root.
    const staged = await page.evaluate(async () => {
        await new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.type = 'module';
            script.src = '/passage-editor.js';
            script.addEventListener('load', () => resolve(), { once: true });
            script.addEventListener(
                'error',
                () => reject(new Error('The passage editor script did not load.')),
                { once: true },
            );
            document.head.appendChild(script);
        });
        await customElements.whenDefined('iarf-passage-editor');
        const host = document.getElementById('free-library-app-root');
        const shadow = host?.shadowRoot;
        const scope = shadow?.querySelector('.free-library-app-scope');
        if (!shadow || !scope) throw new Error('The app shadow root is missing.');
        const editor = document.createElement('iarf-passage-editor');
        editor.setAttribute('format', 'text');
        editor.setAttribute('lang', 'pl');
        editor.setAttribute('label', 'Title');
        editor.source = 'Title';
        editor.value = 'Tytuł';
        scope.appendChild(editor);
        const inputs = [];
        window.__reviewInputs = inputs;
        editor.addEventListener('input', (event) => {
            if (event.target === editor) inputs.push(editor.value);
        });
        const field = editor.querySelector('textarea.iarf-review-field');
        const fieldStyle = field ? getComputedStyle(field) : null;
        return {
            defined: Boolean(customElements.get('iarf-passage-editor')),
            inShadow: editor.getRootNode() === shadow,
            hasField: Boolean(field),
            fieldValue: field?.value ?? null,
            paddingTop: fieldStyle?.paddingTop ?? null,
            paddingLeft: fieldStyle?.paddingLeft ?? null,
            borderTopWidth: fieldStyle?.borderTopWidth ?? null,
            editorDisplay: getComputedStyle(editor).display,
        };
    });
    assert.equal(staged.defined, true, 'iarf-passage-editor defines');
    assert.equal(staged.inShadow, true, 'the editor sits in the app shadow root');
    assert.equal(staged.hasField, true, 'the editor renders its field');
    assert.equal(staged.fieldValue, 'Tytuł');
    // review.css gives .iarf-review-field 0.375rem by 0.5rem padding and the
    // element itself block display; the app's own textarea padding differs.
    assert.equal(staged.paddingTop, '6px', 'review.css reaches the shadow tree');
    assert.equal(staged.paddingLeft, '8px', 'review.css reaches the shadow tree');
    assert.equal(staged.borderTopWidth, '1px');
    assert.equal(staged.editorDisplay, 'block');

    const field = page.locator('iarf-passage-editor textarea.iarf-review-field');
    await expect(field).toBeVisible();
    await field.click();
    await page.keyboard.press('End');
    await page.keyboard.type('!');
    await expect(field).toHaveValue('Tytuł!');
    const afterTyping = await page.evaluate(() => ({
        value: document
            .getElementById('free-library-app-root')
            ?.shadowRoot?.querySelector('iarf-passage-editor')?.value,
        inputs: window.__reviewInputs,
    }));
    assert.equal(afterTyping.value, 'Tytuł!');
    assert.equal(afterTyping.inputs.at(-1), 'Tytuł!', 'typing sends the editor input');

    // One IME composition: the editor holds its input until compositionend.
    const composition = await page.evaluate(() => {
        const shadow = document.getElementById('free-library-app-root')?.shadowRoot;
        const editor = shadow?.querySelector('iarf-passage-editor');
        const textarea = editor?.querySelector('textarea.iarf-review-field');
        if (!editor || !textarea) throw new Error('The staged editor is missing.');
        const before = window.__reviewInputs.length;
        textarea.focus();
        textarea.dispatchEvent(
            new CompositionEvent('compositionstart', { bubbles: true, data: 'ń' }),
        );
        document.execCommand('insertText', false, 'ń');
        const during = {
            value: editor.value,
            notified: window.__reviewInputs.length - before,
        };
        textarea.dispatchEvent(
            new CompositionEvent('compositionupdate', { bubbles: true, data: 'ń' }),
        );
        textarea.dispatchEvent(
            new CompositionEvent('compositionend', { bubbles: true, data: 'ń' }),
        );
        return {
            during,
            afterValue: editor.value,
            afterNotified: window.__reviewInputs.length - before,
            last: window.__reviewInputs.at(-1),
        };
    });
    assert.equal(composition.during.notified, 0, 'no input leaves during composition');
    assert.equal(composition.afterNotified, 1, 'one input leaves at composition end');
    assert.ok(composition.afterValue.includes('ń'), 'the composed text lands in the value');
    assert.equal(composition.last, composition.afterValue);
    await expect(field).toHaveValue('Tytuł!ń');
    await page.screenshot({ path: path.join(output, 'passage-editor-shadow.png') });
    assert.deepEqual(errors, []);
    assert.deepEqual(serverErrors, []);
    await writeFile(
        path.join(output, 'results.json'),
        JSON.stringify({ staged, composition, apiReads, errors, reviewOnlyTab: true }, null, 2) +
            '\n',
    );
    console.log(
        JSON.stringify({
            result: 'translation review shadow checks passed',
            padding: [staged.paddingTop, staged.paddingLeft],
            composition,
            errors,
        }),
    );
} finally {
    await browser?.close();
    server.close();
}
