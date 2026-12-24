import { act, type ComponentProps, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import { useSmartUpload } from '../useSmartUpload';
import { useResumableUpload } from '../useResumableUpload';
import SmartFileUploader from '../../components/form/SmartFileUploader';
import DualVideoUploader from '../../components/form/DualVideoUploader';
import type { FreeLibrarySettings } from '../../types';
import FileFormats, { type FileFormat } from '../../components/form/FileFormats';
import { inheritDraftRow } from '../../utils/draftRowIdentity';

const mockSettings: FreeLibrarySettings = {
    is_logged_in: true,
    user_id: 17,
    rest_nonce: 'upload-session-a',
    rest_url: 'https://library.example.invalid/wp-json/free-library/v1/',
    pdfjs_wasm_url: '/pdfjs/wasm/',
    access_visibility: 'public',
    library_page_url: 'https://library.example.invalid/library/',
    login_url: '/wp-login.php',
    gdrive_only_uploads: '',
    upload_storage: 'server' as 'server' | 'google_drive' | 'bucket',
    gdrive_enabled: true,
    youtube_enabled: true,
    video_stream_provider: 'youtube' as const,
    video_archive_provider: 'local' as const,
    direct_upload_threshold_bytes: 100,
};
const mockNotify = jest.fn();
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify }),
}));
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
jest.mock('react-router-dom', () => ({
    Link: ({ children, to }: { children: ReactNode; to: string }) => <a href={to}>{children}</a>,
}));
jest.mock('../../components/modals/CoverSelectionModal', () => ({
    __esModule: true,
    default: () => null,
}));
jest.mock('../../components/form/LanguagePicker', () => ({
    __esModule: true,
    default: () => null,
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
const originalSettings = window.freeLibrarySettings;
const originalXhr = window.XMLHttpRequest;
const file = new File(['bytes'], 'A book.epub', { type: 'application/epub+zip' });
const ack = { file_id: 41, original_filename: file.name };
const driveStart = {
    upload_url: 'https://upload.example.invalid/session?part=4%2F5',
    gdrive_id: 'fixture-drive',
    staged_file_id: '41',
};
const requests: Array<{ resolve: (value: unknown) => void; reject: (failure: unknown) => void }> =
    [];
const transports: ControlledXhr[] = [];
let host: HTMLDivElement;
let root: Root | null;

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null) throw new Error('Missing fixture value');
    return value;
}
const request = (index = 0) => required(requests[index]);
const xhr = (index = 0) => required(transports[index]);
const call = (index = 0) => required(fetchMock.mock.calls[index])[0];
class ControlledXhr {
    upload = new EventTarget();
    onload: (() => void) | null = null;
    onerror: (() => void) | null = null;
    onabort: (() => void) | null = null;
    status = 0;
    responseText = '';
    open = jest.fn();
    setRequestHeader = jest.fn();
    send = jest.fn();
    abort = jest.fn(() => this.onabort?.());
    constructor() {
        transports.push(this);
    }
    progress(loaded: number, total = 100) {
        this.upload.dispatchEvent(
            new ProgressEvent('progress', { loaded, total, lengthComputable: true }),
        );
    }
    complete(value: unknown, status = 200) {
        this.status = status;
        this.responseText = JSON.stringify(value);
        this.onload?.();
    }
    fail(value: unknown, status = 400) {
        this.status = status;
        this.responseText = JSON.stringify(value);
        this.onload?.();
    }
}
const session = (userId = 17, nonce = 'upload-session-a') => {
    Object.assign(mockSettings, { user_id: userId, rest_nonce: nonce });
    window.freeLibrarySettings = { ...mockSettings };
};
const render = (element: React.ReactNode) => act(() => required(root).render(element));
const unmount = () => {
    act(() => root?.unmount());
    root = null;
};
const mountHook = <T,>(hook: () => T) => {
    let latest: T | undefined;
    const Harness = () => {
        latest = hook();
        return null;
    };
    const rerender = () => render(<Harness />);
    rerender();
    return { latest: () => required(latest), rerender };
};
const input = () => required(host.querySelector<HTMLInputElement>('input[type="file"]'));
const select = (selected = file) => {
    const node = input();
    Object.defineProperty(node, 'files', { configurable: true, value: [selected] });
    act(() => node.dispatchEvent(new Event('change', { bubbles: true })));
};
const button = (label: string) =>
    required(
        Array.from(host.querySelectorAll('button')).find(
            (node) => node.textContent?.trim() === label,
        ),
    );
const click = (label: string) => act(() => button(label).click());
const caught = (promise: Promise<unknown>) => promise.catch((error: unknown) => error);

beforeEach(() => {
    mockSettings.rest_url = 'https://library.example.invalid/wp-json/free-library/v1/';
    session();
    mockSettings.gdrive_enabled = true;
    mockSettings.upload_storage = 'server';
    mockSettings.video_archive_provider = 'local';
    requests.length = 0;
    transports.length = 0;
    mockNotify.mockReset();
    fetchMock
        .mockReset()
        .mockImplementation(
            () => new Promise((resolve, reject) => requests.push({ resolve, reject })),
        );
    Object.defineProperty(window, 'XMLHttpRequest', {
        configurable: true,
        writable: true,
        value: ControlledXhr,
    });
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    unmount();
    host.remove();
    window.freeLibrarySettings = originalSettings;
    Object.defineProperty(window, 'XMLHttpRequest', {
        configurable: true,
        writable: true,
        value: originalXhr,
    });
});

test('ordinary local upload sends the captured multipart principal/nonce and reserves synchronously', async () => {
    mockSettings.gdrive_enabled = false;
    const view = mountHook(useSmartUpload);
    let first: Promise<unknown> = Promise.resolve();
    let duplicate: Promise<unknown> = Promise.resolve();
    act(() => {
        first = caught(
            view.latest().upload(file, {
                storageProvider: 'local',
                visibility: 'private',
                autoSelectCover: true,
            }),
        );
        duplicate = caught(view.latest().upload(file));
    });
    expect(fetchMock).not.toHaveBeenCalled();
    expect(xhr().open).toHaveBeenCalledWith(
        'POST',
        'https://library.example.invalid/wp-json/free-library/v1/uploads/file',
        true,
    );
    expect(xhr().setRequestHeader).toHaveBeenCalledWith('X-WP-Nonce', 'upload-session-a');
    const body = xhr().send.mock.calls[0]?.[0];
    expect(body).toBeInstanceOf(FormData);
    if (!(body instanceof FormData)) throw new Error('Missing multipart body');
    expect(body.get('file')).toBe(file);
    expect(Array.from(body.entries()).filter(([key]) => key !== 'file')).toEqual([
        ['storage_provider', 'local'],
        ['visibility', 'private'],
        ['auto_select_cover', '1'],
        ['expected_user_id', '17'],
    ]);
    expect(await duplicate).toMatchObject({ kind: 'busy' });
    await act(async () => xhr().complete(ack));
    expect(await first).toEqual(ack);
    expect(view.latest()).toMatchObject({ isUploading: false, progress: 100, error: null });
});

test('a large file for the bucket goes through this site, not to Google Drive', async () => {
    const large = new File(['x'.repeat(200)], 'large.pdf', { type: 'application/pdf' });
    mockSettings.upload_storage = 'bucket';
    const view = mountHook(useSmartUpload);
    let result: Promise<unknown> = Promise.resolve();
    act(() => {
        result = caught(view.latest().upload(large));
    });
    expect(fetchMock).not.toHaveBeenCalled();
    const body = xhr().send.mock.calls[0]?.[0];
    expect(body instanceof FormData && body.get('storage_provider')).toBe('auto');
    await act(async () => xhr().complete(ack));
    expect(await result).toEqual(ack);
});

test('local upload progress follows the bytes as they are sent', async () => {
    mockSettings.gdrive_enabled = false;
    const view = mountHook(useSmartUpload);
    let result: Promise<unknown> = Promise.resolve();
    act(() => {
        result = caught(view.latest().upload(file, { storageProvider: 'local' }));
    });
    expect(view.latest().progress).toBe(0);
    act(() => xhr().progress(40));
    expect(view.latest().progress).toBe(40);
    act(() => xhr().progress(90));
    expect(view.latest().progress).toBe(90);
    await act(async () => xhr().complete(ack));
    expect(await result).toEqual(ack);
    expect(view.latest().progress).toBe(100);
});

test('Drive init, native bytes and postprocessing retain the principal and exact staged identity', async () => {
    const view = mountHook(useSmartUpload);
    let result: Promise<unknown> = Promise.resolve();
    act(() => {
        result = caught(
            view.latest().upload(file, { storageProvider: 'google_drive', visibility: 'private' }),
        );
    });
    expect(call().data).toMatchObject({
        expected_user_id: 17,
        file_name: file.name,
        file_type: file.type,
        file_size: file.size,
    });
    await act(async () => request().resolve(driveStart));
    expect(xhr().open).toHaveBeenCalledWith('PUT', driveStart.upload_url, true);
    expect(xhr().setRequestHeader.mock.calls).toEqual([
        ['Content-Type', file.type],
        ['Content-Range', 'bytes 0-4/5'],
    ]);
    expect(xhr().send).toHaveBeenCalledWith(file);
    act(() => xhr().progress(45));
    expect(view.latest().progress).toBe(45);
    await act(async () => xhr().complete({ id: driveStart.gdrive_id }));
    expect(call(1)).toEqual({
        path: 'uploads/process-gdrive-file',
        method: 'POST',
        headers: { 'X-WP-Nonce': 'upload-session-a' },
        data: {
            gdrive_id: driveStart.gdrive_id,
            staged_file_id: 41,
            visibility: 'private',
            auto_select_cover: false,
            expected_user_id: 17,
        },
    });
    await act(async () =>
        request(1).resolve({ ...ack, staged_file_id: 41, library_version: { id: 41 } }),
    );
    expect(await result).toEqual(ack);
    expect(xhr().onload).toBeNull();
    expect(xhr().onerror).toBeNull();
    expect(xhr().onabort).toBeNull();
});

test('YouTube needs no stage and returns its admitted provider identity', async () => {
    const view = mountHook(useResumableUpload);
    let result: Promise<unknown> = Promise.resolve();
    act(() => {
        result = caught(
            view.latest().upload(file, 'youtube', {
                title: 'An original title',
                privacy_status: 'unlisted',
            }),
        );
    });
    expect(call()).toMatchObject({
        path: 'uploads/youtube-url',
        data: { expected_user_id: 17, title: 'An original title', privacy_status: 'unlisted' },
    });
    await act(async () => request().resolve({ upload_url: driveStart.upload_url }));
    await act(async () => xhr().complete({ id: 'AbCdEf_1-23' }));
    expect(await result).toEqual({ provider: 'youtube', id: 'AbCdEf_1-23' });
});

test.each(['bad-init', 'foreign-provider', 'foreign-stage', 'bad-json', 'failed-put'])(
    '%s uncertainty retains effects and never applies a malformed acknowledgement',
    async (kind) => {
        const view = mountHook(useSmartUpload);
        let result: Promise<unknown> = Promise.resolve();
        act(() => {
            result = caught(view.latest().upload(file, { storageProvider: 'google_drive' }));
        });
        await act(async () =>
            request().resolve(
                kind === 'bad-init' ? { ...driveStart, staged_file_id: true } : driveStart,
            ),
        );
        if (kind !== 'bad-init') {
            await act(async () => {
                if (kind === 'bad-json') {
                    xhr().responseText = 'untrusted remote detail';
                    xhr().status = 200;
                    xhr().onload?.();
                } else
                    xhr().complete(
                        {
                            id:
                                kind === 'foreign-provider'
                                    ? 'foreign-drive'
                                    : driveStart.gdrive_id,
                        },
                        kind === 'failed-put' ? 503 : 200,
                    );
            });
        }
        if (kind === 'foreign-stage')
            await act(async () => request(1).resolve({ ...ack, file_id: 42 }));
        expect(await result).toMatchObject({
            kind: 'unconfirmed',
            message: 'The upload could not be confirmed. Check your files before trying again.',
        });
        expect(fetchMock).toHaveBeenCalledTimes(kind === 'foreign-stage' ? 2 : 1);
        expect(fetchMock.mock.calls.some(([options]) => options.method === 'DELETE')).toBe(false);
        expect(view.latest().error).not.toContain('untrusted');
    },
);

test.each(['global-only', 'context'])(
    '%s account change between init and bytes refuses the old operation',
    async (kind) => {
        const view = mountHook(useResumableUpload);
        let result: Promise<unknown> = Promise.resolve();
        const previousUpload = view.latest().upload;
        act(() => {
            result = caught(previousUpload(file, 'google_drive'));
        });
        session(18, 'upload-session-b');
        if (kind === 'context') view.rerender();
        await act(async () => request().resolve(driveStart));
        expect(await result).toMatchObject({ kind: kind === 'context' ? 'stale' : 'session' });
        expect(transports).toHaveLength(0);
        await act(async () => {
            await caught(previousUpload(file, 'google_drive'));
        });
        expect(fetchMock).toHaveBeenCalledTimes(1);
    },
);

test.each(['global-only', 'context'])(
    '%s endpoint change before provider bytes retires the old upload with the same principal',
    async (change) => {
        const view = mountHook(useResumableUpload);
        const previousUpload = view.latest().upload;
        let result: Promise<unknown> = Promise.resolve();
        act(() => {
            result = caught(previousUpload(file, 'google_drive'));
        });
        mockSettings.rest_url = 'https://library.example.invalid/other/wp-json/free-library/v1/';
        session();
        if (change === 'context') view.rerender();
        await act(async () => request().resolve(driveStart));
        expect(await result).toMatchObject({ kind: change === 'context' ? 'stale' : 'session' });
        expect(transports).toHaveLength(0);
        await act(async () => {
            await caught(previousUpload(file, 'google_drive'));
        });
        expect(fetchMock).toHaveBeenCalledTimes(1);
        let fresh: unknown = null;
        if (change === 'context') {
            act(() => {
                result = caught(view.latest().upload(file, 'google_drive'));
            });
            await act(async () => request(1).resolve(driveStart));
            await act(async () => xhr().complete({ id: driveStart.gdrive_id }));
            fresh = await result;
        }
        expect(fresh).toEqual(
            change === 'context'
                ? { provider: 'google_drive', id: driveStart.gdrive_id, staged_file_id: 41 }
                : null,
        );
    },
);

test('an empty file is refused before any provider bytes are sent', async () => {
    const empty = new File([], 'empty.bin', { type: 'application/octet-stream' });
    const view = mountHook(useResumableUpload);
    let result: Promise<unknown> = Promise.resolve();
    act(() => {
        result = caught(view.latest().upload(empty, 'google_drive'));
    });
    await act(async () => request().resolve(driveStart));
    expect(await result).toMatchObject({
        message: 'Choose a file with content. An empty file cannot be uploaded.',
    });
    expect(transports).toHaveLength(0);
});

test('endpoint drift during provider bytes stops progress and never begins Drive processing', async () => {
    const view = mountHook(useSmartUpload);
    let result: Promise<unknown> = Promise.resolve();
    act(() => {
        result = caught(view.latest().upload(file, { storageProvider: 'google_drive' }));
    });
    await act(async () => request().resolve(driveStart));
    window.freeLibrarySettings = {
        ...mockSettings,
        rest_url: 'https://library.example.invalid/other/wp-json/free-library/v1/',
    };
    await act(async () => xhr().progress(80));
    expect(await result).toMatchObject({ kind: 'session' });
    expect(xhr().abort).toHaveBeenCalledTimes(1);
    expect(xhr().onload).toBeNull();
    expect(xhr().onerror).toBeNull();
    expect(xhr().onabort).toBeNull();
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(view.latest().progress).toBe(0);
});

test('endpoint drift refuses a local completion and blocks replay after bootstrap returns', async () => {
    const view = mountHook(useSmartUpload);
    let result: Promise<unknown> = Promise.resolve();
    act(() => {
        result = caught(view.latest().upload(file, { storageProvider: 'local' }));
    });
    window.freeLibrarySettings = {
        ...mockSettings,
        rest_url: 'https://library.example.invalid/other/wp-json/free-library/v1/',
    };
    await act(async () => xhr().complete(ack));
    expect(await result).toMatchObject({ kind: 'session' });
    expect(view.latest().progress).toBe(0);
    session();
    await act(async () => {
        await caught(view.latest().upload(file, { storageProvider: 'local' }));
    });
    expect(transports).toHaveLength(1);
});

test('an explicit principal refusal blocks replay even while bootstrap settings are unchanged', async () => {
    const view = mountHook(useSmartUpload);
    let result: Promise<unknown> = Promise.resolve();
    act(() => {
        result = caught(view.latest().upload(file));
    });
    await act(async () =>
        xhr().fail(
            {
                code: 'rest_upload_principal_changed',
                message: 'untrusted remote detail',
                data: { status: 403 },
            },
            403,
        ),
    );
    expect(await result).toMatchObject({ kind: 'session' });
    await act(async () => {
        await caught(view.latest().upload(file));
    });
    expect(transports).toHaveLength(1);
    session(17, 'upload-session-b');
    view.rerender();
    act(() => {
        result = caught(view.latest().upload(file));
    });
    expect(transports).toHaveLength(2);
    expect(xhr(1).setRequestHeader).toHaveBeenCalledWith('X-WP-Nonce', 'upload-session-b');
    await act(async () => xhr(1).complete(ack));
    expect(await result).toEqual(ack);
});

test('cancellation aborts only owned native bytes, and queued old events cannot affect a new upload', async () => {
    const view = mountHook(useResumableUpload);
    let first: Promise<unknown> = Promise.resolve();
    let second: Promise<unknown> = Promise.resolve();
    act(() => {
        first = caught(view.latest().upload(file, 'google_drive'));
    });
    await act(async () => request().resolve(driveStart));
    const old = xhr();
    const lateLoad = required(old.onload);
    act(() => view.latest().cancel());
    expect(await first).toMatchObject({ kind: 'stale' });
    expect(old.abort).toHaveBeenCalledTimes(1);
    expect(old.onload).toBeNull();
    act(() => {
        second = caught(view.latest().upload(file, 'google_drive'));
    });
    await act(async () => request(1).resolve(driveStart));
    act(() => {
        old.progress(99);
        lateLoad();
        xhr(1).progress(20);
    });
    expect(view.latest()).toMatchObject({ isUploading: true, progress: 20, error: null });
    await act(async () => xhr(1).complete({}));
    expect(await second).toMatchObject({ id: driveStart.gdrive_id });
});

test('unmount aborts a live native transfer and detaches all handlers without a remote delete', async () => {
    const view = mountHook(useResumableUpload);
    let result: Promise<unknown> = Promise.resolve();
    act(() => {
        result = caught(view.latest().upload(file, 'google_drive'));
    });
    await act(async () => request().resolve(driveStart));
    unmount();
    expect(await result).toMatchObject({ kind: 'stale' });
    expect(xhr().abort).toHaveBeenCalledTimes(1);
    expect(xhr().onload).toBeNull();
    expect(xhr().onerror).toBeNull();
    expect(xhr().onabort).toBeNull();
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

test('global session drift during native bytes stops progress before Drive processing', async () => {
    const view = mountHook(useSmartUpload);
    let result: Promise<unknown> = Promise.resolve();
    act(() => {
        result = caught(view.latest().upload(file, { storageProvider: 'google_drive' }));
    });
    await act(async () => request().resolve(driveStart));
    session(18, 'upload-session-b');
    await act(async () => xhr().progress(80));
    expect(await result).toMatchObject({ kind: 'session' });
    expect(xhr().abort).toHaveBeenCalledTimes(1);
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(view.latest().progress).toBe(0);
});

test('the file widget holds its busy gate until its asynchronous draft callback completes', async () => {
    let applied: (() => void) | undefined;
    const complete = jest.fn(
        () =>
            new Promise<void>((resolve) => {
                applied = resolve;
            }),
    );
    render(<SmartFileUploader onUploadComplete={complete} />);
    expect(input().disabled).toBe(false);
    select();
    select();
    expect(transports).toHaveLength(1);
    act(() => xhr().progress(50));
    expect(host.querySelector('[role="progressbar"]')?.getAttribute('aria-valuenow')).toBe('50');
    await act(async () => xhr().complete(ack));
    expect(complete).toHaveBeenCalledTimes(1);
    expect(input().disabled).toBe(true);
    expect(host.querySelector('[role="progressbar"]')?.getAttribute('aria-valuenow')).toBe('100');
    select();
    expect(transports).toHaveLength(1);
    await act(async () => required(applied)());
    expect(input().disabled).toBe(false);
});

test.each(['unmount', 'filename', 'account'])(
    'the file widget refuses completion after %s changes',
    async (change) => {
        const complete = jest.fn<() => void>();
        render(<SmartFileUploader onUploadComplete={complete} />);
        select();
        if (change === 'unmount') unmount();
        else if (change === 'filename')
            render(
                <SmartFileUploader
                    onUploadComplete={complete}
                    currentFilename="Another current book.epub"
                />,
            );
        else session(18, 'upload-session-b');
        await act(async () => xhr().complete(ack));
        expect(complete).not.toHaveBeenCalled();
    },
);

test('a failed application callback reports a finite message while retaining the uploaded asset', async () => {
    render(
        <SmartFileUploader
            onUploadComplete={() => {
                throw new Error('untrusted private callback detail');
            }}
        />,
    );
    select();
    await act(async () => xhr().complete(ack));
    expect(host.querySelector('[role="alert"]')?.textContent).toBe(
        'The file was uploaded, but it could not be applied. Check this draft before trying again.',
    );
    expect(transports).toHaveLength(1);
});

test.each(['provider', 'file'] as const)(
    'a changed %s identity remounts the real file widget and refuses its pending acknowledgement',
    async (change) => {
        const initial: FileFormat = {
            format: 'pdf',
            source_type: 'google_drive',
            source_value: '',
        };
        const changed = jest.fn<(rows: FileFormat[]) => void>();
        render(<FileFormats formats={[initial]} onChange={changed} />);
        const originalInput = input();
        select();
        expect(transports).toHaveLength(1);
        const replacement = inheritDraftRow(
            initial,
            change === 'provider'
                ? { ...initial, source_type: 'media_library_id' as const }
                : { ...initial, id: 99, original_filename: 'Selected current file.pdf' },
        );
        render(<FileFormats formats={[replacement]} onChange={changed} />);
        expect(input()).not.toBe(originalInput);
        await act(async () => xhr().complete(ack));
        expect(changed).not.toHaveBeenCalled();
    },
);

const videoProps = (): ComponentProps<typeof DualVideoUploader> => ({
    title: 'Video title',
    subtitles: [],
    onSubtitlesChange: jest.fn(),
    onIdsChange: jest.fn(),
});
const startVideo = () => {
    select();
    click('Start Upload');
};
test('video channels start together and apply through the latest callback only after both complete', async () => {
    const props = videoProps();
    render(<DualVideoUploader {...props} />);
    startVideo();
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(call()).toMatchObject({ path: 'uploads/youtube-url', data: { expected_user_id: 17 } });
    expect(xhr().open).toHaveBeenCalledWith('POST', expect.stringContaining('uploads/file'), true);
    const latest = jest.fn();
    render(<DualVideoUploader {...props} title="Edited video title" onIdsChange={latest} />);
    await act(async () => xhr().complete(ack));
    expect(latest).not.toHaveBeenCalled();
    await act(async () => request().resolve({ upload_url: driveStart.upload_url }));
    await act(async () => xhr(1).complete({ id: 'AbCdEf_1-23' }));
    expect(latest).toHaveBeenCalledWith({
        youtube_id: 'AbCdEf_1-23',
        file_id: 41,
        file_name: file.name,
    });
    expect(props.onIdsChange).not.toHaveBeenCalled();
});

test('a failed video channel applies the successful leg and retries only the failed leg', async () => {
    const props = videoProps();
    render(<DualVideoUploader {...props} />);
    startVideo();
    await act(async () => request().reject(new Error('untrusted provider detail')));
    expect(button('Uploading...').disabled).toBe(true);
    expect(mockNotify).not.toHaveBeenCalled();
    await act(async () => xhr().complete(ack));
    expect(button('Start Upload').disabled).toBe(false);
    expect(props.onIdsChange).toHaveBeenCalledTimes(1);
    expect(props.onIdsChange).toHaveBeenLastCalledWith({ file_id: 41, file_name: file.name });
    expect(mockNotify).toHaveBeenCalledWith(
        'The upload could not be confirmed. Check your files before trying again.',
        'error',
    );
    expect(fetchMock).toHaveBeenCalledTimes(1);
    await click('Start Upload');
    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(call(1)).toMatchObject({ path: 'uploads/youtube-url' });
    await act(async () => request(1).resolve({ upload_url: driveStart.upload_url }));
    await act(async () => xhr(1).complete({ id: 'AbCdEf_1-23' }));
    expect(props.onIdsChange).toHaveBeenCalledTimes(2);
    expect(props.onIdsChange).toHaveBeenLastCalledWith({ youtube_id: 'AbCdEf_1-23' });
    expect(button('Upload New Video')).toBeDefined();
});

test('a successful YouTube leg survives a failed archive leg and the retry skips YouTube', async () => {
    const props = videoProps();
    render(<DualVideoUploader {...props} />);
    startVideo();
    await act(async () => request().resolve({ upload_url: driveStart.upload_url }));
    await act(async () => xhr(1).complete({ id: 'AbCdEf_1-23' }));
    await act(async () => xhr().onerror?.());
    expect(props.onIdsChange).toHaveBeenCalledTimes(1);
    expect(props.onIdsChange).toHaveBeenLastCalledWith({ youtube_id: 'AbCdEf_1-23' });
    expect(button('Start Upload').disabled).toBe(false);
    await click('Start Upload');
    expect(fetchMock).toHaveBeenCalledTimes(1);
    await act(async () => xhr(2).complete(ack));
    expect(props.onIdsChange).toHaveBeenCalledTimes(2);
    expect(props.onIdsChange).toHaveBeenLastCalledWith({ file_id: 41, file_name: file.name });
});

test.each(['replacement', 'cancel', 'account', 'unmount'])(
    '%s prevents a late primary video result from replacing current draft IDs',
    async (change) => {
        const props = videoProps();
        render(<DualVideoUploader {...props} />);
        startVideo();
        if (change === 'replacement') render(<DualVideoUploader {...props} currentFileId={99} />);
        if (change === 'cancel')
            act(() =>
                required(
                    host.querySelector<HTMLButtonElement>('[aria-label="Cancel video upload"]'),
                ).click(),
            );
        if (change === 'account') session(18, 'upload-session-b');
        if (change === 'unmount') unmount();
        await act(async () => request().reject(new Error('Late failure')));
        await act(async () => xhr().complete(ack));
        expect(props.onIdsChange).not.toHaveBeenCalled();
        expect(mockNotify).not.toHaveBeenCalled();
    },
);

test('an unavailable Drive configuration refuses before any request and local selection still works', async () => {
    mockSettings.gdrive_enabled = false;
    const view = mountHook(useSmartUpload);
    let result: Promise<unknown> = Promise.resolve();
    await act(async () => {
        result = caught(view.latest().upload(file, { storageProvider: 'google_drive' }));
    });
    expect(await result).toMatchObject({ kind: 'configuration' });
    expect(fetchMock).not.toHaveBeenCalled();
    act(() => {
        result = caught(view.latest().upload(file, { storageProvider: 'local' }));
    });
    await act(async () => xhr().complete(ack));
    expect(await result).toEqual(ack);
});
