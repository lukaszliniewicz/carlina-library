import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act, type ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { libraryReadRequest } from '../../utils/libraryReadRequest';
import { libraryRestTransport } from '../../utils/libraryRestTransport';
import HighlightManager from '../highlights/HighlightManager';
import HighlightsSection from '../highlights/HighlightsSection';
import HighlightButton from '../highlights/HighlightButton';
import { HIGHLIGHTS_CHANGED, type HighlightsResponse } from '../../services/highlights';
import type { FreeLibrarySettings } from '../../types';

const mockSettings: FreeLibrarySettings = {
    rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
    rest_nonce: 'synthetic-highlights-nonce',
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
    highlight_settings: undefined,
};
const mockNotify = jest.fn();
const changed = jest.fn();
const mockTell = jest.fn();
jest.mock('../../contexts/SettingsContext', () => ({
    useSettings: () => mockSettings,
    useChangeSettings: () => mockTell,
}));
jest.mock('../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify }),
}));
jest.mock('../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../utils/libraryReadRequest')>(
        '../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
jest.mock('../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
// Modal/card layout has its own fixtures; these cases exercise read admission.
jest.mock('../Modal', () => ({
    __esModule: true,
    default: ({ children }: { children: ReactNode }) => <div>{children}</div>,
}));
jest.mock('../ItemCard', () => ({
    __esModule: true,
    default: () => <div>Admitted highlight card</div>,
}));

const fetchMock = jest.mocked(libraryReadRequest);
const postMock = jest.mocked(libraryRestTransport);
const settings = { enabled: true, mode: 'cards' as const, limit: 8 };
const placeholder = {
    id: 29,
    title: 'Unavailable selection',
    is_highlighted: true,
    highlight_unavailable: true,
    capabilities: { highlight: true },
};
const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const originalAct = controls.IS_REACT_ACT_ENVIRONMENT;
const originalSettings = Object.getOwnPropertyDescriptor(window, 'freeLibrarySettings');
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    jest.useFakeTimers();
    mockSettings.is_editor_or_admin = true;
    mockSettings.is_logged_in = true;
    mockSettings.user_id = 7;
    mockSettings.highlight_settings = undefined;
    window.freeLibrarySettings = mockSettings;
    mockNotify.mockReset();
    fetchMock.mockReset();
    postMock.mockReset();
    changed.mockReset();
    window.addEventListener(HIGHLIGHTS_CHANGED, changed);
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    window.removeEventListener(HIGHLIGHTS_CHANGED, changed);
    jest.useRealTimers();
    if (originalAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = originalAct;
    if (originalSettings) Object.defineProperty(window, 'freeLibrarySettings', originalSettings);
    else Reflect.deleteProperty(window, 'freeLibrarySettings');
});
const mount = (child: ReactNode) => act(async () => root.render(child));

test('the minimal unavailable selection retains its removal action', async () => {
    fetchMock.mockResolvedValue({ settings, items: [placeholder] });
    await mount(<HighlightManager onClose={() => {}} />);
    expect(host.textContent).toContain('Unavailable selection');
    expect(host.textContent).toContain('Not currently available. You can remove this selection.');
    expect(
        host.querySelector('button[title="Remove highlight: Unavailable selection"]'),
    ).not.toBeNull();
    expect(host.querySelector('[role="alert"]')).toBeNull();
});

test('a malformed author is contained by the existing load failure', async () => {
    fetchMock.mockResolvedValue({
        settings,
        items: [{ id: 17, title: 'Malformed row', item_author: { text: 'Object child' } }],
    });
    await mount(<HighlightManager onClose={() => {}} />);
    expect(host.querySelector('[role="alert"]')?.textContent).toContain(
        'Could not load highlights.',
    );
    expect(host.textContent).not.toContain('Malformed row');
});

test('malformed search hints offer no action and use the existing search failure', async () => {
    fetchMock
        .mockResolvedValueOnce({ settings, items: [] })
        .mockResolvedValueOnce([
            { id: 17, title: 'Unproved hint', capabilities: { highlight: 'false' } },
        ]);
    await mount(<HighlightManager onClose={() => {}} />);
    const input = host.querySelector<HTMLInputElement>('#fl-highlight-search');
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
    if (!input || !setter) throw new Error('Missing highlight search input');
    await act(async () => {
        setter.call(input, 'resource');
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    await act(async () => jest.advanceTimersByTime(350));
    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(host.textContent).toContain('Search failed. Please try again.');
    expect(host.textContent).not.toContain('Unproved hint');
});

test('highlight search offers the next page instead of stopping at twelve', async () => {
    fetchMock.mockResolvedValueOnce({ settings, items: [] });
    fetchMock.mockResolvedValueOnce(
        Array.from({ length: 12 }, (_, index) => ({
            id: index + 1,
            title: `Hint ${index + 1}`,
            capabilities: { highlight: true },
        })),
    );
    await mount(<HighlightManager onClose={() => {}} />);
    const input = host.querySelector<HTMLInputElement>('#fl-highlight-search');
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
    if (!input || !setter) throw new Error('Missing highlight search input');
    await act(async () => {
        setter.call(input, 'resource');
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    await act(async () => jest.advanceTimersByTime(350));
    expect(fetchMock.mock.calls[1]?.[0].path).toContain('page=1');
    const more = Array.from(host.querySelectorAll('button')).find(
        (node) => node.textContent?.trim() === 'Load more matches',
    );
    expect(more).toBeDefined();
    fetchMock.mockResolvedValueOnce([
        { id: 99, title: 'Later hint', capabilities: { highlight: true } },
    ]);
    await act(async () => more!.click());
    expect(fetchMock.mock.calls[2]?.[0].path).toContain('page=2');
    expect(host.textContent).toContain('Later hint');
});

test('malformed bootstrap settings permit a checked REST refresh', async () => {
    mockSettings.is_editor_or_admin = false;
    mockSettings.highlight_settings = { ...settings, enabled: 'false' };
    fetchMock.mockResolvedValue({ settings, items: [{ id: 17, title: 'Valid row' }] });
    await mount(<HighlightsSection />);
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(host.textContent).toContain('Admitted highlight card');
});

test.each([false, true])(
    'switched off, nothing is asked for or said (editor: %p)',
    async (editor) => {
        mockSettings.is_editor_or_admin = editor;
        mockSettings.highlight_settings = { ...settings, enabled: false };
        await mount(<HighlightsSection />);
        expect(fetchMock).not.toHaveBeenCalled();
        expect(host.textContent).toBe('');
    },
);

test('an edit response cannot publish another session’s pending selection', async () => {
    let complete: (value: unknown) => void = () => {
        throw new Error('Missing pending response');
    };
    fetchMock.mockReturnValueOnce(
        new Promise((resolve) => {
            complete = resolve;
        }),
    );
    await mount(<HighlightManager onClose={() => {}} />);
    window.freeLibrarySettings = { ...mockSettings, user_id: 9 };
    await act(async () =>
        complete({ settings, items: [{ ...placeholder, title: 'Previous session selection' }] }),
    );
    expect(host.textContent).not.toContain('Previous session selection');
    expect(host.textContent).toContain('The session changed. Reload before managing highlights.');
});

test.each([
    { rest_nonce: 'different-synthetic-nonce' },
    { rest_url: `${window.location.origin}/different-rest/` },
    { is_editor_or_admin: false },
])('pending edit reads also refuse credential, endpoint and role drift: %p', async (patch) => {
    let complete: (value: unknown) => void = () => {
        throw new Error('Missing response');
    };
    fetchMock.mockReturnValueOnce(
        new Promise((resolve) => {
            complete = resolve;
        }),
    );
    await mount(<HighlightManager onClose={() => {}} />);
    expect(fetchMock.mock.calls[0]?.[0]).toMatchObject({
        headers: { 'X-WP-Nonce': 'synthetic-highlights-nonce' },
        restUrl: mockSettings.rest_url,
    });
    window.freeLibrarySettings = { ...mockSettings, ...patch };
    await act(async () => complete({ settings, items: [placeholder] }));
    expect(host.textContent).not.toContain('Unavailable selection');
    expect(host.textContent).toContain('The session changed. Reload before managing highlights.');
});

test('anonymous highlights use no nonce and native nonce refusal does not retry', async () => {
    mockSettings.is_logged_in = false;
    mockSettings.user_id = 0;
    mockSettings.is_editor_or_admin = false;
    fetchMock.mockResolvedValue({ settings, items: [] });
    await mount(<HighlightsSection />);
    expect(fetchMock.mock.calls[0]?.[0]).toMatchObject({
        headers: {},
        restUrl: mockSettings.rest_url,
        path: 'highlights',
    });
    await act(async () => root.unmount());
    root = createRoot(host);
    mockSettings.is_logged_in = true;
    mockSettings.user_id = 7;
    mockSettings.is_editor_or_admin = true;
    fetchMock
        .mockReset()
        .mockRejectedValue({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } });
    await mount(<HighlightManager onClose={() => {}} />);
    expect(host.textContent).toContain('The session changed. Reload before managing highlights.');
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

const buttonItem = { id: 17, title: 'Current resource', capabilities: { highlight: true } };
const acknowledgement = (data: unknown, ok = true, status = 200) => ({
    ok,
    status,
    data,
    headers: { get: () => null },
});
const click = async (label: string) => {
    const button = [...host.querySelectorAll('button')].find(
        (node) => node.textContent?.trim() === label || node.title === label,
    );
    if (!button) throw new Error(`Missing highlight button: ${label}`);
    await act(async () => button.click());
};

test('a checked current mutation emits once with captured credentials', async () => {
    postMock.mockResolvedValue(acknowledgement({ id: 17, is_highlighted: true }));
    const onAction = jest.fn();
    await mount(<HighlightButton item={buttonItem} onAction={onAction} />);
    await click('Highlight item: Current resource');
    expect(postMock).toHaveBeenCalledTimes(1);
    expect(postMock.mock.calls[0]?.[0]).toMatchObject({
        headers: { 'X-WP-Nonce': 'synthetic-highlights-nonce' },
        data: { highlighted: true },
    });
    expect(changed).toHaveBeenCalledTimes(1);
    expect(mockNotify).toHaveBeenCalledWith('Added to highlights.', 'success');
    expect(onAction).toHaveBeenCalledTimes(1);
});

test.each(['account', 'item', 'unmount'])(
    'late mutation completion cannot affect its replacement: %s',
    async (replacement) => {
        let complete: (value: Awaited<ReturnType<typeof libraryRestTransport>>) => void = () => {
            throw new Error('Missing response');
        };
        postMock.mockReturnValueOnce(
            new Promise((resolve) => {
                complete = resolve;
            }),
        );
        const onAction = jest.fn();
        await mount(<HighlightButton item={buttonItem} onAction={onAction} />);
        await click('Highlight item: Current resource');
        if (replacement === 'account') window.freeLibrarySettings = { ...mockSettings, user_id: 9 };
        else if (replacement === 'item')
            await mount(<HighlightButton item={{ ...buttonItem, id: 18 }} onAction={onAction} />);
        else {
            act(() => root.unmount());
            root = createRoot(host);
        }
        await act(async () => complete(acknowledgement({ id: 17, is_highlighted: true })));
        expect(changed).not.toHaveBeenCalled();
        expect(mockNotify).not.toHaveBeenCalled();
        expect(onAction).not.toHaveBeenCalled();
    },
);

test('an unconfirmed settings write keeps the local draft and emits no success', async () => {
    fetchMock.mockResolvedValue({ settings, items: [] });
    postMock.mockResolvedValue(acknowledgement({}, false, 500));
    await mount(<HighlightManager onClose={() => {}} />);
    const input = host.querySelector<HTMLInputElement>('#fl-highlight-limit');
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
    if (!input || !setter) throw new Error('Missing highlight limit');
    await act(async () => {
        setter.call(input, '9');
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    await click('Save display settings');
    expect(postMock.mock.calls[0]?.[0]).toMatchObject({
        headers: { 'X-WP-Nonce': 'synthetic-highlights-nonce' },
        data: { ...settings, limit: 9 },
    });
    expect(input.value).toBe('9');
    expect(changed).not.toHaveBeenCalled();
    expect(mockNotify).toHaveBeenCalledWith(
        'Could not save highlight settings. Your changes are still here.',
        'error',
    );
    expect(
        [...host.querySelectorAll('button')].find(
            (node) => node.textContent === 'Save display settings',
        )?.disabled,
    ).toBe(false);
});

test('late settings completion cannot announce success after credentials change', async () => {
    fetchMock.mockResolvedValue({ settings, items: [] });
    let complete: (value: Awaited<ReturnType<typeof libraryRestTransport>>) => void = () => {
        throw new Error('Missing response');
    };
    postMock.mockReturnValueOnce(
        new Promise((resolve) => {
            complete = resolve;
        }),
    );
    await mount(<HighlightManager onClose={() => {}} />);
    const input = host.querySelector<HTMLInputElement>('#fl-highlight-limit');
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set;
    if (!input || !setter) throw new Error('Missing highlight limit');
    await act(async () => {
        setter.call(input, '9');
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    await click('Save display settings');
    window.freeLibrarySettings = { ...mockSettings, rest_nonce: 'replacement-synthetic-nonce' };
    await act(async () => complete(acknowledgement({ settings: { ...settings, limit: 9 } })));
    expect(changed).not.toHaveBeenCalled();
    expect(mockNotify).not.toHaveBeenCalled();
    expect(host.textContent).toContain('The session changed. Reload before managing highlights.');
});

test('an anonymous first view shows the preloaded highlights without reading, then reads on change', async () => {
    mockSettings.is_logged_in = false;
    mockSettings.is_editor_or_admin = false;
    mockSettings.user_id = 0;
    mockSettings.highlight_settings = settings;
    fetchMock.mockResolvedValue({ settings, items: [] });
    const preloaded = {
        settings,
        items: [{ id: 3, title: 'Preloaded highlight' }],
    } as unknown as HighlightsResponse;
    await mount(<HighlightsSection contentLanguage="en" preloaded={preloaded} />);
    expect(fetchMock).not.toHaveBeenCalled();
    expect(host.textContent).toContain('Admitted highlight card');
    await act(async () => {
        window.dispatchEvent(new CustomEvent(HIGHLIGHTS_CHANGED, { detail: {} }));
    });
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

test('a signed-in reader never starts from a preload', async () => {
    fetchMock.mockResolvedValue({ settings, items: [] });
    const preloaded = {
        settings,
        items: [{ id: 3, title: 'Preloaded highlight' }],
    } as unknown as HighlightsResponse;
    await mount(<HighlightsSection contentLanguage="en" preloaded={preloaded} />);
    expect(fetchMock).toHaveBeenCalledTimes(1);
});
