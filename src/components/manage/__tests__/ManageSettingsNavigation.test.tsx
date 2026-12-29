import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Link, MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import Manage from '../../Manage';

const mockConfirm =
    jest.fn<(options: { message: string; confirmLabel?: string }) => Promise<boolean>>();
const mockNotify = jest.fn();
let mockSettings: {
    rest_url: string;
    rest_nonce: string;
    is_logged_in: boolean;
    user_id: number;
    is_editor_or_admin: boolean;
    can_manage_settings: boolean;
    translation_review?: { access: boolean };
    setup_offered?: boolean;
    settings_notice?: Record<string, unknown>;
};

jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => mockSettings,
}));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ confirm: mockConfirm, notify: mockNotify }),
}));
jest.mock('../ModerationQueue', () => ({
    __esModule: true,
    default: () => <p>Moderation panel</p>,
}));
jest.mock('../TypeManager', () => ({
    __esModule: true,
    default: () => <p>Type panel</p>,
}));
jest.mock('../CategoryManager', () => ({
    __esModule: true,
    default: () => <p>Category panel</p>,
}));
jest.mock('../CollectionManager', () => ({
    __esModule: true,
    default: () => <p>Collection panel</p>,
}));
jest.mock('../AuthorManager', () => ({
    __esModule: true,
    default: () => <p>Author panel</p>,
}));
jest.mock('../QuickFiltersManager', () => ({
    __esModule: true,
    default: () => <p>Quick Filters panel</p>,
}));
jest.mock('../TranslationsManager', () => ({
    __esModule: true,
    default: () => <p>Translations panel</p>,
}));
jest.mock('../LibrarySettings', () => {
    const { createElement, useState } = jest.requireActual('react') as typeof import('react');
    function SettingsPanel({
        onDirtyChange,
        section,
        onSetUp,
    }: {
        onDirtyChange: (dirty: boolean) => void;
        section: string;
        onSetUp: () => void;
    }) {
        const [draft, setDraft] = useState('');
        return createElement(
            'div',
            { 'data-testid': 'settings-panel' },
            section === 'setup' ? 'Settings panel at the setup' : `Settings panel (${section})`,
            createElement('button', { onClick: onSetUp }, 'Finish'),
            createElement('input', {
                'aria-label': 'Settings draft',
                value: draft,
                onChange: (event: { target: HTMLInputElement }) => {
                    setDraft(event.target.value);
                    onDirtyChange(true);
                },
            }),
        );
    }
    return { __esModule: true, default: SettingsPanel };
});

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const originalAct = (globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean })
    .IS_REACT_ACT_ENVIRONMENT;
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;

const waitFor = async (predicate: () => boolean, message = 'Condition not reached') => {
    const deadline = Date.now() + 2000;
    while (!predicate()) {
        if (Date.now() > deadline) throw new Error(message);
        await act(async () => {
            await new Promise((resolve) => setTimeout(resolve, 0));
        });
    }
};

