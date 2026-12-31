// Loopback-only mobile acceptance with a synthetic EPUB and the real shadow host.
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdir } from 'node:fs/promises';
import { chromium } from '@playwright/test';

const server = spawn(process.execPath, ['tests/fixtures/reader-editions/serve.mjs'], {
    // Port 0: the fixture picks a free port and prints its address.
    env: { ...process.env, READER_FIXTURE_PORT: '0' },
    stdio: ['ignore', 'pipe', 'pipe'],
});
const untilTrue = async (check) => {
    for (let i = 0; i < 40 && !check(); i++) await new Promise((r) => setTimeout(r, 100));
    assert.ok(check(), 'Chapter frame is present');
};
let browser;
let origin = '';
try {
    await new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error('Fixture startup timed out')), 20000);
        server.stdout.on('data', (chunk) => {
            const found = /http:\/\/127\.0\.0\.1:\d+/.exec(String(chunk));
            if (!found) return;
            origin = found[0];
            clearTimeout(timer);
            resolve();
        });
        server.once('exit', (code) => {
            clearTimeout(timer);
            reject(new Error(`Fixture exited: ${code}`));
        });
        server.stderr.on('data', (chunk) => process.stderr.write(chunk));
    });
    await mkdir('.cache/reader-mobile', { recursive: true, mode: 0o700 });
    browser = await chromium.launch({ headless: true });
    // A touch phone: the reader's controls grow to 44px for coarse pointers.
    const page = await browser.newPage({
        viewport: { width: 390, height: 844 },
        reducedMotion: 'reduce',
        hasTouch: true,
        isMobile: true,
    });
    page.setDefaultTimeout(8000);
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto(`${origin}/reader/1`);
    await page.locator('iframe').waitFor();
    await page.waitForTimeout(500);
    // Phones (up to 899px) get a top bar with More, and a bottom bar of reading actions.
    const shell = page.locator('[data-free-library-reader-shell]');
    const more = page
        .getByRole('button', { name: 'More', exact: true })
        .filter({ visible: true })
        .first();
    const moreSheet = page.getByRole('dialog', { name: 'More', exact: true });
    const moreRow = (name) => moreSheet.getByRole('button', { name, exact: true });
    const key = async (name) => {
        // The reader's shortcuts ignore keys typed inside a dialog; make sure none is open.
        await shell.press('Shift');
        await page.keyboard.press(name);
    };
    for (const width of [320, 390, 640, 766, 899]) {
        await page.setViewportSize({ width, height: 844 });
        // Trusted keyboard input also reveals auto-hidden chrome.
        await page.locator('[data-free-library-reader-shell]').press('Shift');
        await more.click();
        await moreSheet.waitFor();
        assert.equal(
            await moreSheet.evaluate((el) => {
                const r = el.getBoundingClientRect();
                return r.left >= 0 && r.right <= innerWidth && r.bottom <= innerHeight;
            }),
            true,
            `More sheet fits at ${width}px`,
        );
        assert.equal(
            await page.locator('.reader-header').evaluate((el) => {
                const box = el.getBoundingClientRect();
                return (
                    box.height <= 64 &&
                    [...el.querySelectorAll(':scope > a, :scope > button')].every((button) => {
                        const r = button.getBoundingClientRect();
                        return !r.width || (r.left >= 0 && r.right <= innerWidth && r.height >= 44);
                    })
                );
            }),
            true,
            `Single-row, touch-sized header at ${width}px`,
        );
        await page.keyboard.press('Escape');
        await moreSheet.waitFor({ state: 'detached' });
        assert.equal(
            await page
                .getByRole('navigation', { name: 'Reader controls', exact: true })
                .evaluate((el) => {
                    const r = el.getBoundingClientRect();
                    return (
                        r.left >= 0 &&
                        r.right <= innerWidth &&
                        r.bottom <= innerHeight &&
                        [...el.querySelectorAll('button')].every((button) => {
                            const b = button.getBoundingClientRect();
                            return b.left >= r.left && b.right <= r.right && b.height >= 44;
                        })
                    );
                }),
            true,
            `Bottom reading bar fits at ${width}px`,
        );
        // The five bar actions, by their words.
        for (const name of ['Contents', 'Search', 'Bookmark', 'Marker', 'Display'])
            await page
                .getByRole('navigation', { name: 'Reader controls', exact: true })
                .getByRole('button', { name, exact: true })
                .waitFor();
    }
    await page.setViewportSize({ width: 390, height: 844 });
    await page.locator('[data-free-library-reader-shell]').press('Shift');
    await more.click();
    await moreSheet.waitFor();
    // The marker has the note's place in the bar.
    await moreRow('Add a note here').waitFor();
    await page.screenshot({ path: '.cache/reader-mobile/menu.png' });
    // The phone's More sheet has no full-screen row; the F key does it.
    await page.keyboard.press('Escape');
    await moreSheet.waitFor({ state: 'detached' });
    await key('f');
    await page.waitForFunction(() => document.fullscreenElement?.id === 'free-library-app-root');
    assert.equal(
        await page.locator('#free-library-app-root').evaluate((el) => {
            const r = el.getBoundingClientRect();
            return (
                r.left === 0 && r.top === 0 && r.width === innerWidth && r.height === innerHeight
            );
        }),
        true,
        'Native fullscreen fills the real shadow host',
    );
    await shell.press('Shift');
    await page
        .getByRole('navigation', { name: 'Reader controls', exact: true })
        .getByRole('button', { name: 'Contents', exact: true })
        .click();
    const contents = page.getByRole('dialog', { name: 'Contents and notes', exact: true });
    await contents.waitFor();
    await contents.getByRole('tab', { name: 'Contents', exact: true }).waitFor();
    await contents.getByRole('tab', { name: 'My notes', exact: true }).waitFor();
    await contents.getByRole('button', { name: 'Done', exact: true }).click();
    await contents.waitFor({ state: 'detached' });
    await shell.press('Shift');
    await more.click();
    await moreRow('Languages and editions').click();
    await page.getByRole('dialog', { name: 'Languages and editions', exact: true }).waitFor();
    await page.keyboard.press('Escape');
    await shell.press('Shift');
    await more.click();
    await moreRow('Share this place').click();
    await page.getByRole('dialog', { name: 'Share: Reader layout fixture', exact: true }).waitFor();
    await page.keyboard.press('Escape');
    await key('f');
    await page.waitForFunction(() => !document.fullscreenElement);
    await page.evaluate(() => {
        Object.defineProperty(document, 'fullscreenEnabled', { configurable: true, value: false });
        document.body.classList.add('has-app-sidebar');
        document.body.style.setProperty('--sidebar-width', '84px');
        // WordPress core sets the toolbar height on the root element.
        document.documentElement.style.setProperty('--wp-admin--admin-bar--height', '32px');
        for (const [id, className] of [
            ['iarf-universal-action-launcher', ''],
            ['glt-translate-trigger', ''],
            ['translator-fixture', 'tool-container iarf-translate-toolbar'],
            ['messages-fixture', 'iarf-network'],
        ]) {
            const el = document.createElement('div');
            el.id = id;
            el.className = className;
            if (id === 'messages-fixture')
                el.innerHTML =
                    '<div class="fixed"><div class="quick-message-widget-header">Messages</div></div>';
            document.body.appendChild(el);
        }
    });
    assert.equal(
        await page
            .locator('#free-library-app-root')
            .evaluate((el) => el.getBoundingClientRect().top),
        32,
        'The reader starts below the WordPress toolbar',
    );
    await key('f');
    await page.waitForFunction(() =>
        document.body.classList.contains('free-library-reader-expanded'),
    );
    await page.setViewportSize({ width: 1100, height: 800 });
    await page.waitForTimeout(100);
    assert.equal(
        await page.locator('#free-library-app-root').evaluate((el) => {
            const r = el.getBoundingClientRect();
            return (
                r.top === 0 && r.left === 0 && r.width === innerWidth && r.height === innerHeight
            );
        }),
        true,
        'Fallback removes sidebar and admin-bar offsets',
    );
    assert.equal(await page.locator('#iarf-universal-action-launcher').isVisible(), false);
    assert.equal(await page.locator('#glt-translate-trigger').isVisible(), false);
    assert.equal(await page.locator('#translator-fixture').isVisible(), false);
    assert.equal(await page.locator('#messages-fixture .fixed').isVisible(), false);
    // Wider than a phone now: the header has the full-screen icon button.
    await shell.press('Shift');
    await page.getByRole('button', { name: 'Exit full screen', exact: true }).click();
    await page.waitForFunction(
        () => !document.body.classList.contains('free-library-reader-expanded'),
    );
    await page.setViewportSize({ width: 390, height: 844 });
    await page.evaluate(() => {
        window.freeLibrarySettings.is_logged_in = true;
        window.freeLibrarySettings.user_id = 17;
        window.freeLibrarySettings.rest_nonce = 'fixture-nonce';
        document.documentElement.style.setProperty('--wp-admin--admin-bar--height', '0px');
        Object.defineProperty(document, 'fullscreenEnabled', { configurable: true, value: true });
    });
    // The session is read when the reader opens: open it again as the signed-in reader.
    await page.evaluate(() => {
        history.pushState({}, '', '/');
        window.dispatchEvent(new PopStateEvent('popstate'));
    });
    await page.waitForFunction(
        () => !document.body.classList.contains('free-library-reader-active'),
    );
    await page.evaluate(() => {
        history.pushState({}, '', '/reader/1');
        window.dispatchEvent(new PopStateEvent('popstate'));
    });
    await page.locator('iframe').waitFor();
    await page.waitForTimeout(500);
    await key('f');
    await page.waitForFunction(() => document.fullscreenElement?.id === 'free-library-app-root');
    await page.locator('iframe').waitFor();
    await untilTrue(() => page.frames().some((f) => f.parentFrame()));
    const frame = page.frames().find((f) => f.parentFrame());
    await frame.evaluate(() => {
        const p = document.querySelector('p');
        const range = document.createRange();
        range.setStart(p.firstChild, 0);
        range.setEnd(p.firstChild, 48);
        getSelection().removeAllRanges();
        getSelection().addRange(range);
        document.dispatchEvent(new MouseEvent('mouseup', { bubbles: true }));
    });
    const actions = page.getByRole('toolbar', { name: 'Selected text actions' });
    await actions.waitFor();
    assert.equal(
        await actions.evaluate((el) => {
            const r = el.getBoundingClientRect();
            const header = el.closest('[data-free-library-reader-shell]').querySelector('header');
            return (
                r.left === 0 &&
                r.right === innerWidth &&
                Math.abs(r.top - header.getBoundingClientRect().bottom) <= 1 &&
                r.bottom <= innerHeight
            );
        }),
        true,
        'Mobile selection actions span the viewport below the reader header',
    );
    await page.screenshot({ path: '.cache/reader-mobile/selection.png' });
    await actions.getByRole('button', { name: 'Note', exact: true }).click();
    const note = page.getByRole('textbox', { name: 'Annotation for selected text' });
    await note.fill('Synthetic unsaved note');
    const composer = page.getByRole('dialog', { name: 'Note for selected passage' });
    assert.equal(
        await composer.evaluate((el) => {
            const r = el.getBoundingClientRect();
            return (
                r.left === 0 && r.top === 0 && r.width === innerWidth && r.height === innerHeight
            );
        }),
        true,
        'Mobile note editor fills the viewport',
    );
    await page.screenshot({ path: '.cache/reader-mobile/note-full.png' });
    assert.equal(
        await note.evaluate((el) => el.clientHeight > innerHeight / 2),
        true,
        'The text has more than half the screen',
    );
    assert.equal(
        await composer.getByRole('button', { name: 'Cancel', exact: true }).evaluate((el) => {
            const around = el.getBoundingClientRect();
            const range = document.createRange();
            range.selectNodeContents(el);
            const words = range.getBoundingClientRect();
            return Math.abs(words.left - around.left - (around.right - words.right)) <= 1;
        }),
        true,
        'Cancel stands in the middle of its button',
    );
    await note.press('End');
    await note.pressSequentially(' **loud**');
    assert.equal(await note.locator('strong').innerText(), 'loud');
    assert.equal(await note.innerText(), 'Synthetic unsaved note loud');
    await note.fill('Synthetic unsaved note');
    await composer.getByRole('button', { name: 'Cancel', exact: true }).click();
    await composer.getByText('Discard your changes?', { exact: true }).waitFor();
    await composer.getByRole('button', { name: 'Keep editing', exact: true }).click();
    assert.equal(await note.innerText(), 'Synthetic unsaved note');
    // Chromium cannot resize a native fullscreen window. Leaving fullscreen
    // also exercises portal reparenting while the draft remains open.
    await page.evaluate(() => document.exitFullscreen());
    await page.waitForFunction(() => !document.fullscreenElement);
    // Model a soft keyboard shrinking only the visual viewport, while the
    // layout viewport retains its full height (unavailable in headless Chromium).
    await page.evaluate(() => {
        Object.defineProperty(window.visualViewport, 'height', { configurable: true, value: 400 });
        window.visualViewport.dispatchEvent(new Event('resize'));
    });
    await page.waitForFunction(
        () =>
            document
                .getElementById('free-library-app-root')
                ?.shadowRoot?.querySelector('.reader-selection-popover')
                ?.getBoundingClientRect().height === 400,
    );
    assert.equal(
        await composer
            .getByRole('button', { name: 'Save note' })
            .evaluate((el) => el.getBoundingClientRect().bottom <= 400),
        true,
        'Save follows the soft keyboard visual viewport',
    );
    assert.equal(await note.innerText(), 'Synthetic unsaved note');
    await page.evaluate(() => {
        delete window.visualViewport.height;
        window.visualViewport.dispatchEvent(new Event('resize'));
    });
    await page.setViewportSize({ width: 390, height: 400 });
    await page.waitForFunction(() => {
        const el = document
            .getElementById('free-library-app-root')
            ?.shadowRoot?.querySelector('.reader-selection-popover');
        const r = el?.getBoundingClientRect();
        return r && r.top === 0 && r.height === innerHeight;
    });

    assert.equal(
        await composer.evaluate((el) => {
            const r = el.getBoundingClientRect();
            return r.left >= 0 && r.right <= innerWidth && r.top >= 0 && r.bottom <= innerHeight;
        }),
        true,
        'Note remains usable in a shortened keyboard viewport',
    );
    assert.equal(await note.innerText(), 'Synthetic unsaved note');
    const save = composer.getByRole('button', { name: 'Save note' });
    assert.equal(
        await save.evaluate((el) => {
            const r = el.getBoundingClientRect();
            return r.height >= 44 && r.bottom <= innerHeight;
        }),
        true,
        'Save stays visible above the keyboard',
    );
    await save.focus();
    await page.keyboard.press('Tab');
    assert.equal(
        await composer
            .getByRole('button', { name: 'Bold', exact: true })
            .evaluate((el) => el.getRootNode().activeElement === el),
        true,
        'Mobile editor traps keyboard focus',
    );
    await page.screenshot({ path: '.cache/reader-mobile/note.png' });
    await note.fill('Synthetic unsaved note, still editable');
    await composer.getByRole('button', { name: 'Cancel', exact: true }).click();
    await composer.getByRole('button', { name: 'Discard', exact: true }).click();
    await actions.waitFor();
    await page.getByRole('button', { name: 'Clear selection', exact: true }).click();
    // A route transition removes the reader body state and restores host widgets.
    await page.evaluate(() => {
        history.pushState({}, '', '/');
        window.dispatchEvent(new PopStateEvent('popstate'));
    });
    await page.waitForFunction(
        () => !document.body.classList.contains('free-library-reader-active'),
    );
    assert.equal(
        await page
            .locator('#iarf-universal-action-launcher')
            .evaluate((el) => getComputedStyle(el).display !== 'none'),
        true,
    );
    assert.equal(
        await page
            .locator('#translator-fixture')
            .evaluate((el) => getComputedStyle(el).display !== 'none'),
        true,
    );
    assert.deepEqual(errors, []);
    console.log(
        'ok - mobile header/menu, real shadow-host fullscreen, viewport fallback, workspace, widget lifecycle, selection/note bounds',
    );
} finally {
    await browser?.close();
    server.kill('SIGTERM');
}
