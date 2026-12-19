import { act, type ComponentProps, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { libraryRestTransport } from '../../../utils/libraryRestTransport';
import EditItemAuthorNameModal from '../EditItemAuthorNameModal';
import { authorProfileRow } from '../test-fixtures/authorProfileFixtures';

const mockSettings = {
    is_logged_in: true,
    user_id: 17,
    rest_nonce: 'item-author-session',
    rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
};
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({ children, onClose }: { children: ReactNode; onClose: () => void }) => (
        <section role="dialog">
            <button type="button" onClick={onClose}>
                Close name
            </button>
            {children}
        </section>
    ),
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const transportMock = jest.mocked(libraryRestTransport);
const requestMock =
    jest.fn<(options: Parameters<typeof libraryRestTransport>[0]) => Promise<unknown>>();
const httpReply = (data: unknown, status = 200) => ({
    ok: status >= 200 && status < 300,
    status,
    data,
    headers: { get: () => null },
});
const mockTransport = async (options: Parameters<typeof libraryRestTransport>[0]) => {
    try {
        return httpReply(await requestMock(options));
    } catch (failure: unknown) {
        if (failure && typeof failure === 'object' && 'data' in failure) {
            const data = failure.data;
            if (
                data &&
                typeof data === 'object' &&
                'status' in data &&
                typeof data.status === 'number'
            )
                return httpReply(failure, data.status);
        }
        throw failure;
    }
};
const saved = jest.fn<(name: string) => void>();
const closed = jest.fn<() => void>();
const originalSettings = window.freeLibrarySettings;
type Props = ComponentProps<typeof EditItemAuthorNameModal>;
let props: Props;
let root: Root | null;
let mount: HTMLDivElement;
const pending = () => {
    let resolve: (value: unknown) => void = () => {
        throw new Error('Missing resolver');
    };
    const promise = new Promise<unknown>((accept) => {
        resolve = accept;
    });
    return { promise, resolve };
};
const acknowledgement = (name = 'New name', changes: Record<string, unknown> = {}) => ({
    author: authorProfileRow({
        aliases: [
            { name: 'An earlier name', type: 'former-name-v9' },
            { name, type: 'pseudonym' },
        ],
    }),
    alias: { name, type: 'pseudonym' },
    created: true,
    ...changes,
});
beforeEach(() => {
    transportMock.mockReset().mockImplementation(mockTransport);
    Object.assign(mockSettings, {
        is_logged_in: true,
        user_id: 17,
        rest_nonce: 'item-author-session',
        rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
    });
    window.freeLibrarySettings = { ...mockSettings } as NonNullable<
        typeof window.freeLibrarySettings
    >;
    saved.mockReset();
    closed.mockReset();
    requestMock.mockReset();
    requestMock.mockResolvedValue(authorProfileRow());
    props = {
        isOpen: true,
        authorId: 41,
        authorSlug: 'author-41',
        currentName: 'Doe, 李',
        canonicalName: 'Doe, 李',
        onSave: saved,
        onClose: closed,
    };
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(async () => {
    await act(async () => root?.unmount());
    mount.remove();
    window.freeLibrarySettings = originalSettings;
});
const render = async (changes: Partial<Props> = {}) => {
    props = { ...props, ...changes };
    await act(async () => root?.render(<EditItemAuthorNameModal {...props} />));
};
const button = (label = 'Update Display Name') => {
    const found = Array.from(mount.querySelectorAll('button')).find(
        (node) => node.textContent === label,
    );
    if (!found) throw new Error(`Missing fixture button: ${label}`);
    return found;
};
const field = (selector = 'input[aria-label="Custom display name"]') => {
    const found = mount.querySelector<HTMLInputElement>(selector);
    if (!found) throw new Error('Missing fixture field');
    return found;
};
const click = async (node: HTMLElement) => {
    await act(async () => node.click());
};
const type = async (value: string) => {
    const input = field();
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
    if (!setter) throw new Error('Missing native setter');
    await act(async () => {
        setter.call(input, value);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
};

test('canonical names use an explicit-principal read without a profile mutation', async () => {
    await render();
    await click(button());
    expect(requestMock).toHaveBeenCalledTimes(1);
    expect(requestMock).toHaveBeenCalledWith(
        expect.objectContaining({
            path: 'authors/author-41?context=edit',
            signal: expect.any(AbortSignal),
            headers: { 'X-WP-Nonce': 'item-author-session' },
        }),
    );
    expect(saved).toHaveBeenCalledWith('Doe, 李');
    expect(closed).toHaveBeenCalledTimes(1);
});

test('unsaved custom rows keep names local without a shared zero identity', async () => {
    await render({ authorId: 0, authorSlug: undefined });
    await type('Local printed name');
    await click(button());
    expect(requestMock).not.toHaveBeenCalled();
    expect(saved).toHaveBeenCalledWith('Local printed name');
    expect(mount.querySelector('#author-display-save-profile')).toBeNull();
});

test('a known case-insensitive alias keeps its item spelling without a profile write', async () => {
    await render();
    await type('AN EARLIER NAME');
    await click(button());
    expect(saved).toHaveBeenCalledWith('AN EARLIER NAME');
    expect(requestMock).toHaveBeenCalledTimes(1);
});

test('adds exactly one alias, blocks duplicate submits and applies the canonical acknowledgement', async () => {
    await render();
    const write = pending();
    requestMock.mockReturnValueOnce(write.promise);
    await type(' <b>Clean name</b> ');
    const update = button();
    await act(async () => {
        update.click();
        update.click();
    });
    expect(requestMock).toHaveBeenCalledTimes(2);
    expect(requestMock).toHaveBeenLastCalledWith({
        restUrl: mockSettings.rest_url,
        path: 'authors/author-41/aliases',
        method: 'POST',
        headers: { 'X-WP-Nonce': 'item-author-session' },
        data: {
            expected_user_id: 17,
            author_id: 41,
            alias: { name: '<b>Clean name</b>', type: 'pseudonym' },
        },
    });
    expect(field().disabled).toBe(true);
    expect(saved).not.toHaveBeenCalled();
    await act(async () => write.resolve(acknowledgement('Clean name')));
    expect(saved).toHaveBeenCalledWith('Clean name');
    expect(closed).toHaveBeenCalledTimes(1);
});

test('a save in flight ignores modal close controls and disables Cancel', async () => {
    await render();
    const write = pending();
    requestMock.mockReturnValueOnce(write.promise);
    await type('New name');
    await click(button());
    expect(button('Cancel').disabled).toBe(true);
    await click(button('Close name'));
    expect(closed).not.toHaveBeenCalled();
    await act(async () => write.resolve(acknowledgement('New name')));
    expect(saved).toHaveBeenCalledWith('New name');
    expect(closed).toHaveBeenCalledTimes(1);
});

test.each(['transport', 'partial', 'wrong-author', 'absent-alias', 'coerced-created'])(
    '%s profile uncertainty retains the draft and permits an explicit local-only choice',
    async (fault) => {
        await render();
        if (fault === 'transport') requestMock.mockRejectedValueOnce(new Error('Transport failed'));
        else
            requestMock.mockResolvedValueOnce(
                fault === 'partial'
                    ? authorProfileRow()
                    : fault === 'wrong-author'
                      ? acknowledgement('New name', { author: authorProfileRow({ id: 42 }) })
                      : fault === 'absent-alias'
                        ? acknowledgement('New name', { author: authorProfileRow() })
                        : acknowledgement('New name', { created: 1 }),
            );
        await type('New name');
        await click(button());
        expect(saved).not.toHaveBeenCalled();
        expect(closed).not.toHaveBeenCalled();
        expect(mount.textContent).toContain('could not be confirmed');
        expect(field().value).toBe('New name');
        expect(button().disabled).toBe(true);
        await click(button());
        expect(requestMock).toHaveBeenCalledTimes(2);
        await click(field('#author-display-save-profile'));
        await click(button());
        expect(saved).toHaveBeenCalledWith('New name');
        expect(closed).toHaveBeenCalledTimes(1);
        expect(requestMock).toHaveBeenCalledTimes(2);
    },
);

test('a proven validation refusal permits a changed explicit retry', async () => {
    await render();
    requestMock.mockRejectedValueOnce({ code: 'rest_author_alias_invalid', data: { status: 400 } });
    await type('<b></b>');
    await click(button());
    expect(mount.textContent).toContain('Enter a valid display name');
    requestMock.mockResolvedValueOnce(acknowledgement('Valid name'));
    await type('Valid name');
    await click(button());
    expect(saved).toHaveBeenCalledWith('Valid name');
    expect(requestMock).toHaveBeenCalledTimes(3);
});

test('an identity conflict cannot retry the old profile target', async () => {
    await render();
    requestMock.mockRejectedValueOnce({
        code: 'rest_author_alias_target_changed',
        data: { status: 409 },
    });
    await type('New name');
    await click(button());
    expect(mount.textContent).toContain('This author has changed');
    expect(button().disabled).toBe(true);
    await click(button());
    expect(requestMock).toHaveBeenCalledTimes(2);
    expect(saved).not.toHaveBeenCalled();
});

test('a proven unavailable precondition permits only an explicit retry', async () => {
    await render();
    requestMock.mockRejectedValueOnce({
        code: 'rest_author_aliases_state_unavailable',
        data: { status: 503 },
    });
    await type('New name');
    await click(button());
    expect(mount.textContent).toContain('profile is temporarily unavailable');
    expect(field().value).toBe('New name');
    expect(button().disabled).toBe(false);
    expect(requestMock).toHaveBeenCalledTimes(2);
    expect(saved).not.toHaveBeenCalled();
    requestMock.mockResolvedValueOnce(acknowledgement());
    await click(button());
    expect(requestMock).toHaveBeenCalledTimes(3);
    expect(saved).toHaveBeenCalledWith('New name');
});

test('server-side principal refusal invalidates even local completion with unchanged bootstrap', async () => {
    await render();
    requestMock.mockRejectedValueOnce({
        code: 'rest_author_alias_principal_changed',
        data: { status: 403 },
    });
    await type('New name');
    await click(button());
    expect(mount.textContent).toContain('session changed');
    expect(field().disabled).toBe(true);
    expect(button().disabled).toBe(true);
    expect(field('#author-display-save-profile').disabled).toBe(true);
    await click(field('#author-display-save-profile'));
    await click(button());
    expect(saved).not.toHaveBeenCalled();
    expect(requestMock).toHaveBeenCalledTimes(2);
    expect(button('Cancel').disabled).toBe(false);
    await click(button('Cancel'));
    expect(closed).toHaveBeenCalledTimes(1);
});

test('a late aliases read does not overwrite an edited draft', async () => {
    const read = pending();
    requestMock.mockReturnValueOnce(read.promise);
    await render({ currentName: 'An earlier name' });
    await type('Current draft');
    await act(async () => read.resolve(authorProfileRow()));
    expect(field().value).toBe('Current draft');
    expect(field('#author-display-new').checked).toBe(true);
});

test('replacement profile scope aborts its old read and ignores its completion', async () => {
    const read = pending();
    requestMock.mockReturnValueOnce(read.promise);
    await render();
    const request = requestMock.mock.calls.find(
        ([options]) => options.path === 'authors/author-41?context=edit',
    );
    if (!request) throw new Error('Missing read');
    requestMock.mockResolvedValueOnce(authorProfileRow({ id: 42, slug: 'author-42', aliases: [] }));
    await render({
        authorId: 42,
        authorSlug: 'author-42',
        currentName: 'Replacement',
        canonicalName: 'Replacement',
    });
    expect(request[0].signal?.aborted).toBe(true);
    await act(async () => read.resolve(authorProfileRow()));
    expect(mount.textContent).toContain('Replacement');
    expect(mount.textContent).not.toContain('An earlier name');
    expect(saved).not.toHaveBeenCalled();
});

test('unmounted profile writes are not aborted and cannot apply or close an item', async () => {
    await render();
    const write = pending();
    requestMock.mockReturnValueOnce(write.promise);
    await type('New name');
    await click(button());
    await act(async () => root?.unmount());
    root = null;
    await act(async () => write.resolve(acknowledgement()));
    expect(requestMock).toHaveBeenLastCalledWith(
        expect.not.objectContaining({ signal: expect.anything() }),
    );
    expect(saved).not.toHaveBeenCalled();
    expect(closed).not.toHaveBeenCalled();
});

test('a changed nonce blocks a new profile request', async () => {
    await render();
    await type('New name');
    window.freeLibrarySettings = {
        ...window.freeLibrarySettings,
        rest_nonce: 'replacement-session',
    } as NonNullable<typeof window.freeLibrarySettings>;
    await click(button());
    expect(requestMock).toHaveBeenCalledTimes(1);
    expect(saved).not.toHaveBeenCalled();
    expect(mount.textContent).toContain('session changed');
});

test('endpoint drift blocks both a profile addition and the local name callback', async () => {
    await render();
    await type('New name');
    window.freeLibrarySettings = {
        ...window.freeLibrarySettings!,
        rest_url: `${window.location.origin}/another/wp-json/free-library/v1/`,
    };
    await click(button());
    expect(requestMock).toHaveBeenCalledTimes(1);
    expect(saved).not.toHaveBeenCalled();
    expect(mount.textContent).toContain('session changed');
});

test.each(['principal', 'nonce', 'endpoint'])(
    'a changed %s during a write cannot consume its acknowledgement',
    async (change) => {
        await render();
        const write = pending();
        requestMock.mockReturnValueOnce(write.promise);
        await type('New name');
        await click(button());
        window.freeLibrarySettings = {
            ...window.freeLibrarySettings!,
            ...(change === 'principal'
                ? { user_id: 18 }
                : change === 'endpoint'
                  ? { rest_url: `${window.location.origin}/fresh/wp-json/free-library/v1/` }
                  : { rest_nonce: 'fresh-session' }),
        };
        await act(async () => write.resolve(acknowledgement()));
        expect(saved).not.toHaveBeenCalled();
        expect(closed).not.toHaveBeenCalled();
        expect(mount.textContent).toContain('session changed');
    },
);

test('a mismatched refusal status cannot authorize another profile addition', async () => {
    await render();
    await type('New name');
    transportMock.mockResolvedValueOnce(
        httpReply({ code: 'rest_author_aliases_state_unavailable', data: { status: 503 } }, 500),
    );
    await click(button());
    expect(mount.textContent).toContain('could not be confirmed');
    expect(button().disabled).toBe(true);
    await click(button());
    expect(transportMock.mock.calls.filter(([options]) => options.method !== 'GET')).toHaveLength(
        1,
    );
    expect(saved).not.toHaveBeenCalled();
});

test('a replacement draft cannot receive an old write completion', async () => {
    await render();
    const write = pending();
    requestMock.mockReturnValueOnce(write.promise);
    await type('Old draft');
    await click(button());
    await render({ currentName: 'Replacement draft' });
    await act(async () => write.resolve(acknowledgement('Old draft')));
    expect(field().value).toBe('Replacement draft');
    expect(saved).not.toHaveBeenCalled();
    expect(closed).not.toHaveBeenCalled();
});

test('a completion callback failure cannot repeat the acknowledged mutation', async () => {
    await render();
    requestMock.mockResolvedValueOnce(acknowledgement());
    saved.mockImplementationOnce(() => {
        throw new Error('Local completion failed');
    });
    await type('New name');
    await click(button());
    expect(mount.textContent).toContain('could not be applied');
    expect(closed).not.toHaveBeenCalled();
    await click(button());
    expect(saved).toHaveBeenCalledTimes(1);
    expect(requestMock).toHaveBeenCalledTimes(2);
});

test('saved-name selection uses a present nonblank option and rejects a missing option', async () => {
    requestMock.mockResolvedValueOnce(
        authorProfileRow({
            aliases: [
                { name: '', type: '' },
                { name: 'Saved name', type: 'opaque-v9' },
            ],
        }),
    );
    await render();
    await click(field('#author-display-existing'));
    const select = mount.querySelector('select');
    if (!select) throw new Error('Missing saved names');
    expect(select.value).toBe('Saved name');
    await act(async () => {
        select.value = 'Missing name';
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
    expect(button().disabled).toBe(true);
    await act(async () => {
        select.value = 'Saved name';
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await click(button());
    expect(saved).toHaveBeenCalledWith('Saved name');
    expect(requestMock).toHaveBeenCalledTimes(1);
});

test('an unavailable aliases read cannot turn a new name into full-set replacement', async () => {
    requestMock.mockRejectedValueOnce(new Error('Read unavailable'));
    await render();
    expect(mount.textContent).toContain('Saved names could not be loaded');
    requestMock.mockResolvedValueOnce(acknowledgement());
    await type('New name');
    await click(button());
    expect(requestMock).toHaveBeenLastCalledWith(
        expect.objectContaining({
            method: 'POST',
            data: {
                expected_user_id: 17,
                author_id: 41,
                alias: { name: 'New name', type: 'pseudonym' },
            },
        }),
    );
    expect(saved).toHaveBeenCalledWith('New name');
});
