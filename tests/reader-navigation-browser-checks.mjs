import assert from 'node:assert/strict';

// Called by the real EPUB harness; uses trusted pointer/wheel input, not clicks
// dispatched directly on DOM nodes. All content is the synthetic local fixture.
export async function checkEpubOuterMargins(page) {
    const location = () => page.evaluate(() => window.__readerTest.rendition.location.start.cfi);
    const geometry = await page.locator('.epub-container').evaluate((el) => {
        const book = el.parentElement.getBoundingClientRect();
        const surface = el.parentElement.parentElement.getBoundingClientRect();
        return { book: book.toJSON(), surface: surface.toJSON() };
    });
    if (geometry.surface.width - geometry.book.width < 40) return;
    const { book, surface } = geometry;
    const y = surface.top + surface.height / 2;
    const start = await location();
    await page.mouse.click((book.right + surface.right) / 2, y);
    await page.waitForTimeout(300);
    assert.notEqual(
        await location(),
        start,
        'Blank margin OUTSIDE the EPUB stage must turn forward',
    );
    await page.mouse.click((surface.left + book.left) / 2, y);
    await page.waitForTimeout(300);
    assert.equal(await location(), start, 'Blank margin OUTSIDE the EPUB stage must turn backward');
    // Selection belongs to the chapter document, while an outer-margin click
    // belongs to the host. Keep that cross-document selection protected.
    await page.evaluate(() => {
        const doc = document.querySelector('iframe').contentDocument;
        const node = doc.querySelector('p').firstChild;
        const range = doc.createRange();
        range.setStart(node, 0);
        range.setEnd(node, 10);
        doc.getSelection().addRange(range);
    });
    await page.mouse.click((book.right + surface.right) / 2, y);
    await page.waitForTimeout(300);
    assert.equal(
        await location(),
        start,
        'Selected chapter text protects an outer host-margin click',
    );
    await page.evaluate(() =>
        document.querySelector('iframe').contentDocument.getSelection().removeAllRanges(),
    );
    const marginX = (book.right + surface.right) / 2;
    await page.mouse.move(marginX, y);
    await page.mouse.wheel(0, 100);
    await page.waitForTimeout(300);
    assert.notEqual(await location(), start, 'Wheel on the outer margin still turns');
    await page.mouse.wheel(0, -100);
    await page.waitForTimeout(300);
    assert.equal(await location(), start, 'Reverse wheel on the outer margin returns');
    console.log(
        'ok - outer EPUB viewport margins, host/chapter selection, wheel beyond constrained book stage',
    );
}

export async function checkEpubPageNavigation(page) {
    const location = () => page.evaluate(() => window.__readerTest.rendition.location.start.cfi);
    const settle = () => page.waitForTimeout(250);
    const surface = () => page.locator('.epub-container').locator('..').locator('..').boundingBox();
    const point = async (side) => {
        const box = await surface();
        return { x: box.x + (side === 'left' ? 4 : box.width - 4), y: box.y + box.height / 2 };
    };
    const clickSide = async (side) => {
        const p = await point(side);
        await page.mouse.click(p.x, p.y);
        await settle();
    };
    const start = await location();
    await clickSide('right');
    const next = await location();
    assert.notEqual(next, start, 'Blank right margin turns forward');
    await clickSide('left');
    assert.equal(await location(), start, 'Blank left margin turns back');

    const box = await surface();
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    for (let i = 0; i < 6; i++) await page.mouse.wheel(0, 100);
    await settle();
    assert.equal(await location(), next, 'One wheel burst turns exactly one spread');
    await page.mouse.wheel(0, -100);
    await settle();
    assert.equal(await location(), start, 'Reverse wheel gesture turns back');

    // Choose actual text geometry inside the iframe; paragraph boxes include blank space.
    const textPoint = await page.evaluate(() => {
        const frame = document.querySelector('iframe');
        const doc = frame.contentDocument;
        const p = doc.querySelector('p');
        const range = doc.createRange();
        range.setStart(p.firstChild, 0);
        range.setEnd(p.firstChild, 10);
        const r = range.getClientRects()[0],
            f = frame.getBoundingClientRect();
        return { x: f.left + r.left + 3, y: f.top + r.top + r.height / 2 };
    });
    await page.mouse.click(textPoint.x, textPoint.y);
    await settle();
    assert.equal(await location(), start, 'Clicking book text must not turn');
    await page.mouse.move(textPoint.x, textPoint.y);
    // Chromium's synthetic mouse drag can stall in an EPUB srcdoc frame.
    // Select a real DOM range here; manual browser acceptance covers the drag.
    await page.evaluate(() => {
        const doc = document.querySelector('iframe').contentDocument;
        const node = doc.querySelector('p').firstChild;
        const range = doc.createRange();
        range.setStart(node, 0);
        range.setEnd(node, 10);
        const selection = doc.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
    });
    await settle();
    assert.equal(await location(), start, 'Selecting text must not turn');
    await clickSide('right');
    assert.equal(await location(), start, 'Dismissing a selection must not turn');

    // Put a real note at the very edge formerly occupied by click overlays.
    await page.evaluate(() => {
        const doc = document.querySelector('iframe').contentDocument;
        doc.getSelection().removeAllRanges();
        const link = doc.querySelector('a[role="doc-noteref"]');
        link.style.cssText = 'position:fixed;left:4px;top:80px;z-index:20';
    });
    await page.frameLocator('iframe').locator('a[role="doc-noteref"]').first().click();
    const dialog = page.getByRole('dialog');
    await dialog.waitFor();
    // Wide screens: an anchored, non-modal popover with the quiet book link.
    assert.equal(await dialog.getAttribute('data-reader-popover'), '', 'Shared popover shell');
    assert.equal(await dialog.getAttribute('aria-modal'), null, 'Wide popover is not modal');
    assert.match(await dialog.textContent(), /^Note /, 'Footnote title is "Note %s"');
    await dialog.getByRole('button', { name: 'Go to the note in the book', exact: true }).waitFor();
    assert.equal(await location(), start, 'Edge note reference opens without a page turn');
    await dialog.hover();
    await page.mouse.wheel(0, 100);
    await settle();
    assert.equal(await location(), start, 'Note popover keeps wheel navigation outside the book');
    await page.keyboard.press('Escape');
    await dialog.waitFor({ state: 'detached' });
    await page.evaluate(() =>
        document
            .querySelector('iframe')
            .contentDocument.querySelector('a[role="doc-noteref"]')
            .removeAttribute('style'),
    );
    console.log('ok - EPUB blank margins, wheel burst/reverse, text, selection and edge footnote');
}

