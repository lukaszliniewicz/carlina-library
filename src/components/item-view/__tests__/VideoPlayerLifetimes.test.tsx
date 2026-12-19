import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { libraryReadRequest } from '../../../utils/libraryReadRequest';
import VideoPlayer from '../VideoPlayer';
import type { YouTubePlayerOptions } from '../youtubeApi';

let mockSettings = {
    is_logged_in: false,
    user_id: 0,
    rest_nonce: '',
    rest_url: 'http://localhost/api/',
    features: { variant_player: false },
    video_stream_provider: 'youtube' as const,
};
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../../utils/libraryReadRequest')>(
        '../../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const originalYT = window.YT;
const originalSettings = window.freeLibrarySettings;
const source = (id = 31, youtubeId = 'AbCdEfG1234') => ({
    id: 9,
    title: 'Synthetic video',
    media_type: 'video',
    source_language: 'en',
    capabilities: { read_content: true },
    assets: [
        {
            id,
            version_role: 'main',
            source_type: 'youtube',
            source_value: youtubeId,
            url: `https://www.youtube.com/watch?v=${youtubeId}`,
            file_type: 'video/mp4',
            language_code: 'en',
            timeline_group: 'original',
            readiness_status: 'ready',
            is_primary: true,
        },
    ],
});
interface Instance {
    destroy: jest.Mock<() => void>;
    getIframe: () => HTMLIFrameElement;
    getCurrentTime: () => number;
    seekTo: jest.Mock<(seconds: number, seek: boolean) => void>;
    unloadModule: jest.Mock<(module: string) => void>;
}
let frames: HTMLIFrameElement[], instances: Instance[], options: YouTubePlayerOptions[];
let root: Root, host: HTMLDivElement;
let resolveLanguages!: (value: unknown) => void;
let rejectLanguages!: (error: unknown) => void;
let constructorMode: 'normal' | 'throws' | 'partial-throws';
beforeEach(() => {
    jest.useFakeTimers();
    constructorMode = 'normal';
    mockSettings = {
        is_logged_in: false,
        user_id: 0,
        rest_nonce: '',
        rest_url: 'http://localhost/api/',
        features: { variant_player: false },
        video_stream_provider: 'youtube',
    };
    frames = [];
    instances = [];
    options = [];
    Object.assign(window, { freeLibrarySettings: { ...originalSettings, ...mockSettings } });
    jest.mocked(libraryReadRequest)
        .mockReset()
        .mockImplementation(
            () =>
                new Promise((resolve, reject) => {
                    resolveLanguages = resolve;
                    rejectLanguages = reject;
                }),
        );
    window.YT = {
        Player: function Player(target: HTMLElement, config: YouTubePlayerOptions) {
            if (constructorMode === 'throws') throw new Error('Synthetic constructor failure');
            const frame = document.createElement('iframe');
            target.replaceWith(frame);
            frames.push(frame);
            if (constructorMode === 'partial-throws')
                throw new Error('Synthetic partial constructor failure');
            const instance: Instance = {
                destroy: jest.fn(() => frame.remove()),
                getIframe: () => frame,
                getCurrentTime: () => 17,
                seekTo: jest.fn(),
                unloadModule: jest.fn(),
            };
            instances.push(instance);
            options.push(config);
            return instance;
        },
    };
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    window.YT = originalYT;
    window.freeLibrarySettings = originalSettings;
    Array.from(document.scripts)
        .filter((entry) => entry.src === 'https://www.youtube.com/iframe_api')
        .forEach((entry) => entry.remove());
    jest.useRealTimers();
});
const render = (value: unknown = source()) =>
    act(async () => root.render(<VideoPlayer item={value} />));
const ready = () => act(async () => options.at(-1)!.events.onReady({ target: instances.at(-1) }));
const retry = () =>
    act(async () => {
        const button = Array.from(host.querySelectorAll('button')).find(
            (element) => element.textContent === 'Try again',
        );
        if (!button) throw new Error('Missing current player recovery control');
        button.click();
    });

test('the SDK may replace its slot without losing the live player after language or model resolution', async () => {
    const item = source();
    await render(item);
    await act(async () =>
        resolveLanguages({ languages: [{ language_code: 'en', youtube_code: 'en' }] }),
    );
    expect(frames.at(-1)?.isConnected).toBe(true);
    expect(instances).toHaveLength(1);
    await render({ ...item, title: 'Fresh metadata for the same video' });
    expect(frames.at(-1)?.isConnected).toBe(true);
    expect(host.querySelectorAll('iframe')).toHaveLength(1);
    expect(libraryReadRequest).toHaveBeenCalledTimes(1);
    expect(jest.mocked(libraryReadRequest).mock.calls[0]?.[0]).toMatchObject({
        path: 'languages',
        restUrl: 'http://localhost/api/',
    });
    expect(jest.mocked(libraryReadRequest).mock.calls[0]?.[0].headers).toEqual({});
});

