import { act, StrictMode, useLayoutEffect, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { beforeEach, afterEach, expect, jest, test } from '@jest/globals';
import ItemTableOfContents from '../ItemTableOfContents';
import { libraryReadRequest } from '../../../utils/libraryReadRequest';
import type { TocVersionLike } from '../types';

let mockSettings: { is_logged_in: boolean; user_id: number; rest_nonce: string; rest_url: string };
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../../utils/libraryReadRequest')>(
        '../../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('react-router-dom', () => ({
    Link: ({ to, children }: { to: string; children: ReactNode }) => <a href={to}>{children}</a>,
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const readMock = jest.mocked(libraryReadRequest);
const versions = (count = 1, start = 7): TocVersionLike[] =>
    Array.from({ length: count }, (_, index) => ({
        id: start + index,
        format: 'pdf',
        variant_label: `Reading copy ${index + 1}`,
        language_code: 'en',
    }));
const reply = (versionId: number, patch: Record<string, unknown> = {}) => ({
    version_id: versionId,
    content_revision: 1,
    state: 'published',
    entries: [
        {
            id: `toc_${versionId.toString(16).padStart(24, '0')}`,
            label: `Opening in copy ${versionId}`,
            kind: 'part',
            contributors: [],
            target: { type: 'pdf', page: 1 },
            children: [],
            reader_path: `/reader/${versionId}?toc=toc_${versionId.toString(16).padStart(24, '0')}`,
        },
    ],
    ...patch,
});
function deferred() {
    let complete: ((value: unknown) => void) | undefined;
    return {
        promise: new Promise<unknown>((resolve) => {
            complete = resolve;
        }),
        resolve: (value: unknown) => {
            if (!complete) throw new Error('Missing resolver');
            complete(value);
        },
    };
}
let root: Root, host: HTMLDivElement, closed: boolean;
let input: { versions: TocVersionLike[]; shareToken: string; languageCode: string };
let commits: Array<Array<string | null>>;
const SnapshotOwner = () => {
    useLayoutEffect(() => {
        commits.push(links());
    });
    return <ItemTableOfContents {...input} />;
};
const render = () => act(async () => root.render(<SnapshotOwner />));
const links = () =>
    Array.from(host.querySelectorAll<HTMLAnchorElement>('a')).map((node) =>
        node.getAttribute('href'),
    );
const button = (text: string) => {
    const element = Array.from(host.querySelectorAll<HTMLButtonElement>('button')).find(
        (node) => node.textContent?.trim() === text,
    );
    if (!element) throw new Error(`Missing contents control: ${text}`);
    return element;
};
const copyButtons = () =>
    Array.from(
        host.querySelectorAll<HTMLButtonElement>(
            '[role="group"][aria-label="Reading copy"] button',
        ),
    );
const copyName = (node: HTMLButtonElement) => /Reading copy \d+/.exec(node.title)?.[0];
const pressedCopy = () => {
    const pressed = copyButtons().find((node) => node.getAttribute('aria-pressed') === 'true');
    return pressed ? copyName(pressed) : undefined;
};
beforeEach(() => {
    readMock
        .mockReset()
        .mockImplementation(async (request) => reply(Number(request.path.split('/').pop())));
    mockSettings = {
        is_logged_in: true,
        user_id: 17,
        rest_nonce: 'toc-owner',
        rest_url: 'https://library.example/wp-json/free-library/v1/',
    };
    Object.assign(window, { freeLibrarySettings: mockSettings });
    input = { versions: versions(), shareToken: 'synthetic-share', languageCode: 'en' };
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
    closed = false;
    commits = [];
});
afterEach(() => {
    if (!closed) act(() => root.unmount());
    host.remove();
});

test('renders native parts and preserves captured credentials and share fragments', async () => {
    await render();
    expect(host.textContent).toContain('Parts in this copy');
    expect(
        links().some(
            (value) =>
                value?.startsWith('/reader/7?toc=') &&
                value.includes('share_token=synthetic-share'),
        ),
    ).toBe(true);
    expect(readMock.mock.calls[0]?.[0]).toMatchObject({
        path: 'tocs/versions/7',
        restUrl: 'https://library.example/wp-json/free-library/v1/',
        headers: { 'X-WP-Nonce': 'toc-owner', 'X-Free-Library-Share-Token': 'synthetic-share' },
    });
});

test('metadata-only contents remain available without granting a reader link', async () => {
    const state = reply(7);
    readMock.mockResolvedValueOnce({
        ...state,
        entries: state.entries.map(({ reader_path: readerPath, ...entry }) => entry),
    });
    await render();
    expect(host.textContent).toContain('Opening in copy 7');
    expect(links()).toEqual([]);
});

test('caps in-flight reads at four while completing every copy in input order', async () => {
    input.versions = versions(9, 1);
    const pending = new Map<number, ReturnType<typeof deferred>>();
    let active = 0,
        peak = 0;
    readMock.mockImplementation((request) => {
        const id = Number(request.path.split('/').pop());
        const completion = deferred();
        pending.set(id, completion);
        peak = Math.max(peak, ++active);
        return completion.promise.finally(() => {
            active--;
        });
    });
    await render();
    expect(readMock).toHaveBeenCalledTimes(4);
    for (const id of [4, 3, 2, 1, 8, 7, 6, 5, 9]) {
        const completion = pending.get(id);
        if (!completion) throw new Error(`Missing queued copy ${id}`);
        await act(async () => completion.resolve(reply(id)));
    }
    expect(peak).toBe(4);
    expect(readMock).toHaveBeenCalledTimes(9);
    expect(copyButtons().map(copyName)).toEqual(
        Array.from({ length: 9 }, (_, index) => `Reading copy ${index + 1}`),
    );
});

test('failed copies are unavailable rather than empty and retry is explicit', async () => {
    input.versions = versions(2);
    readMock.mockImplementation(async (request) => {
        const id = Number(request.path.split('/').pop());
        if (id === 8) throw new Error('Synthetic failure');
        return reply(id);
    });
    await render();
    expect(host.textContent).toContain('Some contents could not be loaded.');
    expect(host.textContent).not.toContain('no published contents');
    expect(links().some((value) => value?.startsWith('/reader/7?'))).toBe(true);
    expect(readMock).toHaveBeenCalledTimes(2);
    readMock.mockImplementation(async (request) => {
        const id = Number(request.path.split('/').pop());
        return reply(id, id === 8 ? { state: 'empty', entries: [] } : {});
    });
    await act(async () => button('Try again').click());
    expect(readMock).toHaveBeenCalledTimes(4);
    expect(host.textContent).not.toContain('could not be loaded');
    expect(host.textContent).toContain(
        'Other reading copies have no published contents available here.',
    );
});

test('a malformed echo is unavailable and a native empty reply hides the optional section', async () => {
    readMock.mockResolvedValueOnce(reply(99));
    await render();
    expect(host.textContent).toContain('The table of contents could not be loaded.');
    expect(links()).toEqual([]);
    readMock.mockResolvedValueOnce(reply(7, { state: 'empty', entries: [], content_revision: 0 }));
    await act(async () => button('Try again').click());
    expect(host.textContent).toBe('');
});

test.each(['share', 'versions', 'endpoint'] as const)(
    'replacement of %s aborts and ignores old completions',
    async (kind) => {
        const old = deferred();
        readMock.mockReturnValueOnce(old.promise);
        await render();
        const original = readMock.mock.calls[0]?.[0];
        if (kind === 'share') input = { ...input, shareToken: 'new-synthetic-share' };
        else if (kind === 'versions') input = { ...input, versions: versions(1, 8) };
        else {
            if (!window.freeLibrarySettings) throw new Error('Missing endpoint');
            window.freeLibrarySettings.rest_url = 'https://other.example/wp-json/free-library/v1/';
        }
        await render();
        expect(original?.signal.aborted).toBe(true);
        const expectedId = kind === 'versions' ? 8 : 7;
        await act(async () =>
            old.resolve(
                reply(7, { entries: [{ ...reply(7).entries[0], label: 'Obsolete opening' }] }),
            ),
        );
        expect(host.textContent).not.toContain('Obsolete opening');
        expect(host.textContent).toContain(`Opening in copy ${expectedId}`);
        const token = kind === 'share' ? 'new-synthetic-share' : 'synthetic-share';
        expect(links().every((value) => value?.includes(`share_token=${token}`))).toBe(true);
        expect(readMock.mock.calls[1]?.[0].restUrl).toBe(
            kind === 'endpoint'
                ? 'https://other.example/wp-json/free-library/v1/'
                : 'https://library.example/wp-json/free-library/v1/',
        );
    },
);

test('unmount aborts current requests and starts no queued copies', async () => {
    input.versions = versions(10);
    const pending: Array<ReturnType<typeof deferred>> = [];
    readMock.mockImplementation(() => {
        const item = deferred();
        pending.push(item);
        return item.promise;
    });
    await render();
    expect(readMock).toHaveBeenCalledTimes(4);
    act(() => root.unmount());
    closed = true;
    expect(readMock.mock.calls.every(([request]) => request.signal.aborted)).toBe(true);
    await act(async () => pending.forEach((item, index) => item.resolve(reply(index + 7))));
    expect(readMock).toHaveBeenCalledTimes(4);
});

test('native nonce refusal stops the queue without SDK refresh or retry', async () => {
    input.versions = versions(10);
    readMock.mockRejectedValue({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } });
    await render();
    expect(host.textContent).toContain('Your connection or account changed.');
    expect(button('Reload library')).toBeDefined();
    expect(links()).toEqual([]);
    expect(readMock).toHaveBeenCalledTimes(4);
    expect(readMock.mock.calls.every(([request]) => request.signal.aborted)).toBe(true);
    await render();
    expect(readMock).toHaveBeenCalledTimes(4);
});

