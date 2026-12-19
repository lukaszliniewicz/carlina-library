// Shared helpers for the reader's "Contents and notes" workspace and its note cards.
// Wide screens: a sidebar toggled by the "Contents and notes" header button, with real tabs.
// Phones (up to 899px): the bottom bar's "Contents" button opens a full-screen dialog of the
// same two tabs with a "Done" button.

export const isPhone = (page) => page.viewportSize().width <= 899;

const bar = (page) => page.getByRole('navigation', { name: 'Reader controls', exact: true });
const drawer = (page) => page.getByRole('dialog', { name: 'Contents and notes', exact: true });

/** Opens the workspace on a tab ('Contents' or 'My notes') and returns the tab's locator. */
export async function openWorkspaceTab(page, name) {
    const tab = page
        .getByRole('tab', { name: new RegExp(`^${name}\\b`) })
        .filter({ visible: true });
    if (!(await tab.count())) {
        if (isPhone(page))
            await bar(page).getByRole('button', { name: 'Contents', exact: true }).click();
        else await page.getByRole('button', { name: 'Contents and notes', exact: true }).click();
        await tab.first().waitFor();
    }
    await tab.first().click();
    return tab.first();
}

/** Phones: closes the full-screen workspace. Wide screens: leaves the sidebar as it is. */
export async function closeWorkspace(page) {
    if (!isPhone(page)) return;
    const dialog = drawer(page);
    if (await dialog.isVisible()) {
        await dialog.getByRole('button', { name: 'Done', exact: true }).click();
        await dialog.waitFor({ state: 'detached' });
    }
}

/** The visible card for a saved item. */
export const noteCard = (page, id) =>
    page.locator(`[data-reader-annotation-id="${id}"]`).filter({ visible: true });

/**
 * Opens a card's actions menu ("Actions for this bookmark" and so on) and chooses one item.
 * Wide screens show a menu of menuitems, phones a bottom sheet of buttons.
 */
export async function cardAction(page, id, kind, action) {
    await noteCard(page, id)
        .getByRole('button', { name: `Actions for this ${kind}`, exact: true })
        .click();
    await page
        .getByRole(isPhone(page) ? 'button' : 'menuitem', { name: action, exact: true })
        .filter({ visible: true })
        .click();
}

/** A toast action such as "Undo", or "Dismiss" (which sends a held delete). */
export const toastButton = (page, name) =>
    page.locator('[data-reader-toast]').getByRole('button', { name, exact: true });