test('a retired instance readiness event cannot seek or change a prior player', async () => {
    await render();
    await act(async () => resolveLanguages({ languages: [] }));
    const old = instances.at(-1)!;
    const event = options.at(-1)!;
    await render(source(32, 'BcDeFgH2345'));
    await act(async () => event.events.onReady({ target: old }));
    expect(old.seekTo).not.toHaveBeenCalled();
    expect(old.unloadModule).not.toHaveBeenCalled();
    expect(frames.at(-1)?.isConnected).toBe(true);
});

test('current readiness owns iframe policy, dimensions, caption handling and same-timeline resume', async () => {
    const item = source();
    await render({
        ...item,
        subtitles: [
            {
                id: 41,
                version_role: 'subtitle',
                source_type: 'local_file',
                file_type: 'vtt',
                url: 'https://files.example/captions.vtt',
                language_code: 'en',
                timeline_group: 'original',
                readiness_status: 'ready',
            },
        ],
    });
    await act(async () => resolveLanguages({ languages: [] }));
    await ready();
    const first = frames.at(-1)!;
    expect(first.getAttribute('referrerpolicy')).toBe('strict-origin-when-cross-origin');
    expect(first.getAttribute('allow')).toContain('picture-in-picture');
    expect(options[0]?.width).toEqual(expect.any(Number));
    expect(options[0]?.height).toEqual(expect.any(Number));
    expect(options[0]?.host).toBe('https://www.youtube-nocookie.com');
    const caption = host.querySelector<HTMLSelectElement>('select[id$="-captions"]');
    if (!caption) throw new Error('Missing admitted caption choice');
    await act(async () => {
        caption.value = 'off';
        caption.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await ready();
    expect(instances.at(-1)?.seekTo).toHaveBeenCalledWith(17, true);
    expect(instances.at(-1)?.unloadModule).toHaveBeenCalledWith('captions');
    expect(first.isConnected).toBe(false);
    expect(host.querySelectorAll('iframe')).toHaveLength(1);
    expect(host.textContent).not.toContain('Loading the video player');
});

test.each(['throws', 'partial-throws'] as const)(
    'a %s constructor leaves only current recovery and explicit retry',
    async (failure) => {
        constructorMode = failure;
        await render();
        await act(async () => resolveLanguages({ languages: [] }));
        expect(host.textContent).toContain('The video player could not be loaded.');
        expect(host.querySelector('iframe')).toBeNull();
        expect(jest.getTimerCount()).toBe(0);
        constructorMode = 'normal';
        await retry();
        await ready();
        expect(host.querySelectorAll('iframe')).toHaveLength(1);
        expect(host.textContent).not.toContain('could not be loaded');
    },
);

test('current errors and readiness timeout retire exact instances without automatic replay', async () => {
    await render();
    await act(async () => resolveLanguages({ languages: [] }));
    const old = instances.at(-1)!;
    await act(async () => options.at(-1)!.events.onError({ target: old, data: 100 }));
    expect(old.destroy).toHaveBeenCalledTimes(1);
    expect(frames[0]?.isConnected).toBe(false);
    expect(instances).toHaveLength(1);
    await retry();
    const waiting = instances.at(-1)!;
    await act(async () => jest.advanceTimersByTime(20000));
    expect(waiting.destroy).toHaveBeenCalledTimes(1);
    expect(host.querySelector('iframe')).toBeNull();
    expect(host.textContent).toContain('The video player could not be loaded.');
    expect(instances).toHaveLength(2);
    expect(jest.getTimerCount()).toBe(0);
});

test('malformed or foreign readiness cannot mutate another iframe or pass as a ready player', async () => {
    await render();
    await act(async () => resolveLanguages({ languages: [] }));
    const current = instances.at(-1)!;
    const foreignFrame = document.createElement('iframe');
    document.body.append(foreignFrame);
    try {
        const wrong = { ...current, getIframe: () => foreignFrame };
        await act(async () => options.at(-1)!.events.onReady({ target: wrong }));
        expect(foreignFrame.getAttribute('referrerpolicy')).toBeNull();
        expect(host.textContent).toContain('Loading the video player');
        Object.assign(current, { getIframe: () => foreignFrame });
        await ready();
        expect(host.textContent).toContain('could not be loaded');
        expect(foreignFrame.isConnected).toBe(true);
        expect(host.querySelector('iframe')).toBeNull();
    } finally {
        foreignFrame.remove();
    }
});

test('optional unavailable languages do not block playback and never become a permanent failure cache', async () => {
    await render();
    await act(async () => rejectLanguages(new Error('Optional registry unavailable')));
    await ready();
    expect(host.querySelectorAll('iframe')).toHaveLength(1);
    expect(instances).toHaveLength(1);
    expect(options[0]?.playerVars.hl).toBe('en');
    await render({ ...source(), capabilities: { read_content: false } });
    await render(source());
    expect(libraryReadRequest).toHaveBeenCalledTimes(2);
});

test.each(['principal', 'nonce', 'endpoint', 'nonce-refusal'])(
    '%s replacement retires the player and refuses revival',
    async (change) => {
        const item = source();
        await render(item);
        const request = jest.mocked(libraryReadRequest).mock.calls[0]![0];
        if (change === 'nonce-refusal') {
            await act(async () =>
                rejectLanguages(
                    Object.assign(new Error('Expired'), {
                        code: 'rest_cookie_invalid_nonce',
                        data: { status: 403 },
                    }),
                ),
            );
        } else {
            window.freeLibrarySettings = {
                ...window.freeLibrarySettings!,
                ...(change === 'principal'
                    ? { user_id: 18, is_logged_in: true, rest_nonce: 'other' }
                    : change === 'nonce'
                      ? { rest_nonce: 'changed' }
                      : { rest_url: 'http://localhost/other-api/' }),
            };
            await render(item);
        }
        expect(request.signal.aborted).toBe(true);
        expect(host.querySelector('iframe')).toBeNull();
        expect(host.textContent).toContain('Reload the library before playing');
        window.freeLibrarySettings = { ...window.freeLibrarySettings!, ...mockSettings };
        await render(item);
        expect(host.textContent).toContain('Reload the library before playing');
        expect(libraryReadRequest).toHaveBeenCalledTimes(1);
    },
);

test('SDK script failure is finite, and current explicit retry is the only new network attempt', async () => {
    window.YT = undefined;
    await render();
    await act(async () => resolveLanguages({ languages: [] }));
    const old = Array.from(document.scripts).find(
        (element) => element.src === 'https://www.youtube.com/iframe_api',
    );
    if (!old) throw new Error('Missing fixed public SDK request');
    await act(async () => old.dispatchEvent(new Event('error')));
    expect(host.textContent).toContain('could not be loaded');
    expect(old.isConnected).toBe(true);
    await retry();
    const replacement = Array.from(document.scripts).find(
        (element) => element.src === 'https://www.youtube.com/iframe_api',
    );
    expect(replacement).not.toBe(old);
    expect(old.isConnected).toBe(false);
    await act(async () => replacement?.dispatchEvent(new Event('error')));
    expect(jest.getTimerCount()).toBe(0);
});

test('file-only and denied recordings load neither optional languages nor the YouTube SDK', async () => {
    window.YT = undefined;
    const item = source();
    await render({
        ...item,
        assets: [
            {
                ...item.assets[0],
                source_type: 'google_drive',
                source_value: '',
                url: '/wp-json/free-library/v1/downloads/version/31?inline=1&media_cap=synthetic',
                playback_compatible: 1,
                is_encrypted: false,
            },
        ],
    });
    expect(host.querySelector('video')).not.toBeNull();
    expect(libraryReadRequest).not.toHaveBeenCalled();
    expect(
        Array.from(document.scripts).filter(
            (element) => element.src === 'https://www.youtube.com/iframe_api',
        ),
    ).toHaveLength(0);
    await render({ ...item, capabilities: { read_content: false } });
    expect(host.querySelector('video')).toBeNull();
    expect(libraryReadRequest).not.toHaveBeenCalled();
});

test('two players on one page share a single languages read', async () => {
    await act(async () =>
        root.render(
            <>
                <VideoPlayer item={source(31)} />
                <VideoPlayer item={source(32, 'BcDeFgH2345')} />
            </>,
        ),
    );
    expect(libraryReadRequest).toHaveBeenCalledTimes(1);
});

test('the player waits for the registry so a resolved code does not rebuild it', async () => {
    await render();
    expect(instances).toHaveLength(0);
    await act(async () =>
        resolveLanguages({ languages: [{ language_code: 'en', youtube_code: 'en-GB' }] }),
    );
    expect(instances).toHaveLength(1);
    expect(options.at(-1)?.playerVars.hl).toBe('en-GB');
    expect(frames.at(-1)?.isConnected).toBe(true);
});
