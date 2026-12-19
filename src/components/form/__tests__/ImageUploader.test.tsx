import { act, type ComponentProps } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import ImageUploader from '../ImageUploader';

type NativeEvent = 'close' | 'select';
type NativeListener = () => void;
const mockNotify = jest.fn();
const mockSettings = {
    is_logged_in: true,
    is_editor_or_admin: true,
    user_id: 17,
    rest_nonce: 'synthetic-image-session',
    rest_url: 'https://library.example.invalid/wp-json/free-library/v1/',
};
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify }),
}));
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => mockSettings,
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const openClass = 'free-library-media-frame-open';
const originalWp = Object.getOwnPropertyDescriptor(window, 'wp');
const originalSettings = Object.getOwnPropertyDescriptor(window, 'freeLibrarySettings');

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing native image fixture value.');
    return value;
}

const nativeFrame = () => {
    const listeners = new Map<NativeEvent, Set<NativeListener>>();
    let choice: unknown = { id: 41, url: 'https://example.invalid/image.jpg' };
    const emit = (event: NativeEvent) => {
        for (const listener of [...(listeners.get(event) || [])]) listener();
    };
    return {
        on: jest.fn((event: NativeEvent, listener: NativeListener) => {
            if (!listeners.has(event)) listeners.set(event, new Set());
            listeners.get(event)?.add(listener);
        }),
        off: jest.fn((event: NativeEvent, listener: NativeListener) => {
            listeners.get(event)?.delete(listener);
        }),
        open: jest.fn(),
        close: jest.fn(() => emit('close')),
        state: () => ({
            get: () => ({
                first: () => ({
                    toJSON: () => choice,
                }),
            }),
        }),
        emit,
        setChoice: (value: unknown) => {
            choice = value;
        },
        listenerCount: (event: NativeEvent) => listeners.get(event)?.size || 0,
    };
};
const frames: ReturnType<typeof nativeFrame>[] = [];
const factory = jest.fn(() => {
    const frame = nativeFrame();
    frames.push(frame);
    return frame;
});
const frame = () => {
    const current = frames[0];
    if (!current) throw new Error('Missing native media frame fixture.');
    return current;
};
let root: Root | null;
let host: HTMLDivElement;
let props: ComponentProps<typeof ImageUploader>;
const render = async (next: Partial<typeof props> = {}) => {
    props = { ...props, ...next };
    await act(async () => root?.render(<ImageUploader {...props} />));
};
const unmount = async () => {
    await act(async () => root?.unmount());
    root = null;
};
const open = async (twice = false) => {
    const button = host.querySelector<HTMLButtonElement>('button.button');
    if (!button) throw new Error('Missing native image-open control.');
    await act(async () => {
        button.click();
        if (twice) button.click();
    });
};

beforeEach(() => {
    frames.length = 0;
    factory.mockClear();
    mockNotify.mockReset();
    Object.assign(mockSettings, {
        is_logged_in: true,
        is_editor_or_admin: true,
        user_id: 17,
        rest_nonce: 'synthetic-image-session',
        rest_url: 'https://library.example.invalid/wp-json/free-library/v1/',
    });
    Object.defineProperty(window, 'freeLibrarySettings', {
        configurable: true,
        value: { ...mockSettings },
    });
    Object.defineProperty(window, 'wp', { configurable: true, value: { media: factory } });
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    props = { onSelect: jest.fn(), onRemove: jest.fn() };
});
afterEach(async () => {
    await unmount();
    host.remove();
    document.body.classList.remove(openClass);
    if (originalWp) Object.defineProperty(window, 'wp', originalWp);
    else Reflect.deleteProperty(window, 'wp');
    if (originalSettings) Object.defineProperty(window, 'freeLibrarySettings', originalSettings);
    else Reflect.deleteProperty(window, 'freeLibrarySettings');
});

test('a current choice survives the native close-before-select event order', async () => {
    await render();
    await open();
    await act(async () => {
        frame().emit('close');
        frame().emit('select');
    });
    expect(props.onSelect).toHaveBeenCalledTimes(1);
    expect(props.onSelect).toHaveBeenCalledWith(41, 'https://example.invalid/image.jpg');
});

