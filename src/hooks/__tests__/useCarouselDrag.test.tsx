import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { useCarouselDrag } from '../useCarouselDrag';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

interface PointerInit {
    x?: number;
    y?: number;
    pointerType?: string;
    button?: number;
    buttons?: number;
    pointerId?: number;
    ctrlKey?: boolean;
}

const firePointer = (target: Element | Window, type: string, init: PointerInit = {}) => {
    const {
        x = 0,
        y = 0,
        pointerType = 'mouse',
        button = 0,
        buttons = 1,
        pointerId = 1,
        ctrlKey = false,
    } = init;
    if (typeof window.PointerEvent === 'function') {
        target.dispatchEvent(
            new window.PointerEvent(type, {
                bubbles: true,
                cancelable: true,
                clientX: x,
                clientY: y,
                button,
                buttons,
                pointerId,
                pointerType,
                isPrimary: true,
                ctrlKey,
            } as PointerEventInit),
        );
        return;
    }
    const event = new Event(type, { bubbles: true, cancelable: true });
    Object.assign(event, { clientX: x, clientY: y, button, buttons, pointerId, pointerType });
    Object.assign(event, { ctrlKey, isPrimary: true });
    target.dispatchEvent(event);
};

const fireClick = (target: Element, detail = 1) => {
    target.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, detail }));
};

const TRACK_TEST_ID = 'carousel-drag-track';

function Harness({
    onLinkClick,
    onButtonClick,
}: {
    onLinkClick: () => void;
    onButtonClick: () => void;
}) {
    const { ref, events } = useCarouselDrag<HTMLDivElement>();
    return (
        <div ref={ref} {...events} data-testid={TRACK_TEST_ID} style={{ overflowX: 'auto' }}>
            <div style={{ width: '1000px' }}>
                <a
                    href="#item"
                    onClick={(event) => {
                        event.preventDefault();
                        onLinkClick();
                    }}
                >
                    Item link
                </a>
                <button type="button" onClick={onButtonClick}>
                    Card action
                </button>
            </div>
        </div>
    );
}

let root: Root;
let mount: HTMLDivElement;
let linkClicks: jest.Mock<() => void>;
let buttonClicks: jest.Mock<() => void>;

beforeEach(() => {
    linkClicks = jest.fn<() => void>();
    buttonClicks = jest.fn<() => void>();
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
        root.render(<Harness onLinkClick={linkClicks} onButtonClick={buttonClicks} />);
    });
    return mount.querySelector('[data-testid="carousel-drag-track"]') as HTMLDivElement;
};

const linkOf = () => mount.querySelector('a') as HTMLAnchorElement;
const buttonOf = () => mount.querySelector('button') as HTMLButtonElement;

test('scrolls the track on a horizontal mouse drag past the threshold', async () => {
    const track = await renderHarness();
    firePointer(linkOf(), 'pointerdown', { x: 100, y: 20 });
    firePointer(window, 'pointermove', { x: 40, y: 22 });
    expect(track.scrollLeft).toBe(60);
    expect(track.classList.contains('is-carousel-dragging')).toBe(true);
    firePointer(window, 'pointerup', { x: 40, y: 22 });
    expect(track.classList.contains('is-carousel-dragging')).toBe(false);
});

test('ignores movement below the threshold and keeps the click', async () => {
    const track = await renderHarness();
    firePointer(linkOf(), 'pointerdown', { x: 100, y: 20 });
    firePointer(window, 'pointermove', { x: 103, y: 21 });
    expect(track.scrollLeft).toBe(0);
    expect(track.classList.contains('is-carousel-dragging')).toBe(false);
    firePointer(window, 'pointerup', { x: 103, y: 21 });
    fireClick(linkOf());
    expect(linkClicks).toHaveBeenCalledTimes(1);
});

test('requests pointer capture only after the drag threshold is crossed', async () => {
    const track = await renderHarness();
    const capture = jest.fn<(id: number) => void>();
    (track as unknown as { setPointerCapture: (id: number) => void }).setPointerCapture = capture;
    firePointer(linkOf(), 'pointerdown', { x: 100, y: 20 });
    firePointer(window, 'pointermove', { x: 104, y: 20 });
    expect(capture).not.toHaveBeenCalled();
    firePointer(window, 'pointermove', { x: 60, y: 20 });
    expect(capture).toHaveBeenCalledWith(1);
    firePointer(window, 'pointerup', { x: 60, y: 20 });
});