test('anonymous metadata reads retain the share token without a cookie nonce', async () => {
    if (!window.freeLibrarySettings) throw new Error('Missing anonymous fixture');
    Object.assign(window.freeLibrarySettings, { is_logged_in: false, user_id: 0, rest_nonce: '' });
    await render();
    expect(host.textContent).toContain('Opening in copy 7');
    expect(readMock.mock.calls[0]?.[0].headers).toEqual({
        'X-Free-Library-Share-Token': 'synthetic-share',
    });
});

test('already rendered contents disappear in the first replacement commit before passive effects', async () => {
    await render();
    expect(links().length).toBeGreaterThan(0);
    const next = deferred();
    readMock.mockReturnValueOnce(next.promise);
    const before = commits.length;
    input = { ...input, shareToken: 'replacement-share' };
    await render();
    expect(commits[before]).toEqual([]);
    expect(links()).toEqual([]);
    await act(async () => next.resolve(reply(7)));
    expect(links().every((value) => value?.includes('share_token=replacement-share'))).toBe(true);
});

test('an observed account mismatch retires the owner without starting another read', async () => {
    const pending = deferred();
    readMock.mockReturnValueOnce(pending.promise);
    await render();
    Object.assign(window, {
        freeLibrarySettings: { ...mockSettings, user_id: 18, rest_nonce: 'other-owner' },
    });
    await render();
    expect(host.textContent).toContain('Your connection or account changed.');
    await act(async () => pending.resolve(reply(7)));
    expect(links()).toEqual([]);
    expect(readMock).toHaveBeenCalledTimes(1);
    expect(readMock.mock.calls[0]?.[0].signal.aborted).toBe(true);
    Object.assign(window, { freeLibrarySettings: mockSettings });
    await render();
    expect(host.textContent).toContain('Your connection or account changed.');
    expect(readMock).toHaveBeenCalledTimes(1);
});

