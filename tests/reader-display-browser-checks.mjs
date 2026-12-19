// Shared helpers for the reader's Display and More panels, used by the browser scripts.
// The panels are dialogs named "Display" and "More"; they close on Escape or a press outside.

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
