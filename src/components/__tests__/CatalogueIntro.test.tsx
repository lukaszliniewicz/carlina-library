import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';

const mockSettings: Record<string, unknown> = { can_manage_settings: false };

const mockChange = jest.fn();
jest.mock('../../contexts/SettingsContext', () => ({
    useSettings: () => mockSettings,
    useChangeSettings: () => mockChange,
}));
jest.mock('../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ confirm: async () => true }),
}));
jest.mock('../manage/CataloguePresentation', () => {
    const { useKeepPresentation } = jest.requireActual<
        typeof import('../../hooks/useLibraryPresentation')
    >('../../hooks/useLibraryPresentation');
    return {
        __esModule: true,
        // As the form does it: keep what was saved, then say so.
        default: function Form({ onSaved }: { onSaved?: () => void }) {
            const keep = useKeepPresentation();
            return (
                <button
                    type="button"
                    onClick={() => {
                        keep({
                            catalogue_name: 'Saved heading',
                            catalogue_summary: 'Saved summary',
                        });
                        onSaved?.();
                    }}
                >
                    Save introduction
                </button>
            );
        },
    };
});
jest.mock('../Modal', () => ({
    __esModule: true,
    default: ({ children }: { children?: React.ReactNode }) => <div>{children}</div>,
}));

import CatalogueIntro from '../CatalogueIntro';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let root: Root;
let mount: HTMLDivElement;
beforeEach(() => {
    (window as unknown as { freeLibrarySettings?: unknown }).freeLibrarySettings = undefined;
    document.documentElement.lang = 'de-DE';
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
    document.documentElement.lang = '';
});

it('marks served catalogue copy in another language than the interface', () => {
    mockSettings.presentation = {
        catalogue_name: 'Biblioteka',
        catalogue_summary: 'Zasoby biblioteki.',
        display_language: 'pl',
    };
    act(() => root.render(<CatalogueIntro />));
    expect(mount.querySelector('h1')?.getAttribute('lang')).toBe('pl');
    expect(mount.querySelector('p')?.getAttribute('lang')).toBe('pl');
    expect(mount.textContent).toContain('Biblioteka');
});

it('omits the language attribute when the copy is in the interface language', () => {
    mockSettings.presentation = {
        catalogue_name: 'Bibliothek',
        catalogue_summary: 'Bestand der Bibliothek.',
        display_language: 'de',
    };
    act(() => root.render(<CatalogueIntro />));
    expect(mount.querySelector('h1')?.hasAttribute('lang')).toBe(false);
    expect(mount.querySelector('p')?.hasAttribute('lang')).toBe(false);
});

it('leaves the room to the books when the introduction is switched off', () => {
    mockSettings.presentation = {
        catalogue_name: 'Biblioteka',
        catalogue_summary: 'Zasoby biblioteki.',
        display_language: 'pl',
    };
    mockSettings.hide_catalogue_intro = true;
    try {
        act(() => root.render(<CatalogueIntro />));
        // The heading stays for screen readers.
        expect(mount.querySelector('h1')?.className).toBe('sr-only');
        expect(mount.querySelector('h1')?.getAttribute('lang')).toBe('pl');
        expect(mount.textContent).toBe('Biblioteka');
    } finally {
        delete mockSettings.hide_catalogue_intro;
    }
});

it('shows only the description where the bar carries the name', () => {
    mockSettings.presentation = {
        catalogue_name: 'Biblioteka',
        catalogue_summary: 'Zasoby biblioteki.',
        display_language: 'pl',
    };
    mockSettings.name_in_bar = true;
    try {
        act(() => root.render(<CatalogueIntro />));
        expect(mount.querySelector('h1')?.className).toBe('sr-only');
        expect(mount.querySelector('p')?.textContent).toBe('Zasoby biblioteki.');
        expect(mount.querySelector('p')?.getAttribute('lang')).toBe('pl');
        mockSettings.hide_catalogue_intro = true;
        act(() => root.render(<CatalogueIntro />));
        expect(mount.textContent).toBe('Biblioteka');
    } finally {
        delete mockSettings.name_in_bar;
        delete mockSettings.hide_catalogue_intro;
    }
});

it('leaves stored copy from older bootstraps untouched', () => {
    mockSettings.presentation = {
        catalogue_name: 'Free Library',
        catalogue_summary: 'Explore the catalogue.',
    };
    act(() => root.render(<CatalogueIntro />));
    expect(mount.querySelector('h1')?.hasAttribute('lang')).toBe(false);
    expect(mount.textContent).toContain('Explore the catalogue.');
});

it('adds no language attribute when the page declares no language', () => {
    document.documentElement.lang = '';
    mockSettings.presentation = {
        catalogue_name: 'Free Library',
        catalogue_summary: 'Explore the catalogue.',
        display_language: 'en',
    };
    act(() => root.render(<CatalogueIntro />));
    expect(mount.querySelector('h1')?.hasAttribute('lang')).toBe(false);
    expect(mount.querySelector('p')?.hasAttribute('lang')).toBe(false);
});

it('keeps the saved introduction in the bootstrap for a later mount', () => {
    mockSettings.can_manage_settings = true;
    mockSettings.presentation = {
        catalogue_name: 'Old heading',
        catalogue_summary: 'Old summary',
    };
    (window as unknown as { freeLibrarySettings?: unknown }).freeLibrarySettings = {
        presentation: { catalogue_name: 'Old heading', catalogue_summary: 'Old summary' },
    };
    act(() => root.render(<CatalogueIntro />));
    act(() =>
        mount
            .querySelector<HTMLButtonElement>('button[aria-label="Edit catalogue introduction"]')
            ?.click(),
    );
    act(() =>
        [...mount.querySelectorAll('button')]
            .find((node) => node.textContent === 'Save introduction')
            ?.click(),
    );
    const bootstrap = (window as unknown as { freeLibrarySettings?: { presentation?: unknown } })
        .freeLibrarySettings;
    expect(bootstrap?.presentation).toEqual({
        catalogue_name: 'Saved heading',
        catalogue_summary: 'Saved summary',
        display_language: 'en',
    });
    // The bar and the other pages follow.
    expect(mockChange).toHaveBeenCalledWith(
        expect.objectContaining({
            presentation: expect.objectContaining({ catalogue_name: 'Saved heading' }),
        }),
    );
    // A remount (navigating away and back) reads the bootstrap again.
    act(() => root.unmount());
    root = createRoot(mount);
    act(() => root.render(<CatalogueIntro />));
    expect(mount.querySelector('h1')?.textContent).toBe('Saved heading');
    expect(mount.querySelector('p')?.textContent).toBe('Saved summary');
    mockSettings.can_manage_settings = false;
});
