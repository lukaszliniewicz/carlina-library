import { afterEach, expect, jest, test } from '@jest/globals';
import {
    canPanTowards,
    createReaderPageNavigation,
    getReaderTapZone,
} from '../readerPageNavigation';

const cleanups: Array<() => void> = [];
afterEach(() =>
    cleanups
        .splice(0)
        .reverse()
        .forEach((cleanup) => cleanup()),
);

function navigation(pan?: { scrollLeft: number; scrollWidth: number }) {
    const surface = document.createElement('div');
    document.body.append(surface);
    if (pan) {
        // A scrolling page surface, as the PDF viewport is when the page
        // is taller than the view; scrollWidth decides the horizontal room.
        surface.style.overflowY = 'auto';
        Object.defineProperties(surface, {
            clientWidth: { configurable: true, value: 300 },
            clientHeight: { configurable: true, value: 500 },
            scrollHeight: { configurable: true, value: 1200 },
            scrollWidth: { configurable: true, value: pan.scrollWidth },
            scrollLeft: { configurable: true, writable: true, value: pan.scrollLeft },
        });
    }
    const turn = jest.fn<(direction: 'previous' | 'next') => void>();
    const remove = createReaderPageNavigation({
        bounds: () => new DOMRect(0, 0, 300, 500),
        ...(pan ? { panScroller: () => surface } : {}),
        turn,
    })(surface);
    cleanups.push(() => surface.remove(), remove);
    return { surface, turn, remove };
}

type Point = { clientX: number; clientY: number };
const start: Point = { clientX: 200, clientY: 100 };
const end: Point = { clientX: 140, clientY: 103 };
function touch(
    surface: HTMLElement,
    type: string,
    touches: readonly Point[] | { length: number },
    changedTouches: readonly Point[] = [],
    cancelable = true,
) {
    const event = new Event(type, { bubbles: true, cancelable });
    Object.defineProperties(event, {
        touches: { value: touches },
        changedTouches: { value: changedTouches },
    });
    surface.dispatchEvent(event);
    return event;
}

function captureErrors() {
    const errors: unknown[] = [];
    const capture = (event: ErrorEvent) => {
        errors.push(event.error);
        event.preventDefault();
    };
    window.addEventListener('error', capture);
    cleanups.push(() => window.removeEventListener('error', capture));
    return errors;
}

test('a missing first touch cannot start navigation or throw from the native listener', async () => {
    const { surface, turn } = navigation();
    const errors = captureErrors();
    touch(surface, 'touchstart', { length: 1 });
    touch(surface, 'touchmove', [end]);
    touch(surface, 'touchend', [], [end]);
    await Promise.resolve();
    expect(errors).toEqual([]);
    expect(turn).not.toHaveBeenCalled();
});

test('a missing move coordinate cancels the gesture before a later ending', async () => {
    const { surface, turn } = navigation();
    const errors = captureErrors();
    touch(surface, 'touchstart', [start]);
    touch(surface, 'touchmove', { length: 1 });
    touch(surface, 'touchmove', [end]);
    touch(surface, 'touchend', [], [end]);
    await Promise.resolve();
    expect(errors).toEqual([]);
    expect(turn).not.toHaveBeenCalled();
});

test('an ordinary horizontal gesture turns once and removed listeners stay inactive', async () => {
    const { surface, turn, remove } = navigation();
    touch(surface, 'touchstart', [start]);
    const move = touch(surface, 'touchmove', [end]);
    touch(surface, 'touchend', [], [end]);
    await Promise.resolve();
    expect(move.defaultPrevented).toBe(true);
    expect(turn.mock.calls).toEqual([['next']]);
    remove();
    touch(surface, 'touchstart', [start]);
    touch(surface, 'touchmove', [end]);
    touch(surface, 'touchend', [], [end]);
    await Promise.resolve();
    expect(turn).toHaveBeenCalledTimes(1);
});

test('a horizontal swipe pans only while the page has room in that direction', () => {
    const wide = { scrollWidth: 600, clientWidth: 300 };
    expect(canPanTowards({ ...wide, scrollLeft: 150 }, 'next')).toBe(true);
    expect(canPanTowards({ ...wide, scrollLeft: 150 }, 'previous')).toBe(true);
    expect(canPanTowards({ ...wide, scrollLeft: 0 }, 'previous')).toBe(false);
    expect(canPanTowards({ ...wide, scrollLeft: 300 }, 'next')).toBe(false);
    expect(canPanTowards({ ...wide, scrollLeft: 299 }, 'next')).toBe(false);
    expect(canPanTowards({ scrollWidth: 302, clientWidth: 300, scrollLeft: 0 }, 'next')).toBe(
        false,
    );
    // Right to left starts at the right edge, with scrollLeft 0.
    expect(canPanTowards({ ...wide, scrollLeft: 0 }, 'next', true)).toBe(false);
    expect(canPanTowards({ ...wide, scrollLeft: 0 }, 'previous', true)).toBe(true);
    expect(canPanTowards({ ...wide, scrollLeft: -300 }, 'previous', true)).toBe(false);
});

