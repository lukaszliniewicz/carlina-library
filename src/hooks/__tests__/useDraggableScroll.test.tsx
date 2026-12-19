import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { useDraggableScroll } from '../useDraggableScroll';

Reflect.set(globalThis, 'IS_REACT_ACT_ENVIRONMENT', true);

const fireMouse = (
    target: EventTarget,
    type: string,
    { x = 0, buttons = 1 }: { x?: number; buttons?: number } = {},
) =>
    target.dispatchEvent(
        new MouseEvent(type, {
            bubbles: true,
            cancelable: true,
            clientX: x,
            buttons,
        }),
    );

function Harness({ onLinkClick }: { onLinkClick: () => void }) {
    const { ref, events } = useDraggableScroll();
    return (
        <div ref={ref} {...events} data-testid="track" style={{ overflowX: 'auto' }}>
            <a
                href="#item"
                onClick={(event) => {
                    event.preventDefault();
                    onLinkClick();
                }}
            >
                Item link
            </a>
        </div>
    );
}

let root: Root;
let mount: HTMLDivElement;
let linkClicks: jest.Mock<() => void>;

beforeEach(() => {
    linkClicks = jest.fn<() => void>();
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});

const renderHarness = async () => {
    await act(async () => {
        root.render(<Harness onLinkClick={linkClicks} />);
    });
    return mount.querySelector('[data-testid="track"]') as HTMLDivElement;
};
const linkOf = () => mount.querySelector('a') as HTMLAnchorElement;
const clickLink = () =>
    linkOf().dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));

test('a few pixels of hand movement neither scrolls the track nor swallows the click', async () => {
    const track = await renderHarness();
    fireMouse(linkOf(), 'mousedown', { x: 100 });
    fireMouse(document, 'mousemove', { x: 97 });
    expect(track.scrollLeft).toBe(0);
    fireMouse(document, 'mouseup', { x: 97 });
    clickLink();
    expect(linkClicks).toHaveBeenCalledTimes(1);
});

test('a drag past the threshold scrolls and suppresses the synthesized click', async () => {
    const track = await renderHarness();
    fireMouse(linkOf(), 'mousedown', { x: 100 });
    fireMouse(document, 'mousemove', { x: 60 });
    expect(track.scrollLeft).toBe(80);
    fireMouse(document, 'mouseup', { x: 60 });
    clickLink();
    expect(linkClicks).not.toHaveBeenCalled();
});

test('a move with no button held ends a gesture whose mouseup was missed', async () => {
    const track = await renderHarness();
    fireMouse(linkOf(), 'mousedown', { x: 100 });
    fireMouse(document, 'mousemove', { x: 60 });
    expect(track.scrollLeft).toBe(80);
    fireMouse(document, 'mousemove', { x: 20, buttons: 0 });
    expect(track.scrollLeft).toBe(80);
    fireMouse(document, 'mousemove', { x: 0 });
    expect(track.scrollLeft).toBe(80);
});

test('a window blur ends the gesture', async () => {
    const track = await renderHarness();
    fireMouse(linkOf(), 'mousedown', { x: 100 });
    fireMouse(document, 'mousemove', { x: 60 });
    expect(track.scrollLeft).toBe(80);
    act(() => window.dispatchEvent(new Event('blur')));
    fireMouse(document, 'mousemove', { x: 0 });
    expect(track.scrollLeft).toBe(80);
});
