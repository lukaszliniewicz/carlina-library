import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import ArticleSearchModal from '../ArticleSearchModal';
import type { ArticleMetadata } from '../articleSearchResults';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing ArticleSearchModal fixture value.');
    return value;
}

const mockSettings = { is_logged_in: true, user_id: 17, rest_nonce: 'article-test-session' };
const mockI18n = { prefixTranslations: false };
jest.mock('@wordpress/i18n', () => {
    const actual = jest.requireActual<typeof import('@wordpress/i18n')>('@wordpress/i18n');
    return {
        ...actual,
        __: (text: string) => (mockI18n.prefixTranslations ? `translated:${text}` : text),
    };
});
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({
        isOpen,
        onClose,
        children,
    }: {
        isOpen: boolean;
        onClose: () => void;
        children: ReactNode;
    }) =>
        isOpen ? (
            <div>
                <button type="button" onClick={onClose}>
                    Close lookup
                </button>
                {children}
            </div>
        ) : null,
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const article: ArticleMetadata = {
    openalex_id: 'https://openalex.org/W123',
    title: 'Literal <em>title</em>',
    author_names: ['Doe, 李', 'Jane É'],
    author: 'Legacy display string',
    journal: 'Current Journal',
    volume: '0',
    issue: '2',
    pages: '0–9',
    year: 0,
    doi: '10.1000/current',
};
const reply = (page = 1) => ({
    articles: [article],
    pagination: { total_pages: 2, current_page: page },
});
const fetchMock = apiFetch as unknown as jest.Mock<
    (options: {
        path: string;
        signal: AbortSignal;
        headers: Record<string, string>;
    }) => Promise<unknown>
