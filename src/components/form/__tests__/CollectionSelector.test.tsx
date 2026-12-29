import { act, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { beforeEach, afterEach, expect, it, jest } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import TaxonomyStep from '../../wizard/TaxonomyStep';
import { readCollectionChoices } from '../useCollectionChoices';
import { libraryReadRequest, type LibraryReadOptions } from '../../../utils/libraryReadRequest';
import { readCategoryRegistry } from '../../../utils/categoryRegistry';
import type { FreeLibrarySettings } from '../../../types';

let mockSettings: FreeLibrarySettings;
const mockNotify = jest.fn();
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify }),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
jest.mock('../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../../utils/libraryReadRequest')>(
        '../../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
const request = jest.mocked(libraryReadRequest);
const post = jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
const rows = [
    { id: '1', title: 'Locked collection', visibility: 'private' },
    { id: 2, title: 'Other collection', visibility: 'public' },
];
const originalSettings = window.freeLibrarySettings;
const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const originalAct = controls.IS_REACT_ACT_ENVIRONMENT;
const mounted: Array<{ root: ReturnType<typeof createRoot>; host: HTMLElement }> = [];
const required = <T,>(value: T | null | undefined): T => {
    if (value === undefined || value === null) throw new Error('Missing collection fixture value.');
    return value;
};
const flush = () =>
    act(async () => {
        for (let n = 0; n < 12; n++) await Promise.resolve();
    });
const change = (input: HTMLInputElement, value: string) =>
    act(() => {
        required(Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set).call(
            input,
            value,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
const button = (host: HTMLElement, label: string) =>
    required(
        [...host.querySelectorAll('button')].find((entry) => entry.textContent?.trim() === label),
    );
const title = (host: HTMLElement) =>
    required(
        host.querySelector<HTMLInputElement>(
            'input[placeholder="New Private Collection Title..."]',
        ),
    );
const click = (node: HTMLElement) => act(() => node.click());
const mount = () => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    mounted.push({ host, root });
    const onChange = jest.fn<(ids: number[]) => void>();
    const onSubmit = jest.fn();
    const Harness = ({ scope }: { scope: string }) => {
        const [selected, setSelected] = useState([1]);
        const [tags, setTags] = useState('initial tag');
        return (
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    onSubmit();
                }}
            >
                <TaxonomyStep
                    key={scope}
                    tags={tags}
                    onTagsChange={setTags}
                    categories={readCategoryRegistry([])}
                    selectedCategories={[]}
                    setSelectedCategories={() => undefined}
                    selectedCollections={selected}
                    setSelectedCollections={(ids) => {
                        onChange(ids);
                        setSelected(ids);
                    }}
                    lockedCollectionIds={[1]}
                />
                <output>{JSON.stringify({ selected, tags })}</output>
            </form>
        );
    };
    const render = (scope = 'first item') => act(() => root.render(<Harness scope={scope} />));
    render();
    return { host, render, onChange, onSubmit };
};
beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    mockSettings = {
        rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
        rest_nonce: 'synthetic-selector-nonce',
        is_logged_in: true,
        user_id: 7,
        pdfjs_wasm_url: '',
        library_page_url: '/library/',
        login_url: '',
        access_visibility: 'public',
        gdrive_only_uploads: '',
        gdrive_enabled: false,
        youtube_enabled: false,
        video_stream_provider: 'original_file',
        video_archive_provider: 'local',
    };
    window.freeLibrarySettings = mockSettings;
    request.mockReset().mockResolvedValue(rows);
    post.mockReset().mockImplementation(async ({ method }) =>
        method === 'POST' ? { id: 40 } : rows,
    );
    mockNotify.mockReset();
});
afterEach(() => {
    for (const { root, host } of mounted.splice(0)) {
        act(() => root.unmount());
        host.remove();
    }
    window.freeLibrarySettings = originalSettings;
    if (originalAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = originalAct;
});

it('offers every collection when there is more than one page of them', async () => {
    const many = Array.from({ length: 130 }, (_, index) => ({
        id: index + 1,
        title: `Shelf ${index + 1}`,
        visibility: 'public',
    }));
    // One moved to the next page while the pages were read.
    request.mockImplementation(async ({ path }) =>
        String(path).includes('page=2') ? many.slice(99) : many.slice(0, 100),
    );
    const { host } = mount();
    await flush();
    expect(request).toHaveBeenCalledTimes(2);
    expect(host.textContent).toContain('Shelf 130');
    expect(host.textContent?.split('Shelf 100').length).toBe(2);
});

it('admits only consumed canonical choice cells without partial rows or object coercion', () => {
    expect(readCollectionChoices(rows)).toEqual([{ ...rows[0], id: 1 }, rows[1]]);
    for (const value of [
        null,
        [rows[0], rows[0]],
        [...rows, { id: 3, title: {}, visibility: 'private' }],
        [{ id: '01', title: 'Ambiguous', visibility: 'public' }],
        Array.from({ length: 101 }, () => rows[0]),
    ])
        expect(() => readCollectionChoices(value)).toThrow();
    const value = { id: 3, title: 'Metadata only', visibility: null };
    Object.defineProperty(value, 'items', {
        get: () => {
            throw new Error('Unconsumed field read.');
        },
    });
    expect(readCollectionChoices([value])[0]?.title).toBe('Metadata only');
});

it('labels the new collection title for assistive technology', async () => {
    const view = mount();
    await flush();
    expect(title(view.host).getAttribute('aria-label')).toBe('New private collection title');
});

it('keeps locked choices and typed tag edits, captures the GET and submits Enter once without submitting the item form', async () => {
    let resolvePost: ((value: unknown) => void) | undefined;
    post.mockImplementation(({ method }) =>
        method === 'POST'
            ? new Promise((resolve) => {
                  resolvePost = resolve;
              })
            : Promise.resolve(rows),
    );
    const view = mount();
    await flush();
    expect(request).toHaveBeenCalledWith(
        expect.objectContaining({
            path: 'collections?per_page=100',
            headers: { 'X-WP-Nonce': 'synthetic-selector-nonce' },
        }),
    );
    const locked = required(view.host.querySelector<HTMLInputElement>('input[type="checkbox"]'));
    expect(locked.checked).toBe(true);
    expect(locked.disabled).toBe(true);
    change(
        required(view.host.querySelector<HTMLInputElement>('input[placeholder="tag1, tag2"]')),
        'new tag',
    );
    expect(view.host.querySelector('output')?.textContent).toContain('new tag');
    change(title(view.host), '  A private collection  ');
    const event = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });
    act(() => {
        title(view.host).dispatchEvent(event);
    });
    expect(event.defaultPrevented).toBe(true);
    expect(view.onSubmit).not.toHaveBeenCalled();
    expect(post).toHaveBeenCalledTimes(1);
    expect(required(post.mock.calls[0])[0].data).toEqual({
        title: 'A private collection',
        description: '',
        parent_id: 0,
        visibility: 'private',
        display_mode: 'items',
    });
    const other = required(
        view.host.querySelectorAll<HTMLInputElement>('input[type="checkbox"]')[1],
    );
    click(other);
    required(resolvePost)({ id: 40 });
    await flush();
    expect(view.onChange).toHaveBeenLastCalledWith([1, 2, 40]);
    expect(title(view.host).value).toBe('');
    expect(request).toHaveBeenCalledTimes(2);
});