test('suppresses the click synthesized by a drag', async () => {
    const track = await renderHarness();
    firePointer(linkOf(), 'pointerdown', { x: 100, y: 20 });
    firePointer(window, 'pointermove', { x: 40, y: 20 });
    firePointer(window, 'pointerup', { x: 40, y: 20 });
    expect(track.scrollLeft).toBe(60);
    const click = new MouseEvent('click', { bubbles: true, cancelable: true, detail: 1 });
    expect(linkOf().dispatchEvent(click)).toBe(false);
    expect(linkClicks).not.toHaveBeenCalled();
});

test('lets the next ordinary click through once the drag settles', async () => {
    await renderHarness();
    firePointer(linkOf(), 'pointerdown', { x: 100, y: 20 });
    firePointer(window, 'pointermove', { x: 40, y: 20 });
    firePointer(window, 'pointerup', { x: 40, y: 20 });
    await act(async () => {
        await new Promise((resolve) => setTimeout(resolve, 0));
    });
    fireClick(linkOf());
    expect(linkClicks).toHaveBeenCalledTimes(1);
});

test('never suppresses keyboard activation', async () => {
    await renderHarness();
    firePointer(linkOf(), 'pointerdown', { x: 100, y: 20 });
    firePointer(window, 'pointermove', { x: 40, y: 20 });
    firePointer(window, 'pointerup', { x: 40, y: 20 });
    fireClick(linkOf(), 0);
    expect(linkClicks).toHaveBeenCalledTimes(1);
});

test('never starts a drag from buttons or other controls', async () => {
    const track = await renderHarness();
    firePointer(buttonOf(), 'pointerdown', { x: 50, y: 10 });
    firePointer(window, 'pointermove', { x: 200, y: 10 });
    expect(track.scrollLeft).toBe(0);
    firePointer(window, 'pointerup', { x: 200, y: 10 });
    fireClick(buttonOf());
    expect(buttonClicks).toHaveBeenCalledTimes(1);
});

test.each(['touch', 'pen'])(
    'ignores %s pointers so native handling is preserved',
    async (pointerType) => {
        const track = await renderHarness();
        firePointer(linkOf(), 'pointerdown', { x: 100, y: 20, pointerType });
        firePointer(window, 'pointermove', { x: 0, y: 20, pointerType });
        expect(track.scrollLeft).toBe(0);
        firePointer(window, 'pointerup', { x: 0, y: 20, pointerType });
        fireClick(linkOf());
        expect(linkClicks).toHaveBeenCalledTimes(1);
    },
);

test('ignores modifier clicks and non-primary buttons', async () => {
    const track = await renderHarness();
    firePointer(linkOf(), 'pointerdown', { x: 100, y: 20, button: 2 });
    firePointer(window, 'pointermove', { x: 0, y: 20 });
    expect(track.scrollLeft).toBe(0);
    firePointer(linkOf(), 'pointerdown', { x: 100, y: 20, ctrlKey: true });
    firePointer(window, 'pointermove', { x: 0, y: 20 });
    expect(track.scrollLeft).toBe(0);
    fireClick(linkOf());
    expect(linkClicks).toHaveBeenCalledTimes(1);
});

test('ends the gesture on pointercancel without suppressing later clicks', async () => {
    const track = await renderHarness();
    const release = jest.fn<(id: number) => void>();
    (track as unknown as { setPointerCapture: (id: number) => void }).setPointerCapture =
        jest.fn<(id: number) => void>();
    (track as unknown as { hasPointerCapture: (id: number) => boolean }).hasPointerCapture = () =>
        true;
    (track as unknown as { releasePointerCapture: (id: number) => void }).releasePointerCapture =
        release;
    firePointer(linkOf(), 'pointerdown', { x: 100, y: 20 });
    firePointer(window, 'pointermove', { x: 40, y: 20 });
    expect(track.classList.contains('is-carousel-dragging')).toBe(true);
    firePointer(window, 'pointercancel', { x: 40, y: 20 });
    expect(track.classList.contains('is-carousel-dragging')).toBe(false);
    expect(release).toHaveBeenCalledWith(1);
    firePointer(window, 'pointermove', { x: 0, y: 20 });
    expect(track.scrollLeft).toBe(60);
    fireClick(linkOf());
    expect(linkClicks).toHaveBeenCalledTimes(1);
});

test('aborts a vertical gesture without scrolling or suppressing', async () => {
    const track = await renderHarness();
    firePointer(linkOf(), 'pointerdown', { x: 100, y: 100 });
    firePointer(window, 'pointermove', { x: 104, y: 140 });
    firePointer(window, 'pointerup', { x: 104, y: 140 });
    expect(track.scrollLeft).toBe(0);
    fireClick(linkOf());
    expect(linkClicks).toHaveBeenCalledTimes(1);
});