test('StrictMode cleanup cannot let the retired first mount publish over its successor', async () => {
    const first = deferred(),
        second = deferred();
    readMock.mockReturnValueOnce(first.promise).mockReturnValueOnce(second.promise);
    await act(async () =>
        root.render(
            <StrictMode>
                <SnapshotOwner />
            </StrictMode>,
        ),
    );
    expect(readMock).toHaveBeenCalledTimes(2);
    expect(readMock.mock.calls[0]?.[0].signal.aborted).toBe(true);
    await act(async () => second.resolve(reply(7)));
    await act(async () =>
        first.resolve(reply(7, { entries: [{ ...reply(7).entries[0], label: 'Obsolete mount' }] })),
    );
    expect(host.textContent).not.toContain('Obsolete mount');
    expect(host.textContent).toContain('Opening in copy 7');
});

test('a contributor credit is announced once, not once visibly and once hidden', async () => {
    const base = reply(7);
    readMock.mockResolvedValueOnce({
        ...base,
        entries: [
            {
                ...base.entries[0],
                contributors: [{ name: 'Ada Lovelace', role: 'author', author_url: '' }],
            },
        ],
    });
    await render();
    expect((host.textContent ?? '').split('Ada Lovelace')).toHaveLength(2);
});

test('a credit with an author link and no typed name still shows the author', async () => {
    const base = reply(7);
    readMock.mockResolvedValueOnce({
        ...base,
        entries: [
            {
                ...base.entries[0],
                contributors: [
                    { name: '', author_name: 'Ada Lovelace', role: 'author', author_url: '' },
                ],
            },
        ],
    });
    await render();
    expect(host.textContent).toContain('Ada Lovelace');
});

test('a manual copy choice survives retry but a new language context restores preferred ordering', async () => {
    input.versions = versions(3);
    readMock.mockImplementation(async (request) => {
        const id = Number(request.path.split('/').pop());
        if (id === 9) throw new Error('Synthetic optional failure');
        return reply(id);
    });
    await render();
    const second = copyButtons().find((node) => copyName(node) === 'Reading copy 2');
    if (!second) throw new Error('Missing copy switch');
    act(() => second.click());
    expect(links().every((value) => value?.startsWith('/reader/8?'))).toBe(true);
    readMock.mockImplementation(async (request) => reply(Number(request.path.split('/').pop())));
    await act(async () => button('Try again').click());
    expect(pressedCopy()).toBe('Reading copy 2');
    input = { ...input, languageCode: 'fr' };
    await render();
    expect(pressedCopy()).toBe('Reading copy 1');
});
