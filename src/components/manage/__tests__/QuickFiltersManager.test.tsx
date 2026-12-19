import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import QuickFiltersManager from '../QuickFiltersManager';
import QuickFilters from '../../QuickFilters';
import { useQuickFilterSettings } from '../../../hooks/useQuickFilterSettings';
import { invalidateCachedApiResponse } from '../../../services/apiCache';
import type { FreeLibrarySettings } from '../../../types';

const mockSettings: FreeLibrarySettings = {
    is_logged_in: true,
    user_id: 17,
    rest_nonce: 'filter-owner-a',
    rest_url: '/wp-json/free-library/v1/',
    pdfjs_wasm_url: '/wasm/',
    access_visibility: 'public',
    library_page_url: '/library/',
    login_url: '/login/',
    gdrive_only_uploads: '',
    gdrive_enabled: false,
    youtube_enabled: false,
    video_stream_provider: 'original_file',
    video_archive_provider: 'local',
    direct_upload_threshold_bytes: 100,
};
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
const originalSettings = window.freeLibrarySettings;
const requests: Array<{ resolve: (value: unknown) => void; reject: (error: unknown) => void }> = [];
let root: Root | null;
let host: HTMLDivElement;
function required<T>(value: T | null | undefined): T {
    if (value === null || value === undefined)
        throw new Error('Missing quick-filter fixture value');
    return value;
}
const state = (revision = 'a', enabled = true) => ({
    schema_version: 1,
    revision: revision.repeat(64),
    enabled,
    filters: [
        { label: 'Books', icon: 'book', params: { type: 'book', language: 'en', custom: 'kept' } },
        { label: 'Articles', icon: 'file', params: {} },
    ],
});
const render = (view: ReactNode) => act(() => required(root).render(view));
const request = (index: number) => required(requests[index]);
const call = (index: number) => required(fetchMock.mock.calls[index])[0];
const resolve = async (index: number, value: unknown) => {
    await act(async () => request(index).resolve(value));
};
const reject = async (index: number, value: unknown) => {
    await act(async () => request(index).reject(value));
};
const button = (label: string) =>
    required(
        Array.from(host.querySelectorAll('button')).find(
            (node) => node.textContent?.trim() === label,
        ),
    );
const click = (label: string) => act(() => button(label).click());
const input = (label: string, index = 0) =>
    required(host.querySelectorAll<HTMLInputElement>(`input[aria-label="${label}"]`).item(index));
const text = (node: HTMLInputElement, value: string) =>
    act(() => {
        required(Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set).call(
            node,
            value,
        );
        node.dispatchEvent(new Event('input', { bubbles: true }));
    });
const session = (userId = 17, nonce = 'filter-owner-a') => {
    Object.assign(mockSettings, { user_id: userId, rest_nonce: nonce });
    window.freeLibrarySettings = { ...mockSettings };
};
const hook = () => {
    let latest: ReturnType<typeof useQuickFilterSettings> | undefined;
    const Harness = () => {
        latest = useQuickFilterSettings();
        return null;
    };
    render(<Harness />);
    return { current: () => required(latest), rerender: () => render(<Harness />) };
};
beforeEach(() => {
    session();
    requests.length = 0;
    fetchMock.mockReset();
    fetchMock.mockImplementation(
        () => new Promise((finish, fail) => requests.push({ resolve: finish, reject: fail })),
    );
    invalidateCachedApiResponse('quick-filters');
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root?.unmount());
    host.remove();
    window.freeLibrarySettings = originalSettings;
    invalidateCachedApiResponse('quick-filters');
});

test('loading or malformed settings cannot submit an empty configuration', async () => {
    render(<QuickFiltersManager />);
    expect(button('Save Settings').matches(':disabled')).toBe(true);
    click('Save Settings');
    expect(fetchMock).toHaveBeenCalledTimes(1);
    await resolve(0, { filters: [] });
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('temporarily unavailable');
    click('Save Settings');
    expect(fetchMock).toHaveBeenCalledTimes(1);
    click('Reload settings');
    await resolve(1, state('a', false));
    expect(required(host.querySelector<HTMLInputElement>('input[type="checkbox"]')).checked).toBe(
        false,
    );
    expect(button('Save Settings').matches(':disabled')).toBe(false);
});

