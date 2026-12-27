import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import SharedPage from '../SharedPage';
import { itemFixture } from '../../my-library/itemTestFixture';

const mockSettings = {
    shared: true,
    rest_url: 'https://library.example/wp-json/',
    rest_nonce: '',
    is_logged_in: false,
    user_id: 0,
    library_page_url: 'https://library.example/books/',
};
const mockRead = jest.fn<(options: any) => Promise<unknown>>();
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
jest.mock('../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<object>('../../../utils/libraryReadRequest'),
    libraryReadRequest: (options: unknown) => mockRead(options),
}));
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../appearance/AppearanceSurface', () => ({
    __esModule: true,
    default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));
jest.mock('../../reader/ReaderView', () => ({ __esModule: true, default: () => null }));
jest.mock('../../listen/ListenView', () => ({ __esModule: true, default: () => null }));
(globalThis as any).IS_REACT_ACT_ENVIRONMENT = true;

const fetchMock = apiFetch as unknown as jest.Mock<(options: any) => Promise<unknown>>;
let root: Root;
const open = async (hash: string) => {
    window.history.replaceState(null, '', `/books/shared/${hash}`);
    await act(async () =>
        root.render(
            <BrowserRouter basename="/books/shared">
                <SharedPage />
            </BrowserRouter>,
        ),
    );
};
const flush = () =>
    act(async () => {
        for (let turn = 0; turn < 8; turn++) await Promise.resolve();
    });
const text = () => document.body.textContent;
const answer = (changes: Record<string, unknown>) => ({
    ends_at: null,
    last_day: null,
    description: '',
    item: null,
    items: null,
    total: 0,
    ...changes,
});

beforeEach(() => {
    window.freeLibrarySettings = mockSettings as any;
    document.body.innerHTML = '<div id="test-root"></div>';
    root = createRoot(document.getElementById('test-root')!);
    fetchMock.mockReset();
    mockRead.mockReset();
    mockRead.mockResolvedValue(itemFixture({ title: 'One work', slug: 'one-work' }));
});
afterEach(() => act(() => root.unmount()));

// First in the file: a token that has been read once stays for the life of the page.
test('an address without its last part says so and asks nothing', async () => {
    await open('');
    expect(text()).toContain('This link is not complete');
    expect(fetchMock).not.toHaveBeenCalled();
});

test('a link to one work shows it, read with the token', async () => {
    fetchMock.mockResolvedValue(
        answer({ type: 'item', title: 'One work', item: { slug: 'one-work' } }),
    );
    await open('#fl_single');
    await flush();
    expect(fetchMock).toHaveBeenCalledWith({
        path: 'shared',
        headers: { 'X-Free-Library-Share-Token': 'fl_single' },
    });
    expect(mockRead).toHaveBeenCalledWith(
        expect.objectContaining({
            path: 'items/slug/one-work',
            headers: expect.objectContaining({ 'X-Free-Library-Share-Token': 'fl_single' }),
        }),
    );
    expect(document.querySelector('h1')?.textContent).toBe('One work');
    expect(window.location.hash).toBe('#fl_single');
});

test('a work with nothing but a recording can be listened to, and downloaded', async () => {
    mockRead.mockResolvedValue({
        ...itemFixture({ title: 'A talk', slug: 'a-talk' }),
        assets: [
            {
                id: 51,
                version_role: 'main',
                source_type: 'local_file',
                file_type: 'mp3',
                original_filename: 'talk.mp3',
                language_code: null,
                url: '/delivery/51',
            },
        ],
        capabilities: { read_content: true, download_content: true },
    });
    fetchMock.mockResolvedValue(
        answer({ type: 'item', title: 'A talk', item: { slug: 'a-talk' } }),
    );
    await open('#fl_talk');
    await flush();
    const links = [...document.querySelectorAll('a')].map((each) => each.getAttribute('href'));
    expect(links).toContain('/books/shared/listen/51#share_token=fl_talk');
    expect(links).toContain('/delivery/51');
});

