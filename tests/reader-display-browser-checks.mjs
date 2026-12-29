// Shared helpers for the reader's Display and More panels, used by the browser scripts.
// The panels are dialogs named "Display" and "More"; they close on Escape or a press outside.

import assert from 'node:assert/strict';

const visibleButton = (page, name) =>
    page.getByRole('button', { name, exact: true }).filter({ visible: true }).first();

/** Opens the Display dialog if it is not open and returns it. */
export async function openDisplay(page) {
    const dialog = page.getByRole('dialog', { name: 'Display', exact: true });
    if (!(await dialog.isVisible())) {
        await visibleButton(page, 'Display').click();
        await dialog.waitFor();
    }
    return dialog;
}

export async function closeDisplay(page) {
    const dialog = page.getByRole('dialog', { name: 'Display', exact: true });
    if (await dialog.isVisible()) {
        await page.keyboard.press('Escape');
        await dialog.waitFor({ state: 'detached' });
    }
}

/** Opens the More dialog if it is not open and returns it. */
export async function openMore(page) {
    const dialog = page.getByRole('dialog', { name: 'More', exact: true });
    if (!(await dialog.isVisible())) {
        await visibleButton(page, 'More').click();
        await dialog.waitFor();
    }
    return dialog;
}

/** Presses one button of a named group in the Display dialog, e.g. ('Line spacing', 'Loose'). */
export async function chooseDisplay(page, group, option) {
    const dialog = await openDisplay(page);
    await dialog
        .getByRole('group', { name: group, exact: true })
        .getByRole('button', { name: option, exact: true })
        .click();
}

/** Presses a stepper or other labelled button in the Display dialog. */
export async function pressDisplay(page, name) {
    const dialog = await openDisplay(page);
    await dialog.getByRole('button', { name, exact: true }).click();
}

export async function resetDisplay(page) {
    await pressDisplay(page, 'Reset to default');
}

/** Toggles full screen with the header icon button (wider screens). */
export async function setFullscreenViaMore(page, on) {
    // Reveal auto-hidden controls first, as a key press does in the shell.
    await page.keyboard.press('Shift');
    await visibleButton(page, on ? 'Full screen' : 'Exit full screen').click();
}

/** The single keys, pressed where they matter: with the focus in the frame of the book. */
export async function checkReaderKeys(page) {
    const inTheBook = async (key) => {
        await page
            .locator('iframe')
            .first()
            .evaluate((frame) => frame.contentWindow.focus());
        await page.keyboard.press(key);
    };
    const dialog = (name) => page.getByRole('dialog', { name, exact: true });
    const textSize = () =>
        page
            .locator('iframe')
            .first()
            .evaluate((frame) =>
                Number.parseFloat(
                    frame.contentWindow.getComputedStyle(frame.contentDocument.body).fontSize,
                ),
            );
    const reaches = async (holds, message) => {
        for (const end = Date.now() + 10_000; !holds(await textSize());) {
            assert.ok(Date.now() < end, message);
            await page.waitForTimeout(50);
        }
    };
    // Two frames after a key, what it does has been drawn.
    const drawn = () =>
        page.evaluate(
            () => new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done))),
        );
    // D opens Display, and closes it from within.
    await inTheBook('d');
    await dialog('Display').waitFor();
    await page.keyboard.press('d');
    await dialog('Display').waitFor({ state: 'detached' });
    await inTheBook('d');
    await drawn();
    assert.equal(await dialog('Display').count(), 1, 'Display is there two frames after D');
    await page.keyboard.press('d');
    await dialog('Display').waitFor({ state: 'detached' });
    const before = await textSize();
    await inTheBook('+');
    await reaches((size) => size > before, 'Plus makes the text larger');
    await inTheBook('-');
    await reaches((size) => size === before, 'and minus brings it back');
    // What is typed into the search stays there.
    await inTheBook('/');
    const field = page.getByRole('search').getByRole('textbox');
    await field.waitFor();
    await page.keyboard.type('bcdn/?');
    assert.equal(await field.inputValue(), 'bcdn/?');
    assert.equal(await dialog('Display').count(), 0);
    await page.keyboard.press('Escape');
    // The list of keys, and doing without the single ones.
    await inTheBook('?');
    await dialog('Keyboard shortcuts').waitFor();
    await page.getByRole('checkbox', { name: 'Use single keys too' }).uncheck();
    await page.keyboard.press('Escape');
    await dialog('Keyboard shortcuts').waitFor({ state: 'detached' });
    await inTheBook('d');
    await drawn();
    assert.equal(await dialog('Display').count(), 0, 'D does nothing once single keys are off');
    await page.evaluate(() => localStorage.removeItem('free-library-reader-single-keys-v1'));
}
