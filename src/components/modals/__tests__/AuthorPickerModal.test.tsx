import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import AuthorPickerModal from '../AuthorPickerModal';
import type { AuthorSelection } from '../../../utils/authorRecords';
import { authorRow } from '../test-fixtures/bookLookupFixtures';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing AuthorPickerModal fixture value.');
    return value;
}

const mockSettings = { is_logged_in: true, user_id: 17, rest_nonce: 'author-test-session' };
let mockCreation: {
    onClose: () => void;
    onSuccess: (value: unknown) => void;
    initialName: string;
} | null;
let mockCreatedValue: unknown;
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({
        isOpen,
        children,
        onClose,
        trapFocus,
    }: {
        isOpen: boolean;
        children: ReactNode;
        onClose: () => void;
        trapFocus: boolean;
    }) =>
        isOpen ? (
            <section data-trap-focus={trapFocus}>
                <button type="button" onClick={onClose}>
                    Close picker
                </button>
                {children}
            </section>
        ) : null,
}));
jest.mock('../EditAuthorModal', () => ({
    __esModule: true,
    default: (props: NonNullable<typeof mockCreation>) => {
        mockCreation = props;
        return (
            <section data-create-name={props.initialName}>
                <button type="button" onClick={props.onClose}>
                    Cancel profile
                </button>
                <button
                    type="button"
                    onClick={() => {
                        props.onSuccess(mockCreatedValue);
                        props.onClose();
                    }}
                >
                    Save profile
                </button>
            </section>
        );
    },
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock = apiFetch as unknown as jest.Mock<
    (options: {
        path: string;
        signal: AbortSignal;
        headers: Record<string, string>;
    }) => Promise<unknown>
>;
const selected = jest.fn<(value: AuthorSelection) => void>();
const closed = jest.fn<() => void>();
const submitted = jest.fn<(event: React.FormEvent) => void>();
const originalSettings = window.freeLibrarySettings;
let root: Root;
let mount: HTMLDivElement;
let mounted: boolean;
let props: { isOpen: boolean; selectionScope: string; initialSearchTerm: string };

const render = async (changes: Partial<typeof props> = {}) => {
    props = { ...props, ...changes };
    await act(async () =>
        root.render(
            <form onSubmit={submitted}>
                <AuthorPickerModal {...props} onSelect={selected} onClose={closed} />
            </form>,
        ),
    );
};
const button = (label: string) => {
    const found = Array.from(mount.querySelectorAll('button')).find(
        (node) => node.textContent?.trim() === label,
    );
    if (!found) throw new Error(`Missing button: ${label}`);
    return found;
};
const rowButton = (name: string) => {
    const found = Array.from(mount.querySelectorAll('button')).find((node) =>
        node.textContent?.startsWith(name),
    );
    if (!found) throw new Error(`Missing author: ${name}`);
    return found;
};
const click = async (label: string) => act(async () => button(label).click());
const fill = async (value: string) =>
    act(async () => {
        const input = mount.querySelector('input')!;
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input,
            value,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
const advance = async (milliseconds = 250) =>
    act(async () => {
        jest.advanceTimersByTime(milliseconds);
    });
const search = async (name = 'Ada') => {
    await fill(name);
    await advance();
};
const deferred = () => {
    let resolve!: (value: unknown) => void;
    let reject!: (reason: unknown) => void;
    const promise = new Promise<unknown>((yes, no) => {
        resolve = yes;
        reject = no;
    });
    return { promise, resolve, reject };
};

beforeEach(() => {
    jest.useFakeTimers();
    jest.clearAllMocks();
    Object.assign(mockSettings, {
        is_logged_in: true,
        user_id: 17,
        rest_nonce: 'author-test-session',
    });
    window.freeLibrarySettings = { ...originalSettings, ...mockSettings } as NonNullable<
        typeof originalSettings
    >;
    fetchMock.mockResolvedValue([]);
    mockCreation = null;
    mockCreatedValue = authorRow('Created author', '31');
    props = { isOpen: true, selectionScope: 'item-23', initialSearchTerm: '' };
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
    mounted = true;
});
afterEach(() => {
    if (mounted) act(() => root.unmount());
    mount.remove();
    window.freeLibrarySettings = originalSettings;
    jest.clearAllTimers();
    jest.useRealTimers();
});

describe('author picker read and selection ownership', () => {
    it('preserves explicit one-character custom names without claiming that a search found no match', async () => {
        await render();
        await fill('X');
        await advance();
        expect(fetchMock).not.toHaveBeenCalled();
        expect(mount.textContent).not.toContain('No authors found.');
        await click('Quick Add (X)');
        expect(selected).toHaveBeenCalledWith({ id: 0, name: 'X', author_type: 'custom' });
    });

    it('says what tells people of one name apart', async () => {
        fetchMock.mockResolvedValue([
            {
                ...authorRow('Ada Quill', 31),
                date_of_birth: '1861',
                aliases: [{ name: 'A. Quill', type: 'custom' }, { name: 7 }],
                certainty_note: 'Signed so in one volume.',
            },
            { ...authorRow('Ada Quill', 32), date_of_birth: null, aliases: [] },
        ]);
        await render();
        await fill('Ada Quill');
        await advance();
        expect(mount.textContent).toContain(
            '1861– · Also known as: A. Quill · Signed so in one volume.',
        );
        expect(mount.textContent?.match(/Also known as/g)).toHaveLength(1);
    });

    it('can open a detailed custom profile with a one-character name', async () => {
        await render();
        await fill('X');
        await click('Add with Details');
        expect(mockCreation?.initialName).toBe('X');
        expect(fetchMock).not.toHaveBeenCalled();
        await click('Cancel profile');
        expect(mount.textContent).not.toContain('Searching...');
        await click('Add with Details');
        expect(mockCreation?.initialName).toBe('X');
    });

    it('can explicitly search a one-character name after an unverifiable creation response', async () => {
        mockCreatedValue = { name: 'Incomplete response' };
        fetchMock.mockResolvedValue([authorRow('X', 31)]);
        await render();
        await fill('X');
        await click('Add with Details');
        await click('Save profile');
        expect(fetchMock).not.toHaveBeenCalled();
        await click('Retry search');
        await advance();
        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(required(fetchMock.mock.calls[0])[0].path).toBe('authors?search=X&per_page=10');
        await act(async () => rowButton('X').click());
        expect(selected).toHaveBeenCalledWith(expect.objectContaining({ id: 31 }));
    });

    it('keeps idle distinct from empty and coalesces rapid query changes into one request', async () => {
        await render();
        expect(mount.textContent).toContain('Enter at least two characters');
        expect(mount.textContent).not.toContain('No authors found.');
        expect(mount.textContent).not.toContain('Quick Add');
        await fill('Ad');
        await advance(200);
        await fill('Ada');
        await advance(249);
        expect(fetchMock).not.toHaveBeenCalled();
        await advance(1);
        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(required(fetchMock.mock.calls[0])[0]).toMatchObject({
            path: 'authors?search=Ada&per_page=10',
            headers: { 'X-WP-Nonce': mockSettings.rest_nonce },
        });
        expect(mount.textContent).toContain('No authors found.');
        expect(mount.querySelector('section')?.getAttribute('data-trap-focus')).toBe('true');
    });

    it('keeps failed reads unavailable, redacts errors and retries only the current query', async () => {
        fetchMock
            .mockRejectedValueOnce(new Error('Private database detail'))
            .mockResolvedValueOnce([]);
        await render();
        await search();
        expect(mount.textContent).toContain('Authors could not be loaded.');
        expect(mount.textContent).not.toContain('Private database detail');
        expect(mount.textContent).not.toContain('No authors found.');
        expect(mount.textContent).not.toContain('Quick Add');
        await click('Retry search');
        await advance();
        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(required(fetchMock.mock.calls[1])[0].path).toBe('authors?search=Ada&per_page=10');
        expect(mount.textContent).toContain('Quick Add');
    });

    it.each([{}, [authorRow(), authorRow()], [authorRow(), { id: 'bad', name: 'Partial' }]])(
        'refuses malformed pages without partial selection %#',
        async (reply) => {
            fetchMock.mockResolvedValue(reply);
            await render();
            await search();
            expect(mount.textContent).toContain('Authors could not be loaded.');
            expect(mount.textContent).not.toContain('Doe, 李');
            expect(mount.textContent).not.toContain('Quick Add');
            expect(selected).not.toHaveBeenCalled();
        },
    );

    it('selects a public projection once with canonical IDs, without submitting the surrounding form', async () => {
        fetchMock.mockResolvedValue([
            { ...authorRow('Ada <literal>'), author_type: undefined, photo_url: false },
        ]);
        await render();
        await search();
        expect(mount.textContent).toContain('Author profile');
        expect(mount.querySelector('literal')).toBeNull();
        const choice = rowButton('Ada <literal>');
        await act(async () => {
            choice.click();
            choice.click();
        });
        expect(selected).toHaveBeenCalledTimes(1);
        expect(selected).toHaveBeenCalledWith(
            expect.objectContaining({
                id: 11,
                name: 'Ada <literal>',
                photo_url: '',
            }),
        );
        expect(required(selected.mock.calls[0])[0]).not.toHaveProperty('author_type');
        expect(closed).toHaveBeenCalledTimes(1);
        expect(submitted).not.toHaveBeenCalled();
    });

    it('quick-adds an explicitly named custom author only after a successful empty read', async () => {
        await render();
        await search('  A new author  ');
        const quick = Array.from(mount.querySelectorAll('button')).find((node) =>
            node.textContent?.includes('Quick Add'),
        )!;
        await act(async () => {
            quick.click();
            quick.click();
        });
        expect(selected).toHaveBeenCalledTimes(1);
        expect(selected).toHaveBeenCalledWith({
            id: 0,
            name: 'A new author',
            author_type: 'custom',
        });
        expect(submitted).not.toHaveBeenCalled();
    });

    it('aborts old reads and ignores late results while the newer request stays busy', async () => {
        const old = deferred();
        const fresh = deferred();
        fetchMock.mockReturnValueOnce(old.promise).mockReturnValueOnce(fresh.promise);
        await render();
        await search('Ada');
        await search('Bert');
        expect(required(fetchMock.mock.calls[0])[0].signal.aborted).toBe(true);
        await act(async () => old.resolve([authorRow('Old Ada')]));
        expect(mount.textContent).toContain('Searching...');
        expect(mount.textContent).not.toContain('Old Ada');
        await act(async () => fresh.resolve([authorRow('Bert', 12)]));
        expect(mount.textContent).toContain('Bert');
    });

    it('clears delivered results and cancels queued or pending work on a short query', async () => {
        const old = deferred();
        fetchMock.mockReturnValueOnce(old.promise);
        await render();
        await search();
        await fill('A');
        expect(required(fetchMock.mock.calls[0])[0].signal.aborted).toBe(true);
        await act(async () => old.resolve([authorRow('Old author')]));
        expect(mount.textContent).toContain('Enter at least two characters');
        expect(mount.textContent).not.toContain('Old author');
        await fill('Queued');
        await fill('');
        await advance();
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('handles whitespace-only query changes without leaving a cancelled search busy', async () => {
        await render();
        await fill('Ada');
        await fill('Ada ');
        await advance();
        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(mount.textContent).toContain('Quick Add');
    });

    it('synchronously invalidates close, then isolates a fresh reopen from the old request', async () => {
        const old = deferred();
        const fresh = deferred();
        fetchMock.mockReturnValueOnce(old.promise).mockReturnValueOnce(fresh.promise);
        await render();
        await search();
        await click('Close picker');
        expect(required(fetchMock.mock.calls[0])[0].signal.aborted).toBe(true);
        await render({ isOpen: false });
        await render({ isOpen: true, initialSearchTerm: 'Bert' });
        await advance();
        await act(async () => old.reject(new Error('Old failure')));
        expect(mount.textContent).toContain('Searching...');
        await act(async () => fresh.resolve([authorRow('Bert', 12)]));
        expect(mount.textContent).toContain('Bert');
    });

    it('does not dispatch a queued request after close or unmount', async () => {
        await render();
        await fill('Queued');
        await click('Close picker');
        await advance();
        expect(fetchMock).not.toHaveBeenCalled();
        await render({ isOpen: false });
        await render({ isOpen: true });
        await fill('Queued again');
        act(() => root.unmount());
        mounted = false;
        await advance();
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('replaces the editor target and refuses old rows before accepting a fresh read', async () => {
        fetchMock
            .mockResolvedValueOnce([authorRow('Old author')])
            .mockResolvedValueOnce([authorRow('Fresh author', 12)]);
        await render({ initialSearchTerm: 'Author' });
        await advance();
        await render({ selectionScope: 'item-24' });
        expect(mount.textContent).not.toContain('Old author');
        await advance();
        await act(async () => rowButton('Fresh author').click());
        expect(selected).toHaveBeenCalledWith(expect.objectContaining({ id: 12 }));
    });

    it.each(['user_id', 'rest_nonce', 'is_logged_in'] as const)(
        'refuses a delivered selection after live %s changes without a React render',
        async (field) => {
            fetchMock.mockResolvedValue([authorRow('Ada')]);
            await render();
            await search();
            window.freeLibrarySettings = {
                ...window.freeLibrarySettings,
                [field]: field === 'user_id' ? 99 : field === 'rest_nonce' ? 'replacement' : false,
            } as NonNullable<typeof originalSettings>;
            await act(async () => rowButton('Ada').click());
            expect(selected).not.toHaveBeenCalled();
            expect(closed).not.toHaveBeenCalled();
        },
    );

    it('aborts on a rendered principal change and dispatches only with the new session headers', async () => {
        const old = deferred();
        fetchMock.mockReturnValueOnce(old.promise).mockResolvedValueOnce([authorRow('Fresh')]);
        await render({ initialSearchTerm: 'Author' });
        await advance();
        Object.assign(mockSettings, { user_id: 99, rest_nonce: 'new-session' });
        window.freeLibrarySettings = {
            ...window.freeLibrarySettings,
            ...mockSettings,
        } as NonNullable<typeof originalSettings>;
        await render();
        await advance();
        expect(required(fetchMock.mock.calls[0])[0].signal.aborted).toBe(true);
        expect(required(fetchMock.mock.calls[1])[0].headers).toEqual({
            'X-WP-Nonce': 'new-session',
        });
        await act(async () => old.resolve([authorRow('Old')]));
        expect(mount.textContent).toContain('Fresh');
        expect(mount.textContent).not.toContain('Old');
    });

    it('turns an in-flight credential change into an unavailable result instead of a stuck search', async () => {
        const pending = deferred();
        fetchMock.mockReturnValueOnce(pending.promise);
        await render();
        await search();
        window.freeLibrarySettings = {
            ...window.freeLibrarySettings,
            rest_nonce: 'changed-session',
        } as NonNullable<typeof originalSettings>;
        await act(async () => pending.resolve([authorRow('Stale author')]));
        expect(mount.textContent).toContain('Authors could not be loaded.');
        expect(mount.textContent).not.toContain('Searching...');
        expect(mount.textContent).not.toContain('Stale author');
        expect(selected).not.toHaveBeenCalled();
    });

    it('fails closed when a current authenticated principal is unavailable', async () => {
        mockSettings.is_logged_in = false;
        window.freeLibrarySettings = {
            ...window.freeLibrarySettings,
            ...mockSettings,
        } as NonNullable<typeof originalSettings>;
        await render({ initialSearchTerm: 'Author' });
        await advance();
        expect(fetchMock).not.toHaveBeenCalled();
        expect(mount.textContent).toContain('Authors could not be loaded.');
    });

    it('keeps nested creation tied to its exact owner and ignores a callback after cancellation', async () => {
        await render();
        await search('First name');
        await click('Add with Details');
        const first = mockCreation!;
        expect(mount.textContent).not.toContain('Close picker');
        expect(first.initialName).toBe('First name');
        await click('Cancel profile');
        await advance();
        await click('Add with Details');
        await act(async () => first.onSuccess(authorRow('Stale created author', 22)));
        expect(selected).not.toHaveBeenCalled();
        expect(mount.textContent).toContain('Save profile');
        await click('Save profile');
        expect(selected).toHaveBeenCalledTimes(1);
        expect(selected).toHaveBeenCalledWith(
            expect.objectContaining({ id: 31, name: 'Created author' }),
        );
    });

    it('refuses a nested creation callback after an editor change or unmount', async () => {
        await render();
        await search();
        await click('Add with Details');
        const old = mockCreation!;
        await render({ selectionScope: 'new-target' });
        expect(mount.textContent).not.toContain('Save profile');
        await act(async () => old.onSuccess(authorRow('Wrong target')));
        expect(selected).not.toHaveBeenCalled();
        await search('Another');
        await click('Add with Details');
        const afterUnmount = mockCreation!;
        act(() => root.unmount());
        mounted = false;
        await act(async () => afterUnmount.onSuccess(authorRow('Gone')));
        expect(selected).not.toHaveBeenCalled();
    });

    it('refuses an unverifiable create response and offers a read retry without another write', async () => {
        mockCreatedValue = { name: 'Incomplete response' };
        await render();
        await search();
        await click('Add with Details');
        await click('Save profile');
        expect(selected).not.toHaveBeenCalled();
        expect(mount.textContent).toContain('Author details could not be verified.');
        expect(mount.textContent).not.toContain('Save profile');
        await click('Retry search');
        await advance();
        expect(fetchMock.mock.calls.map(([options]) => options.path)).toEqual([
            'authors?search=Ada&per_page=10',
            'authors?search=Ada&per_page=10',
        ]);
    });
});