test('a row of a collection leads to the work, and the address keeps the token', async () => {
    fetchMock.mockResolvedValue(
        answer({
            type: 'collection',
            title: 'A shelf',
            items: [{ id: 1, title: 'One work', slug: 'one-work' }],
            total: 1,
        }),
    );
    await open('#fl_shelf');
    await flush();
    expect(text()).toContain('A shelf');
    await act(async () => document.querySelector<HTMLAnchorElement>('li a')!.click());
    await flush();
    expect(window.location.pathname).toBe('/books/shared/item/one-work');
    expect(window.location.hash).toBe('#share_token=fl_shelf');
    expect(document.querySelector('h1')?.textContent).toBe('One work');
});

test('a work with too many parts for one answer brings them page by page', async () => {
    fetchMock.mockResolvedValue(
        answer({ type: 'item', title: 'A series', item: { slug: 'a-series' } }),
    );
    mockRead.mockImplementation(async ({ path }) => {
        if (path.includes('/outline'))
            return {
                schema: 'free-library.item-outline.v1',
                parent_id: 1,
                items: [
                    {
                        id: 5,
                        title: 'The first part',
                        slug: 'part-5',
                        type_name: 'Unit',
                        type_slug: 'unit',
                        kind: 'structure',
                        hierarchy_included: false,
                    },
                ],
                next_cursor: null,
            };
        if (path.includes('hierarchy=omit'))
            return {
                ...itemFixture({ title: 'A series', slug: 'a-series' }),
                hierarchy_included: false,
            };
        throw Object.assign(new Error('large'), {
            code: 'catalogue_hierarchy_limit',
            data: { status: 413 },
        });
    });
    await open('#fl_series');
    await flush();
    expect(document.querySelector('h1')?.textContent).toBe('A series');
    expect(text()).toContain('Contents');
    const part = [...document.querySelectorAll('a')].find((each) =>
        each.textContent?.includes('The first part'),
    );
    expect(part?.getAttribute('href')).toBe('/books/shared/item/part-5#share_token=fl_series');
});

test('more of a long collection is asked for once at a time', async () => {
    const page = (number: number) =>
        answer({
            type: 'collection',
            title: 'A shelf',
            items: [{ id: number, title: `Work ${number}`, slug: `work-${number}` }],
            total: 600,
        });
    let second: (value: unknown) => void = () => undefined;
    fetchMock
        .mockResolvedValueOnce(page(1))
        .mockReturnValueOnce(new Promise((resolve) => (second = resolve)))
        .mockResolvedValueOnce(page(3));
    await open('#fl_long');
    await flush();
    const more = () =>
        [...document.querySelectorAll('button')].find((each) => each.textContent === 'Show more');
    await act(async () => more()!.click());
    await act(async () => more()!.click());
    expect(fetchMock).toHaveBeenCalledTimes(2);
    await act(async () => second(page(2)));
    await act(async () => more()!.click());
    await flush();
    expect(fetchMock.mock.calls.at(-1)?.[0].path).toBe('shared?page=3');
    expect(more()).toBeUndefined();
});

test('a closed link says so, without another try', async () => {
    fetchMock.mockRejectedValue({ code: 'share_link_closed' });
    await open('#fl_closed');
    await flush();
    expect(text()).toContain('This link does not open anything any more');
    expect(document.querySelector('button')).toBeNull();
});

test('a failure of another kind can be tried again', async () => {
    fetchMock
        .mockRejectedValueOnce(new Error('down'))
        .mockResolvedValue(answer({ type: 'list', title: 'Ada' }));
    await open('#fl_later');
    await flush();
    expect(text()).toContain('could not be opened just now');
    await act(async () => document.querySelector('button')!.click());
    await flush();
    expect(text()).toContain('Bookmarks of Ada');
});
