import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from '@playwright/test';

// Explicitly opt-in: this writes only to a disposable loopback WordPress fixture.
const origin = new URL(process.argv[2]);
assert.equal(origin.hostname, '127.0.0.1');
assert.equal(origin.protocol, 'http:');
assert.ok(origin.port);
const password = process.env.FL_SETTINGS_BROWSER_PASSWORD;
assert.ok(password, 'A disposable fixture password is required.');
const output = path.resolve('output/settings');
await mkdir(output, { recursive: true, mode: 0o700 });
const browser = await chromium.launch({ headless: true });
const context = await browser.newContext({ viewport: { width: 1280, height: 960 } });
const errors = [];
const results = [];
await context.route('**/*', (route) => {
    const url = new URL(route.request().url());
    return url.origin === origin.origin || ['data:', 'blob:'].includes(url.protocol)
        ? route.continue()
        : route.abort();
});
const page = await context.newPage();
page.setDefaultTimeout(15000);
page.on('pageerror', (error) => errors.push(error.message));
const login = async (target, user) => {
    await target.goto(new URL('/wp-login.php', origin).href);
    await target.locator('#user_login').fill(user);
    await target.locator('#user_pass').fill(password);
    await Promise.all([
        target.waitForURL((url) => !url.pathname.endsWith('/wp-login.php')),
        target.locator('#wp-submit').click(),
    ]);
};
const settingsUrl = new URL('/?free_library_manage=1&tab=settings', origin).href;
const api = (target, route, method = 'GET', body = undefined) =>
    target.evaluate(
        async ({ route, method, body }) => {
            const config = window.freeLibrarySettings;
            const url = new URL(config.rest_url);
            if (url.searchParams.has('rest_route'))
                url.searchParams.set(
                    'rest_route',
                    url.searchParams.get('rest_route').replace(/\/?$/, '/') + route,
                );
            else url.pathname = url.pathname.replace(/\/?$/, '/') + route;
            const response = await fetch(url, {
                method,
                headers: { 'X-WP-Nonce': config.rest_nonce, 'Content-Type': 'application/json' },
                ...(body ? { body: JSON.stringify(body) } : {}),
            });
            return {
                status: response.status,
                cache: response.headers.get('cache-control'),
                data: await response.json(),
            };
        },
        { route, method, body },
    );
const settingsReady = (target) =>
    target.getByRole('button', { name: 'Save settings', exact: true }).waitFor();
