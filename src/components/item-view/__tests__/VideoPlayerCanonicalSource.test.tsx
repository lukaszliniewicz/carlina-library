import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import VideoPlayer from '../VideoPlayer';
import type { YouTubePlayerOptions } from '../youtubeApi';
import type { ItemViewFixture } from '../testFixture';

type TestControls = typeof globalThis & {
    IS_REACT_ACT_ENVIRONMENT?: boolean;
    freeLibraryVideoVariants?: boolean;
    freeLibraryVideoLoggedIn?: boolean;
    freeLibraryVideoOriginal?: boolean;
};
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => ({
        features: {
            variant_player: (globalThis as TestControls).freeLibraryVideoVariants === true,
        },
        video_stream_provider: (globalThis as TestControls).freeLibraryVideoOriginal
            ? 'original_file'
            : 'youtube',
        login_url: '/wp-login.php',
        rest_url: 'http://localhost/api/',
        is_logged_in: false,
        user_id: 0,
        rest_nonce: '',
    }),
}));
jest.mock('../../../hooks/useAuth', () => ({
    __esModule: true,
    default: () => ({ isLoggedIn: (globalThis as TestControls).freeLibraryVideoLoggedIn === true }),
}));
jest.mock('../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../../utils/libraryReadRequest')>(
        '../../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(async () => ({ languages: [] })),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
const controls = globalThis as TestControls;
const videoId = 'AbCdEfG1234';
const version: NonNullable<ItemViewFixture['versions']>[number] = {
    id: 31,
    file_type: 'video/mp4',
    source_type: 'youtube',
    source_value: videoId,
    url: `https://www.youtube.com/watch?v=${videoId}`,
    version_role: 'main',
    language_code: 'en',
    timeline_group: 'original',
    readiness_status: 'ready',
    is_primary: true,
};
const native = (overrides: Record<string, unknown> = {}) => ({
    ...version,
    source_type: 'google_drive',
    source_value: '',
    playback_compatible: 1,
    is_encrypted: false,
    url: '/wp-json/free-library/v1/downloads/version/31?inline=1&media_cap=synthetic%2Bcap',
    ...overrides,
});
const fixture = (overrides: Partial<ItemViewFixture> = {}): ItemViewFixture => ({
    id: 9,
    title: 'Canonical video',
    description: '',
    media_type: 'video',
    permalink: 'https://library.example/item/video/',
    visibility: 'public',
    access_level: 'public',
    capabilities: { read_content: true },
    is_recommendation: false,
    source_language: 'en',
    assets: [version],
    ...overrides,
});
const derived = [
    {
        role: 'main',
        language: 'en',
        timeline_group: 'original',
        status: 'ready',
        is_primary: true,
        sources: [
            {
                version_id: 31,
                source_type: 'youtube',
                source_value: videoId,
                url: version.url,
                playback_compatible: true,
            },
        ],
    },
];
const destroy = jest.fn();
const player = jest.fn(function Player(container: HTMLElement, options: YouTubePlayerOptions) {
    const iframe = document.createElement('iframe');
    container.replaceWith(iframe);
    const instance = {
        destroy: () => {
            destroy();
            iframe.remove();
        },
        getCurrentTime: () => 17,
        getIframe: () => iframe,
        seekTo: jest.fn<(time: number, seek: boolean) => void>(),
        unloadModule: jest.fn<(module: string) => void>(),
    };
    queueMicrotask(() => options.events.onReady({ target: instance }));
    return instance;
});
const originalSettings = window.freeLibrarySettings;
let mount: HTMLDivElement;
let root: Root;
let previousYT: Window['YT'];
let previousActEnvironment: boolean | undefined;
const render = async (item: ItemViewFixture, placement: 'item' | 'unit' = 'item') => {
    await act(async () => {
        root.render(<VideoPlayer item={item} placement={placement} />);
    });
};
const select = (element: HTMLSelectElement | null, value: string | undefined) => {
    if (!element || value === undefined) throw new Error('Missing player option.');
    act(() => {
        element.value = value;
        element.dispatchEvent(new Event('change', { bubbles: true }));
    });
};
const audio = () => mount.querySelector<HTMLSelectElement>('select[id$="-audio"]');
const captions = () => mount.querySelector<HTMLSelectElement>('select[id$="-captions"]');
const metadata = () => {
    const video = mount.querySelector('video');
    if (!video) throw new Error('No native player rendered.');
    act(() => video.dispatchEvent(new Event('loadedmetadata')));
    return video;
};
beforeEach(() => {
    window.freeLibrarySettings = {
        ...originalSettings,
        rest_url: 'http://localhost/api/',
        is_logged_in: false,
        user_id: 0,
        rest_nonce: '',
    } as NonNullable<typeof originalSettings>;
    previousActEnvironment = controls.IS_REACT_ACT_ENVIRONMENT;
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    controls.freeLibraryVideoVariants = false;
    controls.freeLibraryVideoLoggedIn = false;
    controls.freeLibraryVideoOriginal = false;
    previousYT = window.YT;
    window.YT = { Player: player };
    player.mockClear();
    destroy.mockClear();
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    window.freeLibrarySettings = originalSettings;
    act(() => root.unmount());
    mount.remove();
    window.YT = previousYT;
    if (previousActEnvironment === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = previousActEnvironment;
    delete controls.freeLibraryVideoVariants;
    delete controls.freeLibraryVideoLoggedIn;
    delete controls.freeLibraryVideoOriginal;
});

it.each([false, true])(
    'plays active YouTube without entity aliases with variant player=%s',
    async (enabled) => {
        controls.freeLibraryVideoVariants = enabled;
        await render(fixture());
        expect(mount.querySelector('#watch-section')).not.toBeNull();
        expect(player).toHaveBeenCalled();
        expect(player.mock.calls.every((call) => call[1].videoId === videoId)).toBe(true);
        expect(mount.querySelector('video')).toBeNull();
        expect(mount.textContent).not.toContain('Download Video');
    },
);
it('does not resurrect flat, historical or derived media when active assets are empty', async () => {
    controls.freeLibraryVideoVariants = true;
    await render(
        fixture({ assets: [], versions: [version], media_tracks: derived, youtube_id: videoId }),
    );
    expect(player).not.toHaveBeenCalled();
    expect(mount.querySelector('video')).toBeNull();
    expect(mount.querySelector('#watch-section')).toBeNull();
});
it('uses active records independently of the optional derived projection', async () => {
    controls.freeLibraryVideoVariants = true;
    await render(fixture({ media_tracks: derived }));
    expect(player).toHaveBeenCalled();
    expect(player.mock.calls.every((call) => call[1].videoId === videoId)).toBe(true);
});
it('retains the exact emitted protected native URL', async () => {
    const row = native();
    await render(fixture({ assets: [row] }));
    expect(player).not.toHaveBeenCalled();
    expect(mount.querySelector('video')?.getAttribute('src')).toBe(row.url);
    expect(mount.textContent).toContain('Download Video');
});
it.each([
    { readiness_status: 'processing' },
    { playback_compatible: 0 },
    { is_encrypted: true },
    {
        source_value: 'provider-id',
        url: 'https://drive.google.com/uc?export=download&id=provider-id',
    },
])('shows finite unavailability without a rejected native fallback: %p', async (changes) => {
    await render(fixture({ assets: [native(changes)] }));
    expect(player).not.toHaveBeenCalled();
    expect(mount.querySelector('video')).toBeNull();
    expect(mount.querySelector('[role="status"]')?.textContent).toBe(
        'Some recordings are unavailable.',
    );
});
it('keeps disabled dubs out of the base player', async () => {
    await render(fixture({ assets: [{ ...version, version_role: 'dub' }] }));
    expect(player).not.toHaveBeenCalled();
    expect(mount.querySelector('#watch-section')).toBeNull();
});
it('keeps restricted canonical metadata from starting either player', async () => {
    await render(fixture({ access_level: 'members_only', capabilities: { read_content: false } }));
    expect(mount.textContent).toContain('This content is unavailable with your current access.');
    expect(player).not.toHaveBeenCalled();
    expect(mount.querySelector('video')).toBeNull();
});
it('destroys the old player when its active source is no longer ready', async () => {
    await render(fixture());
    expect(player).toHaveBeenCalled();
    destroy.mockClear();
    await render(fixture({ assets: [{ ...version, readiness_status: 'processing' }] }));
    expect(destroy).toHaveBeenCalled();
    expect(mount.querySelector('video')).toBeNull();
    expect(mount.querySelector('[role="status"]')).not.toBeNull();
});
it.each([false, true])(
    'selects the configured provider from a current logical recording, original=%s',
    async (original) => {
        controls.freeLibraryVideoOriginal = original;
        await render(fixture({ assets: [version, native({ id: 32 })] }));
        const expectedFile = original ? native().url : null;
        expect(mount.querySelector('video')?.getAttribute('src') || null).toBe(expectedFile);
        expect(player.mock.calls.length > 0).toBe(!original);
    },
);
it('fences choices to the current model while preserving same-timeline position and explicit captions Off', async () => {
    controls.freeLibraryVideoVariants = true;
    const rows = [
        native(),
        native({ id: 32, version_role: 'dub', language_code: 'de', url: '/delivery/32' }),
        native({
            id: 33,
            version_role: 'dub',
            language_code: 'fr',
            timeline_group: 'other',
            url: '/delivery/33',
        }),
    ];
    const subtitles = [
        native({ id: 41, version_role: 'subtitle', file_type: 'vtt', url: '/captions/en' }),
        native({
            id: 42,
            version_role: 'subtitle',
            file_type: 'text/vtt',
            language_code: 'fr',
            timeline_group: 'other',
            url: '/captions/fr',
        }),
    ];
    await render(fixture({ assets: rows, subtitles }));
    expect(captions()?.value).toBe('en');
    const first = mount.querySelector('video');
    if (!first) throw new Error('Missing first video.');
    first.currentTime = 17;
    select(captions(), 'off');
    expect(mount.querySelector('video')).toBe(first);
    select(audio(), audio()?.options[1]?.value);
    expect(metadata().currentTime).toBe(17);
    expect(captions()?.value).toBe('off');
    select(audio(), audio()?.options[2]?.value);
    expect(metadata().currentTime).toBe(0);
    expect(Array.from(mount.querySelectorAll('track')).map((track) => track.srclang)).toEqual([
        'fr',
    ]);
    await render(
        fixture({ assets: [native({ url: '/replacement-current' }), rows[1]], subtitles }),
    );
    expect(mount.querySelector('video')?.getAttribute('src')).toBe('/replacement-current');
    expect(captions()?.value).toBe('en');
    expect(metadata().currentTime).toBe(0);
});
it('embeds unit players without repeated page anchors or duplicate download controls', async () => {
    await render(fixture({ assets: [native()] }), 'unit');
    expect(mount.querySelector('video')).not.toBeNull();
    expect(mount.querySelector('#watch-section')).toBeNull();
    expect(mount.textContent).not.toContain('Download Video');
});

it('keeps encrypted VTT captions on the authorised full-body URL beside clear video', async () => {
    const url = '/captions/protected?inline=1&media_cap=synthetic%2Bcap';
    await render(
        fixture({
            assets: [native()],
            subtitles: [
                native({
                    id: 41,
                    version_role: 'subtitle',
                    file_type: 'vtt',
                    is_encrypted: true,
                    url,
                }),
            ],
        }),
    );
    expect(mount.querySelector('track')?.getAttribute('src')).toBe(url);
    expect(captions()?.value).toBe('en');
    expect(mount.querySelector('[role="status"]')).toBeNull();
});
