import assert from 'node:assert/strict';
import { setFullscreenViaMore } from './reader-display-browser-checks.mjs';

// Trusted input against the real PDF/EPUB reader. The central zone must act
// independently of pagination, including inside chapter iframes and on touch.
export async function checkReaderControls(page, surface, location, { touch = false } = {}) {
    const header = page.locator('[data-free-library-reader-shell] > header');
    // On phones the bars fade over the page; on wider screens they leave the layout.
    const hidden = () => header.evaluate((el) => el.hidden || el.classList.contains('opacity-0'));
    // Separate deliberate taps from the native double-click selection interval.
    const settle = () => page.waitForTimeout(600);
    let session;
    const tap = async (fraction = 0.5) => {
        const r = await surface.boundingBox();
        const x = r.x + r.width * fraction,
            y = r.y + r.height * 0.5;
        if (session) {
            await session.send('Input.dispatchTouchEvent', {
                type: 'touchStart',
                touchPoints: [{ x, y, id: 1 }],
            });
            await session.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
        } else await page.mouse.click(x, y);
        await settle();
    };
    const hintWasSeen = await page.evaluate(() =>
        Boolean(localStorage.getItem('free-library-reader-centre-hint-v1')),
    );
    const desktop = page.viewportSize().width >= 900;
    if (desktop) {
        await setFullscreenViaMore(page, true);
        await page.waitForFunction(() => Boolean(document.fullscreenElement));
        await settle();
        // The same reader with more room: no bar lies over the page or the side panel.
        const [top, book, bottom] = await Promise.all([
            header.boundingBox(),
            surface.boundingBox(),
            page.locator('.fl-reader-engine-toolbar').boundingBox(),
        ]);
        assert.ok(top.y + top.height <= book.y + 1, 'The title bar ends where the book starts');
        assert.ok(bottom.y >= book.y + book.height - 1, 'The place bar stands below the book');
        assert.ok(
            Math.abs(bottom.y + bottom.height - page.viewportSize().height) <= 1,
            'The place bar stands at the foot of the screen',
        );
        const panel = page.getByRole('complementary', { name: 'Contents and notes' });
        const opens = (await panel.count()) === 0;
        if (opens) await page.keyboard.press('s');
        await panel.waitFor();
        assert.ok(
            (await panel.getByRole('tab').first().boundingBox()).y >= top.y + top.height - 1,
            'The side panel shows its tabs below the title bar',
        );
        await page.keyboard.press('s');
        await panel.waitFor({ state: 'detached' });
        if (!opens) {
            await page.keyboard.press('s');
            await panel.waitFor();
        }
        await settle();
    }
    if (touch) {
        session = await page.context().newCDPSession(page);
        await session.send('Emulation.setTouchEmulationEnabled', {
            enabled: true,
            maxTouchPoints: 5,
        });
    }
    try {
        const start = await location();
        assert.equal(await hidden(), false, 'Controls initially visible');
        if (desktop && !hintWasSeen)
            assert.equal(
                await page
                    .getByText('Click the middle of the page to hide or show the controls.')
                    .filter({ visible: true })
                    .count(),
                1,
                'First immersive use explains centre taps',
            );
        await tap();
        assert.equal(await hidden(), true, 'Centre hides controls');
        assert.equal(await location(), start, 'Spine tap never turns the page');
        await tap();
        assert.equal(await hidden(), false, 'Centre restores controls');
        assert.equal(await location(), start, 'Restoring controls does not turn');
        assert.equal(
            await page.getByText(/^(Tap the centre|Click the middle of the page) to /).count(),
            0,
            'Centre action dismisses the hint',
        );
        const inChapter = await surface.evaluate((el) => {
            const frame = el.querySelector('iframe');
            const doc = frame?.contentDocument || el.ownerDocument;
            const link = doc.createElement('a');
            link.href = '#fixture-centre-link';
            link.textContent = '[1]';
            link.dataset.readerCentreLink = 'true';
            const r = el.getBoundingClientRect(),
                f = frame?.getBoundingClientRect();
            link.style.cssText = frame
                ? `position:fixed;left:${r.left + r.width / 2 - f.left}px;top:${r.top + r.height / 2 - f.top}px;z-index:50`
                : 'position:absolute;left:50%;top:50%;z-index:50';
            link.addEventListener('click', (event) => {
                event.preventDefault();
                link.dataset.clicked = 'true';
            });
            (frame ? doc.body : el).appendChild(link);
            return Boolean(frame);
        });
        const link = inChapter
            ? page.frameLocator('iframe').locator('[data-reader-centre-link]')
            : page.locator('[data-reader-centre-link]');
        await link.click();
        assert.equal(
            await link.getAttribute('data-clicked'),
            'true',
            'Centre links receive their click',
        );
        assert.equal(await hidden(), false, 'Link does not toggle chrome');
        assert.equal(await location(), start, 'Link does not flip');
        await link.evaluate((el) => el.remove());
        await settle();
        await tap(0.36);
        assert.equal(await hidden(), true, 'Left boundary of middle zone hides controls');
        await tap(0.64);
        assert.equal(await hidden(), false, 'Right boundary of middle zone restores controls');
        await tap();
        await tap(0.99);
        const next = await location();
        assert.notEqual(next, start, 'Outer blank right margin still turns');
        assert.equal(await hidden(), true, 'Page turn leaves controls hidden');
        await tap(0.01);
        assert.equal(await location(), start, 'Outer blank left margin returns');
        assert.equal(await hidden(), true, 'Reverse page turn leaves controls hidden');
        const r = await surface.boundingBox();
        await page.mouse.move(r.x + r.width / 2, r.y + r.height / 2);
        await page.mouse.wheel(0, 100);
        await settle();
        assert.equal(await location(), next, 'Wheel still turns through central zone');
        assert.equal(await hidden(), true, 'Wheel leaves controls hidden');
        await page.mouse.wheel(0, -100);
        await settle();
        assert.equal(await location(), start, 'Reverse wheel returns');
        // Focus the host surface rather than relying on the current iframe focus.
        await surface.evaluate((el) => {
            el.tabIndex = 0;
            el.focus();
        });
        await page.keyboard.press('ArrowRight');
        await settle();
        assert.equal(await location(), next, 'Arrow key still turns');
        assert.equal(await hidden(), true, 'Arrow page turn leaves controls hidden');
        if (desktop) {
            // The button of the search is away with its bar, so focus goes back to the page.
            await page.keyboard.press('Control+f');
            const search = page.getByRole('search');
            await search.waitFor();
            await search.getByRole('button', { name: 'Close book search' }).click();
            await search.waitFor({ state: 'detached' });
            assert.equal(await hidden(), true, 'Closing the search leaves controls hidden');
            assert.equal(
                await page.evaluate(() => {
                    let active = document.activeElement;
                    while (active?.shadowRoot?.activeElement)
                        active = active.shadowRoot.activeElement;
                    return active?.tagName;
                }),
                'MAIN',
                'Closing the search gives focus back to the page',
            );
        }
        await page.keyboard.press('ArrowLeft');
        await settle();
        assert.equal(await location(), start, 'Reverse arrow returns');
        await tap();
        assert.equal(await hidden(), false, 'Centre remains available after navigation');
        console.log(
            `ok - centre/spine controls, outer zones, hidden chrome during navigation${touch ? ', trusted touch taps' : ''}`,
        );
    } finally {
        if (session) {
            await session.send('Emulation.setTouchEmulationEnabled', { enabled: false });
            await session.detach();
        }
        if (desktop) {
            await page.evaluate(() => document.exitFullscreen());
            await settle();
        }
    }
}