const capture = async (name) => {
    await page.evaluate(() => window.scrollTo(0, 0));
    const geometry = await page.evaluate(() => {
        const root = document.querySelector('#free-library-app-root').shadowRoot;
        return {
            viewport: innerWidth,
            documentWidth: document.documentElement.scrollWidth,
            contentWidth: root.querySelector('.free-library-react-app').scrollWidth,
        };
    });
    assert.ok(geometry.documentWidth <= geometry.viewport + 1, `${name}: document overflow`);
    assert.ok(geometry.contentWidth <= geometry.viewport + 1, `${name}: app overflow`);
    const dismiss = page.getByRole('button', { name: 'Dismiss notification', exact: true });
    while (await dismiss.count()) await dismiss.first().click();
    await page.screenshot({ path: path.join(output, `${name}.png`) });
    results.push({ name, ...geometry });
};
try {
    const anonymous = await page.goto(settingsUrl);
    assert.ok(anonymous);
    assert.equal(
        new URL(page.url()).pathname,
        '/wp-login.php',
        'Unconfigured management requires authentication.',
    );
    await page.goto(
        new URL('/wp-admin/options-general.php?page=free-library-settings', origin).href,
    );
    assert.equal(
        new URL(page.url()).pathname,
        '/wp-login.php',
        'Old settings bookmarks also offer login.',
    );
    await login(page, 'settings-admin');
    const managementResponse = await page.goto(settingsUrl);
    assert.equal(managementResponse.headers()['x-frame-options'], 'SAMEORIGIN');
    await settingsReady(page);
    assert.equal(await page.locator('#wpadminbar').count(), 0);
    assert.equal(await page.locator('#adminmenu').count(), 0);
    const initial = await api(page, 'settings');
    assert.equal(initial.status, 200);
    const nonceFreeStatus = await page.evaluate(async () => {
        const url = new URL(window.freeLibrarySettings.rest_url);
        if (url.searchParams.has('rest_route'))
            url.searchParams.set(
                'rest_route',
                url.searchParams.get('rest_route').replace(/\/?$/, '/') + 'settings',
            );
        else url.pathname = url.pathname.replace(/\/?$/, '/') + 'settings';
        return (await fetch(url)).status;
    });
    assert.equal(nonceFreeStatus, 401, 'Cookie-authenticated settings require the REST nonce.');
    assert.equal(
        initial.data.status.google_client_available,
        true,
        'The packaged lazy Google client is available without provider I/O.',
    );

    assert.match(initial.cache, /no-store/);
    assert.equal(
        initial.data.values.page_id,
        0,
        'The management entry works before catalogue adoption.',
    );
    await capture('desktop-general');

    await page
        .getByLabel('BuddyPress biography field', { exact: true })
        .fill('Synthetic biography 24');
    await page.getByRole('button', { name: 'Save settings', exact: true }).click();
    await page
        .getByRole('button', { name: 'Save settings', exact: true })
        .waitFor({ state: 'visible' });
    await page.waitForFunction(() =>
        document
            .querySelector('#free-library-app-root')
            .shadowRoot.textContent.includes('Settings are up to date.'),
    );
    assert.equal(
        (await api(page, 'settings')).data.values.bp_bio_field_name,
        'Synthetic biography 24',
    );
    results.push({ name: 'save-readback', passed: true });

    const stale = await context.newPage();
    await stale.goto(settingsUrl);
    await settingsReady(stale);
    await page
        .getByLabel('BuddyPress biography field', { exact: true })
        .fill('Synthetic biography 25');
    await page.getByRole('button', { name: 'Save settings', exact: true }).click();
    await page.waitForFunction(() =>
        document
            .querySelector('#free-library-app-root')
            .shadowRoot.textContent.includes('Settings are up to date.'),
    );
    await stale
        .getByLabel('BuddyPress biography field', { exact: true })
        .fill('Synthetic biography 26');
    await stale.getByRole('button', { name: 'Save settings', exact: true }).click();
    await stale.getByRole('alert').filter({ hasText: 'Reload settings' }).waitFor();
    assert.equal(
        await stale.getByLabel('BuddyPress biography field', { exact: true }).inputValue(),
        'Synthetic biography 26',
    );
    assert.equal(
        (await api(page, 'settings')).data.values.bp_bio_field_name,
        'Synthetic biography 25',
    );
    await stale.close();
    results.push({ name: 'stale-save-retains-draft', passed: true });

    await page.getByRole('button', { name: 'Storage & Google', exact: true }).click();
    await page.getByLabel('Google Books API key', { exact: false }).fill('synthetic-settings-key');
    await page.getByRole('button', { name: 'Save settings', exact: true }).click();
    await page.waitForFunction(() =>
        document
            .querySelector('#free-library-app-root')
            .shadowRoot.textContent.includes('Settings are up to date.'),
    );
    const secretSnapshot = (await api(page, 'settings')).data;
    assert.equal(secretSnapshot.secrets.google_api_key, true);
    assert.ok(!JSON.stringify(secretSnapshot).includes('synthetic-settings-key'));
    assert.equal(await page.getByLabel('Google Books API key', { exact: false }).inputValue(), '');
    await capture('desktop-google');
    results.push({ name: 'secret-write-redacted-read', passed: true });

    await page.getByRole('button', { name: 'Encryption', exact: true }).click();
    if (await page.getByRole('button', { name: 'Generate encryption key', exact: true }).count())
        await page.getByRole('button', { name: 'Generate encryption key', exact: true }).click();
    await page.getByRole('button', { name: 'Show key for backup', exact: true }).waitFor();
    const generated = (await api(page, 'settings')).data;
    assert.equal(generated.secrets.encryption_key, true);
    await page.getByRole('button', { name: 'Show key for backup', exact: true }).click();
    await page.getByRole('button', { name: 'Show key', exact: true }).click();
    assert.equal(
        (
            await page
                .getByLabel('Encryption key · hides after one minute', { exact: true })
                .inputValue()
        ).length,
        32,
    );
    await page.getByRole('button', { name: 'Hide key', exact: true }).click();
    await page
        .getByLabel('Encrypt Google Drive uploads', { exact: true })
        .setChecked(!generated.values.encryption_enable);
    await page.getByRole('button', { name: 'Save settings', exact: true }).click();
    await page.waitForFunction(() =>
        document
            .querySelector('#free-library-app-root')
            .shadowRoot.textContent.includes('Settings are up to date.'),
    );
    assert.equal(
        (await api(page, 'settings')).data.values.encryption_enable,
        !generated.values.encryption_enable,
    );
    await capture('desktop-encryption');
    results.push({ name: 'key-create-backup-hide-and-enable', passed: true });

    await page.getByRole('button', { name: 'Installation setup', exact: true }).click();
    // A new library is guided first.
    await page.getByRole('button', { name: 'Advanced setup', exact: true }).click();
    await page.locator('.free-library-setup-assistant').waitFor();
    await page
        .getByText('Loading installation setup…', { exact: true })
        .waitFor({ state: 'hidden' });
    await page.getByLabel('Public catalogue name', { exact: true }).fill('Fixture Library');
    await page
        .getByLabel('Public catalogue summary', { exact: true })
        .fill('A disposable library for settings verification.');
    const [presentationSave] = await Promise.all([
        page.waitForResponse(
            (response) =>
                decodeURIComponent(response.url()).includes('setup/presentation') &&
                response.request().method() !== 'GET',
        ),
        page.getByRole('button', { name: 'Save heading and description', exact: true }).click(),
    ]);
    assert.equal(presentationSave.status(), 200);
    assert.equal(
        (await api(page, 'setup/presentation')).data.presentation.catalogue_name,
        'Fixture Library',
    );
    await capture('desktop-setup');
    await page
        .getByLabel('Public catalogue summary', { exact: true })
        .fill('Keep this unsaved setup draft.');
    await page.getByRole('button', { name: 'General', exact: true }).click();
    await page.getByRole('button', { name: 'Installation setup', exact: true }).click();
    assert.equal(
        await page.getByLabel('Public catalogue summary', { exact: true }).inputValue(),
        'Keep this unsaved setup draft.',
    );
    results.push({ name: 'setup-draft-survives-section-switch', passed: true });

    for (const width of [390, 320]) {
        await page.setViewportSize({ width, height: 900 });
        await page.getByRole('button', { name: 'General', exact: true }).click();
        await capture(`${width}-general`);
        await page.getByRole('button', { name: 'Storage & Google', exact: true }).click();
        await capture(`${width}-google`);
        await page.getByRole('button', { name: 'Encryption', exact: true }).click();
        await capture(`${width}-encryption`);
    }
    await page.goto(
        new URL('/wp-admin/options-general.php?page=free-library-settings', origin).href,
    );
    await settingsReady(page);
    assert.equal(new URL(page.url()).searchParams.get('free_library_manage'), '1');
    results.push({ name: 'legacy-admin-bookmark-redirect', passed: true });
    const invalidCallback = await page.goto(
        new URL(
            '/wp-admin/options-general.php?page=free-library-settings&code=synthetic&state=invalid',
            origin,
        ).href,
    );
    assert.equal(invalidCallback.status(), 403, 'Legacy OAuth callback keeps its nonce gate.');
    await page.goto(settingsUrl);
    await settingsReady(page);
    results.push({ name: 'legacy-oauth-callback-invalid-state-denied', passed: true });

    const editorContext = await browser.newContext();
    const editor = await editorContext.newPage();
    await login(editor, 'settings-editor');
    const denied = await editor.goto(settingsUrl);
    assert.equal(denied.status(), 403);
    await editorContext.close();
    results.push({ name: 'editor-settings-entry-denied', passed: true });
    // The same settings component also works inside an adopted catalogue.
    if (process.env.FL_SETTINGS_BROWSER_CATALOGUE === '1') {
        await page.setViewportSize({ width: 1280, height: 960 });
        const catalogue = await page.evaluate(
            async ({ origin }) => {
                const response = await fetch(`${origin}/?rest_route=/wp/v2/pages`, {
                    method: 'POST',
                    headers: {
                        'X-WP-Nonce': window.freeLibrarySettings.rest_nonce,
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        title: 'Settings fixture catalogue',
                        slug: 'settings-fixture-catalogue',
                        status: 'publish',
                        content: '[free_library]',
                    }),
                });
                const data = await response.json();
                return { status: response.status, id: data.id, link: data.link };
            },
            { origin: origin.origin },
        );
        assert.equal(catalogue.status, 201);
        await page.getByRole('button', { name: 'Reload settings', exact: true }).click();
        await settingsReady(page);
        await page.getByLabel('Library page', { exact: true }).selectOption(String(catalogue.id));
        await page.getByRole('button', { name: 'Save settings', exact: true }).click();
        await page.waitForFunction(() =>
            document
                .querySelector('#free-library-app-root')
                .shadowRoot.textContent.includes('Settings are up to date.'),
        );
        assert.equal((await api(page, 'settings')).data.values.page_id, catalogue.id);
        await page.goto(new URL('manage/?tab=settings', catalogue.link).href);
        await settingsReady(page);
        assert.equal(
            await page.getByLabel('Library page', { exact: true }).inputValue(),
            String(catalogue.id),
        );
        await capture('desktop-catalogue-settings');
        results.push({ name: 'catalogue-page-save-and-integrated-management', passed: true });
    }
    assert.deepEqual(errors, []);
    await writeFile(
        path.join(output, 'acceptance.json'),
        JSON.stringify({ results, errors }, null, 2),
    );
    console.log(`Settings browser acceptance passed (${results.length} checks/captures).`);
} catch (error) {
    console.log('Failure location:', page.url());
    console.log('Failure body:', (await page.locator('body').innerText()).slice(0, 1600));
    await page.screenshot({ path: path.join(output, 'failure.png') });
    throw error;
} finally {
    await browser.close();
}
