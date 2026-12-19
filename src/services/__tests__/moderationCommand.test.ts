import { beforeEach, afterEach, expect, it, jest } from '@jest/globals';
import { moderateSubmission } from '../moderationCommand';
import { libraryRestTransport } from '../../utils/libraryRestTransport';
import type { FreeLibrarySettings } from '../../types';

jest.mock('../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
const transport = jest.mocked(libraryRestTransport);
const originalSettings = window.freeLibrarySettings;
const session = { isLoggedIn: true, userId: 7, nonce: 'synthetic-moderation-nonce' };
const restUrl = `${window.location.origin}/wp-json/free-library/v1/`;
const request = () => ({
    id: 17,
    action: 'approve' as const,
    session,
    restUrl,
    signal: new AbortController().signal,
});
const reply = (status = 200, data: unknown = { message: 'Localized native acknowledgement' }) => ({
    ok: status === 200,
    status,
    data,
    headers: { get: () => null },
});
beforeEach(() => {
    const settings: FreeLibrarySettings = {
        rest_url: restUrl,
        rest_nonce: session.nonce,
        is_logged_in: true,
        user_id: 7,
        pdfjs_wasm_url: '',
        library_page_url: '/library/',
        login_url: '',
        access_visibility: 'public',
        gdrive_only_uploads: '',
        gdrive_enabled: false,
        youtube_enabled: false,
        video_stream_provider: 'original_file',
        video_archive_provider: 'local',
    };
    window.freeLibrarySettings = settings;
    transport.mockResolvedValue(reply());
});
afterEach(() => {
    window.freeLibrarySettings = originalSettings;
    jest.clearAllMocks();
});

it.each(['approve', 'reject'] as const)(
    'sends only one exact captured %s request and admits the existing message-only receipt',
    async (action) => {
        const captured = { ...request(), action };
        expect(await moderateSubmission(captured)).toBe('confirmed');
        expect(transport).toHaveBeenCalledTimes(1);
        expect(transport).toHaveBeenCalledWith({
            restUrl,
            path: `moderation/submissions/17/${action}`,
            method: 'POST',
            headers: { 'X-WP-Nonce': session.nonce },
            signal: captured.signal,
        });
    },
);
it.each(['nonce', 'principal', 'endpoint', 'anonymous', 'aborted', 'invalid-id'])(
    'does not send after captured context refusal: %s',
    async (kind) => {
        const captured = request();
        if (kind === 'aborted') {
            const controller = new AbortController();
            controller.abort();
            captured.signal = controller.signal;
        } else if (kind === 'invalid-id') captured.id = 0;
        else if (window.freeLibrarySettings)
            window.freeLibrarySettings = {
                ...window.freeLibrarySettings,
                ...(kind === 'nonce'
                    ? { rest_nonce: 'synthetic-other' }
                    : kind === 'principal'
                      ? { user_id: 8 }
                      : kind === 'endpoint'
                        ? { rest_url: restUrl + 'other/' }
                        : { is_logged_in: false, user_id: 0 }),
            };
        expect(await moderateSubmission(captured)).toBe('session');
        expect(transport).not.toHaveBeenCalled();
    },
);
it.each([
    [403, 'rest_cookie_invalid_nonce', 'session'],
    [403, 'rest_forbidden', 'session'],
    [400, 'invalid_item', 'rejected'],
    [409, 'moderation_transition_conflict', 'rejected'],
    [409, 'library_item_managed_by_lms', 'rejected'],
    [409, 'library_item_lms_marker_reconciliation_required', 'rejected'],
    [500, 'db_error', 'unconfirmed'],
    [403, 'unknown_provider_failure', 'unconfirmed'],
] as const)('classifies only the matching native error %d/%s', async (status, code, outcome) => {
    transport.mockResolvedValue(reply(status, { code, data: { status } }));
    expect(await moderateSubmission(request())).toBe(outcome);
    expect(transport).toHaveBeenCalledTimes(1);
});
it.each([
    null,
    {},
    { success: true },
    { message: {} },
    { message: '' },
    { message: 'Synthetic error', code: 'db_error', data: { status: 500 } },
    { message: 'Unexpected contract', extra: 'unknown' },
])('does not infer commitment from a malformed 200 body: %p', async (data) => {
    transport.mockResolvedValue(reply(200, data));
    expect(await moderateSubmission(request())).toBe('unconfirmed');
    expect(transport).toHaveBeenCalledTimes(1);
});
it('retains uncertainty after transport failure and never refreshes or replays the POST', async () => {
    transport.mockRejectedValue(new Error('Connection lost after possible commit'));
    expect(await moderateSubmission(request())).toBe('unconfirmed');
    expect(transport).toHaveBeenCalledTimes(1);
});