test('an unmounted image editor ignores a retained native selection', async () => {
    await render();
    await open();
    await unmount();
    await act(async () => frame().emit('select'));
    expect(props.onSelect).not.toHaveBeenCalled();
});

test('unmount closes the owned native frame and removes its listeners and body state', async () => {
    await render();
    await open();
    expect(document.body.classList.contains(openClass)).toBe(true);
    await unmount();
    expect(frame().close).toHaveBeenCalledTimes(1);
    expect(frame().listenerCount('select')).toBe(0);
    expect(frame().listenerCount('close')).toBe(0);
    expect(document.body.classList.contains(openClass)).toBe(false);
});

test('one synchronous open reservation prevents duplicate native frames', async () => {
    await render();
    await open(true);
    expect(factory).toHaveBeenCalledTimes(1);
});

test('a cancelled frame retires before a later selection and cannot disturb a fresh frame', async () => {
    await render();
    await open();
    const late = required(frame().on.mock.calls.find(([event]) => event === 'select'))[1];
    await act(async () => frame().emit('close'));
    expect(frame().listenerCount('select')).toBe(0);
    await open();
    await act(async () => late());
    expect(props.onSelect).not.toHaveBeenCalled();
    expect(document.body.classList.contains(openClass)).toBe(true);
    expect(factory).toHaveBeenCalledTimes(2);
});

test('a same-owner rerender uses its latest callback without opening another frame', async () => {
    await render();
    await open();
    const previous = props.onSelect;
    const next = jest.fn();
    await render({ onSelect: next });
    await act(async () => frame().emit('select'));
    expect(previous).not.toHaveBeenCalled();
    expect(next).toHaveBeenCalledWith(41, 'https://example.invalid/image.jpg');
    expect(factory).toHaveBeenCalledTimes(1);
});

test.each(['image', 'principal', 'nonce', 'endpoint'])(
    'a replaced %s owner closes its old frame and rejects even a captured callback',
    async (change) => {
        await render();
        await open();
        const late = required(frame().on.mock.calls.find(([event]) => event === 'select'))[1];
        if (change === 'principal') mockSettings.user_id = 18;
        if (change === 'nonce') mockSettings.rest_nonce = 'replacement-image-session';
        if (change === 'endpoint')
            mockSettings.rest_url =
                'https://library.example.invalid/other/wp-json/free-library/v1/';
        Object.defineProperty(window, 'freeLibrarySettings', { value: { ...mockSettings } });
        await render(change === 'image' ? { imageUrl: 'https://example.invalid/current.jpg' } : {});
        await act(async () => late());
        expect(props.onSelect).not.toHaveBeenCalled();
        expect(frame().close).toHaveBeenCalledTimes(1);
        expect(document.body.classList.contains(openClass)).toBe(false);
    },
);

test('bootstrap session drift without a render cannot apply a native choice', async () => {
    await render();
    await open();
    Object.defineProperty(window, 'freeLibrarySettings', {
        value: { ...mockSettings, rest_nonce: 'a-different-session' },
    });
    await act(async () => frame().emit('select'));
    expect(props.onSelect).not.toHaveBeenCalled();
    expect(frame().close).toHaveBeenCalledTimes(1);
    expect(mockNotify).toHaveBeenCalledWith(expect.stringContaining('session changed'), 'error');
});

test('endpoint drift without a render refuses a native choice from the previous installation', async () => {
    await render();
    await open();
    Object.defineProperty(window, 'freeLibrarySettings', {
        value: {
            ...mockSettings,
            rest_url: 'https://library.example.invalid/other/wp-json/free-library/v1/',
        },
    });
    await act(async () => frame().emit('select'));
    expect(props.onSelect).not.toHaveBeenCalled();
    expect(frame().close).toHaveBeenCalledTimes(1);
    expect(mockNotify).toHaveBeenCalledWith(expect.stringContaining('session changed'), 'error');
});

