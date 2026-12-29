import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';

jest.mock('../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../utils/libraryReadRequest')>(
        '../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
jest.mock('react-router-dom', () => ({
    Link: ({ to, children, ...props }: { to: string; children: ReactNode }) => (
        <a href={to} {...props}>
            {children}
        </a>
    ),
}));
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
const mockNotify = jest.fn();
jest.mock('../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify }),
}));
jest.mock('../../services/collectionCreation', () => ({ createCollection: jest.fn() }));

import { libraryReadRequest } from '../../utils/libraryReadRequest';
import { createCollection } from '../../services/collectionCreation';
import PublicCollectionsList from '../PublicCollectionsList';
import { collectionFixture } from '../collection-view/testFixture';
import type { FreeLibrarySettings } from '../../types';

const mockedFetch =
    jest.mocked<(options: Parameters<typeof libraryReadRequest>[0]) => Promise<unknown>>(
        libraryReadRequest,
    );
const mockSettings: Pick<
    FreeLibrarySettings,
    'rest_url' | 'is_logged_in' | 'user_id' | 'rest_nonce' | 'is_editor_or_admin'
> & {
    presentation?: Pick<NonNullable<FreeLibrarySettings['presentation']>, 'catalogue_name'>;
} = {
    rest_url: 'https://example.test/wp-json/free-library/v1/',
    is_logged_in: false,
    user_id: 0,
    rest_nonce: '',
};
const originalSettings = Object.getOwnPropertyDescriptor(window, 'freeLibrarySettings');
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
let root: Root;
let consoleError: ReturnType<typeof jest.spyOn>;

function required<T>(value: T | null | undefined): T {
    if (value === null || value === undefined)
        throw new Error('Missing collections index fixture.');
    return value;
}
const page = (count: number, offset = 0) =>
    Array.from({ length: count }, (_, index) =>
        collectionFixture({
            id: offset + index + 1,
            slug: `collection-${offset + index + 1}`,
            title: `Collection ${offset + index + 1}`,
        }),
    );
async function render() {
    await act(async () => root.render(<PublicCollectionsList />));
    await act(async () => {});
}
function button(label: string): HTMLButtonElement {
    return required(
        Array.from(document.querySelectorAll('button')).find(
            (candidate) => candidate.textContent === label,
        ),
    );
}
function deferred() {
    let resolve: ((value: unknown) => void) | undefined;
    let reject: ((error: unknown) => void) | undefined;
    const promise = new Promise<unknown>((yes, no) => {
        resolve = yes;
        reject = no;
    });
    return {
        promise,
        resolve: (value: unknown) => required(resolve)(value),
        reject: (error: unknown) => required(reject)(error),
    };
}
beforeEach(() => {
    document.body.innerHTML = '<div id="collections-index-test"></div>';
    root = createRoot(required(document.getElementById('collections-index-test')));
    Object.assign(mockSettings, {
        is_logged_in: false,
        user_id: 0,
        rest_nonce: '',
        rest_url: 'https://example.test/wp-json/free-library/v1/',
    });
    delete mockSettings.presentation;
    Object.defineProperty(window, 'freeLibrarySettings', {
        configurable: true,
        value: mockSettings,
    });
    mockedFetch.mockReset();
    consoleError = jest.spyOn(console, 'error').mockImplementation(() => undefined);
});
afterEach(() => {
    act(() => root.unmount());
    consoleError.mockRestore();
    if (originalSettings) Object.defineProperty(window, 'freeLibrarySettings', originalSettings);
    else Reflect.deleteProperty(window, 'freeLibrarySettings');
});