test('a swipe on a wider page pans natively and does not turn', async () => {
    const { surface, turn } = navigation({ scrollLeft: 0, scrollWidth: 600 });
    touch(surface, 'touchstart', [start]);
    const move = touch(surface, 'touchmove', [end]);
    touch(surface, 'touchend', [], [end]);
    await Promise.resolve();
    expect(move.defaultPrevented).toBe(false);
    expect(turn).not.toHaveBeenCalled();
});

test('a swipe that starts at the edge of a wider page turns it', async () => {
    const { surface, turn } = navigation({ scrollLeft: 300, scrollWidth: 600 });
    touch(surface, 'touchstart', [start]);
    const move = touch(surface, 'touchmove', [end]);
    touch(surface, 'touchend', [], [end]);
    // Let the first turn release its lock.
    await new Promise((resolve) => setTimeout(resolve, 0));
    const back = { clientX: 260, clientY: 101 };
    surface.scrollLeft = 0;
    touch(surface, 'touchstart', [start]);
    touch(surface, 'touchmove', [back]);
    touch(surface, 'touchend', [], [back]);
    await Promise.resolve();
    expect(move.defaultPrevented).toBe(true);
    expect(turn.mock.calls).toEqual([['next'], ['previous']]);
});

test('a pan that reaches the edge turns only when the swipe continues past it', async () => {
    const { surface, turn } = navigation({ scrollLeft: 250, scrollWidth: 600 });
    const at = (clientX: number) => [{ clientX, clientY: 100 }];
    touch(surface, 'touchstart', at(200));
    touch(surface, 'touchmove', at(170));
    surface.scrollLeft = 300; // The native pan reaches the right edge.
    touch(surface, 'touchmove', at(150), [], false);
    touch(surface, 'touchend', [], at(140));
    await Promise.resolve();
    expect(turn).not.toHaveBeenCalled();

    surface.scrollLeft = 250;
    touch(surface, 'touchstart', at(200));
    touch(surface, 'touchmove', at(170));
    surface.scrollLeft = 300;
    touch(surface, 'touchmove', at(140), [], false);
    touch(surface, 'touchmove', at(110), [], false);
    touch(surface, 'touchend', [], at(110));
    await Promise.resolve();
    expect(turn.mock.calls).toEqual([['next']]);
});

test('a page that is only taller than the view still turns on a horizontal swipe', async () => {
    const { surface, turn } = navigation({ scrollLeft: 0, scrollWidth: 300 });
    touch(surface, 'touchstart', [start]);
    touch(surface, 'touchmove', [end]);
    touch(surface, 'touchend', [], [end]);
    const down = { clientX: 203, clientY: 30 };
    touch(surface, 'touchstart', [start]);
    touch(surface, 'touchmove', [down]);
    touch(surface, 'touchend', [], [down]);
    await Promise.resolve();
    expect(turn.mock.calls).toEqual([['next']]);
});

// Taps: the surface spans x 0 to 300, so x 50 is the left zone, 150 the
// middle and 250 the right zone.
type TapOptions = {
    pointerType?: string;
    held?: number;
    opensAt?: (x: number, y: number) => boolean;
    rightToLeft?: boolean;
};
function tapSurface(html: string, options: TapOptions = {}) {
    const surface = document.createElement('div');
    surface.innerHTML = html;
    document.body.append(surface);
    const turn = jest.fn<(direction: 'previous' | 'next') => void>();
    const toggleControls = jest.fn();
    const remove = createReaderPageNavigation({
        bounds: () => new DOMRect(0, 0, 300, 500),
        toggleControls,
        ...(options.opensAt ? { opensAt: options.opensAt } : {}),
        ...(options.rightToLeft ? { rightToLeft: () => true } : {}),
        turn,
    })(surface);
    cleanups.push(() => surface.remove(), remove);
    const tap = async (target: Element, clientX: number, clientY = 100) => {
        const now = jest.spyOn(performance, 'now').mockReturnValue(1000);
        const down = new MouseEvent('pointerdown', { bubbles: true, clientX, clientY, button: 0 });
        Object.defineProperty(down, 'pointerType', { value: options.pointerType ?? 'touch' });
        target.dispatchEvent(down);
        now.mockReturnValue(1000 + (options.held ?? 80));
        const click = new MouseEvent('click', {
            bubbles: true,
            cancelable: true,
            clientX,
            clientY,
            button: 0,
            detail: 1,
        });
        target.dispatchEvent(click);
        now.mockRestore();
        // Let a turn finish and release its lock before the next gesture.
        await new Promise((resolve) => setTimeout(resolve, 0));
        return click;
    };
    return { surface, turn, toggleControls, tap };
}
const scannedPage =
    '<div class="react-pdf__Page"><canvas></canvas><div class="textLayer"></div></div>';

