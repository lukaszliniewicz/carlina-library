import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import AccountMenu from '../AccountMenu';

const mockSettings = jest.fn<() => Record<string, unknown>>();
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings() }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const everything = {
    name: 'Ada Example',
    profile_url: '/wp-admin/profile.php',
    people_url: '/wp-admin/users.php',
    wordpress_url: '/wp-admin/',
    logout_url: '/wp-login.php?action=logout&_wpnonce=abc',
};
let host: HTMLDivElement;
let root: Root;

beforeEach(() => {
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

function show(settings: Record<string, unknown>) {
    mockSettings.mockReturnValue(settings);
    act(() => root.render(<AccountMenu />));
    return [...host.querySelectorAll('a')].map((link) => link.textContent);
}
function details() {
    const menu = host.querySelector('details');
    if (!menu) throw new Error('The menu is missing.');
    return menu;
}

test('a site whose theme does not ask for the menu shows nothing', () => {
    show({ is_logged_in: true });
    expect(host.innerHTML).toBe('');
    show({ is_logged_in: false, account_menu: null });
    expect(host.innerHTML).toBe('');
});

test('a visitor is offered to log in and comes back to the page they were on', () => {
    expect(
        show({ is_logged_in: false, login_url: '/wp-login.php', account_menu: everything }),
    ).toEqual(['Log in']);
    expect(host.querySelector('a')?.getAttribute('href')).toContain(
        encodeURIComponent(window.location.href),
    );
});

test('the menu lists only what the person may open, and logging out comes last', () => {
    expect(show({ is_logged_in: true, account_menu: everything })).toEqual([
        'Profile and password',
        'People',
        'WordPress administration',
        'Log out',
    ]);
    expect([...host.querySelectorAll('a')].pop()?.getAttribute('href')).toBe(everything.logout_url);
    expect(host.querySelector('summary')?.getAttribute('aria-label')).toBe('Account: Ada Example');
    expect(
        show({
            is_logged_in: true,
            account_menu: { ...everything, people_url: '', wordpress_url: '' },
        }),
    ).toEqual(['Profile and password', 'Log out']);
});

test('the menu closes on Escape, a press elsewhere, and when focus moves on', () => {
    show({ is_logged_in: true, account_menu: everything });
    const outside = document.createElement('button');
    host.append(outside);

    details().open = true;
    act(() => {
        details()
            .querySelector('a')
            ?.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    });
    expect(details().open).toBe(false);
    expect(host.ownerDocument.activeElement).toBe(host.querySelector('summary'));

    details().open = true;
    act(
        () =>
            void host
                .querySelector('ul')
                ?.dispatchEvent(new Event('pointerdown', { bubbles: true, composed: true })),
    );
    expect(details().open).toBe(true);
    act(
        () =>
            void outside.dispatchEvent(new Event('pointerdown', { bubbles: true, composed: true })),
    );
    expect(details().open).toBe(false);

    details().open = true;
    act(() => {
        host.querySelector('a')?.focus();
        host.querySelectorAll('a')[1]?.focus();
    });
    expect(details().open).toBe(true);
    act(() => outside.focus());
    expect(details().open).toBe(false);
});
