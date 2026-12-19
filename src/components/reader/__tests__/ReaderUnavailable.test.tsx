import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import { ReaderUnavailable } from '../ReaderUnavailable';

jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));

let host: HTMLDivElement;
let root: Root;
const onRetry = jest.fn();
const onBack = jest.fn();
beforeEach(() => {
    (
        globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean }
    ).IS_REACT_ACT_ENVIRONMENT = true;
    Object.defineProperty(window, 'freeLibrarySettings', {
        configurable: true,
        value: { login_url: '/wp-login.php' },
    });
    window.history.replaceState(null, '', '/library/reader/41#share_token=synthetic');
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    onRetry.mockClear();
    onBack.mockClear();
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    Reflect.deleteProperty(window, 'freeLibrarySettings');
});
const render = (isSignedIn: boolean) =>
    act(() =>
        root.render(
            <ReaderUnavailable
                message="You do not have permission to read this file."
                isSignedIn={isSignedIn}
                onRetry={onRetry}
                onBack={onBack}
            />,
        ),
    );

it('offers a signed-out visitor the login first, without leaking a share token to it', () => {
    render(false);
    const login = host.querySelector('a');
    expect(login?.textContent).toBe('Log in');
    const href = login?.getAttribute('href') || '';
    const target = new URL(href);
    expect(target.pathname).toBe('/wp-login.php');
    expect(target.searchParams.get('redirect_to')).toContain('/library/reader/41');
    expect(href).not.toContain('synthetic');
    expect(Array.from(host.querySelectorAll('button')).map((b) => b.textContent)).toEqual([
        'Try again',
        'Go back',
    ]);
});

it('gives a signed-in reader Try again as the main action, in the app colours only', () => {
    render(true);
    expect(host.querySelector('a')).toBeNull();
    const [retry, back] = Array.from(host.querySelectorAll('button'));
    expect(retry?.className).toContain('fl-bg-action');
    expect(back?.className).toContain('fl-bg-surface');
    // Theme button and heading styles must not reach this panel.
    expect(host.querySelector('.button')).toBeNull();
    expect(host.querySelector('h1')?.className).toContain('fl-text-text');
    expect(host.querySelector('[role="alert"]')?.textContent).toContain(
        'You do not have permission to read this file.',
    );
    act(() => retry?.click());
    act(() => back?.click());
    expect(onRetry).toHaveBeenCalledTimes(1);
    expect(onBack).toHaveBeenCalledTimes(1);
});
