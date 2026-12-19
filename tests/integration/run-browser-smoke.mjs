import assert from 'node:assert/strict';
import { chmod, mkdtemp, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import process from 'node:process';
import { chromium, expect } from '@playwright/test';

const EXPECTED_ITEM_TITLE = 'Browser smoke catalogue item';
const EXPECTED_CATALOGUE_NAME = 'Carlina Library';
const EXPECTED_AUTHOR_NAME = 'Browser smoke contributor';
const [catalogueUrlArgument, editorFixtureArgument] = process.argv.slice(2);

if (!catalogueUrlArgument) {
    throw new Error('Usage: node tests/integration/run-browser-smoke.mjs <catalogue-url>');
}

const catalogueUrl = new URL(catalogueUrlArgument);
assert.equal(catalogueUrl.protocol, 'http:', 'browser rehearsal must use disposable HTTP');
assert.equal(catalogueUrl.hostname, '127.0.0.1', 'browser rehearsal must stay on loopback');
assert.match(catalogueUrl.port, /^\d+$/, 'browser rehearsal requires a random published port');
assert.equal(catalogueUrl.username, '', 'browser URL must not contain credentials');
assert.equal(catalogueUrl.password, '', 'browser URL must not contain credentials');

const allowedOrigin = catalogueUrl.origin;
const editorFixture = editorFixtureArgument ? JSON.parse(editorFixtureArgument) : null;
if (editorFixture) {
    for (const id of Object.values(editorFixture)) {
        assert.ok(
            Number.isSafeInteger(id) && id > 0,
            'editor fixture IDs must be positive integers',
        );
    }
    assert.ok(process.env.FL_BROWSER_ADMIN_PASSWORD, 'disposable editor authentication is absent');
}
const artifactDirectory = await mkdtemp(join(tmpdir(), 'free-library-browser-smoke.'));
await chmod(artifactDirectory, 0o700);

let browser;
let context;
let page;
let tracing = false;
let authenticating = false;

const unexpectedExternalRequests = new Set();
const pageErrors = [];
const failedResources = [];
const consoleErrors = [];
let expectedRefusalRequested = false;
let expectedRefusalConsoleErrors = 0;
const expectedRecoveryConsoleErrors = new Map();

try {
    browser = await chromium.launch({ headless: true });
    context = await browser.newContext();
    await context.tracing.start({
        screenshots: true,
        snapshots: true,
        sources: true,
    });
    tracing = true;

    await context.route('**/*', async (route) => {
        const requestUrl = new URL(route.request().url());
        if (
            requestUrl.origin === allowedOrigin ||
            ['about:', 'blob:', 'data:'].includes(requestUrl.protocol)
        ) {
            await route.continue();
            return;
        }

        unexpectedExternalRequests.add(`${requestUrl.origin}${requestUrl.pathname}`);
        await route.abort('blockedbyclient');
    });

    page = await context.newPage();
    page.on('requestfailed', (request) => {
        if (!authenticating && failedResources.length < 20) {
            failedResources.push({
                type: request.resourceType(),
                reason: request.failure()?.errorText.match(/net::ERR_[A-Z_]+/)?.[0] || 'unknown',
            });
        }
    });
    page.on('pageerror', (error) => pageErrors.push(error.message));
    page.on('console', (message) => {
        if ('error' === message.type()) {
            const expectedRefusalUrl = editorFixture
                ? new URL(`/wp-json/free-library/v1/items/${editorFixture.bare}`, allowedOrigin)
                : null;
            expectedRefusalUrl?.searchParams.set('_locale', 'user');
            if (
                expectedRefusalRequested &&
                expectedRefusalConsoleErrors === 0 &&
                expectedRefusalUrl &&
                message.location().url === expectedRefusalUrl.href &&
                /^Failed to load resource:.*409/.test(message.text())
            ) {
                expectedRefusalConsoleErrors += 1;
                return;
            }
            const location = message.location().url;
            const expectedRecovery = expectedRecoveryConsoleErrors.get(location);
            if (expectedRecovery === 0 && /^Failed to load resource:.*500/.test(message.text())) {
                expectedRecoveryConsoleErrors.set(location, 1);
                return;
            }
            consoleErrors.push({ text: message.text(), location: message.location() });
        }
    });

    const documentResponse = await page.goto(catalogueUrl.href, {
        waitUntil: 'domcontentloaded',
        timeout: 30_000,
    });
    assert.ok(documentResponse, 'catalogue navigation did not return an HTTP response');
    assert.equal(documentResponse.status(), 200, 'catalogue navigation must return HTTP 200');

    await page.locator('#free-library-app-root').waitFor({ state: 'visible', timeout: 30_000 });
    await page
        .locator('.free-library-react-app')
        .getByRole('heading', { name: EXPECTED_CATALOGUE_NAME, level: 1, exact: true })
        .waitFor({
            state: 'visible',
            timeout: 30_000,
        });
    await page
        .locator('.free-library-react-app')
        .getByRole('heading', {
            name: EXPECTED_ITEM_TITLE,
            exact: true,
        })
        .waitFor({
            state: 'visible',
            timeout: 30_000,
        });

    const browserEvidence = await page.evaluate(async (expectedTitle) => {
        const settings = window.freeLibrarySettings;
        const initialState = window.freeLibraryInitialState;
        if (!settings || !initialState) {
            return { bootstrap: false };
        }

        const restBase = new URL(settings.rest_url, window.location.href);
        const response = await fetch(new URL('items?per_page=10', restBase), {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        });
        const payload = await response.json();

        return {
            bootstrap: true,
            initialRoute: initialState.route,
            restOrigin: restBase.origin,
            restPath: restBase.pathname,
            restStatus: response.status,
            itemFound:
                Array.isArray(payload) && payload.some((item) => item?.title === expectedTitle),
        };
    }, EXPECTED_ITEM_TITLE);

    assert.equal(browserEvidence.bootstrap, true, 'catalogue bootstrap globals were not emitted');
    assert.equal(
        browserEvidence.initialRoute,
        'catalogue',
        'fresh catalogue must boot the catalogue route',
    );
    assert.equal(
        browserEvidence.restOrigin,
        allowedOrigin,
        'REST discovery must remain same-origin',
    );
    assert.equal(
        browserEvidence.restPath,
        '/wp-json/free-library/v1/',
        'unexpected REST base path',
    );
    assert.equal(
        browserEvidence.restStatus,
        200,
        'anonymous catalogue REST request must return HTTP 200',
    );
    assert.equal(
        browserEvidence.itemFound,
        true,
        'anonymous catalogue REST response omitted the smoke item',
    );

    assert.deepEqual(
        [...unexpectedExternalRequests],
        [],
        'catalogue attempted an external request',
    );
    assert.deepEqual(pageErrors, [], 'catalogue raised an uncaught browser error');
    assert.deepEqual(consoleErrors, [], 'catalogue emitted a browser console error');

    const staticContext = await browser.newContext({
        javaScriptEnabled: false,
        viewport: { width: 320, height: 844 },
    });
    try {
        await staticContext.route('**/*', (route) =>
            new URL(route.request().url()).origin === allowedOrigin
                ? route.continue()
                : route.abort('blockedbyclient'),
        );
        const staticPage = await staticContext.newPage();
        const response = await staticPage.goto(
            new URL('/browser-smoke-preview/', allowedOrigin).href,
        );
        assert.equal(response.status(), 200);
        assert.match(response.headers()['cache-control'] || '', /private/);
        assert.match(response.headers()['cache-control'] || '', /no-store/);
        const preview = staticPage.locator('.free-library-public-fallback');
        assert.equal(
            await preview.count(),
            1,
            'Actual anonymous REST reads must admit the no-JavaScript fallback.',
        );
        assert.equal(await preview.locator('li a').textContent(), EXPECTED_ITEM_TITLE);
        assert.equal(
            await preview.locator('script').count(),
            0,
            'WordPress sanitizes the collection description.',
        );
        assert.equal(await preview.locator('strong').count(), 0);
        assert.match(
            (await preview.locator('p').allTextContents()).join('\n'),
            /Public preview description\./,
            'The fallback retains the collection summary as sanitized plain text.',
        );
        const serverHref = await preview.locator('li a').getAttribute('href');
        await page.goto(new URL('/browser-smoke-preview/', allowedOrigin).href);
        await page.locator('.fl-item-card h3 a').waitFor();
        assert.equal(
            await page.locator('.fl-item-card h3 a').getAttribute('href'),
            serverHref,
            'Packaged client and SSR retain the canonical link.',
        );
    } finally {
        await staticContext.close();
    }
    await page.goto(new URL('authors/', catalogueUrl).href);
    const library = page.locator('#free-library-app-root');
    const contributorPath = new URL('author/browser-smoke-contributor', catalogueUrl).pathname;
    const directoryLink = library.locator(`a[href="${contributorPath}"]`);
    // The public SQL seed omits bio; this text proves the hydrated directory response was admitted.
    await expect(directoryLink).toContainText('Browser directory biography.');
    await directoryLink.click();
    await expect(
        library.getByRole('heading', { level: 1, name: EXPECTED_AUTHOR_NAME, exact: true }),
    ).toBeVisible();
    await expect(library.locator('h3 a').filter({ hasText: EXPECTED_ITEM_TITLE })).toHaveText(
        EXPECTED_ITEM_TITLE,
    );
    // A direct reload exercises the same canonical item page through server seed admission.
    await page.reload();
    await expect(
        library.getByRole('heading', { level: 1, name: EXPECTED_AUTHOR_NAME, exact: true }),
    ).toBeVisible();
    await expect(library.locator('h3 a').filter({ hasText: EXPECTED_ITEM_TITLE })).toHaveText(
        EXPECTED_ITEM_TITLE,
    );
    console.log('Installed public directory, author resource reads and profile bootstrap passed.');
    assert.deepEqual([...unexpectedExternalRequests], [], 'Preview attempted an external request.');
    assert.deepEqual(pageErrors, [], 'Preview raised a browser error.');
    assert.deepEqual(consoleErrors, [], 'Preview emitted a console error.');

    if (editorFixture) {
        // Do not record disposable authentication/session material in a trace.
        await context.tracing.stop();
        tracing = false;
        authenticating = true;
        const editorUrl = (id) => new URL(`edit-item/${id}/`, catalogueUrl).href;
        const loginUrl = new URL('/wp-login.php', allowedOrigin);
        loginUrl.searchParams.set('redirect_to', editorUrl(editorFixture.video));
        try {
            await page.goto(loginUrl.href);
            let credentialsReady = false;
            for (let attempt = 0; attempt < 2; attempt += 1) {
                await page.getByLabel('Username or Email Address').fill('fl_rehearsal_admin');
                await page
                    .getByLabel('Password', { exact: true })
                    .fill(process.env.FL_BROWSER_ADMIN_PASSWORD);
                credentialsReady = await page.evaluate(
                    (password) =>
                        document.querySelector('#user_login')?.value === 'fl_rehearsal_admin' &&
                        document.querySelector('#user_pass')?.value === password,
                    process.env.FL_BROWSER_ADMIN_PASSWORD,
                );
                if (credentialsReady) break;
            }
            assert.equal(credentialsReady, true, 'disposable login fields were not ready');
            await page.getByRole('button', { name: 'Log In', exact: true }).click();
            await page.waitForURL(editorUrl(editorFixture.video));
        } catch {
            throw new Error('Disposable authentication failed; credential details are omitted.');
        }
        authenticating = false;

        const readEditor = async (id) => {
            const result = await page.evaluate(async (itemId) => {
                const settings = window.freeLibrarySettings;
                const response = await fetch(
                    new URL(`items/${itemId}?context=edit`, settings.rest_url),
                    { headers: { 'X-WP-Nonce': settings.rest_nonce }, credentials: 'same-origin' },
                );
                return { status: response.status, data: await response.json() };
            }, id);
            assert.equal(
                result.status,
                200,
                'authenticated edit read must use the actual REST route',
            );
            return result.data;
        };
        const openContent = async (id) => {
            await page.goto(editorUrl(id));
            await page.getByRole('heading', { name: 'Edit Item', exact: true }).waitFor();
            await page.getByRole('button', { name: 'Next', exact: true }).click();
            await page.getByRole('heading', { name: 'Media & Content', exact: true }).waitFor();
        };
        const assertCanonicalInput = (node) => {
            for (const field of ['item_author', 'book_language', 'item_book_language']) {
                assert.equal(
                    Object.hasOwn(node, field),
                    false,
                    'payload contains retired metadata',
                );
            }
            assert.equal(
                Object.hasOwn(node, 'youtube_id'),
                false,
                'ordinary payload contains a retired alias',
            );
            assert.equal(
                Object.hasOwn(node, 'item_youtube_id'),
                false,
                'ordinary payload contains a retired mapped alias',
            );
            for (const group of ['structure', 'auxiliary', 'related_materials', 'children']) {
                for (const child of node[group] || []) assertCanonicalInput(child);
            }
        };
        const save = async (id) => {
            const responsePromise = page.waitForResponse(
                (response) =>
                    response.request().method() === 'POST' &&
                    new URL(response.url()).pathname === `/wp-json/free-library/v1/items/${id}`,
            );
            await page.getByRole('button', { name: 'Save Changes', exact: true }).click();
            const response = await responsePromise;
            let failureCode = '';
            if (response.status() !== 200) {
                const failure = await response.json().catch(() => null);
                if (typeof failure?.code === 'string' && /^[a-z0-9_]{1,80}$/.test(failure.code))
                    failureCode = ` (${failure.code})`;
            }
            assert.equal(
                response.status(),
                200,
                `the packaged editor save must persist successfully${failureCode}`,
            );
            const input = response.request().postDataJSON();
            assertCanonicalInput(input);
            assert.equal(input.item_status, 'draft', 'editing preserves the fixture draft status');
            assert.equal(
                (await response.json()).status,
                'draft',
                'the stored result remains a draft',
            );
            await response.finished();
            // All successful save fixtures are private drafts. Await the actual
            // form redirect before a new document navigation can interrupt it.
            const draftsPath = new URL('my-library', catalogueUrl).pathname;
            await page.waitForURL(
                (url) =>
                    url.pathname.replace(/\/$/, '') === draftsPath &&
                    url.searchParams.get('view') === 'drafts',
            );
            await page.getByRole('button', { name: /^Drafts\b/ }).waitFor();
            return input;
        };
        const version = (item, id) => item.versions.find((row) => Number(row.id) === id);
        const assertVideoHistory = (item) => {
            assert.equal(version(item, editorFixture.dub)?.source_value, 'dubvideo123');
            assert.equal(version(item, editorFixture.dub)?.version_role, 'dub');
            assert.equal(version(item, editorFixture.history)?.readiness_status, 'superseded');
            assert.equal(version(item, editorFixture.blocked)?.readiness_status, 'quarantined');
        };

        await openContent(editorFixture.video);
        const manualId = page.getByLabel('Manual YouTube ID (Optional)', { exact: true });
        assert.equal(
            await manualId.inputValue(),
            'fixture1234',
            'canonical ready main must populate the control',
        );
        const beforeInvalid = await readEditor(editorFixture.video);
        assert.equal(
            beforeInvalid.content_revision,
            1,
            'edit revision is independent of localization',
        );
        let videoPosts = 0;
        const countVideoPosts = (request) => {
            if (
                request.method() === 'POST' &&
                new URL(request.url()).pathname ===
                    `/wp-json/free-library/v1/items/${editorFixture.video}`
            ) {
                videoPosts++;
            }
        };
        page.on('request', countVideoPosts);
        await manualId.fill('short');
        await page.getByRole('button', { name: 'Save Changes', exact: true }).click();
        await page
            .getByLabel('Notifications')
            .getByText('Enter a valid 11-character YouTube ID or clear the field.', { exact: true })
            .waitFor();
        assert.equal(videoPosts, 0, 'invalid manual drafts must not issue a save');
        assert.deepEqual((await readEditor(editorFixture.video)).versions, beforeInvalid.versions);

        await manualId.fill('replace1234');
        const replacementInput = await save(editorFixture.video);
        page.off('request', countVideoPosts);
        assert.deepEqual(replacementInput.delete_versions, []);
        let persisted = await readEditor(editorFixture.video);
        assert.equal(
            version(persisted, editorFixture.main)?.source_value,
            'fixture1234',
            'preferred source replacement preserves the previous canonical identity',
        );
        assert.equal(Number(version(persisted, editorFixture.main)?.is_primary), 0);
        assertVideoHistory(persisted);
        const replaced = persisted.versions.find(
            (row) =>
                row.version_role === 'main' &&
                row.source_value === 'replace1234' &&
                row.readiness_status === 'ready',
        );
        assert.ok(
            replaced && Number(replaced.id) !== editorFixture.main,
            'replacement has a new canonical identity',
        );

        await openContent(editorFixture.video);
        await page.getByRole('button', { name: 'Clear streaming video', exact: true }).click();
        const clearedInput = await save(editorFixture.video);
        assert.deepEqual(clearedInput.delete_versions, [Number(replaced.id)]);
        persisted = await readEditor(editorFixture.video);
        assert.equal(version(persisted, Number(replaced.id)), undefined);
        assertVideoHistory(persisted);

        await openContent(editorFixture.container);
        const nestedBefore = await readEditor(editorFixture.container);
        assert.equal(
            nestedBefore.structure.find((child) => Number(child.id) === editorFixture.unit)
                ?.content_revision,
            1,
            'nested edit revision is independent of localization',
        );
        await page.getByRole('button', { name: 'Clear streaming video', exact: true }).click();
        await page
            .getByLabel('File / URL', { exact: true })
            .fill('https://example.invalid/editor-replacement.pdf');
        const nestedInput = await save(editorFixture.container);
        const unitInput = nestedInput.structure.find(
            (child) => child.item_id === editorFixture.unit,
        );
        const auxInput = nestedInput.auxiliary.find(
            (child) => child.item_id === editorFixture.auxiliary,
        );
        assert.ok(unitInput, 'the canonical child input retains the unit item_id');
        assert.ok(auxInput, 'the canonical child input retains the auxiliary item_id');
        assert.equal(Object.hasOwn(unitInput, 'id'), false, 'child inputs omit read-response IDs');
        assert.equal(Object.hasOwn(auxInput, 'id'), false, 'child inputs omit read-response IDs');
        assert.deepEqual(unitInput.delete_versions, [editorFixture.unit_main]);
        assert.deepEqual(auxInput.delete_versions, [editorFixture.aux_main]);
        const unit = await readEditor(editorFixture.unit);
        assert.equal(version(unit, editorFixture.unit_main), undefined);
        assert.equal(version(unit, editorFixture.unit_dub)?.source_value, 'dubvideo123');
        const auxiliary = await readEditor(editorFixture.auxiliary);
        assert.equal(version(auxiliary, editorFixture.aux_main), undefined);
        assert.equal(
            version(auxiliary, editorFixture.aux_kept)?.source_value,
            'https://example.invalid/editor-transcript.pdf',
        );
        assert.ok(
            auxiliary.versions.some(
                (row) =>
                    row.version_role === 'main' &&
                    row.source_value === 'https://example.invalid/editor-replacement.pdf',
            ),
        );
        await openContent(editorFixture.bare);
        const bareBefore = await readEditor(editorFixture.bare);
        assert.deepEqual(bareBefore.versions, []);
        await page.getByLabel('Manual YouTube ID (Optional)', { exact: true }).fill('replace1234');
        const refusedResponsePromise = page.waitForResponse(
            (response) =>
                response.request().method() === 'POST' &&
                new URL(response.url()).pathname ===
                    `/wp-json/free-library/v1/items/${editorFixture.bare}`,
        );
        expectedRefusalRequested = true;
        await page.getByRole('button', { name: 'Save Changes', exact: true }).click();
        const refusedResponse = await refusedResponsePromise;
        assert.equal(refusedResponse.status(), 409);
        assert.equal((await refusedResponse.json()).code, 'library_youtube_conversion_required');
        assertCanonicalInput(refusedResponse.request().postDataJSON());
        await page
            .getByLabel('Notifications')
            .getByText(
                'This item needs an explicit legacy YouTube conversion before its media can be changed.',
                { exact: true },
            )
            .waitFor();
        assert.equal(
            await page.getByLabel('Manual YouTube ID (Optional)', { exact: true }).inputValue(),
            'replace1234',
            'conversion refusal must retain the unsaved draft',
        );
        assert.deepEqual(await readEditor(editorFixture.bare), bareBefore);

        const partialMessage =
            'Some changes may have been saved, but the save could not be completed. Review the item before saving again.';
        const responseMessage =
            'The item was saved, but its response could not be loaded. Reopen the saved item before making another save.';
        const titleInput = () => page.getByLabel('Title', { exact: false });
        const recoveryPosts = new Map();
        page.on('request', (request) => {
            if (request.method() === 'POST') {
                const pathname = new URL(request.url()).pathname;
                recoveryPosts.set(pathname, (recoveryPosts.get(pathname) || 0) + 1);
            }
        });
        const armExpectedFailure = (pathname) => {
            const url = new URL(pathname, allowedOrigin);
            url.searchParams.set('_locale', 'user');
            expectedRecoveryConsoleErrors.set(url.href, 0);
            return page.waitForResponse(
                (response) =>
                    response.request().method() === 'POST' &&
                    new URL(response.url()).pathname === pathname,
            );
        };
        for (const mode of ['partial', 'response', 'update_lost']) {
            const id = editorFixture[`recovery_${mode}`];
            const pathname = `/wp-json/free-library/v1/items/${id}`;
            const savedTitle = `browser-editor-recovery-${mode}-saved`;
            await page.goto(editorUrl(id));
            await page.getByRole('heading', { name: 'Edit Item', exact: true }).waitFor();
            await titleInput().fill(savedTitle);
            const failurePromise = armExpectedFailure(pathname);
            await page.getByRole('button', { name: 'Save Changes', exact: true }).click();
            const failure = await failurePromise;
            assert.equal(failure.status(), 500, 'the real REST fault must retain HTTP 500');
            const error = await failure.json();
            assert.equal(
                error.code,
                mode === 'response' ? 'item_save_response_failed' : 'item_save_failed',
            );
            if (mode === 'response') {
                assert.equal(error.data.item_id, id);
                assert.equal(error.data.save_committed, true);
            } else {
                assert.equal(error.data.recovery_item_id, id);
                assert.equal(error.data.save_state, 'partial_or_unverified');
                assert.equal(error.data.failed_step, 'save');
                assert.equal(Object.hasOwn(error.data, 'save_committed'), false);
            }
            const reopen = page.getByRole('button', { name: 'Reopen item', exact: true });
            const guard = page.getByRole('alert').filter({ has: reopen });
            await guard
                .getByText(mode === 'response' ? responseMessage : partialMessage, { exact: true })
                .waitFor();
            const saveButton = page.getByRole('button', { name: 'Save Changes', exact: true });
            await expect(saveButton).toBeDisabled();
            await saveButton.evaluate((button) => button.click());
            const persistedAfterFault = await readEditor(id);
            assert.equal(persistedAfterFault.title, savedTitle);
            assert.equal(Number(persistedAfterFault.content_revision), 2);
            assert.equal(
                recoveryPosts.get(pathname),
                1,
                'the guarded form must not replay its save',
            );

            const reloaded = page.waitForEvent('domcontentloaded');
            await reopen.click();
            await reloaded;
            await page.getByRole('heading', { name: 'Edit Item', exact: true }).waitFor();
            await expect(titleInput()).toHaveValue(savedTitle);
            await expect(
                page.getByRole('button', { name: 'Save Changes', exact: true }),
            ).toBeEnabled();
            assert.equal(new URL(page.url()).pathname, new URL(editorUrl(id)).pathname);
            await titleInput().fill(`browser-editor-recovery-${mode}-reviewed`);
            await save(id);
            assert.equal(recoveryPosts.get(pathname), 2, 'one reviewed save may follow reopening');
        }

        await page.goto(new URL('add-item/', catalogueUrl).href);
        await page.getByRole('heading', { name: 'Add New Item', exact: true }).waitFor();
        await page.getByRole('button', { name: /^browser-editor-video\b/ }).click();
        await titleInput().fill('browser-editor-lost-create');
        await page.getByRole('button', { name: 'Next', exact: true }).click();
        await page.getByLabel('Manual YouTube ID (Optional)', { exact: true }).fill('createvid12');
        for (let step = 0; step < 2; step += 1) {
            await page.getByRole('button', { name: 'Next', exact: true }).click();
        }
        const createPath = '/wp-json/free-library/v1/items';
        const lostCreatePromise = armExpectedFailure(createPath);
        await page.getByRole('button', { name: 'Save Draft', exact: true }).click();
        const lostCreate = await lostCreatePromise;
        assert.equal(lostCreate.status(), 500);
        const createError = await lostCreate.json();
        assert.equal(createError.code, 'item_save_failed');
        assert.equal(createError.data.recovery_item_id, null);
        assert.equal(createError.data.save_state, 'partial_or_unverified');
        assert.equal(createError.data.failed_step, 'save');
        assert.equal(Object.hasOwn(createError.data, 'item_id'), false);
        assert.equal(Object.hasOwn(createError.data, 'save_committed'), false);
        const find = page.getByRole('button', { name: 'Find item', exact: true });
        await page.getByRole('alert').filter({ has: find }).getByText(partialMessage).waitFor();
        await expect(page.getByRole('button', { name: 'Save Draft', exact: true })).toBeDisabled();
        await expect(page.getByRole('button', { name: 'Publish', exact: true })).toBeDisabled();
        assert.equal(recoveryPosts.get(createPath), 1, 'the unacknowledged create must not repeat');
        await find.click();
        await page.waitForURL(
            (url) =>
                url.pathname.replace(/\/$/, '') === new URL('my-library', catalogueUrl).pathname,
        );
        await page.getByRole('button', { name: /^Drafts\b/ }).click();
        await page
            .getByRole('heading', { name: 'browser-editor-lost-create', exact: true })
            .waitFor();
        assert.equal(
            recoveryPosts.get(createPath),
            1,
            'finding the item must not create another one',
        );

        const assertManagedPreview = async (expectedUrl = null) => {
            // Protected reads rotate credentials; assert the resource and loaded pixels.
            // Keep signed URLs out of assertion diagnostics.
            await expect
                .poll(async () => {
                    const preview = page.locator('.free-library-image-uploader img');
                    if ((await preview.count()) !== 1) return false;
                    return preview
                        .evaluate((image, expected) => {
                            try {
                                const actual = new URL(image.src);
                                const target = expected ? new URL(expected) : null;
                                const bounds = image.getBoundingClientRect();
                                return (
                                    actual.origin === location.origin &&
                                    (!target ||
                                        (actual.origin === target.origin &&
                                            actual.pathname === target.pathname)) &&
                                    image.complete &&
                                    image.naturalWidth > 0 &&
                                    bounds.width > 0 &&
                                    bounds.height > 0
                                );
                            } catch {
                                return false;
                            }
                        }, expectedUrl)
                        .catch(() => false);
                })
                .toBe(true);
        };
        const chooseNativeImage = async (action) => {
            const uploader = page.locator('.free-library-image-uploader');
            const preview = uploader.locator('img');
            const previous = (await preview.count()) ? await preview.getAttribute('src') : null;
            await uploader
                .getByRole('button', { name: /^(Upload|Change) Image$/, exact: true })
                .click();
            const nativeFrame = page.locator('.media-modal');
            await expect(nativeFrame).toBeVisible();
            await expect(page.locator('body')).toHaveClass(/\bfree-library-media-frame-open\b/);
            if (action === 'select') {
                await nativeFrame.getByText('Media Library', { exact: true }).click();
                await nativeFrame
                    .locator(`.attachments .attachment[data-id="${editorFixture.image}"]`)
                    .click();
                await nativeFrame
                    .getByRole('button', { name: 'Use this image', exact: true })
                    .click();
                await assertManagedPreview();
            } else {
                if (action === 'escape') await page.keyboard.press('Escape');
                else await nativeFrame.locator('.media-modal-close').click();
                assert.equal(
                    (await uploader.locator('img').getAttribute('src')) === previous,
                    true,
                    'cancelling the installed picker preserves the current preview',
                );
            }
            await expect(nativeFrame).toBeHidden();
            await expect(page.locator('body')).not.toHaveClass(/\bfree-library-media-frame-open\b/);
        };

        await openContent(editorFixture.video);
        await chooseNativeImage('select');
        const imageInput = await save(editorFixture.video);
        assert.equal(imageInput.item_image_id, editorFixture.image);
        assert.equal(imageInput.thumbnail_path, '');
        const withCover = await readEditor(editorFixture.video);
        assert.ok(withCover.thumbnail_path, 'native attachment is staged into a managed cover');
        await openContent(editorFixture.video);
        await assertManagedPreview(withCover.image_url);
        await chooseNativeImage('cancel');

        const authorSetup = await page.evaluate(async () => {
            const settings = window.freeLibrarySettings;
            const response = await fetch(new URL('authors', settings.rest_url), {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': settings.rest_nonce },
                body: JSON.stringify({
                    name: 'Browser native picker author',
                    type: 'custom',
                    entity_type: 'person',
                }),
            });
            return { status: response.status, data: await response.json() };
        });
        assert.equal(authorSetup.status, 201);
        const authorId =
            typeof authorSetup.data.id === 'string' && /^[1-9][0-9]*$/.test(authorSetup.data.id)
                ? Number(authorSetup.data.id)
                : authorSetup.data.id;
        assert.ok(Number.isSafeInteger(authorId) && authorId > 0);
        assert.equal(typeof authorSetup.data.slug, 'string');
        const authorUrl = new URL(`author/${authorSetup.data.slug}/`, catalogueUrl).href;
        await page.goto(authorUrl);
        await page.getByRole('button', { name: 'Edit Profile', exact: true }).click();
        await page.getByRole('heading', { name: 'Edit Author Profile', exact: true }).waitFor();
        await chooseNativeImage('select');
        const authorPath = `/wp-json/free-library/v1/authors/${authorSetup.data.slug}`;
        const authorSave = page.waitForResponse(
            (response) =>
                new URL(response.url()).pathname === authorPath &&
                (response.request().method() === 'PUT' ||
                    (response.request().method() === 'POST' &&
                        response.request().headers()['x-http-method-override'] === 'PUT')),
        );
        await page.getByRole('button', { name: 'Save Changes', exact: true }).click();
        const authorResponse = await authorSave;
        assert.equal(authorResponse.status(), 200);
        assert.equal(authorResponse.request().postDataJSON().photo_id, editorFixture.image);
        assert.equal(authorResponse.request().postDataJSON().photo_path, '');
        const savedAuthor = await authorResponse.json();
        assert.equal(Number(savedAuthor.id), authorId);
        assert.ok(
            savedAuthor.photo_path,
            'native attachment is staged into a managed author photo',
        );
        await page.getByRole('heading', { name: 'Edit Author Profile', exact: true }).waitFor({
            state: 'hidden',
        });
        await page.reload();
        await page.getByRole('button', { name: 'Edit Profile', exact: true }).click();
        await page.getByRole('heading', { name: 'Edit Author Profile', exact: true }).waitFor();
        await assertManagedPreview(savedAuthor.photo_url);
        await chooseNativeImage('escape');
        await expect(
            page.getByRole('heading', { name: 'Edit Author Profile', exact: true }),
        ).toBeVisible();
        await page.getByRole('button', { name: 'Cancel', exact: true }).click();

        assert.deepEqual(
            [...unexpectedExternalRequests],
            [],
            'editor attempted an external request',
        );
        assert.equal(pageErrors.length, 0, 'editor raised a browser error');
        assert.equal(consoleErrors.length, 0, 'editor emitted a console error');
        console.log(
            'Packaged editor canonical replacement, clear, invalid draft, nested saves and conversion refusal passed.',
        );
        console.log(
            'Four native REST save faults, guarded retries, exact reopening and unknown-create discovery passed.',
        );
        console.log(
            'Installed WordPress image selection, managed saves, reload and cancellation passed in item and author editors.',
        );
    }

    if (tracing) {
        await context.tracing.stop();
        tracing = false;
    }
    await browser.close();
    browser = undefined;
    await rm(artifactDirectory, { recursive: true, force: true });
    console.log(`Chromium catalogue smoke passed at ${catalogueUrl.href}`);
} catch (error) {
    if (page && !page.isClosed() && !authenticating) {
        await page
            .screenshot({
                path: join(artifactDirectory, 'failure.png'),
                fullPage: true,
            })
            .catch(() => {});
    }
    if (context && tracing) {
        await context.tracing.stop({ path: join(artifactDirectory, 'trace.zip') }).catch(() => {});
        tracing = false;
    }
    if (authenticating) {
        await rm(artifactDirectory, { recursive: true, force: true });
        console.error('Chromium authentication failed; no credential artifacts were recorded.');
    } else {
        // Store finite categories only: no URLs, request bodies, cookies,
        // console text or credentials from authenticated synthetic checks.
        await writeFile(
            join(artifactDirectory, 'failure-diagnostic.json'),
            JSON.stringify({
                editor: Boolean(editorFixture),
                page_error_count: pageErrors.length,
                console_error_count: consoleErrors.length,
                blocked_external_request_count: unexpectedExternalRequests.size,
                failed_resources: failedResources,
            }),
            { mode: 0o600 },
        ).catch(() => {});
        console.error(
            `Chromium catalogue smoke failed; private artifacts retained at ${artifactDirectory}`,
        );
    }
    await browser?.close().catch(() => {});
    throw error;
}
