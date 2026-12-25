import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import DualVideoUploader from '../DualVideoUploader';
import { readOrigin } from '../origins';
import type { FreeLibrarySettings } from '../../../types';

const mockSettings: FreeLibrarySettings = {
    rest_url: 'https://library.example.invalid/wp-json/free-library/v1/',
    rest_nonce: 'upload-session-a',
    pdfjs_wasm_url: '/pdfjs/wasm/',
    is_logged_in: true,
    user_id: 17,
    access_visibility: 'public',
    library_page_url: 'https://library.example.invalid/library/',
    login_url: '/wp-login.php',
    gdrive_only_uploads: '',
    gdrive_enabled: true,
    youtube_enabled: false,
    video_stream_provider: 'youtube',
    video_archive_provider: 'google_drive',
};
const mockSmartUpload = jest.fn<(file: File, options: unknown) => Promise<unknown>>();
const mockNotify = jest.fn();
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => mockSettings,
}));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify }),
}));
jest.mock('../../../hooks/useSmartUpload', () => ({
    useSmartUpload: () => ({
        upload: mockSmartUpload,
        isUploading: false,
        progress: 0,
        cancel: jest.fn(),
    }),
}));
jest.mock('../../../hooks/useResumableUpload', () => ({
    useResumableUpload: () => ({
        upload: jest.fn(),
        isUploading: false,
        progress: 0,
        cancel: jest.fn(),
    }),
}));
jest.mock('../LanguagePicker', () => ({ __esModule: true, default: () => null }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const originalSettings = window.freeLibrarySettings;
const file = new File(['bytes'], 'clip.mp4', { type: 'video/mp4' });
let host: HTMLDivElement;
let root: Root;

beforeEach(() => {
    mockSettings.gdrive_enabled = true;
    mockSettings.video_archive_provider = 'google_drive';
    mockSmartUpload.mockReset().mockResolvedValue({ file_id: 41, original_filename: file.name });
    mockNotify.mockReset();
    window.freeLibrarySettings = { ...mockSettings };
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    window.freeLibrarySettings = originalSettings;
});

const render = () =>
    act(() =>
        root.render(
            <DualVideoUploader
                title="Video title"
                subtitles={[]}
                onSubtitlesChange={jest.fn()}
                onIdsChange={jest.fn()}
            />,
        ),
    );
const selectFile = () => {
    const input = host.querySelector<HTMLInputElement>('input[type="file"]');
    if (!input) throw new Error('Missing file input');
    Object.defineProperty(input, 'files', { configurable: true, value: [file] });
    act(() => input.dispatchEvent(new Event('change', { bubbles: true })));
};
const click = (label: string) => {
    const button = Array.from(host.querySelectorAll('button')).find(
        (node) => node.textContent?.trim() === label,
    );
    if (!button) throw new Error('Missing button ' + label);
    return act(async () => {
        button.click();
        await Promise.resolve();
    });
};

test('an install without Drive archives the original locally', async () => {
    mockSettings.gdrive_enabled = false;
    await render();
    expect(host.textContent).toContain('Original Archive (Local)');
    expect(host.textContent).not.toContain('Original Archive (Google Drive)');
    selectFile();
    await click('Start Upload');
    expect(mockSmartUpload).toHaveBeenCalledWith(
        file,
        expect.objectContaining({ storageProvider: 'local' }),
    );
});

test('says where the stored original came from', () => {
    const origin = readOrigin({
        route: 'upload',
        name: 'talk (final).mp4',
        by: { id: 3, name: 'Ada' },
        at: '2026-12-25T12:00:00Z',
    });
    act(() =>
        root.render(
            <DualVideoUploader
                title="Video title"
                currentFileId={7}
                currentFileOrigin={origin}
                subtitles={[]}
                onSubtitlesChange={jest.fn()}
                onIdsChange={jest.fn()}
            />,
        ),
    );
    expect(host.querySelector('details')?.textContent).toContain(
        'Uploaded by Ada on December 25, 2026.',
    );
    expect(host.querySelector('details')?.textContent).toContain('talk (final).mp4');
});

test('an install with Drive keeps the configured provider', async () => {
    await render();
    expect(host.textContent).toContain('Original Archive (Google Drive)');
    selectFile();
    await click('Start Upload');
    expect(mockSmartUpload).toHaveBeenCalledWith(
        file,
        expect.objectContaining({ storageProvider: 'google_drive' }),
    );
});

test('a local archive setting stays local even when Drive is available', async () => {
    mockSettings.video_archive_provider = 'local';
    await render();
    expect(host.textContent).toContain('Original Archive (Local)');
    selectFile();
    await click('Start Upload');
    expect(mockSmartUpload).toHaveBeenCalledWith(
        file,
        expect.objectContaining({ storageProvider: 'local' }),
    );
});