test.each(['nonce', 'endpoint'])(
    'a remove click after bootstrap %s drift retains the current image and retires its frame',
    async (change) => {
        await render({ imageUrl: 'https://example.invalid/current.jpg' });
        await open();
        Object.defineProperty(window, 'freeLibrarySettings', {
            value: {
                ...mockSettings,
                ...(change === 'nonce'
                    ? { rest_nonce: 'replacement-image-session' }
                    : {
                          rest_url:
                              'https://library.example.invalid/other/wp-json/free-library/v1/',
                      }),
            },
        });
        const remove = host.querySelector<HTMLButtonElement>('button[title="Remove"]');
        if (!remove) throw new Error('Missing image removal control.');
        await act(async () => remove.click());
        expect(props.onRemove).not.toHaveBeenCalled();
        expect(props.onSelect).not.toHaveBeenCalled();
        expect(frame().close).toHaveBeenCalledTimes(1);
        expect(host.querySelector('img')?.getAttribute('src')).toBe(
            'https://example.invalid/current.jpg',
        );
        expect(mockNotify).toHaveBeenCalledWith(
            expect.stringContaining('session changed'),
            'error',
        );
    },
);

test('removal retires the native choice before the draft callback can reenter it', async () => {
    await render({ imageUrl: 'https://example.invalid/current.jpg' });
    await open();
    const late = required(frame().on.mock.calls.find(([event]) => event === 'select'))[1];
    const remove = jest.fn(() => {
        expect(frame().close).toHaveBeenCalledTimes(1);
        late();
    });
    await render({ onRemove: remove });
    const button = host.querySelector<HTMLButtonElement>('button[title="Remove"]');
    if (!button) throw new Error('Missing image removal control.');
    await act(async () => button.click());
    expect(remove).toHaveBeenCalledTimes(1);
    expect(props.onSelect).not.toHaveBeenCalled();
    expect(document.body.classList.contains(openClass)).toBe(false);
});

test("one component cannot remove another component's native body lease", async () => {
    const secondHost = document.createElement('div');
    document.body.appendChild(secondHost);
    const secondRoot = createRoot(secondHost);
    try {
        await render();
        await open();
        await act(async () =>
            secondRoot.render(<ImageUploader onSelect={jest.fn()} onRemove={jest.fn()} />),
        );
        const button = secondHost.querySelector<HTMLButtonElement>('button.button');
        if (!button) throw new Error('Missing second image picker control.');
        await act(async () => button.click());
        await act(async () => frame().emit('close'));
        expect(document.body.classList.contains(openClass)).toBe(true);
        await act(async () => required(frames[1]).emit('close'));
        expect(document.body.classList.contains(openClass)).toBe(false);
    } finally {
        await act(async () => secondRoot.unmount());
        secondHost.remove();
    }
});

test.each([
    undefined,
    { id: 0, url: 'https://example.invalid/image.jpg' },
    { id: '41junk', url: 'https://example.invalid/image.jpg' },
    { id: 41, url: 'javascript:bad' },
    { id: 41, url: 'https://user:password@example.invalid/image.jpg' },
])('a malformed native choice retains the current value %#', async (choice) => {
    await render({ imageUrl: 'https://example.invalid/current.jpg' });
    await open();
    frame().setChoice(choice);
    await act(async () => frame().emit('select'));
    expect(props.onSelect).not.toHaveBeenCalled();
    expect(host.querySelector('img')?.getAttribute('src')).toBe(
        'https://example.invalid/current.jpg',
    );
    expect(mockNotify).toHaveBeenCalledWith(
        expect.stringContaining('could not be verified'),
        'error',
    );
    expect(document.body.classList.contains(openClass)).toBe(false);
});

test('canonical native string IDs remain numeric attachment identities for editor saves', async () => {
    await render();
    await open();
    frame().setChoice({ id: '41', url: 'https://example.invalid/image.jpg' });
    await act(async () => frame().emit('select'));
    expect(props.onSelect).toHaveBeenCalledWith(41, 'https://example.invalid/image.jpg');
});

