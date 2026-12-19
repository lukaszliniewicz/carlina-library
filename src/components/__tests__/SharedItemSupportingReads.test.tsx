import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { beforeEach, afterEach, expect, jest, test } from '@jest/globals';
import CommentsSection from '../comments/CommentsSection';
import TranslationsAndEditionsPanel from '../translation/TranslationsAndEditionsPanel';
import { ReaderMoreMenu } from '../reader/ReaderMoreMenu';
import { libraryReadRequest } from '../../utils/libraryReadRequest';
import { editionDescriptor } from '../../translation/relatedEditionTestFixture';
import { commentSettingsFixture } from '../comments/commentTestFixture';

const mockSettings = commentSettingsFixture({
    user_id: 0,
    is_logged_in: false,
    rest_nonce: '',
    rest_url: '/synthetic-rest/',
});
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../utils/libraryReadRequest')>(
        '../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
jest.mock('react-router-dom', () => ({ Link: () => null }));
jest.mock('../comments/CommentForm', () => ({ __esModule: true, default: () => null }));
jest.mock('../comments/CommentItem', () => ({ __esModule: true, default: () => null }));
jest.mock('../Icon', () => ({ __esModule: true, default: () => null }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const readMock = jest.mocked(libraryReadRequest);
let root: Root;
let host: HTMLDivElement;
let sequence = 0;

beforeEach(() => {
    readMock.mockReset().mockResolvedValue([]);
    window.freeLibrarySettings = mockSettings;
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
    window.history.replaceState({}, '', `/shared-support-test-${++sequence}`);
});

afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test('shared item discussion and edition panels carry the same header credential', async () => {
    const token = 'synthetic-supporting-read-token';
    window.history.replaceState({}, '', `${window.location.pathname}#share_token=${token}`);
    readMock.mockImplementation(async (options) =>
        options.path.endsWith('/document-resource')
            ? editionDescriptor(311, { related_items: [] })
            : [],
    );
    await act(async () => {
        root.render(
            <>
                <CommentsSection itemId={311} />
                <TranslationsAndEditionsPanel itemId={311} />
                <ReaderMoreMenu
                    open={false}
                    sheet={false}
                    onClose={() => undefined}
                    triggerRef={{ current: null }}
                    itemId={311}
                    itemSlug=""
                    itemTitle=""
                    session={{ isLoggedIn: false, userId: 0, nonce: '' }}
                    loginUrl="/login"
                    onCopyCitation={() => undefined}
                    onOpenFile={() => undefined}
                    openingFile={false}
                />
            </>,
        );
    });
    expect(readMock).toHaveBeenCalledTimes(3);
    expect(readMock).toHaveBeenCalledWith({
        restUrl: mockSettings.rest_url,
        path: 'comments?item_id=311',
        headers: { 'X-Free-Library-Share-Token': token },
        signal: expect.any(AbortSignal),
    });
    const calls = readMock.mock.calls
        .map(([options]) => options)
        .filter((options) => options.path.endsWith('/document-resource'));
    expect(calls.filter((options) => options.path === 'items/311/document-resource')).toHaveLength(
        2,
    );
    for (const options of calls) {
        expect(options.headers).toEqual({ 'X-Free-Library-Share-Token': token });
        expect(options.path).not.toContain(token);
        expect(options.signal).toBeInstanceOf(AbortSignal);
    }
    expect(window.location.hash).toBe('');
});
