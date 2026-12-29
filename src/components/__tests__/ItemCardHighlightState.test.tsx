import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { MemoryRouter } from 'react-router-dom';
import HighlightButton from '../highlights/HighlightButton';
import ItemCardActions from '../ItemCardActions';
import { libraryRestTransport } from '../../utils/libraryRestTransport';
import type { FreeLibrarySettings } from '../../types';

const mockSettings: FreeLibrarySettings = {
    rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
    rest_nonce: 'synthetic-highlight-nonce',
    pdfjs_wasm_url: '',
    is_logged_in: true,
    user_id: 7,
    access_visibility: 'public',
    library_page_url: '/library/',
    login_url: '/login/',
    gdrive_only_uploads: '',
    gdrive_enabled: false,
    youtube_enabled: false,
    video_stream_provider: 'original_file',
    video_archive_provider: 'local',
    is_editor_or_admin: true,
    highlight_settings: { enabled: true, mode: 'carousel', limit: 8 },
};
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: jest.fn(), confirm: jest.fn() }),
}));
jest.mock('../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const transportMock = jest.mocked(libraryRestTransport);
const originalSettings = Object.getOwnPropertyDescriptor(window, 'freeLibrarySettings');
let root: Root;
let host: HTMLDivElement;

const item = {
    id: 31,
    title: 'Shared item',
    slug: 'shared-item',
    permalink: '',
    visibility: 'public',
    is_highlighted: true,
    capabilities: { edit: true, delete: true, share: true, highlight: true },
    content_summary: { readable: false, watchable: false, downloadable: false },
};

beforeEach(() => {
    window.freeLibrarySettings = mockSettings;
    transportMock.mockReset();
    transportMock.mockResolvedValue({
        ok: true,
        status: 200,
        data: { id: item.id, is_highlighted: false },
    } as never);
    Object.defineProperty(globalThis, 'ResizeObserver', {
        configurable: true,
        value: class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    });
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});

afterEach(() => {
    act(() => root.unmount());
    host.remove();
    document.body.innerHTML = '';
    if (originalSettings) Object.defineProperty(window, 'freeLibrarySettings', originalSettings);
    else Reflect.deleteProperty(window, 'freeLibrarySettings');
    Reflect.deleteProperty(globalThis, 'ResizeObserver');
});

const flush = async () => {
    for (let turn = 0; turn < 8; turn++) await Promise.resolve();
};

test('removing a highlight in the strip updates the item card actions menu', async () => {
    await act(async () => {
        root.render(
            <MemoryRouter>
                <HighlightButton item={item} variant="remove" />
                <ItemCardActions item={item} compact={true} />
            </MemoryRouter>,
        );
        await flush();
    });
    const removeButton = host.querySelector<HTMLButtonElement>(
        'button[title="Remove highlight: Shared item"]',
    );
    expect(removeButton).not.toBeNull();
    await act(async () => {
        removeButton?.dispatchEvent(new MouseEvent('click', { bubbles: true }));
        await flush();
    });
    expect(transportMock).toHaveBeenCalledWith(
        expect.objectContaining({ path: `items/${item.id}/highlight`, method: 'POST' }),
    );
    const menuButton = host.querySelector<HTMLButtonElement>(
        'button[aria-label="Actions for Shared item"]',
    );
    expect(menuButton).not.toBeNull();
    await act(async () => {
        menuButton?.dispatchEvent(new MouseEvent('click', { bubbles: true }));
        await flush();
    });
    const menu = document.querySelector('[role="dialog"]');
    expect(menu).not.toBeNull();
    expect(menu?.querySelector('button[title="Highlight item: Shared item"]')).not.toBeNull();
    expect(menu?.querySelector('button[title="Remove highlight: Shared item"]')).toBeNull();

    // Where the library shows no highlights, its menus do not offer one.
    mockSettings.highlight_settings = { enabled: false, mode: 'carousel', limit: 8 };
    await act(async () => {
        root.render(
            <MemoryRouter>
                <ItemCardActions item={{ ...item, id: 32, title: 'Other item' }} compact={true} />
            </MemoryRouter>,
        );
        await flush();
    });
    await act(async () => {
        host.querySelector<HTMLButtonElement>(
            'button[aria-label="Actions for Other item"]',
        )?.click();
        await flush();
    });
    expect(document.querySelector('[role="dialog"]')).not.toBeNull();
    expect(document.querySelector('[role="dialog"]')?.textContent).not.toContain('ighlight');
});