test('a non-editor without a media frame keeps cover removal but has no dead picker', async () => {
    mockSettings.is_editor_or_admin = false;
    Object.defineProperty(window, 'freeLibrarySettings', { value: { ...mockSettings } });
    Object.defineProperty(window, 'wp', { configurable: true, value: {} });
    await render({ imageUrl: 'https://example.invalid/current.jpg' });
    expect(host.querySelector('button.button')).toBeNull();
    expect(host.querySelector('img')?.getAttribute('src')).toBe(
        'https://example.invalid/current.jpg',
    );
    const remove = host.querySelector<HTMLButtonElement>('button[title="Remove"]');
    expect(remove).not.toBeNull();
    await act(async () => remove?.click());
    expect(props.onRemove).toHaveBeenCalledTimes(1);
    expect(props.onSelect).not.toHaveBeenCalled();
    expect(host.textContent).toContain('Choosing an image is not available for this account.');
    expect(mockNotify).not.toHaveBeenCalled();
});

test('a non-editor without a cover and media frame sees no uploader controls', async () => {
    mockSettings.is_editor_or_admin = false;
    Object.defineProperty(window, 'freeLibrarySettings', { value: { ...mockSettings } });
    Object.defineProperty(window, 'wp', { configurable: true, value: {} });
    await render();
    expect(host.querySelector('button')).toBeNull();
    expect(host.textContent).toContain('Choosing an image is not available for this account.');
});

test('an editor still sees the picker before the media frame script loads', async () => {
    Object.defineProperty(window, 'wp', { configurable: true, value: {} });
    await render();
    expect(host.querySelector('button.button')).not.toBeNull();
});

test('an unavailable native host reports the existing failure without reserving a frame', async () => {
    Object.defineProperty(window, 'wp', { value: { media: false } });
    await render();
    await open();
    expect(factory).not.toHaveBeenCalled();
    expect(mockNotify).toHaveBeenCalledWith(
        expect.stringContaining('Media Library is not available'),
        'error',
    );
    expect(document.body.classList.contains(openClass)).toBe(false);
});

test('a native open failure releases listeners, layering state and the reservation', async () => {
    factory.mockImplementationOnce(() => {
        const current = nativeFrame();
        current.open.mockImplementationOnce(() => {
            throw new Error('native open failure');
        });
        frames.push(current);
        return current;
    });
    await render();
    await open();
    expect(frame().listenerCount('select')).toBe(0);
    expect(document.body.classList.contains(openClass)).toBe(false);
    await open();
    expect(factory).toHaveBeenCalledTimes(2);
});

test('a reentrant unmount during factory creation still closes its returned frame', async () => {
    factory.mockImplementationOnce(() => {
        const current = nativeFrame();
        frames.push(current);
        required(root ?? undefined).unmount();
        root = null;
        return current;
    });
    await render();
    await open();
    expect(frame().close).toHaveBeenCalledTimes(1);
    expect(props.onSelect).not.toHaveBeenCalled();
    expect(document.body.classList.contains(openClass)).toBe(false);
});

test('a callback exception cannot leave a frame active or repeat its completed choice', async () => {
    await render({
        onSelect: jest.fn(() => {
            throw new Error('caller failure');
        }),
    });
    await open();
    expect(() => frame().emit('select')).toThrow('caller failure');
    frame().emit('select');
    expect(props.onSelect).toHaveBeenCalledTimes(1);
    expect(frame().listenerCount('select')).toBe(0);
    expect(document.body.classList.contains(openClass)).toBe(false);
});

test('a failing native detach cannot revive a completed callback', async () => {
    await render();
    await open();
    frame().off.mockImplementation(() => {
        throw new Error('native detach failure');
    });
    await act(async () => {
        frame().emit('select');
        frame().emit('select');
    });
    expect(props.onSelect).toHaveBeenCalledTimes(1);
    expect(document.body.classList.contains(openClass)).toBe(false);
});
