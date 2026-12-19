import { beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import { sendReaderAnnotationDeletion } from '../readerAnnotationDeletion';

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
const fetchMock = jest.mocked(apiFetch);
const session = { userId: 7, nonce: 'nonce-1', shareToken: 'share-1' };

beforeEach(() => {
    fetchMock.mockReset().mockResolvedValue(undefined);
});

test('sends one keepalive DELETE carrying the nonce, share token and expected user', () => {
    sendReaderAnnotationDeletion(42, session);
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(fetchMock).toHaveBeenCalledWith({
        path: 'reader/annotations/42',
        method: 'DELETE',
        headers: { 'X-Free-Library-Share-Token': 'share-1', 'X-WP-Nonce': 'nonce-1' },
        data: { expected_user_id: 7 },
        keepalive: true,
    });
});

test('without a share token only the nonce is sent', () => {
    sendReaderAnnotationDeletion(42, { ...session, shareToken: '' });
    expect(fetchMock.mock.calls[0]?.[0].headers).toEqual({ 'X-WP-Nonce': 'nonce-1' });
});

test.each([0, -3, 1.5, Number.NaN, Number.MAX_SAFE_INTEGER + 2])(
    'sends nothing for the unusable id %s',
    (id) => {
        sendReaderAnnotationDeletion(id, session);
        expect(fetchMock).not.toHaveBeenCalled();
    },
);

test.each([0, -1])('sends nothing for the user id %s', (userId) => {
    sendReaderAnnotationDeletion(42, { ...session, userId });
    expect(fetchMock).not.toHaveBeenCalled();
});

test('a rejected request does not throw or leave an unhandled rejection', async () => {
    fetchMock.mockRejectedValue(new Error('offline'));
    expect(() => sendReaderAnnotationDeletion(42, session)).not.toThrow();
    await new Promise((resolve) => setTimeout(resolve, 0));
    expect(fetchMock).toHaveBeenCalledTimes(1);
});
