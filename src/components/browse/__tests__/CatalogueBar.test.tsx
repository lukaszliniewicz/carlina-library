import { act } from 'react';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import { createRoot, type Root } from 'react-dom/client';
import CatalogueBar from '../CatalogueBar';

const calls = {
    onKeyword: jest.fn(),
    onSearchIn: jest.fn(),
    onSubmit: jest.fn(),
    onSort: jest.fn(),
    onView: jest.fn(),
};
const filters = { keyword: '', searchIn: 'all', sortBy: 'date_created', sortOrder: 'desc' };
let root: Root;
let host: HTMLDivElement;
const show = async (changes: Partial<Parameters<typeof CatalogueBar>[0]> = {}) => {
    await act(async () =>
        root.render(
            <CatalogueBar
                filters={filters}
                view="default"
                ratings={false}
                {...calls}
                {...changes}
            />,
        ),
    );
};
const find = <Found extends Element>(selector: string): Found => {
    const found = document.querySelector<Found>(selector);
    if (!found) throw new Error(`Missing ${selector}`);
    return found;
};
const press = async (init: KeyboardEventInit) => {
    const event = new KeyboardEvent('keydown', { bubbles: true, cancelable: true, ...init });
    await act(async () => {
        window.dispatchEvent(event);
    });
    return event;
};

beforeEach(() => {
    (
        globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }
    ).IS_REACT_ACT_ENVIRONMENT = true;
    globalThis.ResizeObserver ??= class {
        observe() {}
        unobserve() {}
        disconnect() {}
    } as unknown as typeof ResizeObserver;
    Object.values(calls).forEach((call) => call.mockReset());
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(async () => {
    await act(async () => root.unmount());
    host.remove();
});

it('says the present order on the symbol, and names each order in the list', async () => {
    await show();
    expect(find('.fl-bar-sort').getAttribute('data-hint')).toBe('Sort: Recently added');
    const orders = find<HTMLSelectElement>('select[aria-label="Sort"]');
    expect(Array.from(orders.options, (each) => each.value)).not.toContain('my_rating-desc');
    await show({ ratings: true, filters: { ...filters, sortBy: 'my_rating' } });
    expect(find('.fl-bar-sort').getAttribute('data-hint')).toBe('Sort: My rating');
    await act(async () => {
        orders.value = 'title-asc';
        orders.dispatchEvent(new Event('change', { bubbles: true }));
    });
    expect(calls.onSort).toHaveBeenCalledWith('title', 'asc');
});

it('names cards and list for everybody, and says which one is chosen', async () => {
    await show({ view: 'compact' });
    expect(find('button[aria-label="List"]').getAttribute('aria-pressed')).toBe('true');
    const cards = find<HTMLButtonElement>('button[aria-label="Cards"]');
    expect(cards.getAttribute('aria-pressed')).toBe('false');
    await act(async () => cards.click());
    expect(calls.onView).toHaveBeenCalledWith('default');
});

it('goes to the field with Ctrl+K and leaves every other key alone', async () => {
    await show({ filters: { ...filters, keyword: 'hope' } });
    const field = find<HTMLInputElement>('input[type="search"]');
    for (const other of [
        { key: 'k' },
        { key: 'k', ctrlKey: true, shiftKey: true },
        { key: 'k', ctrlKey: true, altKey: true },
        { key: 'k', metaKey: true },
        { key: 'j', ctrlKey: true },
    ]) {
        expect((await press(other)).defaultPrevented).toBe(false);
        expect(field.ownerDocument.activeElement).not.toBe(field);
    }
    expect((await press({ key: 'k', ctrlKey: true })).defaultPrevented).toBe(true);
    expect(field.ownerDocument.activeElement).toBe(field);
    expect([field.selectionStart, field.selectionEnd]).toEqual([0, 4]);
});

it('takes no key from an open dialog', async () => {
    await show();
    const dialog = document.createElement('div');
    dialog.setAttribute('aria-modal', 'true');
    document.body.appendChild(dialog);
    expect((await press({ key: 'k', ctrlKey: true })).defaultPrevented).toBe(false);
    dialog.remove();
    // The drawer with the filters is a root of its own.
    const drawer = document.body.appendChild(document.createElement('div'));
    const shadow = drawer.attachShadow({ mode: 'open' });
    shadow.innerHTML = '<div role="dialog" aria-modal="true"><button></button></div>';
    const event = new KeyboardEvent('keydown', {
        key: 'k',
        ctrlKey: true,
        bubbles: true,
        cancelable: true,
        composed: true,
    });
    shadow.querySelector('button')?.dispatchEvent(event);
    expect(event.defaultPrevented).toBe(false);
    drawer.remove();
});

it('keeps the hints behind a button, and with the field for screen readers', async () => {
    await show();
    const words = 'Use words together, "a quoted phrase", or -word to exclude a term.';
    const described = find('input[type="search"]').getAttribute('aria-describedby') ?? '';
    expect(document.getElementById(described)?.textContent).toBe(words);
    expect(document.getElementById(described)?.hidden).toBe(true);
    const help = find<HTMLButtonElement>('button[aria-label="How to search"]');
    expect(help.getAttribute('aria-expanded')).toBe('false');
    await act(async () => help.click());
    expect(help.getAttribute('aria-expanded')).toBe('true');
    const shown = find('[role="dialog"][aria-label="How to search"]');
    expect(shown.textContent).toContain(words);
    expect(shown.textContent).toContain('Ctrl+K');
    expect(shown.ownerDocument.activeElement).toBe(shown);
});

it('searches at once when the field is sent', async () => {
    await show();
    await act(async () =>
        find('form').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })),
    );
    expect(calls.onSubmit).toHaveBeenCalledTimes(1);
});