export async function checkEpubTouchNavigation(page) {
    const session = await page.context().newCDPSession(page);
    await session.send('Emulation.setTouchEmulationEnabled', { enabled: true, maxTouchPoints: 5 });
    const position = () => page.evaluate(() => window.__readerTest.rendition.location.start.cfi);
    const box = await page.locator('.epub-container').boundingBox();
    const swipe = async (dx, dy = 0, hold = 0) => {
        const x = box.x + box.width * (dx < 0 ? 0.8 : 0.2),
            y = box.y + box.height * 0.45;
        await session.send('Input.dispatchTouchEvent', {
            type: 'touchStart',
            touchPoints: [{ x, y, id: 1 }],
        });
        if (hold) await page.waitForTimeout(hold);
        for (let step = 1; step <= 5; step++)
            await session.send('Input.dispatchTouchEvent', {
                type: 'touchMove',
                touchPoints: [{ x: x + (dx * step) / 5, y: y + (dy * step) / 5, id: 1 }],
            });
        await session.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
        await page.waitForTimeout(300);
    };
    const start = await position();
    await swipe(-box.width * 0.55);
    const next = await position();
    assert.notEqual(next, start, 'Mobile swipe left turns forward over book text');
    await swipe(box.width * 0.55);
    assert.equal(await position(), start, 'Mobile swipe right turns back');
    await swipe(5, 100);
    assert.equal(await position(), start, 'Vertical gesture does not turn pages');
    await swipe(-15);
    assert.equal(await position(), start, 'Small touch jitter does not turn pages');
    // Preserve long-press selection and two-finger zoom ownership.
    await swipe(-box.width * 0.55, 0, 650);
    assert.equal(await position(), start, 'Long press does not become a page turn');
    await page.evaluate(() =>
        document.querySelector('iframe').contentDocument.getSelection().removeAllRanges(),
    );
    const fingers = [
        { x: box.x + box.width * 0.3, y: box.y + box.height * 0.4, id: 1 },
        { x: box.x + box.width * 0.7, y: box.y + box.height * 0.4, id: 2 },
    ];
    await session.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: fingers });
    await session.send('Input.dispatchTouchEvent', {
        type: 'touchMove',
        touchPoints: fingers.map((point) => ({ ...point, x: point.x - 60 })),
    });
    await session.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
    await page.waitForTimeout(250);
    assert.equal(await position(), start, 'Two-finger gesture never turns a page');
    const notePoint = await page.evaluate(() => {
        const frame = document.querySelector('iframe'),
            link = frame.contentDocument.querySelector('a[role="doc-noteref"]');
        const r = link.getBoundingClientRect(),
            f = frame.getBoundingClientRect();
        return { x: f.x + r.x + r.width / 2, y: f.y + r.y + r.height / 2, id: 1 };
    });
    await session.send('Input.dispatchTouchEvent', {
        type: 'touchStart',
        touchPoints: [notePoint],
    });
    await session.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
    const dialog = page.getByRole('dialog');
    await dialog.waitFor();
    // Phones: the same shell as a modal bottom sheet.
    assert.equal(await dialog.getAttribute('aria-modal'), 'true', 'Phone sheet is modal');
    assert.equal(await dialog.getAttribute('data-reader-overlay-sheet'), '', 'Phone sheet hook');
    assert.equal(await position(), start, 'Touching a footnote opens it without flipping');
    const r = await dialog.getByRole('button', { name: 'Close', exact: true }).boundingBox();
    await session.send('Input.dispatchTouchEvent', {
        type: 'touchStart',
        touchPoints: [{ x: r.x + r.width / 2, y: r.y + r.height / 2, id: 1 }],
    });
    await session.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
    await dialog.waitFor({ state: 'detached' });
    await session.detach();
    console.log(
        'ok - mobile touch swipes, vertical gestures, jitter, long press, multitouch and footnotes',
    );
}
