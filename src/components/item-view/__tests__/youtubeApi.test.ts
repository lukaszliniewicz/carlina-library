import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { loadYouTubeApi } from '../youtubeApi';

const previousYT = window.YT;
const previousCallback = window.onYouTubeIframeAPIReady;
const url = 'https://www.youtube.com/iframe_api';
const script = () => {
    const element = Array.from(document.scripts).find((entry) => entry.src === url);
    if (!element) throw new Error('Missing owned SDK script');
    return element;
};
const ready = () => {
    const callback = window.onYouTubeIframeAPIReady;
    if (!callback) throw new Error('Missing SDK readiness callback');
    callback();
};
beforeEach(() => {
    jest.useFakeTimers();
    window.YT = undefined;
    window.onYouTubeIframeAPIReady = undefined;
});
afterEach(() => {
    Array.from(document.scripts)
        .filter((entry) => entry.src === url)
        .forEach((entry) => entry.remove());
    window.YT = previousYT;
    window.onYouTubeIframeAPIReady = previousCallback;
    jest.useRealTimers();
});

test('concurrent consumers share one document script and preserve a throwing host callback', async () => {
    const host = jest.fn(() => {
        throw new Error('Host callback failed');
    });
    window.onYouTubeIframeAPIReady = host;
    const first = loadYouTubeApi();
    const second = loadYouTubeApi();
    expect(second).toBe(first);
    expect(Array.from(document.scripts).filter((entry) => entry.src === url)).toHaveLength(1);
    window.YT = { Player: function Player() {} };
    ready();
    const [one, two] = await Promise.all([first, second]);
    expect(one).toBe(two);
    expect(host).toHaveBeenCalledTimes(1);
    expect(host.mock.contexts[0]).toBe(window);
    expect(window.onYouTubeIframeAPIReady).toBe(host);
    expect(jest.getTimerCount()).toBe(0);
});

test.each(['error', 'timeout', 'malformed-ready'])(
    'a %s refuses finitely and only explicit retry replaces its failed tag',
    async (failure) => {
        const request = loadYouTubeApi();
        const refused = request.catch((error: unknown) => error);
        const old = script();
        if (failure === 'error') old.dispatchEvent(new Event('error'));
        else if (failure === 'timeout') jest.advanceTimersByTime(15000);
        else {
            window.YT = { Player: false };
            ready();
        }
        expect(await refused).toEqual(new Error('YouTube player API unavailable.'));
        expect(jest.getTimerCount()).toBe(0);
        expect(old.isConnected).toBe(true);
        await expect(loadYouTubeApi()).rejects.toThrow('unavailable');
        expect(script()).toBe(old);
        const retried = loadYouTubeApi(true);
        expect(script()).not.toBe(old);
        expect(old.isConnected).toBe(false);
        window.YT = { Player: function Player() {} };
        ready();
        await expect(retried).resolves.toHaveProperty('createPlayer');
        expect(jest.getTimerCount()).toBe(0);
    },
);

test('an existing foreign failed script and a replacement host callback are preserved', async () => {
    const external = document.createElement('script');
    external.src = url;
    document.head.append(external);
    const original = jest.fn();
    window.onYouTubeIframeAPIReady = original;
    const request = loadYouTubeApi();
    const refused = request.catch((error: unknown) => error);
    const replacement = jest.fn();
    window.onYouTubeIframeAPIReady = replacement;
    external.dispatchEvent(new Event('error'));
    expect(await refused).toEqual(new Error('YouTube player API unavailable.'));
    expect(window.onYouTubeIframeAPIReady).toBe(replacement);
    expect(external.isConnected).toBe(true);
    await expect(loadYouTubeApi(true)).rejects.toThrow('unavailable');
    expect(script()).toBe(external);
    expect(original).not.toHaveBeenCalled();
    expect(replacement).not.toHaveBeenCalled();
    expect(jest.getTimerCount()).toBe(0);
});

test('a healthy late SDK can be used without replacing a retained failed tag', async () => {
    const request = loadYouTubeApi();
    const refused = request.catch((error: unknown) => error);
    const old = script();
    old.dispatchEvent(new Event('error'));
    expect(await refused).toEqual(new Error('YouTube player API unavailable.'));
    window.YT = { Player: function Player() {} };
    await expect(loadYouTubeApi()).resolves.toHaveProperty('createPlayer');
    expect(script()).toBe(old);
    expect(jest.getTimerCount()).toBe(0);
});
