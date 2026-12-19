import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import {
    CommentSessionChanged,
    requestCommentWrite,
    type CommentRequestContext,
} from '../commentRequest';
import type { FreeLibrarySettings } from '../../types';

const originalFetch = Object.getOwnPropertyDescriptor(globalThis, 'fetch');
const originalSettings = window.freeLibrarySettings;
const fetchMock = jest.fn<
    (...args: Parameters<typeof fetch>) => Promise<{
        ok: boolean;
        status: number;
        json: () => Promise<unknown>;
        headers: { get: () => null };
    }>
>();
const context = (): CommentRequestContext => ({
    session: { isLoggedIn: true, userId: 7, nonce: 'captured-comment-owner' },
    restUrl: `${window.location.origin}/wp-json/free-library/v1/`,
    shareToken: 'synthetic-link',
});
const settings = (owner: CommentRequestContext): FreeLibrarySettings => ({
    rest_url: owner.restUrl,
    rest_nonce: owner.session.nonce,
    is_logged_in: owner.session.isLoggedIn,
    user_id: owner.session.userId,
    pdfjs_wasm_url: '',
    library_page_url: `${window.location.origin}/`,
    login_url: '',
    access_visibility: 'public',
    gdrive_only_uploads: '',
    gdrive_enabled: false,
    youtube_enabled: false,
    video_stream_provider: 'original_file',
    video_archive_provider: 'local',
});
const response = (status: number, data: unknown) => ({
    ok: status >= 200 && status < 300,
    status,
    json: async () => data,
    headers: { get: () => null },
});
beforeEach(() => {
    fetchMock.mockReset();
    Object.defineProperty(globalThis, 'fetch', { configurable: true, value: fetchMock });
    window.freeLibrarySettings = settings(context());
});
afterEach(() => {
    if (originalFetch) Object.defineProperty(globalThis, 'fetch', originalFetch);
    else Reflect.deleteProperty(globalThis, 'fetch');
    window.freeLibrarySettings = originalSettings;
});