const draftInput = () => host.querySelector<HTMLInputElement>('input[aria-label="Settings draft"]');
const typeDraft = async (value: string) => {
    const input = draftInput();
    if (!input) throw new Error('Settings draft input did not mount.');
    await act(async () => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(
            input,
            value,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
};

const mountMemory = async (entry: string) => {
    await act(async () => {
        root.render(
            <MemoryRouter initialEntries={[entry]}>
                <Link to="/catalogue">Catalogue link</Link>
                <Link to="/manage?tab=moderation">Moderation tab link</Link>
                <Link to="/manage?tab=settings">Settings tab link</Link>
                <Routes>
                    <Route path="/manage" element={<Manage />} />
                    <Route path="/catalogue" element={<p>Catalogue page</p>} />
                </Routes>
            </MemoryRouter>,
        );
    });
    await waitFor(() => host.textContent?.includes('Library Management') === true);
};

const anchor = (label: string) => {
    const link = Array.from(host.querySelectorAll<HTMLAnchorElement>('a')).find(
        (element) => element.textContent === label,
    );
    if (!link) throw new Error(`Missing link ${label}`);
    return link;
};

const click = async (element: HTMLElement) => {
    await act(async () => {
        element.dispatchEvent(
            new MouseEvent('click', { bubbles: true, cancelable: true, button: 0, composed: true }),
        );
        await Promise.resolve();
    });
};

const tabButton = (label: string) => {
    const button = Array.from(
        host.querySelectorAll<HTMLButtonElement>('nav[aria-label="Manage"] button'),
    ).find((element) => element.textContent?.trim() === label);
    if (!button) throw new Error(`Missing tab ${label}`);
    return button;
};

const historyState = (index: number) => ({
    usr: null,
    key: `entry-${index}`,
    idx: index,
});
const historyUrls = [
    '/manage?tab=moderation',
    '/manage?tab=types',
    '/manage?tab=settings',
    '/manage?tab=authors',
    '/manage?tab=collections',
];
const historyIndex = () => {
    const state = window.history.state as { idx?: unknown } | null;
    return typeof state?.idx === 'number' ? state.idx : null;
};
const historySearch = (index: number) => {
    const query = (historyUrls[index] ?? '').split('?')[1];
    return query ? `?${new URLSearchParams(query).toString()}` : '';
};
const waitForHistory = (index: number) =>
    waitFor(
        () => historyIndex() === index && window.location.search === historySearch(index),
        `history did not reach entry ${index}`,
    );
const seedHistory = async (activeIndex = 2) => {
    window.history.replaceState(historyState(0), '', historyUrls[0] ?? '/');
    for (let index = 1; index < historyUrls.length; index++)
        window.history.pushState(historyState(index), '', historyUrls[index]);
    if (activeIndex !== historyUrls.length - 1) {
        await act(async () => {
            window.history.go(activeIndex - (historyUrls.length - 1));
            await Promise.resolve();
        });
        await waitForHistory(activeIndex);
    }
};
const mountBrowser = async (activeIndex = 2) => {
    await seedHistory(activeIndex);
    await act(async () => {
        root.render(
            <BrowserRouter>
                <Routes>
                    <Route path="/manage" element={<Manage />} />
                </Routes>
            </BrowserRouter>,
        );
    });
    await waitFor(() => host.textContent?.includes('Library Management') === true);
    await waitFor(() => draftInput() !== null, 'Settings draft did not mount.');
};

const deferredConfirm = () => {
    let resolve!: (value: boolean) => void;
    const promise = new Promise<boolean>((accept) => {
        resolve = accept;
    });
    mockConfirm.mockReturnValueOnce(promise);
    return async (value: boolean) => {
        await act(async () => {
            resolve(value);
            await promise;
            await Promise.resolve();
        });
    };
};

beforeEach(() => {
    mockSettings = {
        rest_url: 'https://library.example/wp-json/free-library/v1/',
        rest_nonce: 'synthetic-nonce',
        is_logged_in: true,
        user_id: 9,
        is_editor_or_admin: true,
        can_manage_settings: true,
    };
    mockConfirm.mockReset().mockResolvedValue(true);
    mockNotify.mockReset();
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});

afterEach(async () => {
    act(() => root.unmount());
    host.remove();
    const index = historyIndex();
    if (index !== null && index > 0) {
        await act(async () => {
            window.history.go(-index);
            await Promise.resolve();
        });
        await waitFor(() => historyIndex() === 0, 'history did not reset');
    }
    window.history.replaceState(historyState(0), '', '/');
    if (originalAct === undefined)
        delete (globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean })
            .IS_REACT_ACT_ENVIRONMENT;
    else
        (
            globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean }
        ).IS_REACT_ACT_ENVIRONMENT = originalAct;
});