test('a row without a label cannot be saved', async () => {
    render(<QuickFiltersManager />);
    await resolve(0, state());
    click('Add Row');
    expect(button('Save Settings').matches(':disabled')).toBe(true);
    expect(input('Quick filter label', 2).getAttribute('aria-invalid')).toBe('true');
    expect(host.textContent).toContain('Give every quick filter a label before saving.');
    text(input('Quick filter label', 2), '   ');
    expect(button('Save Settings').matches(':disabled')).toBe(true);
    click('Save Settings');
    expect(fetchMock).toHaveBeenCalledTimes(1);
    text(input('Quick filter label', 2), 'New filter');
    expect(button('Save Settings').matches(':disabled')).toBe(false);
});

test('row removal retains the remaining native input and preserves undisplayed parameters', async () => {
    render(<QuickFiltersManager />);
    await resolve(0, state());
    const survivor = input('Quick filter label', 1);
    survivor.focus();
    act(() =>
        required(
            host.querySelector<HTMLButtonElement>('button[aria-label="Remove quick filter"]'),
        ).click(),
    );
    expect(input('Quick filter label')).toBe(survivor);
    expect(survivor.ownerDocument.activeElement).toBe(survivor);
    text(survivor, 'Current article');
    click('Save Settings');
    expect(call(1)).toMatchObject({
        path: 'quick-filters',
        method: 'POST',
        data: {
            filters: [{ label: 'Current article', icon: 'file', params: {} }],
            expected_revision: 'a'.repeat(64),
            expected_user_id: 17,
        },
    });
    expect(JSON.stringify(call(1))).not.toContain('draft-row');
});

test('label/type edits retain other parameters and a pending save blocks all controls', async () => {
    render(<QuickFiltersManager />);
    await resolve(0, state());
    text(input('Quick filter label'), 'Reading');
    text(input('Quick filter type slug'), 'article');
    click('Save Settings');
    click('Saving...');
    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(input('Quick filter label').matches(':disabled')).toBe(true);
    expect(call(1)).toMatchObject({
        headers: { 'X-WP-Nonce': 'filter-owner-a' },
        data: {
            filters: [
                {
                    label: 'Reading',
                    icon: 'book',
                    params: { type: 'article', language: 'en', custom: 'kept' },
                },
                { label: 'Articles', icon: 'file', params: {} },
            ],
        },
    });
    await resolve(1, state('b'));
    expect(host.querySelector('[role="status"]')?.textContent).toBe('Quick filters updated.');
    click('Save Settings');
    expect(call(2)).toMatchObject({ data: { expected_revision: 'b'.repeat(64) } });
});

test('same-event draft changes compose before the command reserves its synchronous busy slot', async () => {
    const editor = hook();
    await resolve(0, state());
    act(() => {
        editor
            .current()
            .edit({ filters: [{ label: 'Current', icon: '', params: { language: 'en' } }] });
        editor.current().edit({ enabled: false });
        void editor.current().save();
        void editor.current().save();
    });
    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(call(1)).toMatchObject({
        data: {
            enabled: false,
            filters: [{ label: 'Current', icon: '', params: { language: 'en' } }],
        },
    });
    expect(call(1)).not.toHaveProperty('signal');
});

test.each([
    [{ message: 'SQL secret /private/token' }, 'could not be confirmed'],
    [{ code: 'quick_filters_conflict', data: { status: 409 } }, 'changed. Reload'],
    [{ code: 'quick_filters_busy', data: { status: 409 } }, 'being updated'],
])('failed saves retain the draft and require explicit reload: %#', async (error, message) => {
    render(<QuickFiltersManager />);
    await resolve(0, state());
    text(input('Quick filter label'), 'Keep my draft');
    click('Save Settings');
    await reject(1, error);
    expect(input('Quick filter label').value).toBe('Keep my draft');
    expect(host.querySelector('[role="alert"]')?.textContent).toContain(message);
    expect(host.textContent).not.toContain('SQL secret');
    click('Save Settings');
    expect(fetchMock).toHaveBeenCalledTimes(2);
    click('Reload settings');
    await resolve(2, state('c'));
    expect(input('Quick filter label').value).toBe('Books');
});

