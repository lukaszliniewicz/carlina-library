import { act, StrictMode, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { useSidebarResize } from '../useSidebarResize';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const mounted: Array<() => void> = [];
const initialCursor = document.body.style.cursor;
const initialSelection = document.body.style.userSelect;
const clampWidth = (width: number) => Math.min(560, Math.max(260, width));
const allowed = () => true;
type ViewOptions = { owner: unknown; enabled: boolean; isCurrent: () => boolean };

const mount = (strict = false) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    const options: ViewOptions = { owner: {}, enabled: true, isCurrent: allowed };
    const View = (props: ViewOptions) => {
        const [width, setWidth] = useState(320);
        const resize = useSidebarResize({
            ...props,
            width,
            onWidthChange: setWidth,
            clampWidth,
        });
        return (
            <button type="button" data-width={width} onMouseDown={resize}>
                Resize
            </button>
        );
    };
    const render = (changes: Partial<ViewOptions> = {}) => {
        Object.assign(options, changes);
        act(() => {
            const content = <View {...options} />;
            root.render(strict ? <StrictMode>{content}</StrictMode> : content);
        });
    };
    const unmount = () => {
        act(() => root.unmount());
        host.remove();
        mounted.splice(mounted.indexOf(unmount), 1);
    };
    mounted.push(unmount);
    render();
    return {
        host,
        render,
        unmount,
        get width() {
            return Number(host.querySelector('button')?.getAttribute('data-width'));
        },
    };
};

const start = (app: ReturnType<typeof mount>, clientX = 100, button = 0) => {
    const event = new MouseEvent('mousedown', { bubbles: true, cancelable: true, clientX, button });
    act(() => app.host.querySelector('button')!.dispatchEvent(event));
    return event;
};
const move = (clientX: number) =>
    act(() => window.dispatchEvent(new MouseEvent('mousemove', { clientX })));
const released = () => {
    expect(document.body.style.cursor).toBe('crosshair');
    expect(document.body.style.userSelect).toBe('text');
};

beforeEach(() => {
    document.body.style.cursor = 'crosshair';
    document.body.style.userSelect = 'text';
});
afterEach(() => {
    for (const unmount of [...mounted]) unmount();
    document.body.style.cursor = initialCursor;
    document.body.style.userSelect = initialSelection;
    jest.restoreAllMocks();
});

test.each([false, true])('width renders keep the current drag (StrictMode:%s)', (strict) => {
    const app = mount(strict);
    expect(start(app).defaultPrevented).toBe(true);
    expect(document.body.style.cursor).toBe('col-resize');
    expect(document.body.style.userSelect).toBe('none');
    move(132);
    expect(app.width).toBe(352);
    move(164);
    expect(app.width).toBe(384);
    move(900);
    expect(app.width).toBe(560);
    move(-900);
    expect(app.width).toBe(260);
});

test.each(['mouseup', 'blur'])('%s releases styles and ignores subsequent moves', (event) => {
    const app = mount();
    start(app);
    move(132);
    act(() => window.dispatchEvent(new Event(event)));
    released();
    move(164);
    expect(app.width).toBe(352);
});

test.each(['owner', 'disabled', 'unmount'])(
    'committed %s retirement releases every owned listener',
    (change) => {
        const add = jest.spyOn(window, 'addEventListener');
        const remove = jest.spyOn(window, 'removeEventListener');
        const app = mount(true);
        start(app);
        move(132);
        const listeners = add.mock.calls.filter(([type]) =>
            ['mousemove', 'mouseup', 'blur'].includes(type),
        );
        expect(listeners.length).toBeGreaterThan(0);
        if (change === 'owner') app.render({ owner: {} });
        else if (change === 'disabled') app.render({ enabled: false });
        else app.unmount();
        released();
        for (const [type, listener] of listeners)
            expect(remove.mock.calls.some(([t, l]) => t === type && l === listener)).toBe(true);
        move(164);
        expect(app.host.querySelector('button')?.getAttribute('data-width')).toBe(
            change === 'unmount' ? undefined : '352',
        );
    },
);

test('a replacement drag restores the original styles and retires the old listeners', () => {
    const app = mount();
    start(app);
    move(132);
    start(app, 200);
    move(232);
    expect(app.width).toBe(384);
    act(() => window.dispatchEvent(new Event('mouseup')));
    released();
    move(260);
    expect(app.width).toBe(384);
});

test('fresh owner refusal ends a drag without another render', () => {
    let current = true;
    const app = mount();
    app.render({ isCurrent: () => current });
    start(app);
    move(132);
    current = false;
    move(164);
    released();
    expect(app.width).toBe(352);
    expect(start(app).defaultPrevented).toBe(false);
    move(200);
    expect(app.width).toBe(352);
});

test('disabled, stale and non-primary starts leave native interaction alone', () => {
    const app = mount();
    expect(start(app, 100, 2).defaultPrevented).toBe(false);
    app.render({ enabled: false });
    expect(start(app).defaultPrevented).toBe(false);
    app.render({ enabled: true, isCurrent: () => false });
    expect(start(app).defaultPrevented).toBe(false);
    move(200);
    expect(app.width).toBe(320);
    released();
});
