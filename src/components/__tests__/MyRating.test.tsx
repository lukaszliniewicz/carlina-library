import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';

const mockFetch = jest.fn<(options: { path: string; data?: unknown }) => Promise<unknown>>();
jest.mock('@wordpress/api-fetch', () => ({
    __esModule: true,
    default: (options: { path: string; data?: unknown }) => mockFetch(options),
}));
const mockNotify = jest.fn();
jest.mock('../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify }),
}));
let mockSettings: Record<string, unknown>;
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

type Rating = typeof import('../MyRating');
let host: HTMLDivElement;
let root: Root;
let rating: Rating;
let act: typeof import('react').act;

beforeEach(async () => {
    host = document.createElement('div');
    document.body.appendChild(host);
    mockFetch.mockReset();
    mockNotify.mockReset();
    mockSettings = { is_logged_in: true, user_id: 7, personal_ratings: true };
    // What a page knows is kept beside the components, so every test is a page of its own.
    jest.resetModules();
    act = (await import('react')).act;
    root = (await import('react-dom/client')).createRoot(host);
    rating = await import('../MyRating');
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

const show = () =>
    act(async () => {
        const { default: MyRating, MyStars } = rating;
        root.render(
            <>
                <div id="page">
                    <MyRating itemId={12} />
                </div>
                <div id="card">
                    <MyStars itemId={12} />
                </div>
                <div id="other">
                    <MyStars itemId={13} />
                </div>
            </>,
        );
    });
const part = (id: string) => host.querySelector(`#${id}`)!;
const star = (count: number) =>
    part('page').querySelectorAll<HTMLButtonElement>('[role="radio"]')[count - 1]!;
const chosen = () =>
    [...part('page').querySelectorAll('[role="radio"]')].findIndex(
        (node) => node.getAttribute('aria-checked') === 'true',
    ) + 1;

test('everything on the page shows one and the same rating, read once', async () => {
    mockFetch.mockResolvedValueOnce({ ratings: { 12: 4 } });
    await show();
    expect(mockFetch).toHaveBeenCalledTimes(1);
    expect(mockFetch.mock.calls[0]?.[0].path).toBe('users/me/ratings');
    expect(chosen()).toBe(4);
    expect(part('card').textContent).toContain('My rating: 4 of 5');
    expect(part('other').textContent).toBe('');

    mockFetch.mockResolvedValueOnce({ item_id: 12, stars: 2 });
    await act(async () => star(2).click());
    expect(mockFetch.mock.calls[1]?.[0]).toMatchObject({
        path: 'users/me/ratings/12',
        method: 'PUT',
        data: { stars: 2 },
    });
    expect(chosen()).toBe(2);
    expect(part('card').textContent).toContain('My rating: 2 of 5');

    mockFetch.mockResolvedValueOnce({ item_id: 12, stars: 0 });
    const clear = [...part('page').querySelectorAll('button')].find(
        (button) => button.textContent === 'Clear',
    )!;
    await act(async () => clear.click());
    expect(mockFetch.mock.calls[2]?.[0]).toMatchObject({ data: { stars: 0 } });
    expect(chosen()).toBe(0);
    expect(part('card').textContent).toBe('');
    expect(mockNotify).not.toHaveBeenCalled();
});

test('what could not be saved is said, and what the library has kept is shown again', async () => {
    mockFetch.mockResolvedValueOnce({ ratings: { 12: 4 } });
    await show();
    mockFetch.mockRejectedValueOnce(new Error('offline'));
    mockFetch.mockResolvedValueOnce({ ratings: { 12: 4 } });
    await act(async () => star(1).click());
    expect(chosen()).toBe(4);
    expect(mockNotify).toHaveBeenCalledWith(expect.stringContaining('could not be saved'), 'error');
});

test.each([
    ['switched off', { is_logged_in: true, personal_ratings: false }],
    ['nobody is signed in', { is_logged_in: false, personal_ratings: true }],
])('nothing is shown or asked for when %s', async (_, settings) => {
    mockSettings = settings;
    await show();
    expect(host.textContent).toBe('');
    expect(mockFetch).not.toHaveBeenCalled();
});

test.each([
    ['a failure', () => Promise.reject(new Error('offline'))],
    ['a wrong answer', () => Promise.resolve({ ratings: { 12: 9 } })],
])('%s shows no stars rather than empty ones', async (_, answer) => {
    mockFetch.mockImplementationOnce(answer);
    await show();
    expect(host.textContent).toBe('');
});