>;
const selected = jest.fn<(value: ArticleMetadata) => void>();
const closed = jest.fn<() => void>();
const outerSubmit = jest.fn<() => void>();
let root: Root;
let mount: HTMLDivElement;
let props: { isOpen: boolean; editorScope: string };
const originalSettings = window.freeLibrarySettings;
const render = async (changes: Partial<typeof props> = {}) => {
    props = { ...props, ...changes };
    await act(async () =>
        root.render(
            <div onSubmit={outerSubmit}>
                <ArticleSearchModal {...props} onSelect={selected} onClose={closed} />
            </div>,
        ),
    );
};
const button = (text: string) => {
    const found = Array.from(mount.querySelectorAll('button')).find(
        (candidate) => candidate.textContent?.trim() === text,
    );
    if (!found) throw new Error(`Missing button: ${text}`);
    return found;
};
const fill = async (value: string) => {
    await act(async () => {
        const input = mount.querySelector('input')!;
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input,
            value,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
};
const search = async () => {
    await act(async () => button('Search').click());
};
const deferred = () => {
    let resolve!: (value: unknown) => void;
    let reject!: (value: unknown) => void;
    const promise = new Promise<unknown>((accept, refuse) => {
        resolve = accept;
        reject = refuse;
    });
    return { promise, resolve, reject };
};
beforeEach(async () => {
    fetchMock.mockReset();
    selected.mockClear();
    closed.mockClear();
    outerSubmit.mockClear();
    Object.assign(mockSettings, {
        is_logged_in: true,
        user_id: 17,
        rest_nonce: 'article-test-session',
    });
    window.freeLibrarySettings = { ...originalSettings, ...mockSettings };
    props = { isOpen: true, editorScope: 'draft-23' };
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
    await render();
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
    window.freeLibrarySettings = originalSettings;
});

describe('article lookup controls and results', () => {
    it('distinguishes idle, failed and successful empty requests and retries without exposing provider errors', async () => {
        expect(mount.textContent).not.toContain('No results found.');
        await fill('   ');
        expect(button('Search').disabled).toBe(true);
        expect(fetchMock).not.toHaveBeenCalled();
        await fill('0');
        fetchMock.mockRejectedValueOnce(new Error('private provider body https://private.invalid'));
        await search();
        expect(mount.querySelector('[role="alert"]')?.textContent).toContain(
            'temporarily unavailable',
        );
        expect(mount.textContent).not.toContain('private provider');
        expect(mount.textContent).not.toContain('No results found.');
        fetchMock.mockResolvedValueOnce({
            articles: [],
            pagination: { total_pages: 0, current_page: 1 },
        });
        await act(async () => button('Try again').click());
        expect(mount.querySelector('[role="alert"]')).toBeNull();
        expect(mount.textContent).toContain('No results found.');
        expect(required(fetchMock.mock.calls[0])[0].path).toBe(
            required(fetchMock.mock.calls[1])[0].path,
        );
        expect(
            new URLSearchParams(required(fetchMock.mock.calls[0])[0].path.split('?')[1]).get(
                'query',
            ),
        ).toBe('0');
    });

    it('submits once, contains the form event, and delivers one exact admitted row', async () => {
        await fill('  current title  ');
        const pending = deferred();
        fetchMock.mockReturnValueOnce(pending.promise);
        await act(async () => {
            const form = mount.querySelector('form')!;
            for (let index = 0; index < 2; index++)
                form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        });
        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(outerSubmit).not.toHaveBeenCalled();
        expect(required(fetchMock.mock.calls[0])[0].headers).toEqual({
            'X-WP-Nonce': 'article-test-session',
        });
        const params = new URLSearchParams(required(fetchMock.mock.calls[0])[0].path.split('?')[1]);
        expect(Object.fromEntries(params)).toEqual({
            query: 'current title',
            search_by: 'title',
            page: '1',
        });
        await act(async () => pending.resolve(reply()));
        expect(mount.textContent).toContain('Doe, 李, Jane É');
        expect(mount.querySelector('em')).toBeNull();
        expect(mount.textContent).toContain('Literal <em>title</em>');
        const select = button('Select');
        expect(select.type).toBe('button');
        await act(async () => {
            select.click();
            select.click();
        });
        expect(selected).toHaveBeenCalledTimes(1);
        expect(selected).toHaveBeenCalledWith(article);
        expect(closed).toHaveBeenCalledTimes(1);
        expect(outerSubmit).not.toHaveBeenCalled();
    });

    it('preserves a verified page during pagination failure and retries its requested page', async () => {
        await fill('one query');
        fetchMock.mockResolvedValueOnce(reply());
        await search();
        const pending = deferred();
        fetchMock.mockReturnValueOnce(pending.promise);
        await act(async () => button('Next »').click());
        expect(mount.textContent).toContain(article.title);
        expect(button('Select').disabled).toBe(true);
        await act(async () => pending.reject(new Error('offline')));
        expect(mount.textContent).toContain(article.title);
        expect(button('Select').disabled).toBe(false);
        fetchMock.mockResolvedValueOnce(reply(2));
        await act(async () => button('Try again').click());
        expect(required(fetchMock.mock.calls[2])[0].path).toBe(
            required(fetchMock.mock.calls[1])[0].path,
        );
        expect(
            new URLSearchParams(required(fetchMock.mock.calls[2])[0].path.split('?')[1]).get(
                'page',
            ),
        ).toBe('2');
        expect(button('Next »').disabled).toBe(true);
        await fill('a different query');
        expect(mount.textContent).not.toContain(article.title);
        expect(mount.textContent).not.toContain('No results found.');
        expect(
            Array.from(mount.querySelectorAll('button')).some((node) =>
                node.textContent?.includes('Next'),
            ),
        ).toBe(false);
    });

    it('treats malformed results and a wrong page echo as failure', async () => {
        await fill('query');
        fetchMock.mockResolvedValueOnce({ ...reply(), articles: [{ title: 'incomplete' }] });
        await search();
        expect(mount.querySelector('[role="alert"]')).not.toBeNull();
        expect(mount.textContent).not.toContain('incomplete');
        fetchMock.mockResolvedValueOnce(reply());
        await act(async () => button('Try again').click());
        fetchMock.mockResolvedValueOnce(reply());
        await act(async () => button('Next »').click());
        expect(mount.querySelector('[role="alert"]')).not.toBeNull();
        expect(mount.textContent).toContain('Page 1 of 2');
    });

    it('translates the volume, issue and page fragments of a result', async () => {
        await fill('current title');
        const pending = deferred();
        fetchMock.mockReturnValueOnce(pending.promise);
        await search();
        mockI18n.prefixTranslations = true;
        try {
            await act(async () => pending.resolve(reply()));
            const rendered = mount.textContent || '';
            expect(rendered).toContain('translated:Vol. 0');
            expect(rendered).toContain('translated:Issue 2');
            expect(rendered).toContain('translated:pp. 0–9');
        } finally {
            mockI18n.prefixTranslations = false;
        }
    });
});

describe('article request and selection ownership', () => {
    it('aborts on unmount and cannot deliver a late result into a new modal instance', async () => {
        await fill('query');
        const pending = deferred();
        fetchMock.mockReturnValueOnce(pending.promise);
        await search();
        const signal = required(fetchMock.mock.calls[0])[0].signal;
        await act(async () => root.render(null));
        expect(signal.aborted).toBe(true);
        await render();
        await act(async () => pending.resolve(reply()));
        expect(mount.textContent).not.toContain(article.title);
        expect(selected).not.toHaveBeenCalled();
        expect(closed).not.toHaveBeenCalled();
    });

    it.each(['query', 'mode', 'draft', 'close', 'principal', 'nonce'])(
        'aborts and ignores an obsolete %s request even if transport resolves late',
        async (change) => {
            await fill('old query');
            const old = deferred();
            fetchMock.mockReturnValueOnce(old.promise);
            await search();
            const signal = required(fetchMock.mock.calls[0])[0].signal;
            if (change === 'query') await fill('new query');
            if (change === 'mode')
                await act(async () => {
                    const select = mount.querySelector('select')!;
                    select.value = 'author';
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                });
            if (change === 'draft') await render({ editorScope: 'draft-24' });
            if (change === 'close') await act(async () => button('Close lookup').click());
            if (change === 'principal' || change === 'nonce') {
                if (change === 'principal') mockSettings.user_id = 18;
                else mockSettings.rest_nonce = 'changed-session';
                window.freeLibrarySettings = { ...window.freeLibrarySettings, ...mockSettings };
                await render();
            }
            expect(signal.aborted).toBe(true);
            if (change !== 'close') {
                fetchMock.mockResolvedValueOnce({
                    ...reply(),
                    articles: [{ ...article, title: 'New current result' }],
                });
                await search();
            }
            await act(async () => old.resolve(reply()));
            expect(mount.textContent).not.toContain(article.title);
            expect(selected).not.toHaveBeenCalled();
            expect(mount.textContent?.includes('New current result')).toBe(change !== 'close');
        },
    );

    it.each(['user', 'nonce', 'logout'])(
        'rejects global-only %s drift at completion and at selection',
        async (change) => {
            await fill('query');
            const pending = deferred();
            fetchMock.mockReturnValueOnce(pending.promise);
            await search();
            const drift = () => {
                if (change === 'user') window.freeLibrarySettings.user_id = 19;
                if (change === 'nonce') window.freeLibrarySettings.rest_nonce = 'another-session';
                if (change === 'logout') window.freeLibrarySettings.is_logged_in = false;
            };
            drift();
            await act(async () => pending.resolve(reply()));
            expect(mount.querySelector('[role="alert"]')).not.toBeNull();
            expect(mount.textContent).not.toContain(article.title);
            window.freeLibrarySettings = { ...window.freeLibrarySettings, ...mockSettings };
            fetchMock.mockResolvedValueOnce(reply());
            await act(async () => button('Try again').click());
            expect(mount.textContent).toContain(article.title);
            drift();
            await act(async () => button('Select').click());
            expect(selected).not.toHaveBeenCalled();
            expect(closed).not.toHaveBeenCalled();
            expect(mount.querySelector('[role="alert"]')).not.toBeNull();
            expect(mount.textContent).not.toContain(article.title);
        },
    );

    it.each(['logout', 'missing user', 'missing nonce'])(
        'requires a ready signed-in session before HTTP: %s',
        async (change) => {
            if (change === 'logout') mockSettings.is_logged_in = false;
            if (change === 'missing user') mockSettings.user_id = 0;
            if (change === 'missing nonce') mockSettings.rest_nonce = '';
            window.freeLibrarySettings = { ...window.freeLibrarySettings, ...mockSettings };
            await render();
            await fill('query');
            await search();
            expect(fetchMock).not.toHaveBeenCalled();
            expect(mount.querySelector('[role="alert"]')).not.toBeNull();
        },
    );

    it('drops delivered results when another draft opens or the dialog closes', async () => {
        await fill('query');
        fetchMock.mockResolvedValueOnce(reply());
        await search();
        await render({ editorScope: 'another draft' });
        expect(mount.textContent).not.toContain(article.title);
        fetchMock.mockResolvedValueOnce(reply());
        await search();
        await render({ isOpen: false });
        await render({ isOpen: true });
        expect(mount.textContent).not.toContain(article.title);
        expect(selected).not.toHaveBeenCalled();
    });
});