it('holds uncertain creation until an explicit new intent instead of enabling a duplicate retry', async () => {
    post.mockImplementation(async ({ method }) => {
        if (method !== 'POST') return rows;
        throw new Error('Synthetic transport uncertainty.');
    });
    const view = mount();
    await flush();
    change(title(view.host), 'Unconfirmed collection');
    click(button(view.host, 'Create'));
    await flush();
    expect(button(view.host, 'Create').disabled).toBe(true);
    expect(title(view.host).value).toBe('Unconfirmed collection');
    expect(view.onChange).not.toHaveBeenCalled();
    click(button(view.host, 'Create'));
    expect(post.mock.calls.filter(([options]) => options.method === 'POST')).toHaveLength(1);
    click(button(view.host, 'Start a new collection'));
    expect(title(view.host).value).toBe('');
    expect(title(view.host).disabled).toBe(false);
});

it.each(['cache', 'read'])(
    'selects a proved committed identity after a %s follow-up failure',
    async (followup) => {
        post.mockRejectedValue({
            code: `collection_creation_committed_${followup}_failed`,
            data: { status: 500, creation_committed: true, id: 40 },
        });
        const view = mount();
        await flush();
        change(title(view.host), 'Saved collection');
        click(button(view.host, 'Create'));
        await flush();
        expect(view.onChange).toHaveBeenLastCalledWith([1, 40]);
        expect(mockNotify).toHaveBeenCalledWith(
            expect.stringContaining('The collection was created, but'),
            'info',
        );
        expect(title(view.host).value).toBe('');
    },
);