it('preserves the submitted nonce/share headers for an existing create despite the SDK replacement behavior', async () => {
    const next = jest.fn(async (options: Parameters<typeof apiFetch>[0]) => options);
    await apiFetch.createNonceMiddleware('different-global-nonce')(
        { method: 'POST', path: 'comments', headers: { 'X-WP-Nonce': context().session.nonce } },
        next,
    );
    expect(next.mock.calls[0]?.[0].headers).toEqual({ 'X-WP-Nonce': 'different-global-nonce' });
    fetchMock.mockResolvedValue(response(201, { id: 11 }));
    await expect(
        requestCommentWrite(context(), {
            kind: 'create',
            itemId: 23,
            parentId: 0,
            type: 'comment',
            rating: 0,
            content: 'Retained text',
        }),
    ).resolves.toEqual({ id: 11 });
    expect(fetchMock).toHaveBeenCalledWith(
        `${window.location.origin}/wp-json/free-library/v1/comments`,
        {
            method: 'POST',
            credentials: 'same-origin',
            redirect: 'error',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-WP-Nonce': 'captured-comment-owner',
                'X-Free-Library-Share-Token': 'synthetic-link',
            },
            body: JSON.stringify({
                item_id: 23,
                parent_id: 0,
                content: 'Retained text',
                type: 'comment',
                rating: 0,
            }),
        },
    );
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

it('keeps PUT content-only and DELETE body-free, including plain-permalink roots', async () => {
    const owner = {
        ...context(),
        restUrl: `${window.location.origin}/cms/?rest_route=/free-library/v1/`,
    };
    window.freeLibrarySettings = settings(owner);
    fetchMock.mockResolvedValue(response(200, { id: 11 }));
    await requestCommentWrite(owner, { kind: 'update', id: 11, content: 'Updated' });
    await requestCommentWrite(owner, { kind: 'delete', id: 11 });
    expect(new URL(String(fetchMock.mock.calls[0]?.[0])).searchParams.get('rest_route')).toBe(
        '/free-library/v1/comments/11',
    );
    expect(fetchMock.mock.calls[0]?.[1]).toMatchObject({
        method: 'PUT',
        body: JSON.stringify({ content: 'Updated' }),
    });
    expect(fetchMock.mock.calls[1]?.[1]).toMatchObject({ method: 'DELETE' });
    expect(fetchMock.mock.calls[1]?.[1]).not.toHaveProperty('body');
});

it.each(['principal', 'nonce', 'endpoint'] as const)(
    'refuses a replaced %s before sending',
    async (change) => {
        const owner = context();
        const current = settings(owner);
        if (change === 'principal') current.user_id = 8;
        if (change === 'nonce') current.rest_nonce = 'different';
        if (change === 'endpoint') current.rest_url = `${window.location.origin}/different/`;
        window.freeLibrarySettings = current;
        await expect(requestCommentWrite(owner, { kind: 'delete', id: 11 })).rejects.toBeInstanceOf(
            CommentSessionChanged,
        );
        expect(fetchMock).not.toHaveBeenCalled();
    },
);

it('does not refresh or replay a refused command, and never exposes the server diagnostic', async () => {
    fetchMock.mockResolvedValue(
        response(403, {
            code: 'rest_cookie_invalid_nonce',
            message: 'Synthetic private diagnostic',
            data: { status: 403 },
        }),
    );
    await expect(requestCommentWrite(context(), { kind: 'delete', id: 11 })).rejects.toMatchObject({
        code: 'rest_cookie_invalid_nonce',
        data: { status: 403 },
        message: 'The comment request could not be completed.',
    });
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

it.each([
    { code: 'not_found', status: 404, details: { comment_saved: true, comment_id: 11 } },
    {
        code: 'comment_activity_cleanup_failed',
        status: 500,
        details: { comments_deleted: true, comment_id: 11, activity_comment_ids: [12] },
    },
    {
        code: 'comment_response_unavailable',
        status: 500,
        details: { comments_deleted: true, comment_id: 11 },
    },
])('preserves finite $code outcome data', async ({ code, status, details }) => {
    fetchMock.mockResolvedValue(response(status, { code, data: { status, ...details } }));
    const operation =
        code === 'not_found'
            ? { kind: 'update' as const, id: 11, content: 'Update' }
            : { kind: 'delete' as const, id: 11 };
    await expect(requestCommentWrite(context(), operation)).rejects.toMatchObject({
        code,
        data: { status, ...details },
        unverifiedOutcome: false,
    });
});

it.each([
    { transaction_outcome: 'unverified' },
    { transaction_outcome: null },
    { transaction_outcome: undefined },
    { comment_id: '11' },
    { comments_deleted: false },
    { comment_saved: true },
    { unknown_effect: true },
])('retains uncertain or malformed outcome presence %#', async (details) => {
    fetchMock.mockResolvedValue(
        response(500, { code: 'db_error', data: { status: 500, ...details } }),
    );
    await expect(requestCommentWrite(context(), { kind: 'delete', id: 11 })).rejects.toMatchObject({
        unverifiedOutcome: true,
    });
});

it('does not turn mismatched HTTP status data into a finite refusal', async () => {
    fetchMock.mockResolvedValue(response(500, { code: 'rest_not_found', data: { status: 404 } }));
    await expect(
        requestCommentWrite(context(), { kind: 'delete', id: 11 }),
    ).rejects.not.toHaveProperty('code');
});

it('requires the original operation status even if its caller mutates the input later', async () => {
    let complete!: (value: ReturnType<typeof response>) => void;
    fetchMock.mockImplementation(
        () =>
            new Promise((resolve) => {
                complete = resolve;
            }),
    );
    const operation: Parameters<typeof requestCommentWrite>[1] = {
        kind: 'create',
        itemId: 23,
        parentId: 0,
        content: 'Text',
        type: 'comment',
        rating: 0,
    };
    const result = requestCommentWrite(context(), operation);
    Object.assign(operation, { kind: 'delete' });
    complete(response(200, { id: 11 }));
    await expect(result).rejects.toThrow('The comment request could not be completed.');
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

it('rejects a noncanonical command identity before any request', async () => {
    await expect(requestCommentWrite(context(), { kind: 'delete', id: 0 })).rejects.toThrow();
    expect(fetchMock).not.toHaveBeenCalled();
});
