import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { libraryRestTransport } from '../../../utils/libraryRestTransport';
import AuthorManager from '../AuthorManager';
import type { FreeLibrarySettings } from '../../../types';

const restUrl = `${window.location.origin}/wp-json/free-library/v1/`;
const mockSettings: FreeLibrarySettings = {
    rest_url: restUrl,
    rest_nonce: 'manager-session',
    user_id: 17,
    is_logged_in: true,
    pdfjs_wasm_url: '/wasm/',
    access_visibility: 'public',
    library_page_url: '/library/',
    login_url: '/login',
    gdrive_only_uploads: '',
    gdrive_enabled: false,
    youtube_enabled: false,
    video_stream_provider: 'original_file',
    video_archive_provider: 'local',
    is_editor_or_admin: true,
};
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
jest.mock('react-router-dom', () => ({
    Link: ({ to, children }: { to: string; children: ReactNode }) => <a href={to}>{children}</a>,
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
interface EditorProps {
    isOpen: boolean;
    authorSlug: string;
    onClose: () => void;
    onSuccess: () => void;
}
interface MergeProps {
    isOpen: boolean;
    authorsToMerge: { id: number; name: string }[];
    onClose: () => void;
    onSuccess: () => void;
    isCurrentScope: () => boolean;
}
const mockEditors: EditorProps[] = [];
const mockMerges: MergeProps[] = [];
jest.mock('../../modals/EditAuthorModal', () => ({
    __esModule: true,
    default: (props: EditorProps) => {
        mockEditors.push(props);
        return props.isOpen ? (
            <section role="dialog" aria-label="Author editor">
                {props.authorSlug}
                <button onClick={props.onSuccess}>Acknowledge profile</button>
                <button onClick={props.onClose}>Close editor</button>
            </section>
        ) : null;
    },
}));
jest.mock('../../modals/MergeAuthorsModal', () => ({
    __esModule: true,
    default: (props: MergeProps) => {
        mockMerges.push(props);
        return props.isOpen ? (
            <section role="dialog" aria-label="Author merger">
                <button onClick={props.onSuccess}>Acknowledge merge</button>
                <button onClick={props.onClose}>Close merger</button>
            </section>
        ) : null;
    },
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const requestMock =
    jest.fn<(options: Parameters<typeof libraryRestTransport>[0]) => Promise<unknown>>();
const transportMock = jest.mocked(libraryRestTransport);
const reply = (data: unknown, status = 200) => ({
    ok: status >= 200 && status < 300,
    status,
    data,
    headers: { get: () => null },
});
const row = (id: number | string = '11', name = 'First author') => ({
    id,
    name,
    slug: `author-${id}`,
    author_type: 'custom',
    entity_type: 'person',
    is_structured: false,
    photo_url: '',
});
const originalSettings = window.freeLibrarySettings;
let host: HTMLDivElement;
let root: Root;
const pending = () => {
    let resolve!: (value: unknown) => void;
    const promise = new Promise<unknown>((accept) => {
        resolve = accept;
    });
    return { promise, resolve };
};
const render = async () => act(async () => root.render(<AuthorManager />));
const buttons = (label: string) =>
    [...host.querySelectorAll('button')].filter((button) => button.textContent?.trim() === label);
const click = async (label: string) => {
    const button = buttons(label)[0];
    if (!button) throw new Error(`Missing action ${label}`);
    await act(async () => button.click());
};
const writeSearch = (text: string) => {
    const input = host.querySelector<HTMLInputElement>('input[placeholder="Search authors..."]');
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
    if (!input || !setter) throw new Error('Missing author search.');
    setter.call(input, text);
    input.dispatchEvent(new Event('input', { bubbles: true }));
};
const search = async (text: string) => {
    await act(async () => writeSearch(text));
    await act(async () => jest.advanceTimersByTime(350));
};
const select = async (index: number) => {
    const input = host.querySelectorAll<HTMLInputElement>('tbody input[type="checkbox"]')[index];
    if (!input) throw new Error('Missing author choice.');
    await act(async () => input.click());
};
beforeEach(() => {
    jest.useFakeTimers();
    Object.assign(mockSettings, {
        rest_url: restUrl,
        rest_nonce: 'manager-session',
        user_id: 17,
        is_logged_in: true,
    });
    window.freeLibrarySettings = { ...mockSettings };
    requestMock.mockReset().mockResolvedValue([row(), row('12', 'Second author')]);
    transportMock
        .mockReset()
        .mockImplementation(async (options) => reply(await requestMock(options)));
    mockEditors.length = 0;
    mockMerges.length = 0;
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    window.freeLibrarySettings = originalSettings;
    jest.clearAllTimers();
    jest.useRealTimers();
});

const lastEditor = () => {
    const props = mockEditors.at(-1);
    if (!props) throw new Error('Missing editor intent.');
    return props;
};
const lastMerge = () => {
    const props = mockMerges.at(-1);
    if (!props) throw new Error('Missing merge intent.');
    return props;
};

test('bounded filter/search requests capture credentials and debounce text changes', async () => {
    await render();
    expect(requestMock.mock.calls[0]?.[0]).toMatchObject({
        restUrl,
        method: 'GET',
        path: 'authors?per_page=100&is_structured=0',
        headers: { 'X-WP-Nonce': 'manager-session' },
    });
    await act(async () => writeSearch('First'));
    await act(async () => writeSearch('0'));
    expect(host.querySelector('tbody')).toBeNull();
    expect(requestMock).toHaveBeenCalledTimes(1);
    await act(async () => jest.advanceTimersByTime(350));
    expect(requestMock).toHaveBeenCalledTimes(2);
    expect(requestMock.mock.lastCall?.[0].path).toBe('authors?per_page=100&search=0');
    await search('');
    await click('All Authors');
    expect(requestMock.mock.lastCall?.[0].path).toBe('authors?per_page=100');
});

test('a failed read has finite feedback and explicit retry, distinct from an empty queue', async () => {
    requestMock.mockRejectedValueOnce(new Error('Private backend failure.'));
    await render();
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('Could not load authors.');
    expect(host.textContent).not.toContain('Private backend');
    expect(host.textContent).not.toContain('No authors need review');
    requestMock.mockResolvedValueOnce([]);
    await click('Try again');
    expect(requestMock).toHaveBeenCalledTimes(2);
    expect(host.textContent).toContain('Great! No authors need review.');
    expect(host.querySelector('[role="alert"]')).toBeNull();
});

test('empty search results do not claim that the complete review queue is empty', async () => {
    await render();
    requestMock.mockResolvedValueOnce([]);
    await search('Missing');
    expect(host.textContent).toContain('No authors found.');
    expect(host.textContent).not.toContain('No authors need review.');
});

test('a malformed later row rejects the whole page without rendering partial authors', async () => {
    requestMock.mockResolvedValueOnce([row(), { id: 12 }]);
    await render();
    expect(host.querySelector('[role="alert"]')).not.toBeNull();
    expect(host.querySelector('tbody')).toBeNull();
    expect(host.textContent).not.toContain('First author');
});

test('legacy text and blank names remain reviewable while merge IDs are canonical', async () => {
    requestMock.mockResolvedValueOnce([
        { ...row('11', ''), author_type: 'legacy-v9', entity_type: null },
        row(12, 'Second author'),
    ]);
    await render();
    expect(host.querySelector('a[href="/author/author-11"]')?.textContent).toBe('author-11');
    await select(0);
    await select(1);
    await click('Merge');
    expect(lastMerge().authorsToMerge).toEqual([
        expect.objectContaining({ id: 11, name: '', author_type: 'legacy-v9' }),
        expect.objectContaining({ id: 12 }),
    ]);
});

test('the result cap is visible without claiming an unproved total', async () => {
    requestMock.mockResolvedValueOnce(
        Array.from({ length: 100 }, (_, index) => row(index + 1, `Author ${index + 1}`)),
    );
    await render();
    expect(host.textContent).toContain(
        'Showing up to 100 matches. Use search to refine this list.',
    );
});

test.each(['principal', 'nonce', 'endpoint'])(
    'a delivered list cannot launch an editor after window-only %s drift',
    async (kind) => {
        await render();
        window.freeLibrarySettings = {
            ...window.freeLibrarySettings!,
            ...(kind === 'principal'
                ? { user_id: 18 }
                : kind === 'nonce'
                  ? { rest_nonce: 'replacement' }
                  : { rest_url: `${window.location.origin}/another/api/` }),
        };
        await click('Edit');
        expect(mockEditors).toHaveLength(0);
        expect(host.querySelector('tbody')).toBeNull();
        expect(host.textContent).toContain('Your session could not be verified.');
    },
);

test('window-only drift settles an in-flight read and restoration cannot revive its owner', async () => {
    const read = pending();
    requestMock.mockReturnValueOnce(read.promise);
    await render();
    const signal = requestMock.mock.calls[0]?.[0].signal;
    window.freeLibrarySettings = { ...window.freeLibrarySettings!, rest_nonce: 'changed' };
    await act(async () => read.resolve([row()]));
    expect(signal?.aborted).toBe(true);
    expect(host.textContent).toContain('Your session could not be verified.');
    window.freeLibrarySettings = { ...mockSettings };
    await render();
    expect(host.querySelector('tbody')).toBeNull();
    expect(requestMock).toHaveBeenCalledTimes(1);
});

test('a native nonce refusal retires the context and a fresh authenticated context gets new ownership', async () => {
    transportMock.mockResolvedValueOnce(
        reply({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } }, 403),
    );
    await render();
    expect(host.textContent).toContain('Your session could not be verified.');
    expect(buttons('Try again')).toHaveLength(0);
    await search('Changed query');
    expect(transportMock).toHaveBeenCalledTimes(1);
    mockSettings.rest_nonce = 'fresh-manager-session';
    window.freeLibrarySettings = { ...mockSettings };
    await render();
    expect(transportMock).toHaveBeenCalledTimes(2);
    expect(host.textContent).toContain('First author');
});

test('profile completions refresh once and never close a newer editor', async () => {
    await render();
    await click('Edit');
    const old = lastEditor();
    await act(async () => {
        old.onSuccess();
        old.onSuccess();
    });
    expect(requestMock).toHaveBeenCalledTimes(2);
    expect(host.querySelector('[role="dialog"]')).toBeNull();
    await click('Edit');
    const fresh = lastEditor();
    await act(async () => {
        old.onClose();
        old.onSuccess();
    });
    expect(host.querySelector('[role="dialog"]')).not.toBeNull();
    expect(requestMock).toHaveBeenCalledTimes(2);
    await act(async () => fresh.onSuccess());
    expect(requestMock).toHaveBeenCalledTimes(3);
});

test('closing and reopening the same profile gives it a new intent', async () => {
    await render();
    await click('Edit');
    const old = lastEditor();
    await click('Close editor');
    await click('Edit');
    await act(async () => {
        old.onSuccess();
        old.onClose();
    });
    expect(host.querySelector('[role="dialog"]')).not.toBeNull();
    expect(requestMock).toHaveBeenCalledTimes(1);
});

test('an old profile callback cannot refresh or change selection after query replacement', async () => {
    await render();
    await click('Edit');
    const old = lastEditor();
    await search('Replacement');
    await select(0);
    await act(async () => {
        old.onSuccess();
        old.onClose();
    });
    expect(requestMock).toHaveBeenCalledTimes(2);
    expect(host.querySelectorAll('tbody input:checked')).toHaveLength(1);
    expect(host.querySelector('[role="dialog"]')).toBeNull();
});

test('the merge guard retires synchronously before a replacement render or debounce completes', async () => {
    await render();
    await select(0);
    await select(1);
    await click('Merge');
    const old = lastMerge();
    expect(old.isCurrentScope()).toBe(true);
    await act(async () => {
        writeSearch('Replacement');
        expect(old.isCurrentScope()).toBe(false);
        old.onSuccess();
        old.onClose();
    });
    expect(requestMock).toHaveBeenCalledTimes(1);
    await act(async () => jest.advanceTimersByTime(350));
    expect(requestMock).toHaveBeenCalledTimes(2);
    expect(host.querySelector('[role="dialog"]')).toBeNull();
    expect(host.querySelectorAll('tbody input:checked')).toHaveLength(0);
});

test('a matching merge completion refreshes once and retires its selection immediately', async () => {
    await render();
    await select(0);
    await select(1);
    await click('Merge');
    const merge = lastMerge();
    await act(async () => {
        merge.onSuccess();
        expect(merge.isCurrentScope()).toBe(false);
        merge.onSuccess();
    });
    expect(requestMock).toHaveBeenCalledTimes(2);
    expect(host.querySelector('[role="dialog"]')).toBeNull();
    expect(host.querySelectorAll('tbody input:checked')).toHaveLength(0);
});

test('unmount aborts the read and rejects a late successful page', async () => {
    const read = pending();
    requestMock.mockReturnValueOnce(read.promise);
    await render();
    const signal = requestMock.mock.calls[0]?.[0].signal;
    await act(async () => root.render(null));
    expect(signal?.aborted).toBe(true);
    await act(async () => read.resolve([row()]));
    expect(host.textContent).toBe('');
});

test('an obsolete list response cannot replace a newer query', async () => {
    await render();
    const old = pending();
    requestMock.mockReturnValueOnce(old.promise);
    await click('All Authors');
    requestMock.mockResolvedValueOnce([row('13', 'Current author')]);
    await search('Current');
    expect(host.textContent).toContain('Current author');
    await act(async () => old.resolve([row('14', 'Obsolete author')]));
    expect(host.textContent).toContain('Current author');
    expect(host.textContent).not.toContain('Obsolete author');
});

test('query replacement retires the previous merge selection before completion', async () => {
    await render();
    await select(0);
    await select(1);
    expect(buttons('Merge')).toHaveLength(1);
    const read = pending();
    requestMock.mockReturnValueOnce(read.promise);
    await search('Replacement');
    expect(buttons('Merge')).toHaveLength(0);
    expect(host.querySelectorAll('tbody input:checked')).toHaveLength(0);
    await act(async () => read.resolve([row('15', 'Replacement author')]));
});

test('opens the comparison that an address asks for, once and only for two or more people', async () => {
    await act(async () => root.render(<AuthorManager compare={['11', '99', 'x', '11']} />));
    const merger = () => host.querySelector('[aria-label="Author merger"]');
    expect(merger()).not.toBeNull();
    expect(mockMerges[mockMerges.length - 1]?.authorsToMerge).toEqual([
        { id: 11, name: 'First author' },
        { id: 99, name: '' },
    ]);
    await click('Close merger');
    expect(merger()).toBeNull();
    await act(async () => root.unmount());
    root = createRoot(host);
    await act(async () => root.render(<AuthorManager compare={['11']} />));
    expect(merger()).toBeNull();
});

test('says of whom the library is sure', async () => {
    requestMock.mockResolvedValue([
        { ...row('11', 'First author'), certainty: 'confirmed' },
        { ...row('12', 'Second author'), certainty: 'printed' },
    ]);
    await render();
    const rows = [...host.querySelectorAll('tbody tr')].map((each) => each.textContent);
    expect(rows[0]).toContain('Confirmed');
    expect(rows[1]).not.toContain('As printed');
});

test('a name that the address brings is looked for among all people', async () => {
    await act(async () => root.render(<AuthorManager lookFor="carter" />));
    expect(requestMock.mock.calls).toHaveLength(1);
    const { path } = requestMock.mock.calls[0]?.[0] as { path: string };
    expect(new URLSearchParams(path.split('?')[1]).get('search')).toBe('carter');
    expect(path).not.toContain('unstructured');
    expect(
        host.querySelector<HTMLInputElement>('input[placeholder="Search authors..."]')?.value,
    ).toBe('carter');
});

test('lists the people of whom somebody still has to be sure', async () => {
    await render();
    await click('Probable');
    const { path } = requestMock.mock.calls.at(-1)?.[0] as { path: string };
    expect(new URLSearchParams(path.split('?')[1]).get('certainty')).toBe('probable');
    expect(path).not.toContain('is_structured');
    await search('carter');
    expect(requestMock.mock.lastCall?.[0].path).toBe(
        'authors?per_page=100&search=carter&certainty=probable',
    );
});