it('distinguishes an unavailable or malformed read from a clean empty page and permits bounded retry', async () => {
    request.mockResolvedValueOnce([{ id: 1, title: {} }]).mockResolvedValueOnce([]);
    const view = mount();
    await flush();
    expect(view.host.textContent).toContain('Collections could not be loaded.');
    expect(view.host.textContent).not.toContain('No collections available.');
    click(button(view.host, 'Retry'));
    await flush();
    expect(view.host.textContent).toContain('No collections available.');
    expect(view.onChange).not.toHaveBeenCalled();
});

it('retires the old editor read even when its transport ignores abort', async () => {
    const reads: Array<{ options: LibraryReadOptions; resolve: (value: unknown) => void }> = [];
    request.mockImplementation(
        (options) => new Promise((resolve) => reads.push({ options, resolve })),
    );
    const view = mount();
    view.render('next item');
    expect(required(reads[0]).options.signal.aborted).toBe(true);
    required(reads[1]).resolve([{ id: 2, title: 'Current choice', visibility: 'public' }]);
    await flush();
    required(reads[0]).resolve([{ id: 1, title: 'Old private choice', visibility: 'private' }]);
    await flush();
    expect(view.host.textContent).toContain('Current choice');
    expect(view.host.textContent).not.toContain('Old private choice');
});

it('does not deliver a pending creation into the next editor', async () => {
    let resolvePost: ((value: unknown) => void) | undefined;
    post.mockImplementation(
        () =>
            new Promise((resolve) => {
                resolvePost = resolve;
            }),
    );
    const view = mount();
    await flush();
    change(title(view.host), 'Previous item collection');
    click(button(view.host, 'Create'));
    view.render('next item');
    required(resolvePost)({ id: 40 });
    await flush();
    expect(view.onChange).not.toHaveBeenCalled();
    expect(title(view.host).value).toBe('');
});

it('retains a proved creation when its separate list refresh fails', async () => {
    request
        .mockResolvedValueOnce(rows)
        .mockRejectedValueOnce(new Error('Synthetic refresh failure.'));
    const view = mount();
    await flush();
    change(title(view.host), 'Saved before refresh');
    click(button(view.host, 'Create'));
    await flush();
    expect(view.onChange).toHaveBeenLastCalledWith([1, 40]);
    expect(title(view.host).value).toBe('');
    expect(view.host.textContent).toContain('Collections could not be loaded.');
    expect(view.host.textContent).toContain('Locked collection');
    expect(mockNotify).toHaveBeenCalledWith('The collection list could not be refreshed.', 'error');
    expect(post).toHaveBeenCalledTimes(1);
});

it('clears refused session data and offers reload instead of retrying a nonce failure', async () => {
    request.mockRejectedValue({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } });
    const view = mount();
    await flush();
    expect(view.host.textContent).toContain('Reload library');
    expect(view.host.textContent).not.toContain('Locked collection');
    expect(view.host.textContent).not.toContain('No collections available.');
    expect(button(view.host, 'Create').disabled).toBe(true);
    expect(request).toHaveBeenCalledTimes(1);
});

it.each(['nonce', 'principal', 'endpoint'])(
    'ignores creation delivery after global %s drift',
    async (kind) => {
        let resolvePost: ((value: unknown) => void) | undefined;
        post.mockImplementation(
            () =>
                new Promise((resolve) => {
                    resolvePost = resolve;
                }),
        );
        const view = mount();
        await flush();
        change(title(view.host), 'Prior account collection');
        click(button(view.host, 'Create'));
        window.freeLibrarySettings = {
            ...mockSettings,
            ...(kind === 'nonce'
                ? { rest_nonce: 'synthetic-drifted-nonce' }
                : kind === 'principal'
                  ? { user_id: 8 }
                  : { rest_url: `${window.location.origin}/other/wp-json/free-library/v1/` }),
        };
        required(resolvePost)({ id: 40 });
        await flush();
        expect(view.onChange).not.toHaveBeenCalled();
        expect(view.host.textContent).toContain('Reload library');
        expect(view.host.textContent).not.toContain('Locked collection');
    },
);
