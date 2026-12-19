import { act, createRef } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { ReaderDisplayPanel } from '../ReaderDisplayPanel';
import {
    createDisplayStore,
    type DisplayEnvironment,
    type DisplayStore,
} from '../../../display/displayStore';

Reflect.set(globalThis, 'IS_REACT_ACT_ENVIRONMENT', true);

let host: HTMLDivElement;
let root: Root | null = null;
let store: DisplayStore | null = null;

const memoryEnvironment = (): DisplayEnvironment => {
    let stored: string | null = null;
    return {
        isStorageAllowed: () => true,
        read: () => stored,
        write: (value) => {
            stored = value;
        },
        remove: () => {
            stored = null;
        },
        subscribePermission: () => () => undefined,
        subscribeStorage: () => () => undefined,
    };
};

const renderPanel = (fullscreen?: {
    active: boolean;
    supported: boolean;
    onToggle: () => void;
}) => {
    const trigger = createRef<HTMLButtonElement>();
    act(() =>
        root!.render(
            <div data-free-library-reader-shell="true">
                <button ref={trigger} type="button">
                    Display
                </button>
                <ReaderDisplayPanel
                    open
                    sheet={false}
                    onClose={() => undefined}
                    triggerRef={trigger}
                    onSlot={() => undefined}
                    onReset={() => undefined}
                    controlsHide={{ value: true, onChange: jest.fn() }}
                    {...(fullscreen ? { fullscreen } : {})}
                />
            </div>,
        ),
    );
};

const themeButtons = () =>
    Array.from(
        host.querySelectorAll<HTMLButtonElement>('[role="group"][aria-label="Theme"] button'),
    );

const pressedByLabel = () =>
    Object.fromEntries(
        themeButtons().map((button) => [
            button.textContent?.trim(),
            button.getAttribute('aria-pressed'),
        ]),
    );

beforeEach(() => {
    store = createDisplayStore(memoryEnvironment());
    window.FreeLibraryDisplayV1 = { version: 1, installation: null, store };
    const state = {
        preference: 'dark' as const,
        mode: 'dark' as const,
        persistence: 'available' as const,
        revision: 1,
    };
    window.IARFAppearanceV1 = {
        version: '1.0.0',
        owner: 'test',
        scope: 'document',
        getState: () => state,
        setPreference: () => true,
        subscribe: (listener) => {
            listener(state);
            return () => undefined;
        },
    };
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});

afterEach(() => {
    act(() => root!.unmount());
    root = null;
    host.remove();
    Reflect.deleteProperty(window, 'FreeLibraryDisplayV1');
    Reflect.deleteProperty(window, 'IARFAppearanceV1');
    store!.dispose();
    store = null;
});

test('standard mode presses the saved theme and keeps the usual switch help', () => {
    renderPanel();
    expect(pressedByLabel()).toEqual({ Light: 'false', Dark: 'true', System: 'false' });
    expect(host.textContent).not.toContain('Theme is paused while E-ink mode is on.');
    expect(host.textContent).toContain('A tap in the middle of the page brings them back.');
    expect(host.textContent).not.toContain(
        'In E-ink mode they stay until you tap the middle of the page.',
    );
});

test('the full screen switch appears only where the API is supported and toggles', () => {
    renderPanel({ active: false, supported: false, onToggle: jest.fn() });
    expect(
        [...host.querySelectorAll('[role="switch"]')].map((s) => s.getAttribute('aria-checked')),
    ).toEqual(['true']); // only the controls-hide switch
    const onToggle = jest.fn();
    renderPanel({ active: true, supported: true, onToggle });
    const switches = [...host.querySelectorAll<HTMLButtonElement>('[role="switch"]')];
    const fullscreenSwitch = switches.find((s) =>
        s.closest('div')?.parentElement?.textContent?.includes('Full screen'),
    );
    expect(fullscreenSwitch?.getAttribute('aria-checked')).toBe('true');
    expect(host.textContent).toContain('Press F to toggle.');
    act(() => fullscreenSwitch!.click());
    expect(onToggle).toHaveBeenCalledTimes(1);
});

test('E-ink pauses the theme segment and explains the switch', () => {
    renderPanel();
    act(() => store!.setPreference('eink'));
    expect(pressedByLabel()).toEqual({ Light: 'false', Dark: 'false', System: 'false' });
    expect(themeButtons().every((button) => button.disabled)).toBe(true);
    expect(host.textContent).toContain('Theme is paused while E-ink mode is on.');
    expect(host.textContent).toContain(
        "Black on white with fewer screen updates. Applies to the Library's pages only.",
    );
    expect(host.textContent).toContain(
        'In E-ink mode they stay until you tap the middle of the page.',
    );
    expect(host.textContent).not.toContain('A tap in the middle of the page brings them back.');
});
