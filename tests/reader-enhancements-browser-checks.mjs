import assert from 'node:assert/strict';

export async function checkReaderEnhancements(page) {
    await page.evaluate(() => window.__readerTest.navigate('ch1.xhtml'));
    await page.waitForTimeout(400);
    const before = await page.evaluate(() => window.__readerTest.rendition.location.start.cfi);
    await page
        .getByRole('button', { name: 'Search', exact: true })
        .filter({ visible: true })
        .first()
        .click();
    await page.getByRole('textbox', { name: 'Search book text' }).fill('Chapter 3, paragraph 42');
    await page.getByRole('button', { name: 'Find', exact: true }).click();
    const panel = page.getByRole('search');
    await panel.getByRole('status').filter({ hasText: '1 match' }).waitFor();
    assert.equal(await panel.locator('li').count(), 1);
    await panel.locator('li button').click();
    await page.waitForFunction(
        () => window.__readerTest.rendition.location.start.href === 'ch3.xhtml',
    );
    const viewport = page.viewportSize();
    await page.setViewportSize({ width: 320, height: viewport.height });
    await page.waitForTimeout(300);
    assert.equal(
        await page.evaluate(() =>
            [...document.querySelectorAll('header button,header a,header select')].every(
                (element) => {
                    const box = element.getBoundingClientRect();
                    return !box.width || (box.left >= 0 && box.right <= innerWidth);
                },
            ),
        ),
        true,
        'all header actions fit at 320px, including return',
    );
    // Crossing into the phone layout moves Search into the bottom bar, which remounts it and
    // closes the panel; close it only if it survived.
    const close = page.getByRole('button', { name: 'Close book search' });
    if (await close.count()) await close.click();
    // The toolbar has room for the words only on a wide window; the button is there on every one.
    for (const [width, words] of [
        [1100, false],
        [1600, true],
    ]) {
        await page.setViewportSize({ width, height: 850 });
        await page.waitForTimeout(300);
        assert.equal(
            await page.getByText('Back to where you were', { exact: true }).isVisible(),
            words,
            `the words beside the arrow at ${width}px`,
        );
    }
    await page.setViewportSize(viewport);
    await page.waitForTimeout(300);
    await page.getByRole('button', { name: 'Back to where you were' }).click();
    await page.waitForFunction(
        () => window.__readerTest.rendition.location.start.href === 'ch1.xhtml',
    );
    assert.equal(
        await page.evaluate(() => window.__readerTest.rendition.location.start.cfi),
        before,
    );
    // The shortcut also works while focus belongs to the EPUB iframe.
    await page.evaluate(() =>
        document
            .querySelector('iframe')
            .contentDocument.dispatchEvent(
                new KeyboardEvent('keydown', { key: 'f', ctrlKey: true, bubbles: true }),
            ),
    );
    await panel.waitFor();
    await page.getByRole('button', { name: 'Close book search' }).click();
    const stored = await page.evaluate(() =>
        JSON.parse(localStorage.getItem('free-library-reading-preferences-v1')),
    );
    assert.ok(stored && stored.fontSize >= 80);
    await page.reload();
    await page.waitForFunction(() => window.__readerTest?.rendition?.location?.start?.cfi);
    assert.deepEqual(
        await page.evaluate(() =>
            JSON.parse(localStorage.getItem('free-library-reading-preferences-v1')),
        ),
        stored,
    );
    console.log(
        'ok - whole-book search, result jump, return position, iframe shortcut and remembered preferences',
    );
}