test('a library that is not set up leads its administrator to the setup, and nobody else', async () => {
    const card = () => host.querySelector('[aria-labelledby="fl-setup-card"]');
    mockSettings.setup_offered = true;
    await mountMemory('/manage?tab=moderation');
    const start = card()?.querySelector('button');
    expect(start?.textContent).toBe('Start the setup');
    await click(start!);
    await waitFor(() => host.textContent?.includes('Settings panel at the setup') === true);
    expect(card()).toBeNull();
    // Coming back to the settings later opens them where they always open.
    await click(tabButton('Moderation'));
    expect(card()).not.toBeNull();
    await click(anchor('Settings tab link'));
    await waitFor(() => host.textContent?.includes('Settings panel') === true);
    expect(host.textContent).not.toContain('at the setup');

    await click(
        [...host.querySelectorAll('button')].find((each) => each.textContent === 'Finish')!,
    );
    await click(tabButton('Moderation'));
    expect(card()).toBeNull();

    for (const other of [
        { setup_offered: false },
        { setup_offered: true, can_manage_settings: false },
    ]) {
        await act(async () => root.unmount());
        root = createRoot(host);
        mockSettings = { ...mockSettings, can_manage_settings: true, ...other };
        await mountMemory('/manage?tab=moderation');
        expect(card()).toBeNull();
    }
});

test('an answer from Google is shown before the part that the address names', async () => {
    mockSettings = { ...mockSettings, settings_notice: { auth_success: '1' } };
    await mountMemory('/manage?tab=settings&section=files');
    await waitFor(() => host.textContent?.includes('Settings panel (google)') === true);
    expect(host.textContent).not.toContain('Settings panel (files)');
});

test('the parts of the settings are listed below them, and switching keeps what was typed', async () => {
    await mountMemory('/manage?tab=settings');
    await waitFor(() => draftInput() !== null, 'Settings draft did not mount.');
    expect(host.textContent).toContain('Settings panel (general)');
    await typeDraft('Draft title');
    await click(tabButton('Encryption'));
    expect(host.textContent).toContain('Settings panel (encryption)');
    expect(tabButton('Encryption').getAttribute('aria-current')).toBe('true');
    expect(tabButton('Settings').getAttribute('aria-current')).toBe('page');
    expect(draftInput()?.value).toBe('Draft title');
    expect(mockConfirm).not.toHaveBeenCalled();
    await click(tabButton('Moderation'));
    await waitFor(() => host.textContent?.includes('Moderation panel') === true);
    expect(() => tabButton('Encryption')).toThrow();
    await click(tabButton('Settings'));
    await waitFor(() => host.textContent?.includes('Settings panel (general)') === true);
});

test('where there is no room, a button names the section and opens the list', async () => {
    await mountMemory('/manage?tab=settings');
    await waitFor(() => draftInput() !== null, 'Settings draft did not mount.');
    const menu = host.querySelector<HTMLButtonElement>('button[aria-expanded]')!;
    const list = document.getElementById(menu.getAttribute('aria-controls')!)!;
    expect(menu.textContent).toBe('Settings: General');
    expect(list.classList.contains('hidden')).toBe(true);
    await click(menu);
    expect(menu.getAttribute('aria-expanded')).toBe('true');
    expect(list.classList.contains('hidden')).toBe(false);
    await click(tabButton('Assistants'));
    expect(menu.textContent).toBe('Settings: Assistants');
    expect(menu.getAttribute('aria-expanded')).toBe('false');
});

test('unsaved settings ask before an in-app layout link and stay on rejection', async () => {
    await mountMemory('/manage?tab=settings');
    await waitFor(() => draftInput() !== null, 'Settings draft did not mount.');
    await typeDraft('Draft title');

    mockConfirm.mockResolvedValueOnce(false);
    await click(anchor('Catalogue link'));
    await waitFor(() => mockConfirm.mock.calls.length === 1, 'Confirm did not appear.');
    expect(mockConfirm).toHaveBeenCalledWith(
        expect.objectContaining({
            message: 'Discard your unsaved settings before changing tabs?',
            confirmLabel: 'Discard changes',
        }),
    );
    expect(draftInput()?.value).toBe('Draft title');
    expect(host.textContent).not.toContain('Catalogue page');

    mockConfirm.mockResolvedValueOnce(true);
    await click(anchor('Catalogue link'));
    await waitFor(() => host.textContent?.includes('Catalogue page') === true);
    expect(mockConfirm).toHaveBeenCalledTimes(2);
    expect(host.textContent).not.toContain('Settings panel');
});

