import { act, type ComponentProps, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import { libraryRestTransport } from '../../../utils/libraryRestTransport';
import EditAuthorModal from '../EditAuthorModal';
import type { AuthorProfileResult } from '../authorProfileDraft';
import type ImageUploader from '../../form/ImageUploader';
import { authorProfileRow } from '../test-fixtures/authorProfileFixtures';
import { authorRow } from '../test-fixtures/bookLookupFixtures';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing EditAuthorModal fixture value.');
    return value;
}

const mockSettings = {
    is_logged_in: true,
    user_id: 17,
    rest_nonce: 'profile-test-session',
    rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
};
let mockPhoto: ComponentProps<typeof ImageUploader> | null;
let mockUser: { onSelect: (value: unknown) => void } | null;
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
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
                    Close profile
                </button>
                {children}
            </section>
        ) : null,
}));
jest.mock('../../form/ImageUploader', () => ({
    __esModule: true,
    default: (props: NonNullable<typeof mockPhoto>) => {
        mockPhoto = props;
        return <div data-photo-url={props.imageUrl} />;
    },
}));
jest.mock('../../form/UserAutocomplete', () => ({
    __esModule: true,
    default: (props: NonNullable<typeof mockUser>) => {
        mockUser = props;
        return <div data-user-picker />;
    },
}));
jest.mock('../../form/RichTextEditor', () => ({
    __esModule: true,
    default: ({
        value,
        onChange,
        ariaLabel,
    }: {
        value: string;
        onChange: (value: string) => void;
        ariaLabel: string;
    }) => (
        <textarea
            aria-label={ariaLabel}
            value={value}
            onChange={(event) => onChange(event.target.value)}
        />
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
const selected = jest.fn<(value: AuthorProfileResult) => void>();
const closed = jest.fn<() => void>();
const submitted = jest.fn<(event: React.FormEvent) => void>();
const originalSettings = window.freeLibrarySettings;
let root: Root;
let mount: HTMLDivElement;
let mounted: boolean;
let props: Omit<ComponentProps<typeof EditAuthorModal>, 'onClose'>;
const render = async (changes: Partial<typeof props> = {}) => {
    props = { ...props, ...changes };
    await act(async () =>
        root.render(
            <form onSubmit={submitted}>
                <EditAuthorModal {...props} onClose={closed} />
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
const click = async (label: string) => act(async () => button(label).click());
const fill = async (id: string, value: string) =>
    act(async () => {
        const input = mount.querySelector<HTMLInputElement>(`#${id}`)!;
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input,
            value,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
const writes = () =>
    requestMock.mock.calls
        .map(([options]) => options)
        .filter((options) => options.method !== 'GET');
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
    transportMock.mockReset().mockImplementation(mockTransport);
    jest.clearAllMocks();
    Object.assign(mockSettings, {
        is_logged_in: true,
        user_id: 17,
        rest_nonce: 'profile-test-session',
        rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
    });
    (mockSettings as { installation?: unknown }).installation = undefined;
    window.freeLibrarySettings = {
        ...originalSettings,
        ...mockSettings,
    } as unknown as NonNullable<typeof originalSettings>;
    mockPhoto = null;
    mockUser = null;
    requestMock.mockReset().mockResolvedValue(authorProfileRow());
    props = {
        isOpen: true,
        authorSlug: 'author-41',
        editorScope: 'profile-41',
        onSuccess: selected,
    };
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
    mounted = true;
});
afterEach(() => {
    if (mounted) act(() => root.unmount());
    mount.remove();
    window.freeLibrarySettings = originalSettings;
});

describe('author profile required hydration and editor ownership', () => {
    it.each(['reject', 'partial', 'aliases', 'wrapped-error'])(
        'does not expose a writable blank draft after a %s read',
        async (fault) => {
            if (fault === 'reject')
                requestMock.mockRejectedValueOnce(new Error('private SQL diagnostic'));
            else
                requestMock.mockResolvedValueOnce(
                    fault === 'partial'
                        ? { id: 41 }
                        : fault === 'aliases'
                          ? authorProfileRow({ aliases: null })
                          : { code: 'db_error', data: { status: 500 } },
                );
            await render();
            expect(mount.querySelector('fieldset')).toBeNull();
            expect(mount.querySelector('input')).toBeNull();
            expect(mount.querySelector('[role="alert"]')?.textContent).toBe(
                'The author profile could not be loaded. Please try again.',
            );
            expect(mount.textContent).not.toContain('private SQL');
            expect(writes()).toHaveLength(0);
            requestMock.mockResolvedValueOnce(authorProfileRow());
            await click('Retry loading profile');
            expect(mount.querySelector<HTMLInputElement>('#edit-author-display-name')?.value).toBe(
                'Doe, 李',
            );
            expect(mount.querySelector('section')?.dataset.trapFocus).toBe('true');
            expect(required(requestMock.mock.calls[0])[0].headers).toEqual({
                'X-WP-Nonce': mockSettings.rest_nonce,
            });
        },
    );

    it('aborts and ignores an older author load when the target changes', async () => {
        const old = deferred();
        requestMock.mockReturnValueOnce(old.promise);
        await render();
        const request = required(requestMock.mock.calls[0])[0];
        requestMock.mockResolvedValueOnce(
            authorProfileRow({ id: 42, slug: 'author-42', name: 'New author' }),
        );
        await render({ authorSlug: 'author-42' });
        expect(request.signal?.aborted).toBe(true);
        await act(async () => old.resolve(authorProfileRow()));
        expect(mount.querySelector<HTMLInputElement>('#edit-author-display-name')?.value).toBe(
            'New author',
        );
        expect(selected).not.toHaveBeenCalled();
    });

    it.each(['close', 'context', 'principal', 'nonce', 'endpoint'])(
        'owns pending hydration across %s changes',
        async (change) => {
            const old = deferred();
            requestMock.mockReturnValueOnce(old.promise);
            await render();
            const request = required(requestMock.mock.calls[0])[0];
            if (change === 'close') {
                await render({ isOpen: false });
                await render({ isOpen: true });
            } else if (change === 'context') await render({ editorScope: 'another-route' });
            else {
                Object.assign(
                    mockSettings,
                    change === 'principal'
                        ? { user_id: 18 }
                        : change === 'endpoint'
                          ? { rest_url: `${window.location.origin}/fresh/wp-json/free-library/v1/` }
                          : { rest_nonce: 'fresh-session' },
                );
                window.freeLibrarySettings = { ...window.freeLibrarySettings!, ...mockSettings };
                await render();
            }
            expect(request.signal?.aborted).toBe(true);
            await fill('edit-author-display-name', 'Current draft');
            await act(async () => old.resolve(authorProfileRow({ name: 'Stale author' })));
            expect(mount.querySelector<HTMLInputElement>('#edit-author-display-name')?.value).toBe(
                'Current draft',
            );
            expect(selected).not.toHaveBeenCalled();
        },
    );

    it('encodes stored percent-escaped Unicode slugs once for the HTTP route', async () => {
        const slug = 'native-%e6%b1%89';
        requestMock.mockResolvedValueOnce(authorProfileRow({ slug }));
        await render({ authorSlug: slug });
        expect(required(requestMock.mock.calls[0])[0].path).toBe(
            'authors/native-%25e6%25b1%2589?context=edit',
        );
        requestMock.mockResolvedValueOnce(authorRow('Saved', 41));
        await click('Save Changes');
        expect(required(writes()[0]).path).toBe('authors/native-%25e6%25b1%2589');
    });

    it('does not issue reads or offer editing without a current authenticated session', async () => {
        window.freeLibrarySettings = { ...window.freeLibrarySettings!, rest_nonce: 'different' };
        await render();
        expect(requestMock).not.toHaveBeenCalled();
        expect(mount.querySelector('fieldset')).toBeNull();
        expect(mount.textContent).toContain('Your session is unavailable.');
    });

    it('requires structured components instead of using a cached plain-name fallback', async () => {
        await render({ authorSlug: undefined, initialName: 'Cached plain name' });
        const toggle = mount.querySelector<HTMLInputElement>('#edit-author-use-structured');
        expect(toggle).not.toBeNull();
        await act(async () => toggle!.click());
        await click('Save Changes');
        expect(writes()).toHaveLength(0);
        expect(mount.textContent).toContain('An author name is required.');
        expect(button('Save Changes').disabled).toBe(false);
        await fill('edit-author-first-name', 'Ada');
        requestMock.mockResolvedValueOnce(authorRow('Ada', '77'));
        await click('Save Changes');
        expect(writes()).toHaveLength(1);
        expect(required(writes()[0]).data).toMatchObject({
            is_structured: true,
            first_name: 'Ada',
        });
        expect(selected).toHaveBeenCalledWith(expect.objectContaining({ id: 77, name: 'Ada' }));
    });

    it('retires guessed structured names for new profiles and keeps all buttons out of the enclosing form', async () => {
        await render({ authorSlug: undefined, initialName: 'de la Cruz, 李; a collective' });
        expect(requestMock).not.toHaveBeenCalled();
        expect(mount.querySelector<HTMLInputElement>('#edit-author-display-name')?.value).toBe(
            'de la Cruz, 李; a collective',
        );
        expect(mount.querySelector<HTMLInputElement>('#edit-author-use-structured')?.checked).toBe(
            false,
        );
        await click('Organization');
        await click('Person');
        expect(
            Array.from(mount.querySelectorAll('button')).every((node) => node.type === 'button'),
        ).toBe(true);
        expect(submitted).not.toHaveBeenCalled();
    });
});

describe('one author save attempt and uncertain completion', () => {
    it('refuses a profile write after endpoint drift under the same login and nonce', async () => {
        await render({ authorSlug: undefined, initialName: 'An original name' });
        window.freeLibrarySettings = {
            ...window.freeLibrarySettings!,
            rest_url: `${window.location.origin}/another/wp-json/free-library/v1/`,
        };
        await click('Save Changes');
        expect(writes()).toHaveLength(0);
        expect(selected).not.toHaveBeenCalled();
        expect(mount.textContent).toContain('The session changed.');
    });

    it('cannot apply a profile acknowledgement after endpoint drift', async () => {
        await render();
        const saving = deferred();
        requestMock.mockReturnValueOnce(saving.promise);
        await click('Save Changes');
        window.freeLibrarySettings = {
            ...window.freeLibrarySettings!,
            rest_url: `${window.location.origin}/another/wp-json/free-library/v1/`,
        };
        await act(async () => saving.resolve(authorRow('Saved', 41)));
        expect(selected).not.toHaveBeenCalled();
        expect(closed).not.toHaveBeenCalled();
        expect(writes()).toHaveLength(1);
        expect(mount.textContent).toContain('The session changed.');
    });

    it('dispatches one create synchronously and admits one canonical acknowledgement', async () => {
        await render({ authorSlug: undefined, initialName: 'A literal name' });
        const saving = deferred();
        requestMock.mockReturnValueOnce(saving.promise);
        await act(async () => {
            button('Save Changes').click();
            button('Save Changes').click();
        });
        expect(writes()).toHaveLength(1);
        expect(required(writes()[0])).toMatchObject({
            path: 'authors',
            method: 'POST',
            headers: { 'X-WP-Nonce': mockSettings.rest_nonce },
            data: { name: 'A literal name', is_structured: false, first_name: '', last_name: '' },
        });
        expect(mount.querySelector('fieldset')?.disabled).toBe(true);
        expect(button('Cancel').disabled).toBe(true);
        await act(async () => saving.resolve(authorRow('A literal name', '77')));
        expect(selected).toHaveBeenCalledTimes(1);
        expect(selected).toHaveBeenCalledWith(
            expect.objectContaining({ id: 77, name: 'A literal name' }),
        );
        expect(closed).toHaveBeenCalledTimes(1);
        await click('Save Changes');
        expect(writes()).toHaveLength(1);
    });

    it('keeps every close path shut while saving, then lets Cancel close after a failure', async () => {
        await render();
        const saving = deferred();
        requestMock.mockReturnValueOnce(saving.promise);
        await click('Save Changes');
        expect(button('Cancel').disabled).toBe(true);
        await click('Cancel');
        await click('Close profile');
        expect(closed).not.toHaveBeenCalled();
        await act(async () => saving.reject(new Error('network down')));
        expect(button('Cancel').disabled).toBe(false);
        await click('Cancel');
        expect(closed).toHaveBeenCalledTimes(1);
    });

    it.each(['network', 'server', 'photo', 'malformed', 'wrong-identity'])(
        'retains the draft and blocks a blind repeat after %s uncertainty',
        async (kind) => {
            await render();
            await fill('edit-author-display-name', 'Edited draft');
            if (kind === 'network')
                requestMock.mockRejectedValueOnce(
                    new Error('https://user:secret@private.invalid/sql'),
                );
            else if (kind === 'server')
                requestMock.mockRejectedValueOnce({ code: 'db_error', data: { status: 500 } });
            else if (kind === 'photo')
                requestMock.mockRejectedValueOnce({
                    code: 'photo_conflict',
                    data: { status: 409 },
                });
            else
                requestMock.mockResolvedValueOnce(
                    kind === 'malformed' ? { id: 41 } : authorRow('Other', 42),
                );
            await click('Save Changes');
            expect(mount.querySelector<HTMLInputElement>('#edit-author-display-name')?.value).toBe(
                'Edited draft',
            );
            expect(mount.querySelector('[role="alert"]')?.textContent).toContain(
                'Saving this profile could not be confirmed.',
            );
            expect(mount.textContent).not.toContain('private.invalid');
            expect(button('Save Changes').disabled).toBe(true);
            expect(mount.querySelector('fieldset')?.disabled).toBe(true);
            await click('Save Changes');
            expect(writes()).toHaveLength(1);
            expect(selected).not.toHaveBeenCalled();
        },
    );

    it('allows correction and a new attempt after the exact known pre-write name refusal', async () => {
        await render();
        requestMock.mockRejectedValueOnce({
            code: 'rest_author_name_required',
            data: { status: 400 },
        });
        await click('Save Changes');
        expect(button('Save Changes').disabled).toBe(false);
        await fill('edit-author-display-name', 'Corrected');
        requestMock.mockResolvedValueOnce(authorRow('Corrected', 41));
        await click('Save Changes');
        expect(writes()).toHaveLength(2);
        expect(selected).toHaveBeenCalledTimes(1);
    });

    it('does not treat a mismatched HTTP status as a safe pre-write refusal', async () => {
        await render();
        transportMock.mockResolvedValueOnce(
            httpReply({ code: 'rest_author_name_required', data: { status: 400 } }, 500),
        );
        await click('Save Changes');
        expect(mount.textContent).toContain('Saving this profile could not be confirmed.');
        expect(button('Save Changes').disabled).toBe(true);
        await click('Save Changes');
        expect(
            transportMock.mock.calls.filter(([options]) => options.method !== 'GET'),
        ).toHaveLength(1);
        expect(selected).not.toHaveBeenCalled();
    });

    it('keeps a refused session blocked even if the bootstrap credentials are restored', async () => {
        await render();
        window.freeLibrarySettings = { ...window.freeLibrarySettings!, rest_nonce: 'drifted' };
        await click('Save Changes');
        expect(writes()).toHaveLength(0);
        expect(mount.textContent).toContain('The session changed.');
        window.freeLibrarySettings = { ...window.freeLibrarySettings!, ...mockSettings };
        await click('Save Changes');
        expect(writes()).toHaveLength(0);
        expect(selected).not.toHaveBeenCalled();
        expect(closed).not.toHaveBeenCalled();
        expect(button('Save Changes').disabled).toBe(true);
        expect(mount.textContent).toContain('The session changed.');
    });

    it.each(['close', 'target', 'context', 'principal', 'nonce', 'endpoint'])(
        'never applies a completed write to a fresh editor after %s changes',
        async (change) => {
            await render();
            const pending = deferred();
            requestMock.mockReturnValueOnce(pending.promise);
            await click('Save Changes');
            if (change === 'close') {
                await render({ isOpen: false });
                await render({ isOpen: true });
            } else if (change === 'target') {
                requestMock.mockResolvedValueOnce(authorProfileRow({ id: 42, slug: 'author-42' }));
                await render({ authorSlug: 'author-42' });
            } else if (change === 'context') await render({ editorScope: 'fresh-context' });
            else {
                Object.assign(
                    mockSettings,
                    change === 'principal'
                        ? { user_id: 18 }
                        : change === 'endpoint'
                          ? { rest_url: `${window.location.origin}/fresh/wp-json/free-library/v1/` }
                          : { rest_nonce: 'fresh-session' },
                );
                window.freeLibrarySettings = { ...window.freeLibrarySettings!, ...mockSettings };
                await render();
            }
            await fill('edit-author-display-name', 'Fresh draft');
            await act(async () => pending.resolve(authorRow('Old saved', 41)));
            expect(selected).not.toHaveBeenCalled();
            expect(closed).not.toHaveBeenCalled();
            expect(mount.querySelector<HTMLInputElement>('#edit-author-display-name')?.value).toBe(
                'Fresh draft',
            );
            expect(button('Save Changes').disabled).toBe(false);
        },
    );

    it('uses the latest completion callback for the same editor lifetime', async () => {
        await render();
        const pending = deferred();
        requestMock.mockReturnValueOnce(pending.promise);
        await click('Save Changes');
        const fresh = jest.fn<(value: AuthorProfileResult) => void>();
        await render({ onSuccess: fresh });
        await act(async () => pending.resolve(authorRow('Saved', 41)));
        expect(selected).not.toHaveBeenCalled();
        expect(fresh).toHaveBeenCalledTimes(1);
    });

    it('does not repeat a confirmed write when its completion callback throws', async () => {
        selected.mockImplementationOnce(() => {
            throw new Error('private view failure');
        });
        await render();
        requestMock.mockResolvedValueOnce(authorRow('Saved', 41));
        await click('Save Changes');
        expect(mount.textContent).toContain(
            'The profile was saved, but the view could not be refreshed.',
        );
        expect(mount.textContent).not.toContain('private view failure');
        expect(button('Save Changes').disabled).toBe(true);
        await click('Save Changes');
        expect(writes()).toHaveLength(1);
        expect(closed).not.toHaveBeenCalled();
    });
});

describe('canonical biography and optional author media', () => {
    it('keeps canonical stored bio and opaque aliases in the full edit payload', async () => {
        requestMock.mockResolvedValueOnce(
            authorProfileRow({
                author_type: 'network',
                network_user_id: 12,
                network_user_name: 'Linked',
                network_user_avatar: 'https://example.invalid/known.jpg',
            }),
        );
        requestMock.mockRejectedValueOnce(new Error('optional preview failed'));
        await render();
        expect(mount.querySelector('img')?.src).toBe('https://example.invalid/known.jpg');
        requestMock.mockResolvedValueOnce(authorRow('Saved', 41));
        await click('Save Changes');
        expect(required(writes()[0]).data).toMatchObject({
            bio: '<p>Canonical stored biography.</p>',
            aliases: [{ name: 'An earlier name', type: 'former-name-v9' }],
            network_user_id: 12,
            override_bio: false,
        });
    });

    it('names each alias removal by the alias it removes', async () => {
        await render();
        const remove = Array.from(mount.querySelectorAll('button')).find(
            (node) => node.textContent?.trim() === '×',
        );
        expect(remove?.getAttribute('aria-label')).toBe('Remove alias An earlier name');
    });

    it('applies valid photo pairs atomically and ignores a late media callback from a closed editor', async () => {
        await render();
        const old = mockPhoto!;
        await act(async () => mockPhoto!.onSelect(19, 'javascript:bad'));
        expect(mockPhoto!.imageUrl).toBeUndefined();
        expect(mount.textContent).toContain('The selected photo could not be verified.');
        requestMock.mockResolvedValueOnce(authorRow('Saved without a photo', 41));
        await click('Save Changes');
        expect(required(writes()[0]).data).toMatchObject({ photo_id: 0, photo_path: '' });
        await render({ isOpen: false });
        await render({ isOpen: true });
        await act(async () => mockPhoto!.onSelect(19, 'https://example.invalid/selected.jpg'));
        expect(mockPhoto!.imageUrl).toBe('https://example.invalid/selected.jpg');
        requestMock.mockResolvedValueOnce(authorRow('Saved with a photo', 41));
        await click('Save Changes');
        expect(required(writes()[1]).data).toMatchObject({ photo_id: 19, photo_path: '' });
        await render({ isOpen: false });
        await render({ isOpen: true });
        await act(async () => old.onSelect(99, 'https://example.invalid/stale.jpg'));
        expect(mockPhoto!.imageUrl).toBeUndefined();
    });

    it('validates linked users atomically and ignores preview replies from an earlier selected user', async () => {
        await render({ authorSlug: undefined, initialName: 'New author' });
        await act(async () =>
            mount.querySelector<HTMLInputElement>('#edit-author-type-network')!.click(),
        );
        await act(async () =>
            mockUser!.onSelect({ id: '12', label: 'Bad', avatar: 'javascript:bad' }),
        );
        expect(mount.querySelector('[data-user-picker]')).not.toBeNull();
        expect(mount.textContent).toContain('Choose a valid user');
        const preview = deferred();
        requestMock.mockReturnValueOnce(preview.promise);
        await act(async () =>
            mockUser!.onSelect({
                id: '12',
                label: 'First',
                avatar: 'https://example.invalid/first.jpg',
            }),
        );
        const request = required(requestMock.mock.calls[0])[0];
        await click('Change');
        requestMock.mockResolvedValueOnce([]);
        await act(async () => mockUser!.onSelect({ id: 13, label: 'Second', avatar: null }));
        await act(async () =>
            preview.resolve([
                { id: 12, label: 'First', avatar: 'https://example.invalid/stale.jpg' },
            ]),
        );
        expect(request.signal?.aborted).toBe(true);
        expect(mount.textContent).toContain('Second');
        expect(
            Array.from(mount.querySelectorAll('img')).some((node) =>
                node.src.includes('stale.jpg'),
            ),
        ).toBe(false);
        requestMock.mockResolvedValueOnce(authorRow('Saved', 41));
        await click('Save Changes');
        expect(required(writes()[0]).data).toMatchObject({ network_user_id: 13 });
    });

    it('calls the linked account a WordPress user and names xProfile only when it exists', async () => {
        requestMock.mockResolvedValueOnce(
            authorProfileRow({
                author_type: 'network',
                network_user_id: 12,
                network_user_name: 'Linked',
            }),
        );
        await render();
        expect(mount.textContent).toContain('Link to WordPress user');
        expect(mount.textContent).not.toMatch(/Network (User|Profile)/);
        expect(mount.textContent).toContain('Using the default placeholder');
        expect(mount.textContent).toContain('(user description)');
        expect(mount.textContent).not.toContain('xProfile');

        (mockSettings as { installation?: unknown }).installation = {
            detected_integrations: { buddypress: true },
        };
        await render();
        expect(mount.textContent).toContain('(xProfile or user description)');
        (mockSettings as { installation?: unknown }).installation = undefined;
    });

    it('does not offer identity changes the server refuses for an existing author', async () => {
        requestMock.mockResolvedValueOnce(
            authorProfileRow({
                author_type: 'network',
                network_user_id: 12,
                network_user_name: 'Linked',
            }),
        );
        await render();
        expect(mount.querySelector<HTMLInputElement>('#edit-author-type-network')?.disabled).toBe(
            true,
        );
        expect(mount.querySelector<HTMLInputElement>('#edit-author-type-custom')?.disabled).toBe(
            true,
        );
        expect(button('Change').disabled).toBe(true);
    });

    it('a definitive identity conflict leaves the draft editable with its own message', async () => {
        await render();
        await fill('edit-author-display-name', 'Edited draft');
        requestMock.mockRejectedValueOnce({
            code: 'rest_network_author_identity_conflict',
            data: { status: 409 },
        });
        await click('Save Changes');
        expect(mount.textContent).toContain(
            'The author type or linked user cannot be changed for this author. Nothing was saved.',
        );
        expect(mount.querySelector<HTMLInputElement>('#edit-author-display-name')?.value).toBe(
            'Edited draft',
        );
        expect(mount.querySelector('fieldset')?.disabled).toBe(false);
        expect(button('Save Changes').disabled).toBe(false);
    });
});

describe('who somebody is', () => {
    const certainty = (value: string) =>
        mount.querySelector<HTMLInputElement>(`#edit-author-certainty-${value}`)!;

    it('reads and saves how sure it is, the note and the numbers of the registers', async () => {
        requestMock.mockResolvedValue(
            authorProfileRow({
                certainty: 'probable',
                certainty_note: 'The preface says so.',
                identifiers: { viaf: '12345' },
            }),
        );
        await render();
        expect(certainty('probable').checked).toBe(true);
        expect(mount.querySelector<HTMLInputElement>('#edit-author-identifier-viaf')?.value).toBe(
            '12345',
        );
        await act(async () => certainty('confirmed').click());
        await fill('edit-author-identifier-orcid', '0000-0002-1825-0097');
        await fill('edit-author-identifier-viaf', ' ');
        await click('Save Changes');
        expect(writes()[0]?.data).toMatchObject({
            certainty: 'confirmed',
            certainty_note: 'The preface says so.',
        });
        expect(writes()[0]?.data).toHaveProperty('identifiers', {
            orcid: '0000-0002-1825-0097',
        });
    });

    it('does not offer a register of researchers for an organisation', async () => {
        requestMock.mockResolvedValue(authorProfileRow({ entity_type: 'corporate' }));
        await render();
        expect(mount.querySelector('#edit-author-identifier-orcid')).toBeNull();
        expect(mount.querySelector('#edit-author-identifier-viaf')).not.toBeNull();
    });

    it('marks the number that was refused, and saves after it was corrected', async () => {
        await render();
        requestMock.mockRejectedValueOnce({
            code: 'author_identifier_invalid',
            message: 'x',
            data: { status: 400, scheme: 'isni' },
        });
        await fill('edit-author-identifier-isni', '1234');
        await click('Save Changes');
        const input = mount.querySelector<HTMLInputElement>('#edit-author-identifier-isni')!;
        expect(input.getAttribute('aria-invalid')).toBe('true');
        expect(mount.textContent).toContain('Nothing was saved. One of the numbers below');
        await fill('edit-author-identifier-isni', '0000000121032683');
        expect(input.getAttribute('aria-invalid')).toBeNull();
        await click('Save Changes');
        expect(selected).toHaveBeenCalledTimes(1);
    });

    it('asks before a second person of the same name is made', async () => {
        Object.assign(mockSettings, { library_page_url: '/library/' });
        props = { isOpen: true, initialName: 'J. Carter', onSuccess: selected };
        await render();
        requestMock.mockRejectedValueOnce({
            code: 'author_name_exists',
            message: 'x',
            data: { status: 409, people: [{ id: 5, name: 'J. Carter', slug: 'j-carter' }] },
        });
        await click('Save Changes');
        const link = [...mount.querySelectorAll('a')].find(
            (each) => each.textContent === 'J. Carter',
        );
        expect(link?.getAttribute('href')).toBe(
            `${window.location.origin}/library/author/j-carter`,
        );
        expect(selected).not.toHaveBeenCalled();
        requestMock.mockResolvedValueOnce(authorProfileRow({ name: 'J. Carter' }));
        await click('This is somebody else of the same name');
        const sent = writes().map((each) => each.data as Record<string, unknown>);
        expect(sent.map((each) => each.allow_same_name)).toEqual([undefined, true]);
        expect(selected).toHaveBeenCalledTimes(1);
    });
});