describe('owned public collections index', () => {
    test('configured presentation is local copy while the count reports displayed collections', async () => {
        mockSettings.presentation = { catalogue_name: 'Shared shelves' };
        mockedFetch.mockResolvedValue(page(1));
        await render();
        expect(document.body.textContent).toContain('Explore collections in the Shared shelves.');
        expect(document.body.textContent).toContain('1 collection shown');
        delete mockSettings.presentation;
        await render();
        expect(document.body.textContent).not.toContain('Shared shelves');
        expect(document.body.textContent).not.toContain('Explore collections');
        expect(document.body.textContent).toContain('1 collection shown');
        expect(mockedFetch).toHaveBeenCalledTimes(1);
    });
    test('the presentation saved to the bootstrap wins over the static settings context', async () => {
        mockSettings.presentation = { catalogue_name: 'Stale context' };
        Object.defineProperty(window, 'freeLibrarySettings', {
            configurable: true,
            value: { ...mockSettings, presentation: { catalogue_name: 'Saved shelves' } },
        });
        mockedFetch.mockResolvedValue(page(1));
        await render();
        expect(document.body.textContent).toContain('Saved shelves');
        expect(document.body.textContent).not.toContain('Stale context');
    });
    test('somebody signed in makes a collection here, and the list is read afresh around it', async () => {
        const mockedCreate = jest.mocked(createCollection);
        /** The dialog, which stands in a shadow of its own. */
        const inDialog = <T extends Element>(selector: string) =>
            Array.from(document.querySelectorAll('*')).flatMap((each) =>
                Array.from(each.shadowRoot?.querySelectorAll<T>(selector) ?? []),
            );
        const name = (title: string) =>
            act(async () => {
                const input = required(inDialog<HTMLInputElement>('#create-collection-title')[0]);
                Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(
                    input,
                    title,
                );
                input.dispatchEvent(new Event('input', { bubbles: true }));
            });
        mockedFetch.mockResolvedValueOnce(page(1));
        await render();
        expect(document.body.textContent).not.toContain('New collection');

        for (const [isEditor, visibility] of [
            [false, 'private'],
            [true, 'public'],
        ] as const) {
            act(() => root.unmount());
            root = createRoot(required(document.getElementById('collections-index-test')));
            Object.assign(mockSettings, { is_logged_in: true, user_id: 7, rest_nonce: 'n' });
            Object.assign(mockSettings, { is_editor_or_admin: isEditor });
            mockedFetch.mockReset();
            mockedFetch.mockResolvedValueOnce(page(1));
            mockedCreate.mockReset();
            mockedCreate.mockResolvedValue({ kind: 'committed', id: 2, followup: 'complete' });
            mockNotify.mockReset();
            await render();
            await act(async () => button('New collection').click());
            await name('Plays');
            const reread = deferred();
            mockedFetch.mockReturnValueOnce(reread.promise);
            await act(async () =>
                inDialog<HTMLButtonElement>('button')
                    .find((each) => each.textContent === 'Create collection')
                    ?.click(),
            );
            expect(mockedCreate.mock.calls[0]?.[0]).toMatchObject({ title: 'Plays', visibility });
            expect(mockNotify).toHaveBeenCalledWith(expect.any(String), 'success');
            // What was listed stays in sight until the new list is here.
            expect(document.body.textContent).toContain('Collection 1');
            await act(async () => reread.resolve(page(2)));
            expect(document.body.textContent).toContain('2 collections shown');
        }
        Object.assign(mockSettings, { is_editor_or_admin: false });
    });
    test('nonce refusal offers session reload without an automatic retry', async () => {
        mockedFetch.mockRejectedValue({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } });
        await render();
        expect(document.querySelector('[role="alert"]')?.textContent).toContain(
            'Your session could not be verified.',
        );
        expect(button('Reload library')).toBeDefined();
        expect(document.body.textContent).not.toContain('Try again');
        expect(mockedFetch).toHaveBeenCalledTimes(1);
    });
    test('a failed first page is an explicit retryable error, not an empty index', async () => {
        mockedFetch.mockRejectedValueOnce({ code: 'db_error', data: { status: 500 } });
        mockedFetch.mockResolvedValue(page(1));
        await render();
        expect(document.querySelector('[role="alert"]')?.textContent).toBe(
            'The collections could not be loaded.',
        );
        expect(document.body.textContent).not.toContain('No collections found.');
        await act(async () => button('Try again').click());
        expect(document.body.textContent).toContain('Collection 1');
        expect(consoleError).not.toHaveBeenCalled();
    });

    test('a full first page offers explicit continuation without automatically loading it', async () => {
        mockedFetch.mockResolvedValueOnce(page(100)).mockResolvedValueOnce(page(1, 100));
        await render();
        expect(mockedFetch).toHaveBeenCalledTimes(1);
        expect(button('Load more collections')).toBeDefined();
        await act(async () => button('Load more collections').click());
        expect(mockedFetch).toHaveBeenCalledTimes(2);
        expect(required(mockedFetch.mock.calls[1])[0].path).toBe('collections?page=2&per_page=100');
        expect(document.querySelectorAll('a')).toHaveLength(101);
        expect(document.body.textContent).toContain('Collection 101');
    });

    test('a failed continuation retains accepted cards and retries the same page with cross-page deduplication', async () => {
        mockedFetch
            .mockResolvedValueOnce(page(100))
            .mockRejectedValueOnce(new Error('Synthetic continuation failure'))
            .mockResolvedValueOnce([
                collectionFixture({
                    id: 1,
                    slug: 'collection-1',
                    title: 'Updated first collection',
                }),
                ...page(1, 100),
            ]);
        await render();
        await act(async () => button('Load more collections').click());
        expect(document.querySelectorAll('a')).toHaveLength(100);
        expect(document.querySelector('[role="alert"]')).not.toBeNull();
        await act(async () => button('Try again').click());
        expect(mockedFetch.mock.calls.map(([options]) => options.path)).toEqual([
            'collections?page=1&per_page=100',
            'collections?page=2&per_page=100',
            'collections?page=2&per_page=100',
        ]);
        expect(document.querySelectorAll('a')).toHaveLength(101);
        expect(document.querySelector('h3')?.textContent).toBe('Updated first collection');
        expect(document.body.textContent).toContain('101 collections shown');
        expect(document.querySelector('[role="alert"]')).toBeNull();
        expect(document.body.textContent).not.toContain('Load more collections');
        expect(consoleError).not.toHaveBeenCalled();
    });

    test('a pending continuation owns the busy guard before React commits it', async () => {
        const next = deferred();
        mockedFetch.mockResolvedValueOnce(page(100)).mockImplementationOnce(() => next.promise);
        await render();
        act(() => {
            button('Load more collections').click();
            button('Load more collections').click();
        });
        expect(mockedFetch).toHaveBeenCalledTimes(2);
        expect(button('Load more collections').disabled).toBe(true);
        await act(async () => next.resolve(page(1, 100)));
        expect(document.querySelectorAll('a')).toHaveLength(101);
    });

    test('nonce refusal on continuation clears prior metadata and requires reload', async () => {
        mockedFetch.mockResolvedValueOnce(page(100)).mockRejectedValueOnce({
            code: 'rest_cookie_invalid_nonce',
            data: { status: 403 },
        });
        await render();
        expect(document.querySelectorAll('a')).toHaveLength(100);
        await act(async () => button('Load more collections').click());
        expect(document.querySelectorAll('a')).toHaveLength(0);
        expect(button('Reload library')).toBeDefined();
        expect(document.body.textContent).not.toContain('Collection 1');
        expect(document.body.textContent).not.toContain('No collections found.');
    });

    test.each([
        { change: 'principal', fails: false },
        { change: 'nonce', fails: true },
        { change: 'endpoint', fails: false },
    ])(
        'a $change transition aborts old reads and ignores late results (failure $fails)',
        async ({ change, fails }) => {
            Object.assign(mockSettings, {
                is_logged_in: true,
                user_id: 5,
                rest_nonce: 'synthetic-a',
            });
            const old = deferred();
            mockedFetch
                .mockImplementationOnce(() => old.promise)
                .mockResolvedValueOnce([
                    collectionFixture({
                        id: 2,
                        slug: 'current',
                        title: 'Current owner collection',
                    }),
                ]);
            await render();
            const signal = required(mockedFetch.mock.calls[0])[0].signal;
            if (change === 'principal') mockSettings.user_id = 6;
            if (change === 'nonce') mockSettings.rest_nonce = 'synthetic-b';
            if (change === 'endpoint') mockSettings.rest_url = 'https://example.test/new-rest/';
            await render();
            expect(signal?.aborted).toBe(true);
            expect(required(mockedFetch.mock.calls[1])[0].headers).toEqual({
                'X-WP-Nonce': mockSettings.rest_nonce,
            });
            expect(required(mockedFetch.mock.calls[1])[0].restUrl).toBe(mockSettings.rest_url);
            await act(async () => {
                if (fails) old.reject(new Error('Synthetic obsolete failure'));
                else old.resolve([collectionFixture({ title: 'Obsolete collection' })]);
            });
            expect(document.body.textContent).toContain('Current owner collection');
            expect(document.body.textContent).not.toContain('Obsolete collection');
            expect(document.querySelector('[role="alert"]')).toBeNull();
            expect(consoleError).not.toHaveBeenCalled();
        },
    );

    test('an old continuation cannot append into the replacement session', async () => {
        const oldMore = deferred();
        mockedFetch
            .mockResolvedValueOnce(page(100))
            .mockImplementationOnce(() => oldMore.promise)
            .mockResolvedValueOnce([
                collectionFixture({ title: 'Replacement session collection' }),
            ]);
        await render();
        act(() => button('Load more collections').click());
        const signal = required(mockedFetch.mock.calls[1])[0].signal;
        Object.assign(mockSettings, {
            is_logged_in: true,
            user_id: 6,
            rest_nonce: 'synthetic-new',
        });
        await render();
        expect(signal?.aborted).toBe(true);
        expect(document.querySelectorAll('a')).toHaveLength(1);
        await act(async () => oldMore.resolve(page(1, 100)));
        expect(document.querySelectorAll('a')).toHaveLength(1);
        expect(document.body.textContent).toContain('Replacement session collection');
        expect(document.body.textContent).not.toContain('Collection 101');
    });

    test('accepted data disappears while the new session read is pending', async () => {
        const pending = deferred();
        mockedFetch
            .mockResolvedValueOnce([collectionFixture({ title: 'Prior session collection' })])
            .mockImplementationOnce(() => pending.promise);
        await render();
        expect(document.body.textContent).toContain('Prior session collection');
        mockSettings.rest_nonce = 'synthetic-replacement';
        await render();
        expect(document.body.textContent).not.toContain('Prior session collection');
        const status = document.querySelector('[role="status"]');
        expect(status?.textContent).toContain('Loading collections...');
        expect(status?.className).toContain('sr-only');
        expect(status?.closest('[aria-busy="true"]')?.querySelector('.fl-skeleton')).not.toBeNull();
        await act(async () => pending.resolve([]));
        expect(document.body.textContent).toContain('No collections found.');
    });

    test('healthy empty, malformed and local display changes keep distinct outcomes', async () => {
        mockedFetch.mockResolvedValueOnce({ collections: [] }).mockResolvedValueOnce([]);
        await render();
        expect(document.querySelector('[role="alert"]')).not.toBeNull();
        expect(document.body.textContent).not.toContain('No collections found.');
        await act(async () => button('Try again').click());
        expect(document.body.textContent).toContain('No collections found.');
        act(() =>
            required(
                document.querySelector<HTMLButtonElement>('[aria-label="Compact View"]'),
            ).click(),
        );
        expect(mockedFetch).toHaveBeenCalledTimes(2);
    });

    test('unmount aborts the request and discards its late failure', async () => {
        const pending = deferred();
        mockedFetch.mockImplementationOnce(() => pending.promise);
        await render();
        const signal = required(mockedFetch.mock.calls[0])[0].signal;
        act(() => root.render(null));
        expect(signal?.aborted).toBe(true);
        await act(async () => pending.reject(new Error('Synthetic late unmount failure')));
        expect(document.body.textContent).toBe('');
        expect(consoleError).not.toHaveBeenCalled();
    });
});