test('an accepted navigation away from settings clears the dirty flag', async () => {
    await mountMemory('/manage?tab=settings');
    await waitFor(() => draftInput() !== null, 'Settings draft did not mount.');
    await typeDraft('Draft title');

    mockConfirm.mockResolvedValueOnce(true);
    await click(anchor('Moderation tab link'));
    await waitFor(() => host.textContent?.includes('Moderation panel') === true);
    expect(mockConfirm).toHaveBeenCalledTimes(1);

    await click(tabButton('Settings'));
    await waitFor(() => draftInput() !== null, 'Settings draft did not mount.');
    expect(mockConfirm).toHaveBeenCalledTimes(1);
    expect(draftInput()?.value).toBe('');
});

test('declining a Back restores the guarded entry and keeps the draft', async () => {
    await mountBrowser(2);
    await typeDraft('Draft title');
    const answer = deferredConfirm();
    await act(async () => {
        window.history.back();
        await Promise.resolve();
    });
    await waitFor(() => mockConfirm.mock.calls.length === 1, 'Confirm did not appear.');
    await waitForHistory(1);
    expect(draftInput()?.value).toBe('Draft title');

    await answer(false);
    await waitForHistory(2);
    expect(host.textContent).not.toContain('Type panel');
    expect(draftInput()?.value).toBe('Draft title');
});

test('declining Forward keeps the draft and accepting Forward leaves', async () => {
    await mountBrowser(2);
    await typeDraft('Draft title');
    const decline = deferredConfirm();
    await act(async () => {
        window.history.forward();
        await Promise.resolve();
    });
    await waitFor(() => mockConfirm.mock.calls.length === 1, 'Confirm did not appear.');
    await waitForHistory(3);
    await decline(false);
    await waitForHistory(2);
    expect(draftInput()?.value).toBe('Draft title');

    const accept = deferredConfirm();
    await act(async () => {
        window.history.forward();
        await Promise.resolve();
    });
    await waitFor(() => mockConfirm.mock.calls.length === 2, 'Confirm did not appear.');
    await accept(true);
    await waitForHistory(3);
    await waitFor(() => host.textContent?.includes('Author panel') === true);
    expect(draftInput()).toBeNull();
});

test('two quick Backs with the first declined keep the draft and stay on Settings', async () => {
    await mountBrowser(2);
    await typeDraft('Draft title');
    const decline = deferredConfirm();
    await act(async () => {
        window.history.back();
        await Promise.resolve();
    });
    await waitFor(() => mockConfirm.mock.calls.length === 1, 'Confirm did not appear.');
    await waitForHistory(1);

    await act(async () => {
        window.history.back();
        await Promise.resolve();
    });
    await waitForHistory(2);
    expect(mockConfirm).toHaveBeenCalledTimes(1);
    expect(draftInput()?.value).toBe('Draft title');

    await decline(false);
    await waitFor(() => historyIndex() === 2 && window.location.search === '?tab=settings');
    expect(mockConfirm).toHaveBeenCalledTimes(1);
    expect(draftInput()?.value).toBe('Draft title');
});

test('an accepted Back leaves settings', async () => {
    await mountBrowser(2);
    await typeDraft('Draft title');
    const accept = deferredConfirm();
    await act(async () => {
        window.history.back();
        await Promise.resolve();
    });
    await waitFor(() => mockConfirm.mock.calls.length === 1, 'Confirm did not appear.');
    await accept(true);
    await waitForHistory(1);
    await waitFor(() => host.textContent?.includes('Type panel') === true);
    expect(draftInput()).toBeNull();
});