test('the outer thirds turn the page and the middle shows the controls', () => {
    expect(getReaderTapZone(0.1)).toBe('previous');
    expect(getReaderTapZone(0.5)).toBe('controls');
    expect(getReaderTapZone(0.35)).toBe('controls');
    expect(getReaderTapZone(0.9)).toBe('next');
    // Right to left, the next page is on the left.
    expect(getReaderTapZone(0.1, true)).toBe('next');
    expect(getReaderTapZone(0.9, true)).toBe('previous');
});

test('a side tap turns the page on text, an image and a scanned page', async () => {
    const { surface, turn, tap } = tapSurface(`<p>Some words</p><img alt="">${scannedPage}`);
    const click = await tap(surface.querySelector('p')!, 250);
    await tap(surface.querySelector('img')!, 50);
    await tap(surface.querySelector('canvas')!, 250);
    expect(click.defaultPrevented).toBe(true);
    expect(turn.mock.calls).toEqual([['next'], ['previous'], ['next']]);
});

test('a pen tap turns like a finger, and a mouse click turns on a scan', async () => {
    const pen = tapSurface('<p>Some words</p>', { pointerType: 'pen' });
    await pen.tap(pen.surface.querySelector('p')!, 250);
    expect(pen.turn.mock.calls).toEqual([['next']]);
    const mouse = tapSurface(scannedPage, { pointerType: 'mouse' });
    await mouse.tap(mouse.surface.querySelector('canvas')!, 50);
    expect(mouse.turn.mock.calls).toEqual([['previous']]);
});

test('a mouse click on a text line stays with the text for selection', async () => {
    const lines = jest.fn(() => [new DOMRect(0, 90, 300, 20)]);
    Object.defineProperty(Range.prototype, 'getClientRects', {
        configurable: true,
        value: lines,
    });
    cleanups.push(() => Reflect.deleteProperty(Range.prototype, 'getClientRects'));
    const { surface, turn, tap } = tapSurface('<p>Some words</p>', { pointerType: 'mouse' });
    await tap(surface.querySelector('p')!, 250);
    expect(lines).toHaveBeenCalled();
    expect(turn).not.toHaveBeenCalled();
    // The same click below the line, in the paragraph's margin, turns.
    await tap(surface.querySelector('p')!, 250, 200);
    expect(turn.mock.calls).toEqual([['next']]);
});

test('links, buttons and saved highlights open on a tap instead of turning', async () => {
    const { surface, turn, tap } = tapSurface(
        '<a href="#note">1</a><button type="button" data-reader-saved-highlight="saved"></button>',
    );
    await tap(surface.querySelector('a')!, 250);
    await tap(surface.querySelector('button')!, 50);
    expect(turn).not.toHaveBeenCalled();

    // EPUB highlights are drawn outside the chapter document.
    const opensAt = jest.fn<(x: number, y: number) => boolean>((x) => x > 200);
    const epub = tapSurface('<p>Some words</p>', { opensAt });
    await epub.tap(epub.surface.querySelector('p')!, 250);
    expect(opensAt).toHaveBeenCalledWith(250, 100);
    expect(epub.turn).not.toHaveBeenCalled();
    await epub.tap(epub.surface.querySelector('p')!, 50);
    expect(epub.turn.mock.calls).toEqual([['previous']]);
});

test('a tap while text is selected only ends the selection', async () => {
    const { surface, turn, toggleControls, tap } = tapSurface('<p>Some words</p>');
    const text = surface.querySelector('p')!.firstChild!;
    document.getSelection()!.setBaseAndExtent(text, 0, text, 4);
    cleanups.push(() => document.getSelection()?.removeAllRanges());
    await tap(surface.querySelector('p')!, 250);
    await tap(surface.querySelector('p')!, 150);
    expect(turn).not.toHaveBeenCalled();
    expect(toggleControls).not.toHaveBeenCalled();
});

test('a long press does not turn the page', async () => {
    const { surface, turn, tap } = tapSurface('<p>Some words</p>', { held: 650 });
    await tap(surface.querySelector('p')!, 250);
    expect(turn).not.toHaveBeenCalled();
});

test('a middle tap on text shows the controls', async () => {
    const { surface, turn, toggleControls, tap } = tapSurface('<p>Some words</p>');
    await tap(surface.querySelector('p')!, 150);
    expect(toggleControls).toHaveBeenCalledTimes(1);
    expect(turn).not.toHaveBeenCalled();
});

test('a right-to-left book turns on from the left, by tap and by swipe', async () => {
    const { surface, turn, tap } = tapSurface('<p>Some words</p>', { rightToLeft: true });
    await tap(surface.querySelector('p')!, 50);
    await tap(surface.querySelector('p')!, 250);
    touch(surface, 'touchstart', [start]);
    touch(surface, 'touchmove', [end]);
    touch(surface, 'touchend', [], [end]);
    await Promise.resolve();
    expect(turn.mock.calls).toEqual([['next'], ['previous'], ['previous']]);
});