test('parks snap and smooth scrolling while dragging, then restores prior inline styles', async () => {
    const track = await renderHarness();
    track.style.setProperty('user-select', 'text');
    track.style.setProperty('scroll-snap-type', 'x mandatory');
    track.style.setProperty('scroll-behavior', 'smooth');
    firePointer(linkOf(), 'pointerdown', { x: 100, y: 20 });
    firePointer(window, 'pointermove', { x: 40, y: 20 });
    expect(track.style.getPropertyValue('user-select')).toBe('none');
    expect(track.style.getPropertyValue('scroll-snap-type')).toBe('none');
    expect(track.style.getPropertyValue('scroll-behavior')).toBe('auto');
    firePointer(window, 'pointerup', { x: 40, y: 20 });
    expect(track.style.getPropertyValue('user-select')).toBe('text');
    expect(track.style.getPropertyValue('scroll-snap-type')).toBe('x mandatory');
    expect(track.style.getPropertyValue('scroll-behavior')).toBe('smooth');
});

test('removes drag inline styles it added when none existed before', async () => {
    const track = await renderHarness();
    firePointer(linkOf(), 'pointerdown', { x: 100, y: 20 });
    firePointer(window, 'pointermove', { x: 40, y: 20 });
    firePointer(window, 'pointerup', { x: 40, y: 20 });
    expect(track.style.getPropertyValue('user-select')).toBe('');
    expect(track.style.getPropertyValue('scroll-snap-type')).toBe('');
    expect(track.style.getPropertyValue('scroll-behavior')).toBe('');
});

test('drops the gesture when the window blurs mid-drag', async () => {
    const track = await renderHarness();
    firePointer(linkOf(), 'pointerdown', { x: 100, y: 20 });
    firePointer(window, 'pointermove', { x: 40, y: 20 });
    expect(track.classList.contains('is-carousel-dragging')).toBe(true);
    window.dispatchEvent(new Event('blur'));
    expect(track.classList.contains('is-carousel-dragging')).toBe(false);
    expect(track.style.getPropertyValue('scroll-snap-type')).toBe('');
    // No click suppression after a cancelled gesture, and the hook accepts a
    // fresh drag afterwards instead of staying stuck.
    fireClick(linkOf());
    expect(linkClicks).toHaveBeenCalledTimes(1);
    firePointer(linkOf(), 'pointerdown', { x: 100, y: 20 });
    firePointer(window, 'pointermove', { x: 30, y: 20 });
    expect(track.scrollLeft).toBe(130);
    firePointer(window, 'pointerup', { x: 30, y: 20 });
});

test('aborts when the pointer moves with no buttons pressed', async () => {
    const track = await renderHarness();
    firePointer(linkOf(), 'pointerdown', { x: 100, y: 20 });
    // Button released where no pointerup reaches us (outside the window).
    firePointer(window, 'pointermove', { x: 40, y: 20, buttons: 0 });
    expect(track.scrollLeft).toBe(0);
    expect(track.classList.contains('is-carousel-dragging')).toBe(false);
    fireClick(linkOf());
    expect(linkClicks).toHaveBeenCalledTimes(1);
    // A fresh drag still works: nothing stayed stuck.
    firePointer(linkOf(), 'pointerdown', { x: 100, y: 20 });
    firePointer(window, 'pointermove', { x: 30, y: 20 });
    expect(track.scrollLeft).toBe(70);
    firePointer(window, 'pointerup', { x: 30, y: 20 });
});

test('ends the gesture when pointer capture is lost', async () => {
    const track = await renderHarness();
    (track as unknown as { setPointerCapture: (id: number) => void }).setPointerCapture =
        jest.fn<(id: number) => void>();
    firePointer(linkOf(), 'pointerdown', { x: 100, y: 20 });
    firePointer(window, 'pointermove', { x: 40, y: 20 });
    expect(track.classList.contains('is-carousel-dragging')).toBe(true);
    const loss = new Event('lostpointercapture', { bubbles: false, cancelable: false });
    Object.assign(loss, { pointerId: 1 });
    track.dispatchEvent(loss);
    expect(track.classList.contains('is-carousel-dragging')).toBe(false);
    firePointer(window, 'pointermove', { x: 0, y: 20 });
    expect(track.scrollLeft).toBe(60);
    fireClick(linkOf());
    expect(linkClicks).toHaveBeenCalledTimes(1);
});

test('uses the same scroll mapping in RTL as in LTR', async () => {
    const track = await renderHarness();
    track.style.direction = 'rtl';
    firePointer(linkOf(), 'pointerdown', { x: 100, y: 20 });
    firePointer(window, 'pointermove', { x: 40, y: 20 });
    // Direction-agnostic mapping: content follows the pointer in both
    // directions (matches native drag in the modern negative RTL model).
    expect(track.scrollLeft).toBe(60);
    firePointer(window, 'pointerup', { x: 40, y: 20 });
});
