import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import FileFormats, { type FileFormat } from '../FileFormats';
import type { FileReaderOfferContext } from '../useFileReaderOffer';

const mockSession = {
    is_logged_in: true,
    user_id: 8,
    rest_nonce: 'nonce-8',
    rest_url: 'https://library.test/wp-json/fl/v1/',
};
const mockNotify = jest.fn();
const mockSend = jest.fn<(call: unknown) => Promise<{ status: number; data: unknown }>>();

jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSession }));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify, confirm: jest.fn(), prompt: jest.fn() }),
}));
jest.mock('../../../utils/libraryRestTransport', () => ({
    libraryRestTransport: async (call: unknown) => {
        const { status, data } = await mockSend(call);
        return { ok: status < 400, status, data, headers: { get: () => null } };
    },
}));
jest.mock('react-router-dom', () => ({ Link: () => null }));
jest.mock('../SmartFileUploader', () => ({ __esModule: true, default: () => null }));
jest.mock('../LanguagePicker', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/CoverSelectionModal', () => ({ __esModule: true, default: () => null }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const linked: FileFormat = {
    id: 7,
    format: 'pdf',
    source_type: 'source_object',
    source_value: '00000000-0000-4000-8000-0000000000aa',
    original_filename: 'book.pdf',
    version_role: 'main',
    is_primary: 1,
    readiness_status: 'ready',
};
/** The version as the item answers it for editing. */
const stored = {
    id: 7,
    file_type: 'pdf',
    source_type: 'local_file',
    source_value: '',
    original_filename: 'book.pdf',
    is_encrypted: 0,
    language_code: 'en',
    variant_label: '',
    version_role: 'main',
    is_primary: 1,
    timeline_group: 'original',
    source_metadata: null,
    readiness_status: 'ready',
    playback_compatible: 0,
    provider_managed: 1,
};
const done = { state: 'copied', reason: null, content_revision: 7, version: stored };
const going = { state: 'copying', reason: null, content_revision: 7, version: null };

let root: Root;
let mount: HTMLDivElement;
const onCopied = jest.fn<NonNullable<FileReaderOfferContext['onCopied']>>();
const context = (changes: Partial<FileReaderOfferContext> = {}): FileReaderOfferContext => ({
    itemId: 955,
    revision: 7,
    savedVersionIds: [7],
    onCommitted: jest.fn(),
    onCopied,
    ...changes,
});
const render = (file: FileFormat, readerOffer?: FileReaderOfferContext) =>
    act(async () =>
        root.render(
            <FileFormats formats={[file]} onChange={() => undefined} readerOffer={readerOffer} />,
        ),
    );
const button = () =>
    [...mount.querySelectorAll('button')].find((each) =>
        each.textContent?.includes('Copy into the Library'),
    );
const press = () => act(async () => button()!.click());

beforeEach(() => {
    jest.useFakeTimers();
    jest.clearAllMocks();
    mockSend.mockReset();
    window.freeLibrarySettings = { ...mockSession } as typeof window.freeLibrarySettings;
    mount = document.body.appendChild(document.createElement('div'));
    root = createRoot(mount);
});
afterEach(async () => {
    await act(async () => root.unmount());
    mount.remove();
    jest.useRealTimers();
});

test('only a saved file that is read from a source can be copied', async () => {
    await render(linked, context());
    expect(button()).toBeDefined();
    for (const [file, offer] of [
        [{ ...linked, source_type: 'local_file' }, context()],
        [{ ...linked, file_gone: true }, context()],
        [{ ...linked, id: 8 }, context()],
        [linked, context({ revision: null })],
        [linked, undefined],
    ] as const) {
        await render(file, offer);
        expect(button()).toBeUndefined();
    }
});

test('a large file is asked for again until it is copied, and the editor takes it over', async () => {
    mockSend
        .mockResolvedValueOnce({ status: 200, data: going })
        .mockResolvedValueOnce({ status: 200, data: done });
    await render(linked, context());
    await press();
    expect(mockSend).toHaveBeenCalledTimes(1);
    expect(mockSend.mock.calls[0]?.[0]).toMatchObject({
        method: 'POST',
        path: 'source-links/copy',
        data: { version_id: 7 },
    });
    expect(mount.querySelector('[role="status"]')?.textContent).toContain('Leave this page open');
    expect(button()).toBeUndefined();
    expect(onCopied).not.toHaveBeenCalled();

    await act(async () => jest.advanceTimersByTime(1000));
    expect(mockSend).toHaveBeenCalledTimes(2);
    expect(onCopied).toHaveBeenCalledWith({
        file: expect.objectContaining({ id: 7, source_type: 'local_file' }),
        previousRevision: 7,
        revision: 7,
    });
    expect(mockNotify).toHaveBeenCalledWith('The file is in the Library now.', 'success');
});

test('while a file is copied no other is withdrawn from readers', async () => {
    const other: FileFormat = {
        ...linked,
        id: 8,
        source_type: 'local_file',
        source_value: '',
        is_primary: 0,
    };
    const withdraw = () =>
        [...mount.querySelectorAll('button')].find((each) =>
            each.textContent?.includes('Withdraw from readers'),
        );
    mockSend.mockResolvedValueOnce({ status: 200, data: going });
    await act(async () =>
        root.render(
            <FileFormats
                formats={[linked, other]}
                onChange={() => undefined}
                readerOffer={context({ savedVersionIds: [7, 8] })}
            />,
        ),
    );
    expect(withdraw()?.disabled).toBe(false);
    await press();
    expect(withdraw()?.disabled).toBe(true);
    mockSend.mockResolvedValueOnce({ status: 200, data: done });
    await act(async () => jest.advanceTimersByTime(1000));
    expect(withdraw()?.disabled).toBe(false);
});

test('a file that cannot be copied says why and can be tried again', async () => {
    mockSend.mockResolvedValueOnce({
        status: 200,
        data: { ...going, state: 'failed', reason: 'The disk is full.' },
    });
    await render(linked, context());
    await press();
    expect(mockNotify).toHaveBeenLastCalledWith('The disk is full.', 'error');
    expect(button()?.disabled).toBe(false);

    mockSend.mockResolvedValueOnce({ status: 403, data: { code: 'no', message: 'Not yours.' } });
    await press();
    expect(mockNotify).toHaveBeenLastCalledWith('Not yours.', 'error');

    // The answer names another version: nothing is taken over.
    mockSend.mockResolvedValueOnce({
        status: 200,
        data: { ...done, version: { ...stored, id: 9 } },
    });
    await press();
    expect(mockNotify).toHaveBeenLastCalledWith(
        'The file could not be copied. Try again.',
        'error',
    );
    expect(onCopied).not.toHaveBeenCalled();
});

test('nobody is told anything after the page was left', async () => {
    mockSend.mockResolvedValue({ status: 200, data: going });
    await render(linked, context());
    await press();
    await act(async () => root.unmount());
    root = createRoot(mount);
    await act(async () => jest.advanceTimersByTime(5000));
    expect(mockSend).toHaveBeenCalledTimes(1);
    expect(mockNotify).not.toHaveBeenCalled();
});