test('known-written cache failure shows canonical saved state but cannot replay until reload', async () => {
    render(<QuickFiltersManager />);
    await resolve(0, state());
    click('Save Settings');
    await reject(1, {
        code: 'quick_filters_committed_cache_failed',
        data: { status: 500, configuration_written: true, state: state('b', false) },
    });
    expect(required(host.querySelector<HTMLInputElement>('input[type="checkbox"]')).checked).toBe(
        false,
    );
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('were saved');
    click('Save Settings');
    expect(fetchMock).toHaveBeenCalledTimes(2);
});

test('session changes close the old command before sending or consuming an acknowledgment', async () => {
    const editor = hook();
    await resolve(0, state());
    window.freeLibrarySettings = { ...mockSettings, user_id: 18, rest_nonce: 'filter-owner-b' };
    await act(async () => editor.current().save());
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(editor.current().phase).toBe('session');
    session(18, 'filter-owner-b');
    editor.rerender();
    await resolve(1, state('b'));
    act(() => {
        void editor.current().save();
    });
    window.freeLibrarySettings = { ...mockSettings, user_id: 19, rest_nonce: 'filter-owner-c' };
    await resolve(2, state('c'));
    expect(editor.current().phase).toBe('session');
    expect(editor.current().draft?.revision).toBe('b'.repeat(64));
});

test.each(['quick_filters_principal_changed', 'rest_cookie_invalid_nonce'])(
    'a server session refusal cannot be cleared by a public settings reload: %s',
    async (code) => {
        const editor = hook();
        await resolve(0, state());
        act(() => {
            void editor.current().save();
        });
        await reject(1, { code, data: { status: 403 } });
        await act(async () => {
            await editor.current().reload();
            await editor.current().save();
        });
        expect(editor.current().phase).toBe('session');
        expect(fetchMock).toHaveBeenCalledTimes(2);
    },
);

test('an expired nonce on initial read requires a fresh page instead of public-read retry', async () => {
    const editor = hook();
    await reject(0, { code: 'rest_cookie_invalid_nonce', data: { status: 403 } });
    await act(async () => editor.current().reload());
    expect(editor.current().phase).toBe('session');
    expect(editor.current().draft).toBeNull();
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

test('replaced owners abort only GETs and old responses cannot overwrite new settings', async () => {
    const editor = hook();
    const firstSignal = call(0).signal;
    session(18, 'filter-owner-b');
    editor.rerender();
    expect(firstSignal?.aborted).toBe(true);
    await resolve(1, state('b'));
    await resolve(0, state('a'));
    expect(editor.current().draft?.revision).toBe('b'.repeat(64));
    act(() => {
        void editor.current().save();
    });
    expect(call(2)).not.toHaveProperty('signal');
    act(() => root?.unmount());
    root = createRoot(host);
    render(<QuickFiltersManager />);
    await resolve(3, state('c'));
    await resolve(2, state('d'));
    click('Save Settings');
    expect(call(4)).toMatchObject({ data: { expected_revision: 'c'.repeat(64) } });
});

test('catalogue uses admitted records, an explicit active reset, and a fresh read after save', async () => {
    const apply = jest.fn<(params: Record<string, string> | null) => void>();
    render(<QuickFilters onApplyParams={apply} />);
    await resolve(0, state());
    click('Books');
    expect(apply).toHaveBeenLastCalledWith({ type: 'book', language: 'en', custom: 'kept' });
    expect(button('Books').getAttribute('aria-pressed')).toBe('true');
    click('Books');
    expect(apply).toHaveBeenLastCalledWith(null);
    render(<QuickFiltersManager />);
    await resolve(1, state());
    click('Save Settings');
    await resolve(2, state('b', false));
    render(<QuickFilters onApplyParams={apply} />);
    await resolve(3, state('b', false));
    expect(host.querySelector('button')).toBeNull();
});
