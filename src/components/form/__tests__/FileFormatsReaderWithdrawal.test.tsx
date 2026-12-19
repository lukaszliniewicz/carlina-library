import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import FileFormats, { type FileFormat } from '../FileFormats';
import type { FileReaderOfferContext } from '../useFileReaderOffer';

const mockSession = { is_logged_in: true, user_id: 8, rest_nonce: 'nonce-8' };
const mockNotify = jest.fn();
const mockConfirm = jest.fn<() => Promise<boolean>>();

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => ({
        ...mockSession,
        features: { variant_player: false },
        gdrive_enabled: false,
    }),
}));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify, confirm: mockConfirm, prompt: jest.fn() }),
}));
jest.mock('react-router-dom', () => ({
    Link: ({ to, children }: any) => <a href={to}>{children}</a>,
}));
jest.mock('../SmartFileUploader', () => ({ __esModule: true, default: () => null }));
jest.mock('../LanguagePicker', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/CoverSelectionModal', () => ({ __esModule: true, default: () => null }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const fetchMock = apiFetch as unknown as jest.Mock<(options: unknown) => Promise<unknown>>;
let root: Root | null = null;
let mount: HTMLDivElement | null = null;

const marker =
    '{"reader_withdrawal_v1":{"schema_version":1,"withdrawn_at":"2026-11-25 12:00:00","withdrawn_by":8}}';
const primary: FileFormat = {
    id: 1313,
    format: 'epub',
    source_type: 'file',
    source_value: '',
    version_role: 'main',
    is_primary: 1,
    readiness_status: 'ready',
    source_metadata: '',
};
const earlier: FileFormat = {
    id: 1309,
    format: 'epub',
    source_type: 'file',
    source_value: '',
    version_role: 'main',
    is_primary: 0,
    readiness_status: 'ready',
    source_metadata: '{"epub_replacement":{"replaces":1302}}',
};
const subtitle: FileFormat = {
    id: 1320,
    format: 'vtt',
    source_type: 'file',
    source_value: '',
    version_role: 'subtitle',
    is_primary: 0,
    readiness_status: 'ready',
    source_metadata: '',
};
const unsaved: FileFormat = {
    id: 4444,
    format: 'pdf',
    source_type: 'file',
    source_value: '',
    version_role: 'main',
    is_primary: 0,
    readiness_status: 'ready',
    source_metadata: '',
};
const withdrawn: FileFormat = { ...earlier, source_metadata: marker };

const context = (overrides: Partial<FileReaderOfferContext> = {}): FileReaderOfferContext => ({
    itemId: 955,
    revision: 7,
    savedVersionIds: [1313, 1309, 1320],
    onCommitted: jest.fn(),
    ...overrides,
});

beforeEach(() => {
    jest.clearAllMocks();
    window.freeLibrarySettings = { ...mockSession } as typeof window.freeLibrarySettings;
    mount = document.createElement('div');
    document.body.appendChild(mount);
});

afterEach(() => {
    if (root) act(() => root!.unmount());
    root = null;
    mount?.remove();
    mount = null;
});

const render = async (formats: FileFormat[], readerOffer?: FileReaderOfferContext) => {
    root = createRoot(mount!);
    await act(async () => {
        root!.render(
            <FileFormats
                formats={formats}
                onChange={() => undefined}
                allowTranslatedDocumentRole={false}
                readerOffer={readerOffer}
            />,
        );
    });
};

const buttons = (label: string) =>
    Array.from(mount!.querySelectorAll('button')).filter(
        (button) => button.textContent?.trim() === label,
    );

const click = async (button: HTMLButtonElement | undefined) => {
    expect(button).toBeDefined();
    await act(async () => {
        button!.click();
    });
};

describe('FileFormats reader withdrawal', () => {
    test('offers withdrawal only on saved, ready, non-primary, non-subtitle files', async () => {
        await render([primary, earlier, subtitle, unsaved], context());
        expect(buttons('Withdraw from readers')).toHaveLength(1);
        const cards = Array.from(mount!.querySelectorAll('h4')).map(
            (heading) => heading.parentElement!,
        );
        expect(cards[1]!.textContent).toContain('Withdraw from readers');
        expect(cards[0]!.textContent).not.toContain('Withdraw from readers');
    });

    test('offers nothing while adding an item or after a revision conflict', async () => {
        await render([primary, earlier], undefined);
        expect(buttons('Withdraw from readers')).toHaveLength(0);
        act(() => root!.unmount());
        await render([primary, withdrawn], context({ revision: null }));
        expect(buttons('Withdraw from readers')).toHaveLength(0);
        expect(buttons('Offer to readers again')).toHaveLength(0);
        expect(mount!.textContent).toContain('Withdrawn from readers');
    });

    test('withdraws after confirmation and hands the new revision to the editor', async () => {
        const readerOffer = context();
        mockConfirm.mockResolvedValue(true);
        fetchMock.mockResolvedValue({
            command: 'files/withdraw',
            item_id: 955,
            version_id: 1309,
            changed: true,
            withdrawn: true,
            withdrawn_at: '2026-11-25 12:00:00',
            content_revision: 8,
            expected_revision: 8,
        });
        await render([primary, earlier], readerOffer);
        await click(buttons('Withdraw from readers')[0]);

        expect(mockConfirm).toHaveBeenCalledTimes(1);
        const request = fetchMock.mock.calls[0]![0] as {
            path: string;
            method: string;
            headers: Record<string, string>;
            data: Record<string, unknown>;
        };
        expect(request.path).toBe('items/955/files/withdraw');
        expect(request.method).toBe('POST');
        expect(request.headers).toEqual({ 'X-WP-Nonce': 'nonce-8' });
        expect(request.data).toEqual({
            version_id: 1309,
            expected_revision: 7,
            idempotency_key: expect.stringMatching(/^[\x20-\x7E]{16,128}$/),
        });
        expect(readerOffer.onCommitted).toHaveBeenCalledWith({
            versionId: 1309,
            withdrawnAt: '2026-11-25 12:00:00',
            previousRevision: 7,
            expectedRevision: 8,
        });
        expect(mockNotify).toHaveBeenCalledWith('The file is withdrawn from readers.', 'success');
    });

    test('sends nothing when the editor cancels', async () => {
        mockConfirm.mockResolvedValue(false);
        await render([primary, earlier], context());
        await click(buttons('Withdraw from readers')[0]);
        expect(fetchMock).not.toHaveBeenCalled();
    });

    test('shows a withdrawn file and offers it to readers again without a confirmation', async () => {
        const readerOffer = context();
        fetchMock.mockResolvedValue({
            command: 'files/reinstate',
            item_id: 955,
            version_id: 1309,
            changed: true,
            withdrawn: false,
            content_revision: 8,
            expected_revision: 8,
        });
        await render([primary, withdrawn], readerOffer);
        expect(mount!.textContent).toContain('Withdrawn from readers');
        expect(mount!.textContent).toContain('Courses that already use it still open it.');
        expect(buttons('Withdraw from readers')).toHaveLength(0);
        await click(buttons('Offer to readers again')[0]);

        expect(mockConfirm).not.toHaveBeenCalled();
        expect((fetchMock.mock.calls[0]![0] as { path: string }).path).toBe(
            'items/955/files/reinstate',
        );
        expect(readerOffer.onCommitted).toHaveBeenCalledWith({
            versionId: 1309,
            withdrawnAt: null,
            previousRevision: 7,
            expectedRevision: 8,
        });
    });

    test('reports refusals and never adopts an unconfirmed receipt', async () => {
        const readerOffer = context();
        mockConfirm.mockResolvedValue(true);
        fetchMock.mockRejectedValueOnce({
            code: 'item_revision_conflict',
            message: 'The item was changed by another editor.',
        });
        await render([primary, earlier], readerOffer);
        await click(buttons('Withdraw from readers')[0]);
        expect(mockNotify).toHaveBeenLastCalledWith(
            'This item changed since the editor loaded. Reload the editor, then try again.',
            'error',
        );

        fetchMock.mockRejectedValueOnce({
            code: 'item_file_withdraw_primary',
            message:
                'The primary file cannot be withdrawn from readers. Make another file primary first.',
        });
        await click(buttons('Withdraw from readers')[0]);
        expect(mockNotify).toHaveBeenLastCalledWith(
            'The primary file cannot be withdrawn from readers. Make another file primary first.',
            'error',
        );

        fetchMock.mockResolvedValueOnce({
            command: 'files/withdraw',
            item_id: 955,
            version_id: 1310,
            withdrawn: true,
            withdrawn_at: 'x',
            expected_revision: 8,
        });
        await click(buttons('Withdraw from readers')[0]);
        expect(mockNotify).toHaveBeenLastCalledWith(
            'The change could not be confirmed. Reload the editor to see the current files.',
            'error',
        );
        expect(readerOffer.onCommitted).not.toHaveBeenCalled();
    });
});
