import assert from 'node:assert/strict';
import { readdir, readFile } from 'node:fs/promises';
import test from 'node:test';

const root = new URL('../', import.meta.url);
const theme = new URL('theme/carlina-library-app/', root);
const read = (path, base = theme) => readFile(new URL(path, base), 'utf8');

test('the theme asks for the plugin features by the names the plugin knows', async () => {
    const functions = await read('functions.php');
    const plugin = new URL('free-library/includes/', root);
    const known = [];
    for (const file of ['class-free-library-account-menu.php', 'class-free-library-start-page.php'])
        for (const match of (await read(file, plugin)).matchAll(
            /const (?:THEME|NAME)_FEATURE\s*=\s*'([^']+)'/g,
        ))
            known.push(match[1]);
    const asked = [...functions.matchAll(/add_theme_support\( '(carlina-[^']+)' \)/g)].map(
        (match) => match[1],
    );
    assert.deepEqual(asked.sort(), known.sort());
});

test('the theme keeps to looks: no settings, no database, no REST routes', async () => {
    assert.doesNotMatch(
        await read('functions.php'),
        /\$wpdb|(?:add|update|delete|get)_option\(|register_rest_route|register_setting|admin_menu/,
    );
});

test('every page has one main landmark, and only the library page goes without a header', async () => {
    for (const file of await readdir(new URL('templates/', theme))) {
        const html = await read(`templates/${file}`);
        assert.equal(html.match(/"tagName":"main"/g)?.length, 1, file);
        assert.equal(html.includes('"slug":"header"'), file !== 'library.html', file);
    }
});

test('theme.json names only templates and parts that exist', async () => {
    const { customTemplates, templateParts } = JSON.parse(await read('theme.json'));
    for (const { name } of customTemplates) await read(`templates/${name}.html`);
    for (const { name } of templateParts) await read(`parts/${name}.html`);
});

test('the page has the background the application paints', async () => {
    const [style, tokens] = await Promise.all([
        read('style.css'),
        read('free-library/includes/appearance-v1/tokens.css', root),
    ]);
    const dark = tokens.match(/--iarf-brand-dark-canvas, (#[0-9a-f]{6})/)?.[1];
    const light = tokens.match(/--iarf-brand-light-surface, (#[0-9a-f]{6})/)?.[1];
    assert.equal(light, '#ffffff');
    assert.match(style, /--app-page: #fff;/);
    assert.equal(style.split(`--app-page: ${dark};`).length, 3);
});
